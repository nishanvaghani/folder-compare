<?php

declare(strict_types=1);

namespace App\Security;

use App\AppException;

/**
 * Validation for paths received from the browser.
 *
 * Browser paths always use "/" and are relative to a compared folder.
 * Absolute paths, drive letters, "..", "." and empty segments are rejected.
 */
final class PathGuard
{
    /** Validate a browser path and convert it to an OS-specific relative path. */
    public static function relative(mixed $path): string
    {
        if (!is_string($path) || $path === '' || strlen($path) > 2000 ||
            str_contains($path, "\0") || str_contains($path, '\\') ||
            str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            throw new AppException('Invalid file path.');
        }

        $parts = explode('/', $path);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new AppException('Invalid file path.');
            }
        }
        return implode(DIRECTORY_SEPARATOR, $parts);
    }

    /** OS relative path -> browser path ("a/b/c.txt"). */
    public static function toUrlPath(string $relative): string
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', $relative);
    }

    /**
     * Resolve an existing regular file inside $root (no symbolic links, no escaping the root).
     */
    public static function existingFile(string $root, string $relative): string
    {
        $path = $root . DIRECTORY_SEPARATOR . $relative;
        $real = realpath($path);

        if ($real === false || is_link($path) || !is_file($real) ||
            !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            throw new AppException('File not found: ' . self::toUrlPath($relative));
        }
        return $real;
    }

    /**
     * Create the parent folders of $relative inside $root, refusing links and
     * files that block the path. Returns the parent folder.
     */
    public static function ensureParent(string $root, string $relative): string
    {
        $parent = dirname($relative);
        if ($parent === '.') {
            return $root;
        }

        $current = $root;
        foreach (explode(DIRECTORY_SEPARATOR, $parent) as $part) {
            $current .= DIRECTORY_SEPARATOR . $part;

            if (is_link($current)) {
                throw new AppException('Symbolic links are not allowed in the destination.');
            }
            if (file_exists($current) && !is_dir($current)) {
                throw new AppException('A file is blocking a required folder: ' . self::toUrlPath($part));
            }
            if (!is_dir($current) && !mkdir($current, 0755) && !is_dir($current)) {
                throw new AppException('Could not create folder: ' . self::toUrlPath($part));
            }
        }
        return $current;
    }

    /** Create the folder $relative (and its parents) inside $root. */
    public static function ensureDirectory(string $root, string $relative): void
    {
        self::ensureParent($root, $relative . DIRECTORY_SEPARATOR . '.keep');
    }
}
