<?php

declare(strict_types=1);

namespace App\Tests\Diff;

use App\Application;
use App\Diff\DiffService;
use App\Http\Session;
use App\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every format in the demo data must produce a real comparison — never an error.
 */
final class DiffServiceTest extends TestCase
{
    private function service(): DiffService
    {
        return (new Application($this->config(), Session::inMemory()))->diff();
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2) . '/test-data';
    }

    /**
     * @param callable(array<string, mixed>): void $check
     */
    #[DataProvider('demoFiles')]
    public function testEveryFormatShowsItsDifferences(string $file, string $type, callable $check): void
    {
        $result = $this->service()->diff(realpath(self::root() . '/MASTER'), realpath(self::root() . '/CUSTOMER'), $file);

        self::assertSame($type, $result['type'], $result['notice'] ?? '');
        self::assertArrayNotHasKey('notice', array_filter(
            $result,
            fn ($v, $k) => $k === 'notice' && str_contains((string) $v, 'could not be used'),
            ARRAY_FILTER_USE_BOTH,
        ), 'Preferred viewer should not fail for demo data');
        $check($result);
    }

    public static function demoFiles(): array
    {
        $diffContains = fn (string ...$needles) => function (array $r) use ($needles): void {
            foreach ($needles as $needle) {
                self::assertStringContainsString($needle, $r['diff']);
            }
        };

        return [
            'xlsx' => ['BOM/DEMO-1001_BOM.xlsx', 'excel', function (array $r): void {
                self::assertGreaterThan(0, $r['counts']['changed']);
                // Readable row view: the inserted row does not make the rows below "changed".
                $bom = $r['sheets'][0];
                $col = array_column($bom['columns'], 'col', 'title');
                self::assertSame('BOM', $bom['name']);
                self::assertSame($col['Reference'], $bom['key_column']);
                self::assertSame(1, $bom['counts']['added'], 'R3 row is new');
                self::assertSame(0, $bom['counts']['removed']);
                $changed = array_values(array_filter($bom['rows'], fn ($row) => $row['status'] === 'changed'));
                self::assertSame('C2', $changed[0]['old'][$col['Reference']]);
                self::assertSame('1', $changed[0]['old'][$col['Qty']]);
            }],
            'excel 4.0' => ['BOM/DEMO-1001_BOM_Excel4.xls', 'excel', function (array $r): void {
                self::assertTrue($r['legacy_format']);
                self::assertSame(1, $r['counts']['changed']);
                self::assertSame('B3', $r['changes'][0]['cell']);
            }],
            'pdf' => ['Drawings/DEMO-1001_Assembly.pdf', 'text', $diffContains('+Revision: B', '-Revision: A')],
            'docx' => ['Documents/Work_Instruction.docx', 'text', $diffContains('LEADFREE-B', '+Step 5')],
            'rtf' => ['Documents/Test_Procedure.rtf', 'text', $diffContains('11.5 V', '-2. Measure output voltage at TP1: 11.8 V')],
            'gerber' => ['Gerber/DEMO-1001_Top_Copper.gbr', 'text', $diffContains('+X09500Y03000D01*')],
            'text' => ['Program/SMT/DEMO-1001_XY.txt', 'text', $diffContains('+R3')],
            'image' => ['Images/DEMO-1001_Top_View.png', 'image', function (array $r): void {
                self::assertSame(360, $r['master']['width']);
            }],
            'zip' => ['Fabrication/DEMO-1001_Fabrication.zip', 'archive', function (array $r): void {
                self::assertSame(['same' => 2, 'changed' => 1, 'added' => 1, 'removed' => 1], $r['counts']);
            }],
            'binary' => ['Firmware/DEMO-1001_Firmware.bin', 'binary', function (array $r): void {
                self::assertStringContainsString('+DEMO-1001 firmware v1.3.0', $r['strings_diff']);
                self::assertGreaterThan(0, $r['hex']['differing_rows']);
            }],
        ];
    }

    public function testIndividualFilesWithDifferentNamesAreCompared(): void
    {
        $dir = $this->makeFolder(['BOM rev A.txt' => "R1 10K\nR2 10K\n", 'BOM rev B.txt' => "R1 10K\nR2 4K7\n"]);

        $result = $this->service()->diffFiles("$dir/BOM rev A.txt", "$dir/BOM rev B.txt");

        self::assertSame('text', $result['type']);
        self::assertSame('BOM rev A.txt ↔ BOM rev B.txt', $result['file']);
        self::assertStringContainsString('+R2 4K7', $result['diff']);
    }

    public function testIndividualFilesOfDifferentExcelFormatsAreComparedByCell(): void
    {
        // Excel 4.0 (.xls) against modern Excel (.xlsx) of the demo BOM.
        $root = realpath(self::root());
        $result = $this->service()->diffFiles(
            "$root/MASTER/BOM/DEMO-1001_BOM_Excel4.xls",
            "$root/CUSTOMER/BOM/DEMO-1001_BOM.xlsx",
        );

        self::assertSame('excel', $result['type']);
        self::assertTrue($result['legacy_format']);
    }

    public function testIdenticalIndividualFilesAreReported(): void
    {
        $dir = $this->makeFolder(['a.bin' => "\x00same", 'b.bin' => "\x00same"]);

        $result = $this->service()->diffFiles("$dir/a.bin", "$dir/b.bin");

        self::assertSame('identical', $result['type']);
    }

    public function testTabSeparatedFileNamedXlsIsComparedByCell(): void
    {
        $master = $this->makeFolder(['export.xls' => "Part\tQty\nR1\t2\n"]);
        $customer = $this->makeFolder(['export.xls' => "Part\tQty\nR1\t3\n"]);

        $result = $this->service()->diff($master, $customer, 'export.xls');

        self::assertSame('excel', $result['type']);
        self::assertSame('B2', $result['changes'][0]['cell']);
    }

    public function testCorruptWorkbookFallsBackInsteadOfFailing(): void
    {
        $master = $this->makeFolder(['broken.xlsx' => "PK\x03\x04\x00\x00damaged workbook rev1\x00\xFF"]);
        $customer = $this->makeFolder(['broken.xlsx' => "PK\x03\x04\x00\x00damaged workbook rev2\x00\xFF"]);

        $result = $this->service()->diff($master, $customer, 'broken.xlsx');

        self::assertSame('binary', $result['type']);
        self::assertStringContainsString('Excel viewer could not be used', $result['notice']);
        self::assertStringContainsString('+damaged workbook rev2', $result['strings_diff']);
    }

    /** A PDF without a text layer must not be shown as raw PDF operators in the text viewer. */
    public function testScannedPdfFallsBackToBinaryViewNotRawPdfText(): void
    {
        $pdf = fn (string $color) => "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n"
            . "2 0 obj\n<< /Length 30 >>\nstream\nq $color rg 72 600 200 100 re f Q\nendstream\nendobj\n%%EOF\n";
        $master = $this->makeFolder(['scan.pdf' => $pdf('0 0 0')]);
        $customer = $this->makeFolder(['scan.pdf' => $pdf('1 0 0')]);

        $result = $this->service()->diff($master, $customer, 'scan.pdf');

        self::assertSame('binary', $result['type']);
        self::assertStringContainsString('PDF text viewer could not be used', $result['notice']);
    }

    public function testUnknownBinaryFormatStillShowsDifferences(): void
    {
        $master = $this->makeFolder(['model.xyz' => "\x00\x01HEADER\x00part-A-rev1\x00\xFF"]);
        $customer = $this->makeFolder(['model.xyz' => "\x00\x01HEADER\x00part-A-rev2\x00\xFF"]);

        $result = $this->service()->diff($master, $customer, 'model.xyz');

        self::assertSame('binary', $result['type']);
        self::assertStringContainsString('+part-A-rev2', $result['strings_diff']);
        self::assertSame(1, $result['hex']['differing_rows']);
    }

    public function testWorksheetWithNumericNameIsComparedByRow(): void
    {
        $make = function (string $value): string {
            $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $book->getActiveSheet()->setTitle('2024')->fromArray([['Ref', 'Qty'], ['R1', $value]]);
            $dir = $this->tempDir();
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($dir . '/bom.xlsx');
            return $dir;
        };
        $result = $this->service()->diff($make('1'), $make('2'), 'bom.xlsx');

        self::assertSame('excel', $result['type'], $result['notice'] ?? '');
        self::assertSame('2024', $result['sheets'][0]['name']);
    }
}
