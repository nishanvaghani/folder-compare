<?php

declare(strict_types=1);

namespace App\History;

use App\Application;
use App\Http\Request;
use Throwable;

/**
 * Saves every comparison to the history automatically. Never breaks a comparison:
 * if saving fails, the error is logged and the comparison result is returned as usual.
 *
 * Who: the name typed in the History tab (sent as X-User-Name), otherwise the Windows /
 * system user name of the PHP process; plus the computer name.
 */
final class HistoryRecorder
{
    private const SESSION_KEY = 'history_current';

    public function __construct(private readonly Application $app)
    {
    }

    /** A folder comparison; becomes the "current" entry that file views and copies attach to. */
    public function folderComparison(array $result): ?string
    {
        return $this->safely(function () use ($result) {
            $sources = $this->app->sources()->describe();
            $id = $this->app->history()->create([
                'type' => 'folders',
                'title' => self::title($sources['master'], $sources['customer']),
                'sources' => $sources,
                'summary' => $result['summary'] + ['elapsed_ms' => $result['stats']['elapsed_ms'] ?? null],
                'result' => $this->fits($result) ? $result : null,
            ] + $this->who());
            $this->app->session->update(function (array &$session) use ($id) {
                $session[self::SESSION_KEY] = $id;
            });
            return $id;
        });
    }

    /** A file opened with "View diff" during a folder comparison. */
    public function folderFileViewed(string $path, array $result): void
    {
        $id = $this->current();
        if ($id === null) {
            return;
        }
        $this->safely(fn () => $this->app->history()->update($id, function (array $entry) use ($path, $result) {
            $entry['files'] = array_values(array_filter($entry['files'], fn ($f) => $f['path'] !== $path));
            $entry['files'][] = [
                'path' => $path,
                'viewed_at' => date(DATE_ATOM),
                'summary' => self::resultSummary($result),
                'result' => $this->fits($result) ? $result : null,
            ] + $this->who();
            return $entry;
        }));
    }

    /** Files copied MASTER -> CUSTOMER during a folder comparison. */
    public function copied(array $copyResult): void
    {
        $id = $this->current();
        if ($id === null) {
            return;
        }
        $this->safely(fn () => $this->app->history()->update($id, function (array $entry) use ($copyResult) {
            $entry['copies'][] = [
                'at' => date(DATE_ATOM),
                'copied' => $copyResult['copied'],
                'failed' => $copyResult['failed'],
            ] + $this->who();
            return $entry;
        }));
    }

    /** A "Compare two files" result. */
    public function fileComparison(array $result): ?string
    {
        return $this->safely(function () use ($result) {
            $files = $this->app->fileSelection()->describe();
            return $this->app->history()->create([
                'type' => 'files',
                'title' => (string) ($result['file'] ?? ''),
                'sources' => $files,
                'summary' => self::resultSummary($result),
                'result' => $this->fits($result) ? $result : null,
            ] + $this->who());
        });
    }

    /** Short, list-friendly summary of a file result. */
    public static function resultSummary(array $r): array
    {
        $summary = ['type' => $r['type'] ?? ''];
        switch ($r['type'] ?? '') {
            case 'excel':
                $counts = ['added' => 0, 'removed' => 0, 'changed' => 0, 'same' => 0];
                $levels = ['high' => 0, 'medium' => 0, 'low' => 0];
                foreach ($r['sheets'] ?? [] as $sheet) {
                    foreach ($counts as $k => $_) {
                        $counts[$k] += $sheet['counts'][$k] ?? 0;
                    }
                    foreach ($levels as $k => $_) {
                        $levels[$k] += $sheet['change_levels'][$k] ?? 0;
                    }
                }
                return $summary + ['rows' => $counts, 'levels' => $levels];
            case 'text':
                $lines = explode("\n", (string) ($r['diff'] ?? ''));
                return $summary + [
                    'added' => count(preg_grep('/^\+(?!\+\+)/', $lines) ?: []),
                    'removed' => count(preg_grep('/^-(?!--)/', $lines) ?: []),
                ];
            case 'archive':
                return $summary + ['entries' => $r['counts'] ?? []];
            default:
                return $summary;
        }
    }

    /* ---------------------------------------------------------------- internals */

    private function current(): ?string
    {
        $id = $this->app->session->get(self::SESSION_KEY);
        return $this->app->history()->isValidId($id) ? $id : null;
    }

    /** @return array{user: string, computer: string} */
    private function who(): array
    {
        $typed = trim(preg_replace('/[\x00-\x1F\x7F]/', '', Request::header('X-User-Name')) ?? '');
        $typed = mb_substr(rawurldecode($typed), 0, 60);
        $system = (string) (getenv('USERNAME') ?: getenv('USER') ?: '');
        return [
            'user' => $typed !== '' ? $typed : $system,
            'computer' => (string) (getenv('COMPUTERNAME') ?: gethostname() ?: ''),
        ];
    }

    private function fits(array $result): bool
    {
        return strlen((string) json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE)) <= $this->app->config->historyMaxResultBytes;
    }

    /** "REV A ↔ REV B"; when both folders have the same name: "Local\REV A ↔ Dropbox\REV A". */
    private static function title(array $master, array $customer): string
    {
        $a = self::name($master, 1);
        $b = self::name($customer, 1);
        if ($a === $b) {
            $a = self::name($master, 2);
            $b = self::name($customer, 2);
        }
        return "$a ↔ $b";
    }

    /** Last $segments parts of a path, or the label of an upload / download. */
    private static function name(array $side, int $segments): string
    {
        $text = (string) ($side['path'] ?? '') ?: (string) ($side['label'] ?? '');
        if (empty($side['path'])) {
            return $text;
        }
        $parts = array_values(array_filter(preg_split('#[\\\\/]#', $text) ?: [], 'strlen'));
        return implode('\\', array_slice($parts, -$segments)) ?: $text;
    }

    private function safely(callable $work): mixed
    {
        try {
            return $work();
        } catch (Throwable $e) {
            error_log('History not saved: ' . $e->getMessage());
            return null;
        }
    }
}
