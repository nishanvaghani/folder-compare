<?php

declare(strict_types=1);

namespace App\Source;

use App\AppException;

/**
 * Interprets what the user typed or pasted into the "Folder path / URL" box.
 */
final class InputResolver
{
    /**
     * Return the local/network path in $input, or null when it is a web URL.
     *
     * Recognised:
     *   D:\Jobs\Customer\Board-1234 REV A
     *   "C:\Users\me\Dropbox\Customer\Job 12"    (quotes from Explorer "Copy as path")
     *   D:/Jobs/Job 12/                           (forward slashes)
     *   \\fileserver\share\Job 12                 (UNC network path)
     *   file:///D:/Jobs/Job%2012                  (file URL)
     *   /home/user/jobs/12, ~/jobs/12             (Linux / macOS)
     */
    public static function localPath(string $input): ?string
    {
        $value = self::clean($input);

        if (preg_match('#^file:#i', $value)) {
            return self::fromFileUrl($value);
        }
        $isLocal = preg_match('#^[A-Za-z]:([\\\\/]|$)#', $value) === 1   // drive letter
            || str_starts_with($value, '\\\\')                             // UNC share
            || str_starts_with($value, '/')                                // Unix absolute
            || str_starts_with($value, '~')                                // home directory
            || (str_contains($value, '\\') && !preg_match('#^[a-z][a-z0-9+.-]*://#i', $value));

        return $isLocal ? $value : null;
    }

    /** Expand "~", and "D:" into "D:\". */
    public static function expandPath(string $path): string
    {
        if (preg_match('#^[A-Za-z]:$#', $path)) {
            return $path . DIRECTORY_SEPARATOR;
        }
        if (str_starts_with($path, '~')) {
            $home = getenv('USERPROFILE') ?: getenv('HOME') ?: '';
            return $home . substr($path, 1);
        }
        return $path;
    }

    /** Normalise a web URL and turn common share links into direct downloads. */
    public static function webUrl(string $input): string
    {
        $url = self::clean($input);
        if (!preg_match('#^https?://#i', $url) && preg_match('#^[\w.-]+\.[a-z]{2,}(/|$)#i', $url)) {
            $url = 'https://' . $url; // "www.dropbox.com/..." without a scheme
        }
        return self::directDownloadUrl($url);
    }

    public static function directDownloadUrl(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';

        // Dropbox: ?dl=0 shows a web page, ?dl=1 downloads (folders arrive as a ZIP).
        if ($host === 'dropbox.com' || str_ends_with($host, '.dropbox.com')) {
            parse_str($parts['query'] ?? '', $query);
            unset($query['raw']);
            $query['dl'] = '1';
            return 'https://' . $host . $path . '?' . http_build_query($query);
        }

        if ($host === 'drive.google.com') {
            if (preg_match('#/file/d/([A-Za-z0-9_-]+)#', $path, $m)) {
                return 'https://drive.google.com/uc?export=download&id=' . $m[1];
            }
            if (str_contains($path, '/folders/')) {
                throw new AppException('Google Drive folder links cannot be downloaded directly. In Drive, download the folder as a ZIP and upload it here instead.');
            }
        }

        return $url;
    }

    private static function clean(string $input): string
    {
        return trim($input, " \t\r\n\"'");
    }

    private static function fromFileUrl(string $value): string
    {
        $rest = rawurldecode(substr($value, 5));
        if (preg_match('#^/{3}(.*)$#', $rest, $m) || preg_match('#^//localhost/(.*)$#i', $rest, $m)) {
            // file:///D:/x -> D:/x       file:///home/x -> /home/x
            return preg_match('#^[A-Za-z]:#', $m[1]) ? $m[1] : '/' . $m[1];
        }
        if (preg_match('#^//(.+)$#', $rest, $m)) {
            // file://server/share/x -> \\server\share\x
            return '\\\\' . str_replace('/', '\\', $m[1]);
        }
        return $rest;
    }
}
