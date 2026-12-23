<?php

declare(strict_types=1);

namespace App\Net;

use App\AppException;
use App\Config;
use App\Support\Format;

/**
 * Downloads a URL to a local file.
 *
 * Security: only http/https; every host (including redirect targets) must
 * resolve to a public IP unless allow_private_urls is enabled; the connection
 * is pinned to the checked IP (no DNS rebinding); size is limited.
 */
final class UrlDownloader
{
    private const MAX_REDIRECTS = 5;
    private const REDIRECT_CODES = [301, 302, 303, 307, 308];

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @return array{name: string, url: string} Suggested file name and final URL.
     */
    public function download(string $url, string $target): array
    {
        if (!function_exists('curl_init')) {
            throw new AppException('The PHP curl extension is not enabled.');
        }

        for ($redirect = 0; $redirect <= self::MAX_REDIRECTS; $redirect++) {
            [$status, $headers] = $this->fetch($url, $target);

            if (in_array($status, self::REDIRECT_CODES, true) && !empty($headers['location'])) {
                $url = self::resolveRedirect($url, $headers['location']);
                continue;
            }
            if ($status >= 400) {
                throw new AppException("The server returned HTTP $status for this URL. Check that the link is public.");
            }
            $isHtml = str_starts_with(strtolower($headers['content-type'] ?? ''), 'text/html');
            if ($isHtml && !self::startsWithZipMagic($target)) {
                throw new AppException('The URL returned a web page instead of a file. Use a public share link or a direct download link.');
            }
            return ['name' => self::fileName($url, $headers), 'url' => $url];
        }

        throw new AppException('Too many redirects.');
    }

    /**
     * Perform one request without following redirects.
     *
     * @return array{0: int, 1: array<string, string>} HTTP status and lower-cased headers.
     */
    private function fetch(string $url, string $target): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            throw new AppException('Only http:// and https:// URLs are supported.');
        }
        $host = trim($parts['host'], '[]');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $ip = $this->resolvePublicIp($host);

        $out = fopen($target, 'wb');
        $headers = [];
        $bytes = 0;
        $tooLarge = false;
        $maxBytes = $this->config->maxSourceBytes;

        $curl = curl_init($url);
        $options = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["$host:$port:$ip"],
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 1800,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (FolderComparison)',
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                $pair = explode(':', $line, 2);
                if (count($pair) === 2) {
                    $headers[strtolower(trim($pair[0]))] = trim($pair[1]);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $data) use ($out, &$bytes, &$tooLarge, $maxBytes): int {
                $bytes += strlen($data);
                if ($bytes > $maxBytes) {
                    $tooLarge = true;
                    return 0; // abort the transfer
                }
                return (int) fwrite($out, $data);
            },
        ];
        // Windows PHP builds often have no CA bundle configured: use the OS certificate store.
        if (!ini_get('curl.cainfo') && defined('CURLSSLOPT_NATIVE_CA')) {
            $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($curl, $options);

        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        fclose($out);

        if ($tooLarge) {
            throw new AppException('Download exceeds ' . Format::bytes($maxBytes) . '.');
        }
        if ($ok === false) {
            throw new AppException('Download failed: ' . $error);
        }
        return [$status, $headers];
    }

    private function resolvePublicIp(string $host): string
    {
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            throw new AppException('Could not resolve host: ' . $host);
        }
        if (!$this->config->allowPrivateUrls) {
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || self::isSharedOrBenchmark($ip)) {
                    throw new AppException('URLs pointing to localhost or private networks are blocked (see "allow_private_urls" in config/config.php).');
                }
            }
        }
        return $ips[0];
    }

    /** 100.64.0.0/10 (carrier-grade NAT, Tailscale) and 198.18.0.0/15 (network testing): not covered by PHP's filters. */
    public static function isSharedOrBenchmark(string $ip): bool
    {
        $long = ip2long($ip);
        return $long !== false && (($long & 0xFFC00000) === 0x64400000 || ($long & 0xFFFE0000) === 0xC6120000);
    }

    private static function resolveRedirect(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        if (str_starts_with($location, '//')) {
            return $p['scheme'] . ':' . $location;
        }
        $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        return $origin . rtrim(dirname($p['path'] ?? '/'), '/\\') . '/' . $location;
    }

    /**
     * @param array<string, string> $headers
     */
    private static function fileName(string $url, array $headers): string
    {
        $disposition = $headers['content-disposition'] ?? '';
        if (preg_match("/filename\\*\\s*=\\s*(?:UTF-8|utf-8)''([^;]+)/", $disposition, $m)) {
            return Format::fileName(rawurldecode(trim($m[1], '"')));
        }
        if (preg_match('/filename\s*=\s*"?([^";]+)"?/i', $disposition, $m)) {
            return Format::fileName($m[1]);
        }
        return Format::fileName(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)) ?: 'download'));
    }

    private static function startsWithZipMagic(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $magic = fread($handle, 2);
        fclose($handle);
        return $magic === 'PK';
    }
}
