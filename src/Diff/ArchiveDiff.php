<?php

declare(strict_types=1);

namespace App\Diff;

use App\AppException;
use ZipArchive;

/**
 * Compares the contents of two ZIP archives entry by entry (name, size, CRC-32)
 * without extracting them.
 */
final class ArchiveDiff
{
    /** ZIP-based formats that are not handled by a more specific viewer. */
    public const EXTENSIONS = ['zip', 'jar', 'war', 'apk', 'nupkg', 'vsix', 'xpi', 'epub', 'kmz', '3mf'];

    private const MAX_ROWS = 2000;

    /**
     * @return array<string, mixed>
     */
    public function compare(string $displayPath, string $master, string $customer): array
    {
        $old = self::entries($master);
        $new = self::entries($customer);

        $names = array_unique(array_merge(array_keys($old), array_keys($new)));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        $rows = [];
        $counts = ['same' => 0, 'changed' => 0, 'added' => 0, 'removed' => 0];
        foreach ($names as $name) {
            $o = $old[$name] ?? null;
            $n = $new[$name] ?? null;
            $status = match (true) {
                $o === null => 'added',
                $n === null => 'removed',
                $o['crc'] === $n['crc'] && $o['size'] === $n['size'] => 'same',
                default => 'changed',
            };
            $counts[$status]++;
            if ($status !== 'same') {
                $rows[] = [
                    'name' => $name,
                    'status' => $status,
                    'master_size' => $o['size'] ?? null,
                    'customer_size' => $n['size'] ?? null,
                    'master_modified' => $o['mtime'] ?? null,
                    'customer_modified' => $n['mtime'] ?? null,
                ];
            }
        }

        return [
            'type' => 'archive',
            'file' => $displayPath,
            'counts' => $counts,
            'entries' => array_slice($rows, 0, self::MAX_ROWS),
            'truncated' => count($rows) > self::MAX_ROWS,
            'source_size' => (int) filesize($master),
            'destination_size' => (int) filesize($customer),
        ];
    }

    /**
     * @return array<string, array{size: int, crc: int, mtime: int}>
     */
    private static function entries(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new AppException(basename($path) . ' is not a readable ZIP archive.');
        }
        try {
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false || str_ends_with($stat['name'], '/')) {
                    continue;
                }
                $entries[str_replace('\\', '/', $stat['name'])] = [
                    'size' => (int) $stat['size'],
                    'crc' => (int) $stat['crc'],
                    'mtime' => (int) $stat['mtime'],
                ];
            }
            return $entries;
        } finally {
            $zip->close();
        }
    }
}
