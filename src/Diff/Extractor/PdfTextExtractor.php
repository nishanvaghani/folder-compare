<?php

declare(strict_types=1);

namespace App\Diff\Extractor;

use App\AppException;
use Smalot\PdfParser\Parser;

/**
 * Text of PDF files, page by page (smalot/pdfparser, pure PHP).
 * Scanned PDFs without a text layer yield no text and fall back to the binary viewer.
 */
final class PdfTextExtractor implements TextExtractor
{
    private const MAX_BYTES = 50 * 1024 * 1024;

    public function supports(string $extension): bool
    {
        return $extension === 'pdf';
    }

    public function label(): string
    {
        return 'PDF text';
    }

    public function extract(string $path): string
    {
        if (filesize($path) > self::MAX_BYTES) {
            throw new AppException('PDF is too large for text extraction.');
        }

        $document = (new Parser())->parseFile($path);
        $pages = [];
        foreach ($document->getPages() as $index => $page) {
            $text = trim(preg_replace("/[ \t]+\n/", "\n", $page->getText()) ?? '');
            $pages[] = '===== Page ' . ($index + 1) . " =====\n" . $text;
        }

        $all = implode("\n\n", $pages);
        if (trim(preg_replace('/===== Page \d+ =====/', '', $all) ?? '') === '') {
            throw new AppException('The PDF has no text layer (scanned image).');
        }
        return $all . "\n";
    }
}
