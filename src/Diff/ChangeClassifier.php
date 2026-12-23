<?php

declare(strict_types=1);

namespace App\Diff;

/**
 * Explains a changed spreadsheet row in terms that matter for a BOM, and rates each change.
 *
 * Approved sources (Manufacturer + Manufacturer PN, Alt Mfg n + Alt Mfg n PN, MFG + MFG P/N …)
 * are compared as one set per row, matched by part number, instead of column by column. So
 * moving the same parts between the Manufacturer and Alt columns, a packaging suffix
 * (-T, #PBF, #TPBF …) or a manufacturer's new name (Intersil → Renesas) is "minor", while a
 * removed approved part is "important".
 *
 * Levels: high = important, medium = review, low = minor.
 */
final class ChangeClassifier
{
    public const HIGH = 'high';
    public const MEDIUM = 'medium';
    public const LOW = 'low';

    private const RANK = [self::LOW => 0, self::MEDIUM => 1, self::HIGH => 2];

    /** Manufacturer-name column: Manufacturer, MFG, Mfr, Alt Mfg 1, Alternate Manufacturer 2 … */
    private const MFG_TITLE = '/^(alt|alternate)?\s?(mfg|mfr|manufacturer|make|maker)( name)?( \d+)?$/';
    /** Manufacturer part-number column: Manufacturer PN, MFG P/N, Alt Mfg 1 PN, MPN … */
    private const PN_TITLE = '/^((alt|alternate)?\s?(mfg|mfr|manufacturer)( \d+)? ?(part ?(number|no|num|nr)|p ?n|pn)( \d+)?|mpn( \d+)?)$/';

    /** Fields where any change matters (checked on the normalised title). */
    private const HIGH_FIELDS = '/^(ref ?des(ignators?)?|designators?|reference( designators?)?|refdes|ref|qty|quantity|qty per( assembly| board)?|count|value|item ?(number|no|num|nr)|(internal )?(part ?(number|no|num|nr)|p ?n|pn))$/';
    /** Fields that rarely matter for the build: library names, cost, distributor data, line numbers. */
    private const LOW_FIELDS = '/(design ?item ?id|library|lib ?ref|footprint|cost|price|vendor|supplier|distributor|digi ?key|mouser|stock|lead ?time|^line( no)?$|^item$|^level$|^find( no)?$|^no$)/';

    /** Ordering/packaging suffixes that do not change the part itself. */
    private const PACKAGING_SUFFIX = '/(#TRPBF|#TPBF|#PBF|#TR|[-\/](TR|TRL|T|REEL|R7|PBF))$/';

    /** @var array<string, string> column key => title */
    private array $titles;
    /** @var list<array{0: string|null, 1: string}> [manufacturer column, part-number column] per slot */
    private array $slots = [];
    /** @var array<string, true> */
    private array $sourceColumns = [];

    /**
     * @param list<array{col: string, title: string}> $columns in sheet order
     */
    public function __construct(array $columns)
    {
        $this->titles = array_column($columns, 'title', 'col');

        $pendingMfg = null;
        foreach ($columns as $column) {
            $name = self::titleName($column['title']);
            if (preg_match(self::MFG_TITLE, $name)) {
                $pendingMfg = $column['col'];
            } elseif (preg_match(self::PN_TITLE, $name)) {
                $this->slots[] = [$pendingMfg, $column['col']];
                $pendingMfg = null;
            } else {
                $pendingMfg = null; // a manufacturer column without a part number is a plain field
            }
        }
        foreach ($this->slots as [$mfg, $pn]) {
            $this->sourceColumns[$pn] = true;
            if ($mfg !== null) {
                $this->sourceColumns[$mfg] = true;
            }
        }
    }

    /**
     * @param array<string, string> $old full old row (column key => value)
     * @param array<string, string> $new full new row
     * @return array{level: string, items: list<array<string, mixed>>}
     */
    public function classify(array $old, array $new): array
    {
        $items = [];
        foreach ($this->titles as $col => $title) {
            if (isset($this->sourceColumns[$col])) {
                continue;
            }
            $o = $old[$col] ?? '';
            $n = $new[$col] ?? '';
            if ($o === $n) {
                continue;
            }
            $formatOnly = self::sameText($o, $n);
            $items[] = [
                'kind' => 'field',
                'title' => $title,
                'old' => $o,
                'new' => $n,
                'level' => $formatOnly ? self::LOW : self::fieldLevel($title),
            ] + ($formatOnly ? ['note' => 'capitalisation / spacing only'] : []);
        }
        if ($this->slots) {
            array_push($items, ...$this->sourceChanges($old, $new));
        }

        // Most important first; keep the original order within a level.
        $order = array_keys($items);
        array_multisort(array_map(fn ($i) => -self::RANK[$i['level']], $items), $order, $items);

        $level = self::LOW;
        foreach ($items as $item) {
            if (self::RANK[$item['level']] > self::RANK[$level]) {
                $level = $item['level'];
            }
        }
        return ['level' => $level, 'items' => $items];
    }

    /**
     * Compare the approved sources of a row as a set, matched by part number.
     *
     * @return list<array<string, mixed>>
     */
    private function sourceChanges(array $old, array $new): array
    {
        $before = $this->sources($old);
        $after = $this->sources($new);

        // Pair sources: identical part number first, then packaging variants of the same part.
        $pairs = [];   // before index => after index
        $used = [];
        foreach ([fn ($pn) => self::pnKey($pn), fn ($pn) => self::pnBase($pn)] as $key) {
            foreach ($before as $i => $b) {
                if (isset($pairs[$i])) {
                    continue;
                }
                foreach ($after as $j => $a) {
                    if (!isset($used[$j]) && $key($b['pn']) === $key($a['pn'])) {
                        $pairs[$i] = $j;
                        $used[$j] = true;
                        break;
                    }
                }
            }
        }

        $items = [];
        foreach ($pairs as $i => $j) {
            $b = $before[$i];
            $a = $after[$j];
            if (self::pnKey($b['pn']) !== self::pnKey($a['pn'])) {
                $items[] = ['kind' => 'pn_variant', 'mfg' => $a['mfg'], 'old' => $b['pn'], 'new' => $a['pn'], 'level' => self::LOW];
            }
            if (self::mfgKey($b['mfg']) !== self::mfgKey($a['mfg'])) {
                // Same part number under another manufacturer: minor only for a known rename / acquisition.
                $items[] = ['kind' => 'mfg_renamed', 'pn' => $a['pn'], 'old' => $b['mfg'], 'new' => $a['mfg'],
                    'level' => self::sameCompany($b['mfg'], $a['mfg']) ? self::LOW : self::MEDIUM];
            }
        }
        foreach ($before as $i => $b) {
            if (!isset($pairs[$i])) {
                $items[] = ['kind' => 'source_removed', 'mfg' => $b['mfg'], 'pn' => $b['pn'],
                    'primary' => $b['slot'] === 0, 'level' => self::HIGH];
            }
        }
        foreach ($after as $j => $a) {
            if (!isset($used[$j])) {
                $items[] = ['kind' => 'source_added', 'mfg' => $a['mfg'], 'pn' => $a['pn'],
                    'primary' => $a['slot'] === 0, 'level' => self::MEDIUM];
            }
        }

        // Main part removed and a new main part added: show as one "main part replaced" line.
        $removedMain = array_keys(array_filter($items, fn ($i) => $i['kind'] === 'source_removed' && $i['primary']));
        $addedMain = array_keys(array_filter($items, fn ($i) => $i['kind'] === 'source_added' && $i['primary']));
        if ($removedMain && $addedMain) {
            $r = $items[$removedMain[0]];
            $a = $items[$addedMain[0]];
            unset($items[$removedMain[0]], $items[$addedMain[0]]);
            array_unshift($items, ['kind' => 'primary_replaced', 'old' => ['mfg' => $r['mfg'], 'pn' => $r['pn']],
                'new' => ['mfg' => $a['mfg'], 'pn' => $a['pn']], 'level' => self::HIGH]);
            $items = array_values($items);
        }

        // Same parts in a different order: an approved alternate became the main source, or the
        // alternates were reshuffled between the Alt columns.
        $primaryBefore = self::primaryIndex($before);
        $primaryAfter = self::primaryIndex($after);
        $newMainWasApproved = $primaryAfter !== null && isset($used[$primaryAfter]);
        $mainChanged = $primaryBefore === null || ($pairs[$primaryBefore] ?? null) !== $primaryAfter;
        if ($newMainWasApproved && $mainChanged) {
            $a = $after[$primaryAfter];
            $items[] = ['kind' => 'primary_changed', 'mfg' => $a['mfg'], 'pn' => $a['pn'], 'level' => self::LOW];
        } elseif (count($pairs) > 1 && !self::sameOrder($pairs, $before, $after)) {
            $items[] = ['kind' => 'reordered', 'level' => self::LOW];
        }

        return $items;
    }

    /**
     * @return list<array{mfg: string, pn: string, slot: int}>
     */
    private function sources(array $row): array
    {
        $list = [];
        foreach ($this->slots as $slot => [$mfgCol, $pnCol]) {
            $pn = trim($row[$pnCol] ?? '');
            $mfg = $mfgCol !== null ? trim($row[$mfgCol] ?? '') : '';
            if ($pn !== '' || $mfg !== '') {
                $list[] = ['mfg' => $mfg, 'pn' => $pn !== '' ? $pn : $mfg, 'slot' => $slot];
            }
        }
        return $list;
    }

    /** Do the paired sources keep their relative order (by column slot)? */
    private static function sameOrder(array $pairs, array $before, array $after): bool
    {
        uksort($pairs, fn ($x, $y) => $before[$x]['slot'] <=> $before[$y]['slot']);
        $newSlots = array_map(fn ($j) => $after[$j]['slot'], array_values($pairs));
        $sorted = $newSlots;
        sort($sorted);
        return $sorted === $newSlots;
    }

    private static function primaryIndex(array $sources): ?int
    {
        foreach ($sources as $i => $s) {
            if ($s['slot'] === 0) {
                return $i;
            }
        }
        return null;
    }

    /* ----- normalisation ----- */

    /** "MFG P/N (2)" -> "mfg p n" */
    private static function titleName(string $title): string
    {
        $title = preg_replace('/ \((\d+|[A-Z]+)\)$/', '', $title) ?? $title;
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($title)) ?? '');
    }

    public static function fieldLevel(string $title): string
    {
        $name = self::titleName($title);
        if (preg_match(self::HIGH_FIELDS, $name)) {
            return self::HIGH;
        }
        if (preg_match(self::LOW_FIELDS, $name)) {
            return self::LOW;
        }
        return self::MEDIUM;
    }

    /** Equal apart from capitalisation, spacing, punctuation or number formatting ("4" vs "4.0"). */
    public static function sameText(string $a, string $b): bool
    {
        // "00123" vs "123" is a different part number, not number formatting.
        if (is_numeric($a) && is_numeric($b) && !preg_match('/^0\d/', trim($a)) && !preg_match('/^0\d/', trim($b))) {
            return (float) $a === (float) $b;
        }
        $norm = fn (string $s) => trim(preg_replace('/[\s,;.]+/', ' ', strtolower($s)) ?? '');
        return $norm($a) === $norm($b);
    }

    /** Manufacturers that were renamed or bought (old name key => current name key). */
    private const COMPANY_ALIASES = [
        'intersil' => 'renesas', 'idt' => 'renesas', 'integrated device' => 'renesas',
        'fairchild' => 'onsemi', 'on' => 'onsemi',
        'linear' => 'analog devices', 'maxim' => 'analog devices', 'maxim integrated' => 'analog devices', 'adi' => 'analog devices',
        'atmel' => 'microchip', 'micrel' => 'microchip', 'microsemi' => 'microchip',
        'international rectifier' => 'infineon', 'ir' => 'infineon', 'cypress' => 'infineon',
        'freescale' => 'nxp', 'ti' => 'texas instruments', 'st' => 'stmicroelectronics',
    ];

    /** Same company under another spelling, a shortened name or a known rename. */
    public static function sameCompany(string $a, string $b): bool
    {
        $canon = fn (string $m) => self::COMPANY_ALIASES[self::mfgKey($m)] ?? self::mfgKey($m);
        [$x, $y] = [$canon($a), $canon($b)];
        if ($x === '' || $y === '') {
            return false;
        }
        return $x === $y || str_contains(" $x ", " $y ") || str_contains(" $y ", " $x ");
    }

    public static function pnKey(string $pn): string
    {
        return strtoupper(preg_replace('/\s+/', '', $pn) ?? $pn);
    }

    /** Part number without ordering/packaging suffixes: ISL3176EIUZ-T -> ISL3176EIUZ, LTC2852IMS#TPBF -> LTC2852IMS. */
    public static function pnBase(string $pn): string
    {
        $key = self::pnKey($pn);
        while (($stripped = preg_replace(self::PACKAGING_SUFFIX, '', $key)) !== null && $stripped !== $key && $stripped !== '') {
            $key = $stripped;
        }
        return $key;
    }

    /** "Renesas Electronics Corporation" -> "renesas", "Analog Devices Inc." -> "analog devices" */
    public static function mfgKey(string $mfg): string
    {
        $s = ' ' . preg_replace('/[^a-z0-9]+/', ' ', strtolower($mfg)) . ' ';
        $s = preg_replace('/ (inc|incorporated|corp|corporation|co|company|ltd|limited|llc|gmbh|ag|sa|bv|plc|electronics?|semiconductors?|technology|technologies|international|group|holdings) /', ' ', $s) ?? $s;
        $s = preg_replace('/ (inc|incorporated|corp|corporation|co|company|ltd|limited|llc|gmbh|ag|sa|bv|plc|electronics?|semiconductors?|technology|technologies|international|group|holdings) /', ' ', $s) ?? $s;
        return trim(preg_replace('/\s+/', ' ', $s) ?? $s);
    }
}
