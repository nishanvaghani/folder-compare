<?php

declare(strict_types=1);

namespace App\Demo;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

/**
 * Builds fictional MASTER / CUSTOMER demo folders covering every comparison
 * status (same, different, missing, extra, ignored) and every viewer
 * (Excel, Excel 4.0, PDF, Word, RTF, text, Gerber, image, ZIP, binary).
 *
 * Product "DEMO-1001 LED Driver Board" by "Example Electronics" is made up.
 */
final class DemoDataGenerator
{
    private const PRODUCT = 'DEMO-1001';

    /** @return list<string> human-readable summary */
    public function generate(string $target): array
    {
        $master = $target . '/MASTER';
        $customer = $target . '/CUSTOMER';
        foreach ([$master, $customer] as $dir) {
            if (is_dir($dir)) {
                throw new RuntimeException("$dir already exists. Delete it first to regenerate the demo data.");
            }
        }

        $p = self::PRODUCT;
        $files = [
            // path => [MASTER content|null, CUSTOMER content|null, description]
            'README.txt' => [self::readme(), self::readme(), 'identical'],
            'desktop.ini' => ["[.ShellClassInfo]\r\nIconResource=demo\r\n", "[.ShellClassInfo]\r\nIconResource=other\r\n", 'ignored system file'],
            "BOM/{$p}_BOM.xlsx" => [self::bomXlsx(false), self::bomXlsx(true), 'different: Excel cells'],
            "BOM/{$p}_BOM_Excel4.xls" => [self::bomExcel4(false), self::bomExcel4(true), 'different: Excel 4.0 cells'],
            "Drawings/{$p}_Assembly.pdf" => [self::assemblyPdf(false), self::assemblyPdf(true), 'different: PDF text'],
            'Documents/Work_Instruction.docx' => [self::workInstruction(false), self::workInstruction(true), 'different: Word text'],
            'Documents/Test_Procedure.rtf' => [self::testProcedure(false), self::testProcedure(true), 'different: RTF text'],
            "Gerber/{$p}_Top_Copper.gbr" => [self::gerber(false), self::gerber(true), 'different: Gerber lines'],
            "Program/SMT/{$p}_XY.txt" => [self::placement(false), self::placement(true), 'different: text lines'],
            "Program/SMT/{$p}_PnP.csv" => [self::pnpCsv(), self::pnpCsv(), 'identical'],
            "Images/{$p}_Top_View.png" => [self::boardImage(false), self::boardImage(true), 'different: image pixels'],
            "Fabrication/{$p}_Fabrication.zip" => [self::fabricationZip(false), self::fabricationZip(true), 'different: ZIP entries'],
            "Firmware/{$p}_Firmware.bin" => [self::firmware(false), self::firmware(true), 'different: binary bytes'],
            "Kitting/{$p}_Kit_List.xlsx" => [self::kitList(), null, 'missing in CUSTOMER'],
            'Quality/Inspection_Checklist.txt' => [self::checklist(), null, 'missing in CUSTOMER (whole folder)'],
            'Email/Customer_Notes.txt' => [null, self::customerNotes(), 'extra in CUSTOMER (whole folder)'],
        ];

        $summary = [];
        foreach ($files as $path => [$masterContent, $customerContent, $description]) {
            if ($masterContent !== null) self::write("$master/$path", $masterContent);
            if ($customerContent !== null) self::write("$customer/$path", $customerContent);
            $summary[] = str_pad($path, 42) . $description;
        }
        return $summary;
    }

    private static function write(string $path, string $content): void
    {
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true)) {
            throw new RuntimeException("Cannot create folder for $path");
        }
        file_put_contents($path, $content);
    }

    /* ---------- text formats ---------- */

    private static function readme(): string
    {
        return "DEMO DATA — fictional product for trying the Folder Comparison tool.\r\n" .
            "Product: DEMO-1001 LED Driver Board (Example Electronics)\r\n\r\n" .
            "MASTER   = approved engineering release\r\n" .
            "CUSTOMER = copy received from the customer, with changes to review\r\n";
    }

    private static function gerber(bool $customer): string
    {
        $lines = ['G04 DEMO-1001 Top Copper (fictional)*', '%FSLAX25Y25*%', '%MOIN*%', '%ADD10C,0.01000*%', '%ADD11R,0.06000X0.05000*%', 'D10*'];
        $traces = [[1000, 1000, 5000, 1000], [5000, 1000, 5000, 3000], [5000, 3000, 9000, 3000], [9000, 3000, 9000, 6000]];
        if ($customer) {
            $traces[2] = [5000, 3000, 9500, 3000]; // trace rerouted
            $traces[] = [9500, 3000, 9500, 6000];
        }
        foreach ($traces as [$x1, $y1, $x2, $y2]) {
            $lines[] = sprintf('X%05dY%05dD02*', $x1, $y1);
            $lines[] = sprintf('X%05dY%05dD01*', $x2, $y2);
        }
        $lines[] = 'D11*';
        foreach ([[2000, 2000], [4000, 2000], [6000, 4500]] as [$x, $y]) {
            $lines[] = sprintf('X%05dY%05dD03*', $x, $y);
        }
        $lines[] = 'M02*';
        return implode("\n", $lines) . "\n";
    }

    private static function placement(bool $customer): string
    {
        $rows = [
            ['R1', '10K 0603', 12.70, 5.08, 0], ['R2', '10K 0603', 15.24, 5.08, 0], ['C1', '100nF 0402', 20.32, 7.62, 90],
            ['C2', '10uF 0805', 22.86, 7.62, 90], ['U1', 'LED-DRV-8', 30.48, 12.70, 180], ['D1', 'LED WHITE', 40.64, 15.24, 0],
        ];
        if ($customer) {
            $rows[4][4] = 90;                                 // U1 rotated
            $rows[] = ['R3', '4K7 0603', 17.78, 5.08, 0];     // part added
        }
        $out = "Designator\tValue\tX(mm)\tY(mm)\tRotation\r\n";
        foreach ($rows as [$ref, $value, $x, $y, $rot]) {
            $out .= sprintf("%s\t%s\t%.2f\t%.2f\t%d\r\n", $ref, $value, $x, $y, $rot);
        }
        return $out;
    }

    private static function pnpCsv(): string
    {
        return "Ref,Part,Side\nR1,10K 0603,Top\nR2,10K 0603,Top\nC1,100nF 0402,Top\nU1,LED-DRV-8,Top\n";
    }

    private static function checklist(): string
    {
        return "Inspection checklist — DEMO-1001\n[ ] Solder joints inspected\n[ ] Polarity of D1 verified\n[ ] Label applied\n";
    }

    private static function customerNotes(): string
    {
        return "From: purchasing@example.com\nSubject: DEMO-1001 changes\n\nPlease use R3 = 4K7 and rotate U1 by 90 degrees.\n";
    }

    /* ---------- Excel ---------- */

    private static function bomXlsx(bool $customer): string
    {
        $rows = [
            ['Line', 'Reference', 'Qty', 'Part Number', 'Description', 'Unit Cost'],
            [1, 'R1, R2', 2, 'RES-10K-0603', 'Resistor 10K 1% 0603', 0.01],
            [2, 'C1', 1, 'CAP-100N-0402', 'Capacitor 100nF X7R 0402', 0.02],
            [3, 'C2', 1, 'CAP-10U-0805', 'Capacitor 10uF X5R 0805', 0.05],
            [4, 'U1', 1, 'IC-LEDDRV-8', 'LED driver IC SOIC-8', 0.85],
            [5, 'D1', 1, 'LED-WHT-3528', 'LED white 3528', 0.12],
        ];
        if ($customer) {
            $rows[3][2] = 2;                       // quantity changed
            $rows[3][1] = 'C2, C3';
            $rows[5][3] = 'LED-WHT-3528-B';        // part number changed
            $rows[] = [6, 'R3', 1, 'RES-4K7-0603', 'Resistor 4K7 1% 0603', 0.01]; // row added
        }

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('BOM');
        $sheet->fromArray($rows);
        $last = count($rows);
        $sheet->setCellValue('E' . ($last + 2), 'Total cost');
        $sheet->setCellValue('F' . ($last + 2), "=SUMPRODUCT(C2:C$last,F2:F$last)");
        $book->createSheet()->setTitle('Revision')->fromArray([['Rev', 'Date', 'Note'], ['A', '2026-01-15', 'Initial release']]);
        if ($customer) {
            $book->getSheetByName('Revision')->fromArray([['B', '2026-03-02', 'Customer changes']], null, 'A3');
        }

        $file = tempnam(sys_get_temp_dir(), 'demo');
        (new Xlsx($book))->save($file);
        $content = (string) file_get_contents($file);
        unlink($file);
        return $content;
    }

    private static function kitList(): string
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Kit')->fromArray([
            ['Part Number', 'Qty per board', 'Boards', 'Kit Qty'],
            ['RES-10K-0603', 2, 100, '=B2*C2'],
            ['CAP-100N-0402', 1, 100, '=B3*C3'],
        ]);
        $file = tempnam(sys_get_temp_dir(), 'demo');
        (new Xlsx($book))->save($file);
        $content = (string) file_get_contents($file);
        unlink($file);
        return $content;
    }

    /** Excel 4.0 (BIFF4) worksheet: the old format some CAM/ERP tools still write. */
    private static function bomExcel4(bool $customer): string
    {
        $rows = [
            ['Part Number', 'Qty', 'Description'],
            ['RES-10K-0603', 2, 'Resistor 10K'],
            ['CAP-100N-0402', 1, 'Capacitor 100nF'],
            ['IC-LEDDRV-8', 1, 'LED driver IC'],
        ];
        if ($customer) {
            $rows[2][1] = 3;
        }

        $record = fn (int $id, string $data): string => pack('vv', $id, strlen($data)) . $data;
        $out = $record(0x0409, pack('vvv', 0, 0x0010, 0));                         // BOF, worksheet
        $out .= $record(0x0200, pack('vvvvv', 0, count($rows), 0, 3, 0));          // DIMENSIONS
        foreach ($rows as $r => $cells) {
            foreach ($cells as $c => $value) {
                $out .= is_int($value)
                    ? $record(0x0203, pack('vvv', $r, $c, 0) . pack('e', (float) $value))       // NUMBER
                    : $record(0x0204, pack('vvvv', $r, $c, 0, strlen($value)) . $value);     // LABEL
            }
        }
        return $out . $record(0x000A, '');                                          // EOF
    }

    /* ---------- documents ---------- */

    private static function assemblyPdf(bool $customer): string
    {
        $page1 = [
            'DEMO-1001 LED Driver Board - Assembly Drawing',
            'Example Electronics (fictional demo company)',
            $customer ? 'Revision: B   Date: 2026-03-02' : 'Revision: A   Date: 2026-01-15',
            '',
            'Notes:',
            '1. Assemble per IPC-A-610 Class 2.',
            '2. Torque M3 screws to 0.5 Nm.',
            $customer ? '3. Apply conformal coating to the bottom side only.' : '3. No conformal coating.',
        ];
        $page2 = ['Component placement', 'U1 orientation: pin 1 top-left', $customer ? 'R3 added next to R2' : 'R3 not fitted'];
        return self::pdf([$page1, $page2]);
    }

    /** Minimal valid PDF with one text page per entry. */
    private static function pdf(array $pages): string
    {
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $kids = [];
        $next = 4;
        foreach ($pages as $lines) {
            $stream = "BT /F1 12 Tf 72 760 Td 16 TL\n";
            foreach ($lines as $line) {
                $stream .= '(' . strtr($line, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ") Tj T*\n";
            }
            $stream .= 'ET';
            $objects[$next] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents " . ($next + 1) . ' 0 R >>';
            $objects[$next + 1] = '<< /Length ' . strlen($stream) . " >>\nstream\n$stream\nendstream";
            $kids[] = "$next 0 R";
            $next += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    private static function workInstruction(bool $customer): string
    {
        $paragraphs = [
            'Work Instruction - DEMO-1001 LED Driver Board',
            'Step 1: Print solder paste using stencil DEMO-1001-STN.',
            'Step 2: Place components with the pick-and-place program DEMO-1001_XY.',
            $customer ? 'Step 3: Reflow using profile LEADFREE-B (peak 245 °C).' : 'Step 3: Reflow using profile LEADFREE-A (peak 240 °C).',
            'Step 4: Inspect with AOI and record results.',
        ];
        if ($customer) {
            $paragraphs[] = 'Step 5: Apply conformal coating to the bottom side.';
        }

        $body = '';
        foreach ($paragraphs as $text) {
            $body .= '<w:p><w:r><w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1) . '</w:t></w:r></w:p>';
        }

        return self::zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
                '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
                '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
                '<Default Extension="xml" ContentType="application/xml"/>' .
                '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>' .
                '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
                '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
                '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>' .
                '</Relationships>',
            'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
                '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body . '</w:body></w:document>',
        ]);
    }

    private static function testProcedure(bool $customer): string
    {
        $limit = $customer ? '11.5 V to 12.5 V' : '11.8 V to 12.2 V';
        return "{\\rtf1\\ansi\\deff0{\\fonttbl{\\f0 Arial;}}{\\colortbl;\\red0\\green0\\blue0;}\\f0\\fs22\n" .
            "{\\b Test Procedure - DEMO-1001}\\par\n" .
            "1. Apply 24 V DC to J1.\\par\n" .
            "2. Measure output voltage at TP1: $limit.\\par\n" .
            "3. Verify LED D1 is lit.\\par\n" .
            ($customer ? "4. Record the serial number on the traveler.\\par\n" : '') .
            "}";
    }

    /* ---------- binary formats ---------- */

    private static function boardImage(bool $customer): string
    {
        $image = imagecreatetruecolor(360, 220);
        $board = imagecolorallocate($image, 20, 110, 60);
        $part = imagecolorallocate($image, 40, 40, 40);
        $pad = imagecolorallocate($image, 210, 180, 90);
        $white = imagecolorallocate($image, 255, 255, 255);

        imagefilledrectangle($image, 0, 0, 359, 219, $board);
        imagestring($image, 3, 10, 8, 'DEMO-1001 TOP' . ($customer ? '  REV B' : '  REV A'), $white);
        foreach ([[40, 60], [100, 60], [40, 120]] as [$x, $y]) {         // resistors
            imagefilledrectangle($image, $x, $y, $x + 30, $y + 14, $part);
            imagefilledrectangle($image, $x - 4, $y, $x, $y + 14, $pad);
            imagefilledrectangle($image, $x + 30, $y, $x + 34, $y + 14, $pad);
        }
        [$ux, $uy] = $customer ? [210, 90] : [190, 80];                 // U1 moved
        imagefilledrectangle($image, $ux, $uy, $ux + 60, $uy + 50, $part);
        imagestring($image, 2, $ux + 18, $uy + 18, 'U1', $white);
        imagefilledellipse($image, 310, 170, 30, 30, imagecolorallocate($image, 250, 250, 220));
        if ($customer) {                                                 // R3 added
            imagefilledrectangle($image, 100, 120, 130, 134, $part);
        }

        ob_start();
        imagepng($image);
        imagedestroy($image);
        return (string) ob_get_clean();
    }

    private static function fabricationZip(bool $customer): string
    {
        $files = [
            'DEMO-1001_Fabrication/README.txt' => "Fabrication data for DEMO-1001 (fictional)\n",
            'DEMO-1001_Fabrication/Drill.drl' => "M48\nINCH\nT1C0.0130\n%\nT1\nX010000Y010000\nX050000Y010000\nM30\n",
            'DEMO-1001_Fabrication/Board_Outline.gbr' => "G04 outline*\nX0Y0D02*\nX100000Y0D01*\nX100000Y60000D01*\nM02*\n",
            'DEMO-1001_Fabrication/Stackup.txt' => "2 layers, 1.6 mm FR-4, 1 oz copper\n",
        ];
        if ($customer) {
            $files['DEMO-1001_Fabrication/Stackup.txt'] = "2 layers, 1.6 mm FR-4, 2 oz copper\n"; // changed
            $files['DEMO-1001_Fabrication/Panel.txt'] = "Panel 2x3, V-score\n";                 // added
            unset($files['DEMO-1001_Fabrication/Board_Outline.gbr']);                           // removed
        }
        return self::zip($files);
    }

    private static function firmware(bool $customer): string
    {
        mt_srand(1001); // same pseudo-random filler on both sides
        $filler = '';
        for ($i = 0; $i < 4096; $i++) {
            $filler .= chr(mt_rand(0, 255));
        }
        $version = $customer ? 'DEMO-1001 firmware v1.3.0 build 2026-03-02' : 'DEMO-1001 firmware v1.2.0 build 2026-01-15';
        $config = $customer ? 'PWM_FREQ=25000;DIM_CURVE=LOG' : 'PWM_FREQ=20000;DIM_CURVE=LINEAR';
        return "\x7FDMO" . substr($filler, 0, 1024) . $version . "\0" . substr($filler, 1024, 2048) . $config . "\0" . substr($filler, 3072);
    }

    /** @param array<string, string> $files */
    private static function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);
        return $content;
    }
}
