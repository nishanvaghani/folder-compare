<?php

declare(strict_types=1);

namespace App\Archive;

use App\AppException;
use App\Config;
use App\Filesystem\IgnoreRules;
use App\Security\PathGuard;
use App\Support\Format;
use ZipArchive;

/**
 * Safe ZIP extraction: rejects path traversal ("../"), limits entry count and
 * total extracted size (ZIP bombs), skips macOS metadata and ignored files.
 */
final class ZipExtractor
{
    public function __construct(
        private readonly Config $config,
        private readonly IgnoreRules $ignore,
    ) {
    }

    public static function isZip(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $magic = fread($handle, 4);
        fclose($handle);
        return $magic === "PK\x03\x04" || $magic === "PK\x05\x06";
    }

    public function extract(string $zipPath, string $destination): void
    {
        if (!class_exists(ZipArchive::class)) {
            throw new AppException('The PHP zip extension is not enabled.');
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new AppException('The file is not a valid ZIP archive.');
        }

        try {
            if ($zip->numFiles > $this->config->maxSourceFiles) {
                throw new AppException('ZIP contains more than ' . $this->config->maxSourceFiles . ' entries.');
            }
            $totalBytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat !== false) {
                    $this->extractEntry($zip, $stat, $destination, $totalBytes);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * @param array{name: string, mtime?: int} $stat
     */
    private function extractEntry(ZipArchive $zip, array $stat, string $destination, int &$totalBytes): void
    {
        $name = ltrim(str_replace('\\', '/', $stat['name']), '/');
        if ($name === '' || str_starts_with($name, '__MACOSX/')) {
            return;
        }
        $isDirectory = str_ends_with($name, '/');
        $name = rtrim($name, '/');
        if ($name === '') {
            return;
        }

        try {
            $relative = PathGuard::relative($name);
        } catch (AppException) {
            throw new AppException('ZIP contains an unsafe path: ' . $name);
        }

        if ($isDirectory) {
            PathGuard::ensureDirectory($destination, $relative);
            return;
        }
        if ($this->ignore->isIgnored(basename($relative))) {
            return;
        }

        PathGuard::ensureParent($destination, $relative);
        $target = $destination . DIRECTORY_SEPARATOR . $relative;

        $in = $zip->getStream($stat['name']);
        $out = @fopen($target, 'wb');
        if ($in === false || $out === false) {
            throw new AppException('Could not extract: ' . $name);
        }
        try {
            while (!feof($in)) {
                $buffer = fread($in, 1024 * 1024);
                if ($buffer === false || $buffer === '') {
                    break;
                }
                $totalBytes += strlen($buffer);
                if ($totalBytes > $this->config->maxSourceBytes) {
                    throw new AppException('ZIP content exceeds ' . Format::bytes($this->config->maxSourceBytes) . '.');
                }
                fwrite($out, $buffer);
            }
        } finally {
            fclose($in);
            fclose($out);
        }

        if (!empty($stat['mtime'])) {
            @touch($target, (int) $stat['mtime']);
        }
    }
}
