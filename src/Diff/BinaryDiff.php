<?php

declare(strict_types=1);

namespace App\Diff;

use App\Filesystem\FileHasher;

/**
 * Universal viewer for any file format:
 *  1. readable text embedded in the bytes (ASCII and UTF-16 strings, like the Unix
 *     "strings" tool) is line-diffed — this shows real content changes for .doc,
 *     .xlsb, .ppt, CAD files, executables, ...
 *  2. a hex view of the first byte ranges that differ.
 */
final class BinaryDiff
{
    private const STRINGS_MAX_BYTES = 30 * 1024 * 1024;  // scan limit for embedded text
    private const MIN_STRING_LENGTH = 4;
    private const MAX_STRING_LINES = 20000;  // larger text runs make the line diff too slow
    private const ROW_BYTES = 16;
    private const MAX_HEX_ROWS = 64;
    private const CHUNK = 65536;

    public function __construct(private readonly TextDiff $text)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function compare(string $displayPath, string $master, string $customer, ?string $reason = null): array
    {
        $result = [
            'type' => 'binary',
            'file' => $displayPath,
            'source_size' => (int) filesize($master),
            'destination_size' => (int) filesize($customer),
            'source_hash' => FileHasher::sha256($master),
            'destination_hash' => FileHasher::sha256($customer),
            'hex' => self::hexDifferences($master, $customer),
            'strings_diff' => null,
        ];
        if ($reason !== null) {
            $result['notice'] = $reason;
        }

        if ($result['source_size'] <= self::STRINGS_MAX_BYTES && $result['destination_size'] <= self::STRINGS_MAX_BYTES) {
            $old = self::strings((string) file_get_contents($master));
            $new = self::strings((string) file_get_contents($customer));
            if (substr_count($old, "\n") > self::MAX_STRING_LINES || substr_count($new, "\n") > self::MAX_STRING_LINES) {
                $result['notice'] ??= 'The files contain too much readable text to compare line by line; only the byte summary is shown.';
            } elseif ($old !== '' || $new !== '') {
                $result['strings_diff'] = $this->text->compareStrings($displayPath, $old, $new)['diff'];
            }
        }
        return $result;
    }

    /** Printable ASCII and UTF-16LE runs, one per line. */
    public static function strings(string $bytes): string
    {
        $min = self::MIN_STRING_LENGTH;
        preg_match_all("/(?:[\\x20-\\x7E\\t]\\x00){{$min},}|[\\x20-\\x7E\\t]{{$min},}/", $bytes, $matches);

        $lines = [];
        foreach ($matches[0] as $match) {
            $text = str_contains($match, "\0") ? str_replace("\0", '', $match) : $match;
            $text = trim($text);
            if (strlen($text) >= $min) {
                $lines[] = $text;
            }
        }
        return $lines ? implode("\n", $lines) . "\n" : '';
    }

    /**
     * Rows of 16 bytes where the files differ (first MAX_HEX_ROWS rows).
     *
     * @return array{rows: list<array{offset: int, master: string, customer: string}>, differing_rows: int, truncated: bool}
     */
    private static function hexDifferences(string $master, string $customer): array
    {
        $a = fopen($master, 'rb');
        $b = fopen($customer, 'rb');
        $rows = [];
        $differing = 0;
        $offset = 0;

        while ($a && $b && (!feof($a) || !feof($b))) {
            $chunkA = (string) fread($a, self::CHUNK);
            $chunkB = (string) fread($b, self::CHUNK);
            if ($chunkA === '' && $chunkB === '') {
                break;
            }
            if ($chunkA !== $chunkB) {
                $length = max(strlen($chunkA), strlen($chunkB));
                for ($pos = 0; $pos < $length; $pos += self::ROW_BYTES) {
                    $rowA = substr($chunkA, $pos, self::ROW_BYTES);
                    $rowB = substr($chunkB, $pos, self::ROW_BYTES);
                    if ($rowA === $rowB) {
                        continue;
                    }
                    $differing++;
                    if (count($rows) < self::MAX_HEX_ROWS) {
                        $rows[] = ['offset' => $offset + $pos, 'master' => bin2hex($rowA), 'customer' => bin2hex($rowB)];
                    }
                }
            }
            $offset += self::CHUNK;
        }
        if ($a) fclose($a);
        if ($b) fclose($b);

        return ['rows' => $rows, 'differing_rows' => $differing, 'truncated' => $differing > count($rows)];
    }
}
