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

        // Windows file names ignore case: Bom.csv and bom.csv are the same file, so they must pair up
        // (otherwise "copy missing" would silently overwrite the "extra" one).
        $caseInsensitive = PHP_OS_FAMILY === 'Windows';
        $key = static fn (string $path): string => $caseInsensitive ? mb_strtolower($path) : $path;
        $index = static function (array $files) use ($key): array {
            $out = [];
            foreach ($files as $path => $info) {
                $path = (string) $path; // numeric names ("2024") become int array keys
                $out[$key($path)] = ['path' => $path] + $info;
            }
            return $out;
        };
        $sourceFiles = $index($source['files']);
        $destinationFiles = $index($destination['files']);
        $keys = array_unique(array_merge(array_keys($sourceFiles), array_keys($destinationFiles)));

        $summary = array_fill_keys(array_map(fn (FileStatus $s) => $s->value, FileStatus::cases()), 0);
        $hashedBytes = 0;
        $offlineBytes = 0;
        $files = [];

        foreach ($keys as $k) {
            $src = $sourceFiles[$k] ?? null;
            $dst = $destinationFiles[$k] ?? null;
            $path = $src['path'] ?? $dst['path'];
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
                $same = FileHasher::equal(
                    $sourceRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $src['path']),
                    $destinationRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dst['path']),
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

        usort($files, static fn (array $a, array $b): int => strnatcasecmp($a['path'], $b['path']));
        $folderDiff = static fn (array $a, array $b): array => array_values($caseInsensitive
            ? array_udiff($a, $b, static fn ($x, $y): int => strcmp(mb_strtolower((string) $x), mb_strtolower((string) $y)))
            : array_diff($a, $b));

        return [
            'files' => $files,
            'folders' => [
                'missing' => $folderDiff($source['folders'], $destination['folders']),
                'extra' => $folderDiff($destination['folders'], $source['folders']),
                'unreadable' => [
                    'source' => $source['unreadable'],
                    'destination' => $destination['unreadable'],
                ],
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
