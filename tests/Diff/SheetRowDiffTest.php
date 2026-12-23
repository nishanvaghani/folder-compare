<?php

declare(strict_types=1);

namespace App\Tests\Diff;

use App\Diff\SheetRowDiff;
use App\Tests\TestCase;

final class SheetRowDiffTest extends TestCase
{
    /**
     * Build "A1" => ['value' => ..] cells from rows of values ('' = empty cell).
     *
     * @param list<list<string>> $rows
     */
    private static function cells(array $rows): array
    {
        $cells = [];
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $value) {
                $cells[chr(65 + $c) . ($r + 1)] = ['value' => (string) $value, 'kind' => 'Value'];
            }
        }
        return $cells;
    }

    /** Column key of the column with this title. */
    private static function col(array $result, string $title): string
    {
        foreach ($result['columns'] as $column) {
            if ($column['title'] === $title) {
                return $column['col'];
            }
        }
        self::fail("No column titled '$title'");
    }

    /** Changed cells of a changed row, as title => [old, new]. */
    private static function changes(array $result, array $row): array
    {
        $titles = array_column($result['columns'], 'title', 'col');
        $changes = [];
        foreach ($row['old'] as $col => $old) {
            $changes[$titles[$col]] = [$old, $row['values'][$col] ?? ''];
        }
        return $changes;
    }

    private static function rowsWithStatus(array $result, string $status): array
    {
        return array_values(array_filter($result['rows'], fn ($r) => $r['status'] === $status));
    }

    public function testInsertedRowDoesNotMakeFollowingRowsChanged(): void
    {
        $header = ['Designator', 'Manufacturer', 'Qty'];
        $old = [$header, ['R1', 'Yageo', '1'], ['R2', 'Yageo', '1'], ['R3', 'Vishay', '2']];
        $new = [$header, ['R1', 'Yageo', '1'], ['C9', 'Murata', '1'], ['R2', 'Yageo', '1'], ['R3', 'Vishay', '2']];

        $result = (new SheetRowDiff())->compare('BOM', self::cells($old), self::cells($new));

        self::assertSame(['added' => 1, 'removed' => 0, 'changed' => 0, 'same' => 3], $result['counts']);
        self::assertSame('Designator', $result['columns'][0]['title']);
    }

    public function testRowsWithTheSameKeyArePairedAsChanged(): void
    {
        $header = ['Designator', 'Manufacturer', 'Part Number'];
        $old = [$header, ['D1', 'Diodes Incorporated', 'SBRFP10U60D1-13'], ['D2', 'Vishay', 'X']];
        $new = [$header, ['D1', 'onsemi', 'MURS480ET3G'], ['D2', 'Vishay', 'X']];

        $result = (new SheetRowDiff())->compare('BOM', self::cells($old), self::cells($new));

        self::assertSame(self::col($result, 'Designator'), $result['key_column']);
        $changed = self::rowsWithStatus($result, 'changed');
        self::assertCount(1, $changed);
        self::assertSame(
            ['Manufacturer' => ['Diodes Incorporated', 'onsemi'], 'Part Number' => ['SBRFP10U60D1-13', 'MURS480ET3G']],
            self::changes($result, $changed[0]),
        );
    }

    public function testDifferentRowsAreReportedAsRemovedAndAdded(): void
    {
        $header = ['Designator', 'Value'];
        $old = [$header, ['R1', '10K']];
        $new = [$header, ['C1', '100nF']];

        $result = (new SheetRowDiff())->compare('BOM', self::cells($old), self::cells($new));

        self::assertSame(1, $result['counts']['added']);
        self::assertSame(1, $result['counts']['removed']);
    }

    /**
     * The reported case: CUSTOMER has an extra empty column before "MFG", so every
     * manufacturer column moved one letter to the right. Matching by letter compared
     * MFG with MFG P/N; matching by header name finds no differences.
     */
    public function testShiftedColumnsAreMatchedByHeaderName(): void
    {
        $old = [
            ['level', 'item_number', 'reference_designator', 'item name', 'MFG', 'MFG P/N', 'MFG', 'MFG P/N'],
            ['1', 'E00-1001-021', 'R6,R7,R8', 'RES,FILM,1KOHM', 'VENKEL', 'CR0402-16W-1001FT', 'VISHAY', 'CRCW04021K00FKED'],
            ['1', 'E10-1044-313', 'C15,C16', 'CAP,CER,0.1uF', 'AVX', '06035C104KAT2A', 'KEMET', 'C0603C104K5RAC'],
        ];
        $new = array_map(fn ($row) => array_merge(array_slice($row, 0, 4), [''], array_slice($row, 4)), $old); // empty column E
        $new[2][6] = '06035C104KAT4A'; // one real change: AVX part number

        $result = (new SheetRowDiff())->compare('BOM', self::cells($old), self::cells($new));

        self::assertSame('header', $result['layout']['matched_by']);
        self::assertSame(self::col($result, 'reference_designator'), $result['key_column']);
        self::assertSame(['added' => 0, 'removed' => 0, 'changed' => 1, 'same' => 1], $result['counts']);
        self::assertSame(['MFG P/N' => ['06035C104KAT2A', '06035C104KAT4A']], self::changes($result, self::rowsWithStatus($result, 'changed')[0]));
        self::assertSame(['title' => 'MFG', 'master_col' => 'E', 'customer_col' => 'F'], $result['layout']['moved'][0]);
        self::assertSame('MFG P/N (2)', $result['columns'][7]['title']);
    }

    public function testColumnsOnlyInOneFileAreReported(): void
    {
        $old = [['Ref Des', 'MFG', 'MFG P/N', 'MFG P/N'], ['R1', 'VENKEL', 'CR0402', 'CRCW0402']];
        $new = [['Ref Des', 'MFG', 'MFG P/N', 'MFG', 'MFG P/N'], ['R1', 'VENKEL', 'CR0402', 'VISHAY', 'CRCW0402']];

        $result = (new SheetRowDiff())->compare('BOM', self::cells($old), self::cells($new));

        self::assertSame(['MFG (2)'], $result['layout']['only_in_customer']);
        self::assertSame(['MFG (2)' => ['', 'VISHAY']], self::changes($result, self::rowsWithStatus($result, 'changed')[0]));
    }

    public function testLineNumbersAreNotUsedAsIdentifier(): void
    {
        $old = [['Item', 'Part Number', 'Qty'], ['1', 'RES-10K', '2'], ['2', 'CAP-100N', '1']];
        $new = [['Item', 'Part Number', 'Qty'], ['1', 'LED-RED', '1'], ['2', 'RES-10K', '2'], ['3', 'CAP-100N', '1']];

        $result = (new SheetRowDiff())->compare('BOM', self::cells($old), self::cells($new));

        self::assertSame(self::col($result, 'Part Number'), $result['key_column']);
    }

    public function testEquallySimilarRowsPairWithTheNearestOne(): void
    {
        $header = ['Designator', 'Value', 'Package'];
        $old = [$header, ['R1', '10K', '0402']];
        $new = [$header, ['R2', '10K', '0402'], ['R3', '10K', '0402']];

        $result = (new SheetRowDiff())->compare('BOM', self::cells($old), self::cells($new));

        $changed = self::rowsWithStatus($result, 'changed');
        self::assertCount(1, $changed);
        self::assertSame(2, $changed[0]['customer_row']);
        self::assertSame(3, self::rowsWithStatus($result, 'added')[0]['customer_row']);
    }
}
