<?php

declare(strict_types=1);

namespace App\Diff;

use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;

/**
 * Row-by-row comparison of one worksheet, readable for non-technical users.
 *
 * Columns: when both sheets have a header row, columns are matched by their
 * header name (repeated names such as "MFG P/N" by occurrence), so an inserted
 * or empty column does not shift the comparison. Otherwise by column letter.
 *
 * Rows: aligned like lines in a text diff (longest common subsequence), then
 * removed/added rows that belong together (same reference designator / item
 * number, or mostly equal values) are paired as "changed" rows.
 *
 * Result per sheet:
 *   columns: [{col: key, title, master_col: "H"|null, customer_col: "I"|null}]
 *   rows:    [{status: added|removed|changed|same, master_row, customer_row,
 *              values: {key: value}, old: {key: previous value (changed cells only)}}]
 *   layout:  {matched_by: header|position, only_in_master, only_in_customer, moved}
 *   counts, column_changes, header_row, key_column
 */
final class SheetRowDiff
{
    private const HEADER_SCAN_ROWS = 30;
    private const PAIR_SIMILARITY = 0.5;
    private const MAX_PAIRING_WORK = 250_000; // removed × added rows compared in one block
    private const MAX_ROWS_WITH_UNCHANGED = 5000;

    /** Identifying columns, best first (matched against normalised header names). */
    private const KEY_PATTERNS = [
        '/^(ref ?des(ignators?)?|designators?|reference designators?|refdes|reference|ref)$/',
        '/^(item ?(number|no|num|nr|id)|item)$/',
        '/^(internal )?(part ?(number|no|num|nr)|p ?n|pn)$/',
        '/^((mfg|mfr|manufacturer) ?(part ?(number|no|num)|p ?n|pn)|mpn)$/',
    ];

    /**
     * @param array<string, array{value: string, kind: string}> $masterCells  "B12" => data
     * @param array<string, array{value: string, kind: string}> $customerCells
     * @return array<string, mixed>
     */
    public function compare(string $sheet, array $masterCells, array $customerCells): array
    {
        $oldByLetter = self::toRows($masterCells);
        $newByLetter = self::toRows($customerCells);
        $oldHeader = self::detectHeader($oldByLetter);
        $newHeader = self::detectHeader($newByLetter);
        $byHeader = $oldHeader !== null && $newHeader !== null || ($oldByLetter === [] || $newByLetter === []);

        [$columns, $oldMap, $newMap] = $byHeader
            ? self::matchByHeader($oldByLetter, $oldHeader, $newByLetter, $newHeader)
            : self::matchByPosition($oldByLetter, $oldHeader, $newByLetter, $newHeader);

        $order = array_flip(array_column($columns, 'col'));
        $old = self::remap($oldByLetter, $oldMap, $order, $byHeader ? $oldHeader : null);
        $new = self::remap($newByLetter, $newMap, $order, $byHeader ? $newHeader : null);
        $titles = array_column($columns, 'title', 'col');
        $keyColumn = self::keyColumn($columns, $old, $new);

        $rows = $this->alignRows($old, $new, $keyColumn);

        // Rate every change: important / review / minor (see ChangeClassifier).
        $classifier = new ChangeClassifier($columns);
        $levels = [ChangeClassifier::HIGH => 0, ChangeClassifier::MEDIUM => 0, ChangeClassifier::LOW => 0];
        foreach ($rows as &$row) {
            if ($row['status'] === 'changed') {
                $before = $row['values'];
                foreach ($row['old'] as $col => $value) {
                    if ($value === '') {
                        unset($before[$col]);
                    } else {
                        $before[$col] = $value;
                    }
                }
                ['level' => $row['level'], 'items' => $row['items']] = $classifier->classify($before, $row['values']);
                $levels[$row['level']]++;
            } elseif ($row['status'] !== 'same') {
                $row['level'] = ChangeClassifier::HIGH; // whole row added or removed
            }
        }
        unset($row);

        $counts = ['added' => 0, 'removed' => 0, 'changed' => 0, 'same' => 0];
        $columnChanges = [];
        foreach ($rows as $row) {
            $counts[$row['status']]++;
            // "Most changes are in": rows per field with a change that matters (minor ones left out);
            // all approved-part changes (Manufacturer / Alt columns) count as one entry.
            $fields = [];
            foreach ($row['items'] ?? [] as $item) {
                if ($item['level'] !== ChangeClassifier::LOW) {
                    $fields[$item['kind'] === 'field' ? $item['title'] : 'Approved parts'] = true;
                }
            }
            foreach (array_keys($fields) as $field) {
                $columnChanges[$field] = ($columnChanges[$field] ?? 0) + 1;
            }
        }
        arsort($columnChanges);

        $sameOmitted = count($rows) > self::MAX_ROWS_WITH_UNCHANGED;
        if ($sameOmitted) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['status'] !== 'same'));
        }

        return [
            'name' => $sheet,
            'columns' => $columns,
            'layout' => self::layout($columns, $byHeader),
            'header_row' => ['master' => $oldHeader, 'customer' => $newHeader],
            'key_column' => $keyColumn,
            'counts' => $counts,
            'change_levels' => $levels, // changed rows per level: high / medium / low
            'column_changes' => $columnChanges,
            'rows' => $rows,
            'unchanged_omitted' => $sameOmitted,
        ];
    }

    /* ------------------------------------------------------------------ columns */

    /**
     * Pair columns by header name; repeated names by occurrence, untitled columns by order.
     *
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>, 2: array<string, string>}
     */
    private static function matchByHeader(array $old, ?int $oldHeader, array $new, ?int $newHeader): array
    {
        $oldCols = self::describeColumns($old, $oldHeader);
        $newCols = self::describeColumns($new, $newHeader);

        // Order: CUSTOMER's columns, with MASTER-only columns inserted after their left neighbour.
        $order = array_keys($newCols);
        $previous = null;
        foreach (array_keys($oldCols) as $key) {
            if (!isset($newCols[$key])) {
                $at = $previous === null ? 0 : array_search($previous, $order, true) + 1;
                array_splice($order, $at, 0, [$key]);
            }
            $previous = $key;
        }

        $columns = [];
        foreach ($order as $key) {
            $o = $oldCols[$key] ?? null;
            $n = $newCols[$key] ?? null;
            $columns[] = [
                'col' => $key,
                'title' => ($n ?? $o)['title'],
                'master_col' => $o['letter'] ?? null,
                'customer_col' => $n['letter'] ?? null,
            ];
        }

        return [
            $columns,
            array_column($oldCols, 'key', 'letter'),
            array_column($newCols, 'key', 'letter'),
        ];
    }

    /**
     * @return array<string, array{key: string, letter: string, title: string}> keyed by match key
     */
    private static function describeColumns(array $rows, ?int $header): array
    {
        $result = [];
        $seen = [];
        $untitled = 0;
        foreach (self::letters($rows) as $letter) {
            $title = $header !== null ? trim(preg_replace('/\s+/', ' ', $rows[$header][$letter] ?? '') ?? '') : '';
            if ($title !== '') {
                $name = self::normalise($title);
                $n = $seen[$name] = ($seen[$name] ?? 0) + 1;
                $key = "h:$name#$n";
                $display = $n > 1 ? "$title ($n)" : $title;
            } else {
                $key = 'u#' . ++$untitled;
                $display = "Column $letter";
            }
            $result[$key] = ['key' => $key, 'letter' => $letter, 'title' => $display];
        }
        return $result;
    }

    /**
     * Pair columns by letter (no header row on one of the sides).
     *
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>, 2: array<string, string>}
     */
    private static function matchByPosition(array $old, ?int $oldHeader, array $new, ?int $newHeader): array
    {
        $letters = array_unique(array_merge(self::letters($old), self::letters($new)));
        usort($letters, self::compareLetters(...));

        $columns = [];
        $used = [];
        foreach ($letters as $letter) {
            $title = trim((string) ($newHeader !== null ? ($new[$newHeader][$letter] ?? '') : ($oldHeader !== null ? ($old[$oldHeader][$letter] ?? '') : '')));
            if ($title === '' || isset($used[$title])) {
                $title = $title === '' ? "Column $letter" : "$title ($letter)";
            }
            $used[$title] = true;
            $columns[] = [
                'col' => $letter,
                'title' => $title,
                'master_col' => in_array($letter, self::letters($old), true) ? $letter : null,
                'customer_col' => in_array($letter, self::letters($new), true) ? $letter : null,
            ];
        }
        $identity = array_combine($letters, $letters) ?: [];
        return [$columns, $identity, $identity];
    }

    /**
     * Re-key rows from column letters to match keys; drop the header row.
     *
     * @return array<int, array<string, string>>
     */
    private static function remap(array $rows, array $map, array $order, ?int $header): array
    {
        $result = [];
        foreach ($rows as $num => $cells) {
            if ($num === $header) {
                continue;
            }
            $row = [];
            foreach ($cells as $letter => $value) {
                $row[$map[$letter]] = $value;
            }
            uksort($row, fn ($a, $b) => $order[$a] <=> $order[$b]);
            $result[$num] = $row;
        }
        return $result;
    }

    /**
     * @return array{matched_by: string, only_in_master: list<string>, only_in_customer: list<string>, moved: list<array<string, string>>}
     */
    private static function layout(array $columns, bool $byHeader): array
    {
        $layout = ['matched_by' => $byHeader ? 'header' : 'position', 'only_in_master' => [], 'only_in_customer' => [], 'moved' => []];
        foreach ($columns as $c) {
            if ($c['customer_col'] === null) {
                $layout['only_in_master'][] = $c['title'];
            } elseif ($c['master_col'] === null) {
                $layout['only_in_customer'][] = $c['title'];
            } elseif ($c['master_col'] !== $c['customer_col']) {
                $layout['moved'][] = ['title' => $c['title'], 'master_col' => $c['master_col'], 'customer_col' => $c['customer_col']];
            }
        }
        return $layout;
    }

    /** "Reference_Designator" / "Reference Designator" / "reference-designator" -> "reference designator" */
    private static function normalise(string $title): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($title)) ?? '');
    }

    /** First column whose title identifies a row and whose values are filled and unique. */
    private static function keyColumn(array $columns, array $old, array $new): ?string
    {
        foreach (self::KEY_PATTERNS as $pattern) {
            foreach ($columns as $c) {
                $name = self::normalise(preg_replace('/ \((\d+|[A-Z]+)\)$/', '', $c['title']) ?? '');
                if (preg_match($pattern, $name) && self::isGoodKey($c['col'], $new) && self::isGoodKey($c['col'], $old)) {
                    return $c['col'];
                }
            }
        }
        return null;
    }

    private static function isGoodKey(string $col, array $rows): bool
    {
        if ($rows === []) {
            return true;
        }
        $values = array_filter(array_map(fn ($row) => strtolower(trim($row[$col] ?? '')), $rows), fn ($v) => $v !== '');
        $numeric = count(array_filter($values, 'is_numeric'));
        // Plain line numbers (1, 2, 3 …) are renumbered when a line is inserted: not an identifier.
        return count($values) >= 0.6 * count($rows)
            && count(array_unique($values)) >= 0.9 * count($values)
            && $numeric < 0.8 * count($values);
    }

    /* ------------------------------------------------------------------ rows */

    /**
     * @return list<array<string, mixed>>
     */
    private function alignRows(array $old, array $new, ?string $keyColumn): array
    {
        $oldNums = array_keys($old);
        $newNums = array_keys($new);
        $signature = fn (array $row): string => (string) json_encode($row);

        $ops = (new Differ(new UnifiedDiffOutputBuilder()))
            ->diffToArray(array_map($signature, array_values($old)), array_map($signature, array_values($new)));

        $result = [];
        $removed = [];
        $added = [];
        $i = 0;
        $j = 0;
        foreach ($ops as [, $type]) {
            if ($type === Differ::OLD) {
                $this->flushBlock($result, $removed, $added, $old, $new, $keyColumn);
                $result[] = ['status' => 'same', 'master_row' => $oldNums[$i], 'customer_row' => $newNums[$j], 'values' => $new[$newNums[$j]]];
                $i++;
                $j++;
            } elseif ($type === Differ::REMOVED) {
                $removed[] = $oldNums[$i++];
            } elseif ($type === Differ::ADDED) {
                $added[] = $newNums[$j++];
            }
        }
        $this->flushBlock($result, $removed, $added, $old, $new, $keyColumn);

        return $result;
    }

    /**
     * Turn a block of removed + added rows into changed / removed / added rows.
     *
     * @param list<array<string, mixed>> $result
     * @param list<int> $removed
     * @param list<int> $added
     */
    private function flushBlock(array &$result, array &$removed, array &$added, array $old, array $new, ?string $keyColumn): void
    {
        if (!$removed && !$added) {
            return;
        }

        $pairs = [];       // added row number => removed row number
        $usedAdded = [];
        // shortcut: huge replaced blocks are shown as removed + added without pairing (keeps big sheets responsive).
        foreach (count($removed) * count($added) > self::MAX_PAIRING_WORK ? [] : $removed as $oldNum) {
            $best = null;
            $bestScore = self::PAIR_SIMILARITY;
            foreach ($added as $newNum) {
                if (isset($usedAdded[$newNum])) {
                    continue;
                }
                $score = self::similarity($old[$oldNum], $new[$newNum], $keyColumn);
                // First candidate at the threshold wins; a later one only when strictly better (nearest row on ties).
                if ($best === null ? $score >= $bestScore : $score > $bestScore) {
                    [$best, $bestScore] = [$newNum, $score];
                    if ($score >= 1.0) {
                        break;
                    }
                }
            }
            if ($best !== null) {
                $pairs[$best] = $oldNum;
                $usedAdded[$best] = true;
            }
        }

        $pairedOld = array_flip($pairs);
        foreach ($removed as $oldNum) {
            if (!isset($pairedOld[$oldNum])) {
                $result[] = ['status' => 'removed', 'master_row' => $oldNum, 'customer_row' => null, 'values' => $old[$oldNum]];
            }
        }
        foreach ($added as $newNum) {
            if (!isset($pairs[$newNum])) {
                $result[] = ['status' => 'added', 'master_row' => null, 'customer_row' => $newNum, 'values' => $new[$newNum]];
                continue;
            }
            $oldNum = $pairs[$newNum];
            $previous = [];
            foreach (array_unique(array_merge(array_keys($old[$oldNum]), array_keys($new[$newNum]))) as $col) {
                if (($old[$oldNum][$col] ?? '') !== ($new[$newNum][$col] ?? '')) {
                    $previous[$col] = $old[$oldNum][$col] ?? '';
                }
            }
            $result[] = [
                'status' => $previous ? 'changed' : 'same',
                'master_row' => $oldNum,
                'customer_row' => $newNum,
                'values' => $new[$newNum],
                'old' => $previous,
            ];
        }

        $removed = [];
        $added = [];
    }

    /** 0..1: share of filled cells that are equal; identical keys count as a match. */
    private static function similarity(array $a, array $b, ?string $keyColumn): float
    {
        if ($keyColumn !== null && ($a[$keyColumn] ?? '') !== '' &&
            strcasecmp(trim($a[$keyColumn]), trim($b[$keyColumn] ?? '')) === 0) {
            return 1.0;
        }
        $filled = max(count($a), count($b));
        if ($filled === 0) {
            return 0.0;
        }
        return count(array_intersect_assoc($a, $b)) / $filled;
    }

    /* ------------------------------------------------------------------ helpers */

    /**
     * "B12" => value  ->  [12 => ['B' => value]], empty cells and rows removed.
     *
     * @return array<int, array<string, string>>
     */
    private static function toRows(array $cells): array
    {
        $rows = [];
        foreach ($cells as $coordinate => $cell) {
            if (preg_match('/^([A-Z]+)(\d+)$/', (string) $coordinate, $m)) {
                $value = trim($cell['value']);
                if ($value !== '') {
                    $rows[(int) $m[2]][$m[1]] = $value;
                }
            }
        }
        ksort($rows);
        foreach ($rows as &$row) {
            uksort($row, self::compareLetters(...));
        }
        unset($row);
        return $rows;
    }

    /** @return list<string> */
    private static function letters(array $rows): array
    {
        $letters = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $letter) {
                $letters[$letter] = true;
            }
        }
        $letters = array_map('strval', array_keys($letters));
        usort($letters, self::compareLetters(...));
        return $letters;
    }

    private static function compareLetters(string $a, string $b): int
    {
        return [strlen($a), $a] <=> [strlen($b), $b];
    }

    /** The row (within the first rows) with the most short text labels. */
    private static function detectHeader(array $rows): ?int
    {
        $best = null;
        $bestScore = 1;
        foreach (array_slice($rows, 0, self::HEADER_SCAN_ROWS, true) as $num => $row) {
            $labels = count(array_filter($row, fn ($v) => !is_numeric($v) && mb_strlen($v) <= 60));
            if ($labels > $bestScore && $labels >= count($row) * 0.6) {
                [$best, $bestScore] = [$num, $labels];
            }
        }
        return $best;
    }
}
