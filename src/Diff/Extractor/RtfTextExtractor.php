<?php

declare(strict_types=1);

namespace App\Diff\Extractor;

use App\AppException;

/**
 * Plain text of RTF documents: control words are removed, paragraphs become lines,
 * \'hh and \uN characters are decoded. Font/colour/style tables are skipped.
 */
final class RtfTextExtractor implements TextExtractor
{
    /** Destinations whose content is not document text. */
    private const SKIP_GROUPS = [
        'fonttbl', 'colortbl', 'stylesheet', 'info', 'pict', 'object', 'themedata', 'colorschememapping',
        'latentstyles', 'datastore', 'xmlnstbl', 'listtable', 'listoverridetable', 'rsidtbl', 'generator',
        'filetbl', 'revtbl', 'pgdsctbl', 'header', 'footer', 'mmathPr',
    ];

    public function supports(string $extension): bool
    {
        return $extension === 'rtf';
    }

    public function label(): string
    {
        return 'RTF text';
    }

    public function extract(string $path): string
    {
        $rtf = (string) file_get_contents($path);
        if (!str_starts_with(ltrim($rtf), '{\rtf')) {
            throw new AppException('Not an RTF document.');
        }

        $out = '';
        $length = strlen($rtf);
        $depth = 0;
        $skipDepth = null;   // depth at which a skipped group started
        $ucSkip = 1;         // characters to skip after \uN
        $pendingSkip = 0;

        for ($i = 0; $i < $length; $i++) {
            $c = $rtf[$i];

            if ($c === '{') {
                $depth++;
                continue;
            }
            if ($c === '}') {
                if ($skipDepth !== null && $depth <= $skipDepth) {
                    $skipDepth = null;
                }
                $depth--;
                continue;
            }
            if ($c === '\\') {
                $next = $rtf[$i + 1] ?? '';
                if ($next === '\\' || $next === '{' || $next === '}') {
                    if ($skipDepth === null) $out .= $next;
                    $i++;
                    continue;
                }
                if ($next === "'") { // \'hh  (Windows-1252 byte)
                    if ($skipDepth === null && $pendingSkip === 0) {
                        $out .= mb_convert_encoding(chr((int) hexdec(substr($rtf, $i + 2, 2))), 'UTF-8', 'Windows-1252');
                    }
                    $pendingSkip = max(0, $pendingSkip - 1);
                    $i += 3;
                    continue;
                }
                if ($next === '*') { // \* = ignorable destination
                    $skipDepth ??= $depth;
                    $i++;
                    continue;
                }
                if (!preg_match('/\G\\\\([a-zA-Z]+)(-?\d+)? ?/', $rtf, $m, 0, $i)) {
                    $i++; // control symbol such as \~ or \-
                    if ($skipDepth === null && $next === '~') $out .= ' ';
                    continue;
                }
                $i += strlen($m[0]) - 1;
                [$word, $param] = [$m[1], $m[2] ?? null];

                if (in_array($word, self::SKIP_GROUPS, true)) {
                    $skipDepth ??= $depth;
                } elseif ($skipDepth === null) {
                    match ($word) {
                        'par', 'line', 'row', 'sect', 'page' => $out .= "\n",
                        'tab', 'cell' => $out .= "\t",
                        'u' => [$out .= mb_chr(((int) $param + 65536) % 65536, 'UTF-8'), $pendingSkip = $ucSkip],
                        'uc' => $ucSkip = (int) $param,
                        'emdash' => $out .= '—', 'endash' => $out .= '–', 'bullet' => $out .= '•',
                        'lquote' => $out .= '‘', 'rquote' => $out .= '’', 'ldblquote' => $out .= '“', 'rdblquote' => $out .= '”',
                        default => null,
                    };
                }
                continue;
            }
            if ($c === "\r" || $c === "\n" || $skipDepth !== null) {
                continue;
            }
            if ($pendingSkip > 0) {
                $pendingSkip--;
                continue;
            }
            $out .= $c;
        }

        $text = preg_replace("/[ \t]+\n/", "\n", $out) ?? $out;
        $text = trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
        if ($text === '') {
            throw new AppException('No text found in the RTF document.');
        }
        return $text . "\n";
    }
}
