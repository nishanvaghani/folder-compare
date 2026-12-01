<?php

declare(strict_types=1);

namespace App\Compare;

use App\AppException;
use App\Config;
use App\Filesystem\FileHasher;
use App\Filesystem\IgnoreRules;
use App\Security\PathGuard;
use App\Support\Format;
use Throwable;

/**
 * Copies selected files from MASTER to CUSTOMER.
 *
 * Each file is written to a temporary file next to the target, verified by
 * SHA-256 and then renamed into place, so a failed copy never leaves a
 * half-written CUSTOMER file. Destination-only files are never deleted.
 */
final class FileCopier
{
    public function __construct(
        private readonly Config $config,
        private readonly IgnoreRules $ignore,
    ) {
    }

    /**
     * @param mixed $paths Browser paths ("sub/file.txt"), normally a list of strings.
     * @return array{copied: list<string>, failed: list<array{file: string, error: string}>, message: string}
     */
    public function copy(string $sourceRoot, string $destinationRoot, mixed $paths): array
    {
        if (!is_array($paths) || count($paths) < 1 || count($paths) > $this->config->maxCopyFiles) {
            throw new AppException('Select between 1 and ' . $this->config->maxCopyFiles . ' files.');
        }

        $copied = [];
        $failed = [];
        foreach (array_unique($paths, SORT_REGULAR) as $path) {
            try {
                $copied[] = $this->copyOne($sourceRoot, $destinationRoot, $path);
            } catch (Throwable $e) {
                $failed[] = [
                    'file' => is_scalar($path) ? (string) $path : '(invalid)',
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'copied' => $copied,
            'failed' => $failed,
            'message' => count($copied) . ' file(s) copied successfully.',
        ];
    }

    private function copyOne(string $sourceRoot, string $destinationRoot, mixed $path): string
    {
        $relative = PathGuard::relative($path);
        if ($this->ignore->isIgnored(basename($relative))) {
            throw new AppException('This file type is excluded from comparison and copying.');
        }

        $source = PathGuard::existingFile($sourceRoot, $relative);
        $size = filesize($source);
        if ($size === false || $size > $this->config->maxFileSize) {
            throw new AppException('File exceeds the maximum size of ' . Format::bytes($this->config->maxFileSize) . '.');
        }

        PathGuard::ensureParent($destinationRoot, $relative);
        $target = $destinationRoot . DIRECTORY_SEPARATOR . $relative;
        if (is_link($target) || (file_exists($target) && !is_file($target))) {
            throw new AppException('Destination path is not a regular file.');
        }

        $temporary = $target . '.tmp-' . bin2hex(random_bytes(8));
        try {
            if (!copy($source, $temporary)) {
                throw new AppException('Copy operation failed.');
            }
            if (!FileHasher::equal($source, $temporary)) {
                throw new AppException('Copied file verification failed.');
            }
            // Keep the MASTER modification time so the copy is recognisable as identical.
            $mtime = filemtime($source);
            if ($mtime !== false) {
                @touch($temporary, $mtime);
            }
            if (!rename($temporary, $target)) {
                throw new AppException('Could not replace the destination file (is it open in another program?).');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        return PathGuard::toUrlPath($relative);
    }
}
