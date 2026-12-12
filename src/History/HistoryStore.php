<?php

declare(strict_types=1);

namespace App\History;

use App\AppException;
use App\Config;

/**
 * Comparison history on disk: one entry per comparison.
 *
 *   <dir>/<id>.json        full entry: sources, result, files viewed, copies, note
 *   <dir>/<id>.meta.json   small summary used for the list (fast to read)
 *
 * Writes are atomic (temp file + rename). Entries older than history.max_days or beyond
 * history.max_entries are removed when a new entry is created.
 */
final class HistoryStore
{
    private const ID_PATTERN = '/^\d{8}-\d{6}-[0-9a-f]{6}$/';

    public function __construct(private readonly Config $config)
    {
    }

    /** Create an entry; returns its id. */
    public function create(array $entry): string
    {
        $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        $now = date(DATE_ATOM);
        $entry = ['id' => $id, 'created_at' => $now, 'updated_at' => $now] + $entry + ['files' => [], 'copies' => [], 'note' => ''];
        $this->save($entry);
        $this->prune();
        return $id;
    }

    /**
     * Change an entry under a lock.
     *
     * @param callable(array): array $change receives the entry, returns it changed
     */
    public function update(string $id, callable $change): void
    {
        $path = $this->path($id);
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false) {
            throw new AppException('Could not lock the history entry.');
        }
        try {
            flock($lock, LOCK_EX);
            $entry = $this->get($id) ?? throw new AppException('History entry not found.');
            $entry = $change($entry);
            $entry['updated_at'] = date(DATE_ATOM);
            $this->save($entry);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($path . '.lock');
        }
    }

    public function get(string $id): ?array
    {
        $path = $this->path($id);
        if (!is_file($path)) {
            return null;
        }
        $entry = json_decode((string) file_get_contents($path), true);
        return is_array($entry) ? $entry : null;
    }

    /**
     * Newest first.
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function list(string $query = '', string $type = '', int $limit = 50, int $offset = 0): array
    {
        $items = [];
        foreach (glob($this->dir() . DIRECTORY_SEPARATOR . '*.meta.json') ?: [] as $file) {
            $meta = json_decode((string) file_get_contents($file), true);
            if (!is_array($meta) || ($type !== '' && ($meta['type'] ?? '') !== $type)) {
                continue;
            }
            if ($query !== '' && stripos((string) ($meta['search'] ?? ''), $query) === false) {
                continue;
            }
            unset($meta['search']);
            $items[] = $meta;
        }
        usort($items, fn ($a, $b) => strcmp($b['id'], $a['id']));
        return ['total' => count($items), 'items' => array_slice($items, max(0, $offset), max(1, min(200, $limit)))];
    }

    public function delete(string $id): void
    {
        $path = $this->path($id);
        @unlink($path);
        @unlink(substr($path, 0, -5) . '.meta.json');
    }

    /** Remove entries beyond the configured age and count. */
    public function prune(): void
    {
        $ids = array_map(fn ($f) => basename($f, '.meta.json'), glob($this->dir() . DIRECTORY_SEPARATOR . '*.meta.json') ?: []);
        rsort($ids);
        $cutoff = date('Ymd', time() - $this->config->historyMaxDays * 86400);
        foreach ($ids as $index => $id) {
            if ($index >= $this->config->historyMaxEntries || substr($id, 0, 8) < $cutoff) {
                $this->delete($id);
            }
        }
    }

    public function isValidId(mixed $id): bool
    {
        return is_string($id) && preg_match(self::ID_PATTERN, $id) === 1;
    }

    /* ---------------------------------------------------------------- internals */

    private function dir(): string
    {
        $dir = $this->config->historyDir;
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new AppException('Could not create the history folder. Check "history.dir" in config/config.php.');
        }
        return $dir;
    }

    private function path(string $id): string
    {
        if (!$this->isValidId($id)) {
            throw new AppException('Invalid history id.');
        }
        return $this->dir() . DIRECTORY_SEPARATOR . $id . '.json';
    }

    private function save(array $entry): void
    {
        $path = $this->path($entry['id']);
        self::writeAtomic($path, (string) json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        self::writeAtomic(substr($path, 0, -5) . '.meta.json', (string) json_encode(self::meta($entry), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private static function writeAtomic(string $path, string $content): void
    {
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new AppException('Could not write the history entry.');
        }
    }

    /** List summary of an entry (no results). */
    private static function meta(array $e): array
    {
        $side = fn (string $s) => array_intersect_key($e['sources'][$s] ?? [], array_flip(['type', 'label', 'path', 'name', 'temporary']));
        $master = $side('master');
        $customer = $side('customer');
        $search = implode(' ', array_filter([
            $e['title'] ?? '', $e['user'] ?? '', $e['computer'] ?? '', $e['note'] ?? '',
            $master['path'] ?? '', $master['label'] ?? '', $master['name'] ?? '',
            $customer['path'] ?? '', $customer['label'] ?? '', $customer['name'] ?? '',
            ...array_column($e['files'] ?? [], 'path'),
        ]));
        return [
            'id' => $e['id'],
            'type' => $e['type'] ?? '',
            'title' => $e['title'] ?? '',
            'created_at' => $e['created_at'],
            'updated_at' => $e['updated_at'],
            'user' => $e['user'] ?? '',
            'computer' => $e['computer'] ?? '',
            'master' => $master,
            'customer' => $customer,
            'summary' => $e['summary'] ?? [],
            'files_viewed' => count($e['files'] ?? []),
            'copies' => count($e['copies'] ?? []),
            'files_copied' => array_sum(array_map(fn ($c) => count($c['copied'] ?? []), $e['copies'] ?? [])),
            'note' => $e['note'] ?? '',
            'result_stored' => !empty($e['result']),
            'search' => $search,
        ];
    }
}
