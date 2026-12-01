<?php

declare(strict_types=1);

namespace App\Workspace;

use App\AppException;
use App\Config;
use App\Filesystem\IgnoreRules;
use App\Support\Format;
use DirectoryIterator;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Temporary storage for uploaded and downloaded folders.
 *
 * Layout:  <workspace dir>/<container id>/files/...      (the folder contents)
 *                                        /usage.json     (bytes/files written so far)
 */
final class Workspace
{
    public function __construct(
        private readonly Config $config,
        private readonly IgnoreRules $ignore,
    ) {
    }

    public function base(): string
    {
        $dir = $this->config->workspaceDir;
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new AppException('Could not create the workspace folder. Check "workspace.dir" in config/config.php.');
        }
        $real = realpath($dir);
        if ($real === false) {
            throw new AppException('Workspace folder is not accessible.');
        }
        return $real;
    }

    public function contains(string $path): bool
    {
        $real = realpath($path);
        return $real !== false && str_starts_with($real, $this->base() . DIRECTORY_SEPARATOR);
    }

    /** Create an empty container and return its path. */
    public function createContainer(): string
    {
        $this->removeExpired();
        $container = $this->base() . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12));
        if (!mkdir(self::filesDir($container), 0700, true)) {
            throw new AppException('Could not create a workspace folder.');
        }
        return $container;
    }

    public static function filesDir(string $container): string
    {
        return $container . DIRECTORY_SEPARATOR . 'files';
    }

    /** Delete a folder recursively, but only inside the workspace and never following links. */
    public function remove(?string $path): void
    {
        if ($path === null || !$this->contains($path)) {
            return;
        }
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($path);
    }

    public function removeExpired(): void
    {
        foreach (new DirectoryIterator($this->base()) as $entry) {
            if (!$entry->isDot() && $entry->isDir() && $entry->getMTime() < time() - $this->config->workspaceTtl) {
                $this->remove($entry->getPathname());
            }
        }
    }

    /** Add to a container's usage counters and enforce the size/file-count limits. */
    public function recordUsage(string $container, int $bytes, int $files): void
    {
        $handle = fopen($container . DIRECTORY_SEPARATOR . 'usage.json', 'c+');
        if ($handle === false) {
            throw new AppException('Could not update upload usage.');
        }
        try {
            flock($handle, LOCK_EX);
            $usage = json_decode(stream_get_contents($handle) ?: '{}', true) ?: [];
            $usage['bytes'] = ($usage['bytes'] ?? 0) + $bytes;
            $usage['files'] = ($usage['files'] ?? 0) + $files;

            if ($usage['bytes'] > $this->config->maxSourceBytes) {
                throw new AppException('Upload exceeds the limit of ' . Format::bytes($this->config->maxSourceBytes) . ' per folder.');
            }
            if ($usage['files'] > $this->config->maxSourceFiles) {
                throw new AppException('Upload exceeds the limit of ' . $this->config->maxSourceFiles . ' files per folder.');
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($usage));
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * ZIP files often wrap everything in one top-level folder ("MASTER/...").
     * Return that folder so both compared sides line up; otherwise return $dir.
     */
    public function unwrapSingleFolder(string $dir): string
    {
        $entries = [];
        foreach (new DirectoryIterator($dir) as $entry) {
            if ($entry->isDot() || ($entry->isFile() && $this->ignore->isIgnored($entry->getFilename()))) {
                continue;
            }
            $entries[] = $entry->getPathname();
            if (count($entries) > 1) {
                return $dir;
            }
        }
        if (count($entries) === 1 && is_dir($entries[0]) && !is_link($entries[0])) {
            return $entries[0];
        }
        return $dir;
    }
}
