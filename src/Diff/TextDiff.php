<?php

declare(strict_types=1);

namespace App\Diff;

use App\AppException;
use App\Config;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;

/**
 * Unified line diff (3 lines of context).
 *
 * Used for text files and for text extracted from documents (PDF, Word, RTF, ...).
 * - Line-ending-only differences (CRLF vs LF) are ignored and reported separately.
 * - UTF-8, UTF-16 (with BOM) and Windows-1252 files are decoded.
 */
final class TextDiff
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Diff two text files.
     *
     * @return array<string, mixed>|null Null when the files are not text.
     */
    public function compare(string $displayPath, string $master, string $customer): ?array
    {
        $limit = $this->config->maxTextDiffSize;
        if (filesize($master) > $limit || filesize($customer) > $limit) {
            throw new AppException('Text file exceeds the ' . intdiv($limit, 1024) . ' KB line-diff limit.');
        }

        $old = self::decode((string) file_get_contents($master));
        $new = self::decode((string) file_get_contents($customer));
        if ($old === null || $new === null) {
            return null;
        }

        $encoding = $old['encoding'] === $new['encoding'] ? $old['encoding'] : "{$old['encoding']} / {$new['encoding']}";
        return $this->compareStrings($displayPath, $old['text'], $new['text']) + ['encoding' => $encoding];
    }

    /**
     * Diff two strings (e.g. text extracted from documents).
     *
     * @return array{type: string, file: string, line_endings_differ: bool, diff: string}
     */
    public function compareStrings(string $displayPath, string $old, string $new): array
    {
        $lineEndingsDiffer = str_contains($old, "\r\n") !== str_contains($new, "\r\n");
        $old = str_replace("\r\n", "\n", $old);
        $new = str_replace("\r\n", "\n", $new);

        $differ = new Differ(new UnifiedDiffOutputBuilder("--- MASTER\n+++ CUSTOMER\n", true));

        return [
            'type' => 'text',
            'file' => $displayPath,
            'line_endings_differ' => $lineEndingsDiffer,
            'diff' => $old === $new ? '' : $differ->diff($old, $new),
        ];
    }

    /**
     * Decode file bytes to UTF-8 text, or null when the content is binary.
     *
     * @return array{text: string, encoding: string}|null
     */
    public static function decode(string $bytes): ?array
    {
        $boms = [
            "\xEF\xBB\xBF" => 'UTF-8',
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
        ];
        foreach ($boms as $bom => $encoding) {
            if (str_starts_with($bytes, $bom)) {
                $text = substr($bytes, strlen($bom));
                return [
                    'text' => $encoding === 'UTF-8' ? $text : mb_convert_encoding($text, 'UTF-8', $encoding),
                    'encoding' => $encoding,
                ];
            }
        }

        if (str_contains($bytes, "\0")) {
            return null;
        }
        if (preg_match('//u', $bytes)) {
            return ['text' => $bytes, 'encoding' => 'UTF-8'];
        }
        // Windows-1252 is the usual encoding of CAM / pick-and-place exports. Reject content
        // that is mostly control characters (real binary data).
        $controls = preg_match_all('/[\x00-\x08\x0E-\x1F\x7F]/', $bytes);
        if ($controls > max(8, strlen($bytes) * 0.01)) {
            return null;
        }
        return ['text' => mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'), 'encoding' => 'Windows-1252'];
    }
}
