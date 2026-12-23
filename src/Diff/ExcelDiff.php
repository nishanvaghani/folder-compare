<?php

declare(strict_types=1);

namespace App\Diff;

use App\AppException;
use App\Config;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;

/**
 * Cell-by-cell comparison of two workbooks (.xlsx, .xlsm, .xls).
 *
 * Compares worksheet names, non-empty cell values and formula text
 * (formulas are not recalculated). Formatting, comments, charts and macros
 * are not compared. Workbooks are read only, never modified.
 */
final class ExcelDiff
{
    public const CHANGED = 'Changed';
    public const ADDED = 'Added in CUSTOMER';
    public const REMOVED = 'Removed from CUSTOMER';

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function compare(string $displayPath, string $master, string $customer): array
    {
        $masterSize = (int) filesize($master);
        $customerSize = (int) filesize($customer);
        if ($masterSize > $this->config->excelMaxBytes || $customerSize > $this->config->excelMaxBytes) {
            throw new AppException('Excel comparison is limited to ' . intdiv($this->config->excelMaxBytes, 1_000_000) . ' MB per workbook.');
        }

        // Excel 2.x–4.0 files store no formula text, only results. When either side is
        // such a file, compare formula *results* on both sides so like is compared with like.
        $legacy = LegacyXlsReader::canRead($master) || LegacyXlsReader::canRead($customer);
        $masterSheets = $this->loadCells($master, $legacy);
        $customerSheets = $this->loadCells($customer, $legacy);
        $sheetChanges = [];

        // A single-sheet workbook is compared with a single-sheet workbook even when the
        // sheet was renamed (Excel 4.0 files name their only sheet after the file).
        if (count($masterSheets) === 1 && count($customerSheets) === 1 &&
            array_key_first($masterSheets) !== array_key_first($customerSheets)) {
            $sheetChanges[] = [
                'sheet' => array_key_first($masterSheets) . ' → ' . array_key_first($customerSheets),
                'status' => 'Renamed (compared as the same sheet)',
            ];
            $customerSheets = [array_key_first($masterSheets) => reset($customerSheets)];
        }

        $masterNames = array_keys($masterSheets);
        $customerNames = array_keys($customerSheets);
        foreach (array_diff($masterNames, $customerNames) as $name) {
            $sheetChanges[] = ['sheet' => $name, 'status' => self::REMOVED];
        }
        foreach (array_diff($customerNames, $masterNames) as $name) {
            $sheetChanges[] = ['sheet' => $name, 'status' => self::ADDED];
        }

        $changes = [];
        $counts = ['changed' => 0, 'added' => 0, 'removed' => 0];

        foreach (array_unique(array_merge($masterNames, $customerNames)) as $sheet) {
            $masterCells = $masterSheets[$sheet] ?? [];
            $customerCells = $customerSheets[$sheet] ?? [];
            $coordinates = array_unique(array_merge(array_keys($masterCells), array_keys($customerCells)));
            usort($coordinates, self::compareCellRefs(...));

            foreach ($coordinates as $cell) {
                $m = $masterCells[$cell] ?? null;
                $c = $customerCells[$cell] ?? null;
                if ($m !== null && $m === $c) {
                    continue;
                }

                if ($m === null) {
                    $status = self::ADDED;
                    $counts['added']++;
                } elseif ($c === null) {
                    $status = self::REMOVED;
                    $counts['removed']++;
                } else {
                    $status = self::CHANGED;
                    $counts['changed']++;
                }

                $changes[] = [
                    'sheet' => $sheet,
                    'cell' => $cell,
                    'status' => $status,
                    'master' => $m['value'] ?? '',
                    'customer' => $c['value'] ?? '',
                    'master_kind' => $m['kind'] ?? '',
                    'customer_kind' => $c['kind'] ?? '',
                ];
            }
        }

        // Readable row-by-row view per worksheet (rows aligned, column titles detected).
        $rowDiff = new SheetRowDiff();
        $sheets = [];
        foreach (array_unique(array_merge($masterNames, $customerNames)) as $sheet) {
            // (string): a sheet named "2024" is an int array key.
            $sheets[] = $rowDiff->compare((string) $sheet, $masterSheets[$sheet] ?? [], $customerSheets[$sheet] ?? []) + [
                'only_in' => !isset($masterSheets[$sheet]) ? 'customer' : (!isset($customerSheets[$sheet]) ? 'master' : null),
            ];
        }

        $limit = $this->config->excelMaxChanges;
        return [
            'type' => 'excel',
            'file' => $displayPath,
            'source_size' => $masterSize,
            'destination_size' => $customerSize,
            'sheet_names_master' => $masterNames,
            'sheet_names_customer' => $customerNames,
            'sheet_changes' => $sheetChanges,
            'sheets' => $sheets,
            'legacy_format' => $legacy,
            'counts' => $counts,
            'total_changes' => count($changes),
            'changes' => array_slice($changes, 0, $limit),
            'truncated' => count($changes) > $limit,
            'limit' => $limit,
        ];
    }

    /**
     * @return array<string, array<string, array{value: string, kind: string}>> sheet => cell => data
     */
    private function loadCells(string $path, bool $formulaResults): array
    {
        if (LegacyXlsReader::canRead($path)) {
            $sheetName = pathinfo($path, PATHINFO_FILENAME);
            return (new LegacyXlsReader())->read($path, $sheetName, $this->config->excelMaxCells);
        }

        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $spreadsheet = $reader->load($path);
        } catch (ReaderException $e) {
            throw new UnreadableWorkbook(basename($path) . ' could not be read as a workbook: ' . $e->getMessage());
        }

        $result = [];
        $total = 0;
        foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
            $cells = [];
            foreach ($worksheet->getCellCollection()->getCoordinates() as $coordinate) {
                $cell = $worksheet->getCell($coordinate);
                // getValue() keeps formula text instead of calculating it; the saved
                // result is used instead when comparing against an Excel 4.0 file.
                $value = $cell->getValue();
                if ($formulaResults && $cell->isFormula()) {
                    $value = $cell->getOldCalculatedValue();
                }
                if ($value === null || $value === '') {
                    continue;
                }
                if (++$total > $this->config->excelMaxCells) {
                    throw new AppException('Workbook contains more than ' . number_format($this->config->excelMaxCells) .
                        ' non-empty cells. Please compare a smaller workbook or split the file.');
                }
                $cells[$coordinate] = [
                    'value' => self::cellText($value),
                    'kind' => is_string($value) && str_starts_with($value, '=') ? 'Formula' : 'Value',
                ];
            }
            $result[$worksheet->getTitle()] = $cells;
        }

        $spreadsheet->disconnectWorksheets();
        return $result;
    }

    private static function cellText(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            is_object($value) && method_exists($value, 'getPlainText') => $value->getPlainText(),
            is_array($value) => (string) json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE),
            default => (string) $value,
        };
    }

    /** Sort cell references by row, then column: A1, B1, ..., AA1, A2. */
    private static function compareCellRefs(string $a, string $b): int
    {
        if (!preg_match('/^([A-Z]+)(\d+)$/', $a, $ma) || !preg_match('/^([A-Z]+)(\d+)$/', $b, $mb)) {
            return strcmp($a, $b);
        }
        return [(int) $ma[2], strlen($ma[1]), $ma[1]] <=> [(int) $mb[2], strlen($mb[1]), $mb[1]];
    }
}
