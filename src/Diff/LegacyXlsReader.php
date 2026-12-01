<?php

declare(strict_types=1);

namespace App\Diff;

use App\AppException;

/**
 * Reads cell values from Excel 2.x / 3.0 / 4.0 files (BIFF2–BIFF4).
 *
 * These pre-1993 formats are plain record streams (no OLE container) and are
 * not supported by PhpSpreadsheet ("Unable to identify a reader"). They are
 * still produced by some CAM/ERP tools. Only cell values are read: numbers,
 * text, booleans, errors and the saved results of formulas (formula text
 * cannot be recovered).
 */
final class LegacyXlsReader
{
    // BOF record ids per BIFF version.
    private const BOF_BIFF2 = 0x0009;
    private const BOF_BIFF3 = 0x0209;
    private const BOF_BIFF4 = 0x0409;

    private const ERRORS = [
        0x00 => '#NULL!', 0x07 => '#DIV/0!', 0x0F => '#VALUE!', 0x17 => '#REF!',
        0x1D => '#NAME?', 0x24 => '#NUM!', 0x2A => '#N/A',
    ];

    /** True when the file starts with a BIFF2–4 BOF record. */
    public static function canRead(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $header = fread($handle, 2);
        fclose($handle);
        if ($header === false || strlen($header) < 2) {
            return false;
        }
        $id = unpack('v', $header)[1];
        return in_array($id, [self::BOF_BIFF2, self::BOF_BIFF3, self::BOF_BIFF4], true);
    }

    /**
     * @param string $defaultSheetName Used for single-sheet files (Excel names the sheet after the file).
     * @return array<string, array<string, array{value: string, kind: string}>> sheet => cell => data
     */
    public function read(string $path, string $defaultSheetName, int $maxCells): array
    {
        $data = file_get_contents($path);
        if ($data === false) {
            throw new AppException('Unable to read workbook: ' . basename($path));
        }

        $sheetNames = [];   // from BUNDLESHEET records (BIFF4 workbooks)
        $sheets = [];
        $current = null;    // cells of the worksheet being read
        $pendingFormula = null; // cell waiting for a following STRING record
        $total = 0;
        $length = strlen($data);

        for ($pos = 0; $pos + 4 <= $length;) {
            ['id' => $id, 'size' => $size] = unpack('vid/vsize', $data, $pos);
            $body = substr($data, $pos + 4, $size);
            $pos += 4 + $size;

            switch ($id) {
                case self::BOF_BIFF2:
                case self::BOF_BIFF3:
                case self::BOF_BIFF4:
                    $type = strlen($body) >= 4 ? unpack('v', $body, 2)[1] : 0x10;
                    if ($type !== 0x0100) { // 0x0100 = workbook globals, everything else holds cells
                        $name = $sheetNames[count($sheets)] ?? (count($sheets) === 0 ? $defaultSheetName : 'Sheet' . (count($sheets) + 1));
                        $sheets[$name] = [];
                        $current = &$sheets[$name];
                    }
                    continue 2;

                case 0x008F: // BUNDLESHEET (BIFF4W): pos(4) flags(2) len(1) name
                    if (strlen($body) >= 7) {
                        $sheetNames[] = self::text(substr($body, 7, ord($body[6])));
                    }
                    continue 2;

                case 0x000A: // EOF
                    unset($current);
                    $current = null;
                    continue 2;
            }

            if ($current === null) {
                continue;
            }

            $cell = $this->readCell($id, $body, $pendingFormula);
            if ($cell === null) {
                continue;
            }
            [$address, $value] = $cell;
            if ($value === null) {
                $pendingFormula = $address; // value arrives in the next STRING record
                continue;
            }
            if ($value === '') {
                continue;
            }
            if (++$total > $maxCells) {
                throw new AppException('Workbook contains more than ' . number_format($maxCells) . ' non-empty cells.');
            }
            $current[$address] = ['value' => $value, 'kind' => 'Value'];
        }
        unset($current);

        return $sheets ?: [$defaultSheetName => []];
    }

    /**
     * Decode one cell record.
     *
     * @return array{0: string, 1: string|null}|null [address, value]; value null = formula string pending
     */
    private function readCell(int $id, string $body, ?string &$pendingFormula): ?array
    {
        // BIFF2 cell records: row(2) col(2) attributes(3) data...
        // BIFF3/4 cell records: row(2) col(2) xf(2) data...
        $biff2 = $id < 0x0100;
        $offset = $biff2 ? 7 : 6;

        switch ($id) {
            case 0x0007: // STRING (BIFF2): result of the preceding string formula
            case 0x0207: // STRING (BIFF3/4)
                if ($pendingFormula === null) {
                    return null;
                }
                $address = $pendingFormula;
                $pendingFormula = null;
                $len = $id === 0x0007 ? ord($body[0] ?? "\0") : unpack('v', $body)[1];
                return [$address, self::text(substr($body, $id === 0x0007 ? 1 : 2, $len))];
        }

        if (strlen($body) < $offset) {
            return null;
        }
        $address = self::address(unpack('v', $body, 0)[1], unpack('v', $body, 2)[1]);

        return match ($id) {
            0x0002 => [$address, (string) unpack('v', $body, $offset)[1]],                      // INTEGER (BIFF2)
            0x0003, 0x0203 => [$address, self::number(unpack('e', $body, $offset)[1])],           // NUMBER
            0x0004 => [$address, self::text(substr($body, $offset + 1, ord($body[$offset])))],  // LABEL (BIFF2)
            0x0204 => [$address, self::text(substr($body, $offset + 2, unpack('v', $body, $offset)[1]))], // LABEL
            0x027E => [$address, self::number(self::rk(unpack('V', $body, $offset)[1]))],        // RK
            0x0005, 0x0205 => [$address, self::boolOrError(ord($body[$offset]), ord($body[$offset + 1]))], // BOOLERR
            0x0006, 0x0206, 0x0406 => [$address, self::formulaResult(substr($body, $offset, 8))],  // FORMULA
            default => null,
        };
    }

    /** Saved result of a formula; null when the result is a string in the next STRING record. */
    private static function formulaResult(string $result): ?string
    {
        if (strlen($result) < 8) {
            return '';
        }
        if (substr($result, 6, 2) !== "\xFF\xFF") {
            return self::number(unpack('e', $result)[1]);
        }
        return match (ord($result[0])) {
            0 => null,                                            // string follows
            1 => ord($result[2]) ? 'TRUE' : 'FALSE',
            2 => self::ERRORS[ord($result[2])] ?? '#ERROR',
            default => '',                                        // empty string result
        };
    }

    private static function boolOrError(int $value, int $isError): string
    {
        return $isError ? (self::ERRORS[$value] ?? '#ERROR') : ($value ? 'TRUE' : 'FALSE');
    }

    /** Decode an RK number (compressed integer or float, optionally divided by 100). */
    private static function rk(int $rk): float|int
    {
        if ($rk & 0x02) {
            $value = $rk >> 2;
            if ($value & 0x20000000) {
                $value -= 0x40000000; // sign-extend 30-bit integer
            }
        } else {
            $value = unpack('e', pack('VV', 0, $rk & 0xFFFFFFFC))[1];
        }
        return ($rk & 0x01) ? $value / 100 : $value;
    }

    /** Format like PHP's (string) cast of the value PhpSpreadsheet would return. */
    private static function number(float|int $value): string
    {
        if (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX) {
            return (string) (int) $value;
        }
        return (string) $value;
    }

    private static function text(string $bytes): string
    {
        return mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
    }

    private static function address(int $row, int $col): string
    {
        $letters = '';
        for ($n = $col + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + ($n - 1) % 26) . $letters;
        }
        return $letters . ($row + 1);
    }
}
