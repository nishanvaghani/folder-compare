<?php

declare(strict_types=1);

namespace App\Filesystem;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Lists the files and folders below a root folder.
 *
 * Result shape:
 *   [
 *     'files'   => ['sub/file.txt' => ['size' => int|null, 'modified' => int|null, 'offline' => bool], ...],
 *     'folders' => ['sub', 'sub/deeper', ...],
 *     'unreadable' => ['sub/locked', ...],   // folders that could not be opened (contents left out)
 *   ]
 *
 * Paths use "/" separators. Symbolic links are skipped and ignored files left out.
 * "offline" marks Windows cloud placeholders (Dropbox/OneDrive online-only files):
 * PHP cannot open them until the sync client downloads them.
 */
final class FolderScanner
{
    public function __construct(private readonly IgnoreRules $ignore)
    {
    }

    /**
     * @return array{files: array<string, array{size: int|null, modified: int|null, offline: bool}>, folders: list<string>, unreadable: list<string>}
     */
    public function scan(string $root): array
    {
        $files = [];
        $folders = [];
        $unreadable = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD,
        );

        /** @var \SplFileInfo $item */
        foreach ($iterator as $item) {
            if ($item->isLink()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($root) + 1));

            if ($item->isDir()) {
                $folders[] = $relative;
                // CATCH_GET_CHILD skips folders it cannot open without telling anyone: note them.
                $handle = @opendir($item->getPathname());
                if ($handle === false) {
                    $unreadable[] = $relative;
                } else {
                    closedir($handle);
                }
                continue;
            }
            if ($this->ignore->isIgnored($item->getFilename())) {
                continue;
            }

            if ($item->isFile()) {
                $files[$relative] = [
                    'size' => $item->getSize(),
                    'modified' => $item->getMTime(),
                    'offline' => false,
                ];
            } elseif (self::isWindows()) {
                // Neither file nor folder: a cloud placeholder. stat() still knows its size.
                $stat = @stat($item->getPathname());
                $files[$relative] = [
                    'size' => $stat ? (int) $stat['size'] : null,
                    'modified' => $stat ? (int) $stat['mtime'] : null,
                    'offline' => true,
                ];
            }
        }

        ksort($files, SORT_NATURAL | SORT_FLAG_CASE);
        sort($folders, SORT_NATURAL | SORT_FLAG_CASE);

        sort($unreadable, SORT_NATURAL | SORT_FLAG_CASE);

        return ['files' => $files, 'folders' => $folders, 'unreadable' => $unreadable];
    }

    public static function isWindows(): bool
    {
        return DIRECTORY_SEPARATOR === '\\';
    }
}
