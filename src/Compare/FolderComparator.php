<?php

declare(strict_types=1);

namespace App\Compare;

use App\Filesystem\FileHasher;
use App\Filesystem\FolderScanner;

/**
 * Compares two folder trees by relative path and SHA-256 content hash.
 */
final class FolderComparator
{
    public function __construct(private readonly FolderScanner $scanner)
    {
    }

    /**
     * @return array{
     *   files: list<array<string, mixed>>,
     *   folders: array{missing: list<string>, extra: list<string>},
     *   summary: array<string, int>,
     *   stats: array{elapsed_ms: int, hashed_bytes: int, offline_bytes: int}
     * }
     */
    public function compare(string $sourceRoot, string $destinationRoot): array
    {
        $started = microtime(true);
        $source = $this->scanner->scan($sourceRoot);
        $destination = $this->scanner->scan($destinationRoot);

        $paths = array_unique(array_merge(array_keys($source['files']), array_keys($destination['files'])));
        sort($paths, SORT_NATURAL | SORT_FLAG_CASE);

        $summary = array_fill_keys(array_map(fn (FileStatus $s) => $s->value, FileStatus::cases()), 0);
        $hashedBytes = 0;
        $offlineBytes = 0;
        $files = [];

        foreach ($paths as $path) {
            $src = $source['files'][$path] ?? null;
            $dst = $destination['files'][$path] ?? null;
            $srcOffline = $src['offline'] ?? false;
            $dstOffline = $dst['offline'] ?? false;

            if ($srcOffline || ($src && $dstOffline)) {
                // Content needed for the comparison is not on this computer yet.
                $status = FileStatus::Offline;
                $offlineBytes += ($srcOffline ? (int) $src['size'] : 0) + ($dstOffline ? (int) $dst['size'] : 0);
            } elseif ($src && !$dst) {
                $status = FileStatus::Missing;
            } elseif (!$src && $dst) {
                $status = FileStatus::Extra;
            } elseif ($src['size'] !== $dst['size']) {
                // Different sizes can never have identical content: no need to hash.
                $status = FileStatus::Different;
            } else {
                $osPath = str_replace('/', DIRECTORY_SEPARATOR, $path);
                $same = FileHasher::equal(
                    $sourceRoot . DIRECTORY_SEPARATOR . $osPath,
                    $destinationRoot . DIRECTORY_SEPARATOR . $osPath,
                );
                $hashedBytes += 2 * (int) $src['size'];
                $status = $same ? FileStatus::Same : FileStatus::Different;
            }

            $summary[$status->value]++;
            $files[] = [
                'path' => $path,
                'status' => $status->value,
                'source_size' => $src['size'] ?? null,
                'destination_size' => $dst['size'] ?? null,
                'source_modified' => $src['modified'] ?? null,
                'destination_modified' => $dst['modified'] ?? null,
                'source_offline' => $srcOffline,
                'destination_offline' => $dstOffline,
            ];
        }

        return [
            'files' => $files,
            'folders' => [
                'missing' => array_values(array_diff($source['folders'], $destination['folders'])),
                'extra' => array_values(array_diff($destination['folders'], $source['folders'])),
            ],
            'summary' => $summary,
            'stats' => [
                'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
                'hashed_bytes' => $hashedBytes,
                'offline_bytes' => $offlineBytes,
            ],
        ];
    }
}
