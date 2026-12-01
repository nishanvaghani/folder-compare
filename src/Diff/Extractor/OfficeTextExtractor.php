<?php

declare(strict_types=1);

namespace App\Diff\Extractor;

use App\AppException;
use DOMDocument;
use DOMXPath;
use ZipArchive;

/**
 * Text of Office Open XML and OpenDocument files (Word, PowerPoint, Visio, OpenOffice).
 *
 * These are ZIP packages of XML parts; paragraphs become lines. Headers, footers,
 * footnotes and comments are included under their own headings.
 */
final class OfficeTextExtractor implements TextExtractor
{
    /** extension => [part name patterns (regex), paragraph element local name] */
    private const FORMATS = [
        'docx' => ['#^word/(document|header\d*|footer\d*|footnotes|endnotes|comments)\.xml$#', 'p'],
        'docm' => ['#^word/(document|header\d*|footer\d*|footnotes|endnotes|comments)\.xml$#', 'p'],
        'dotx' => ['#^word/(document|header\d*|footer\d*)\.xml$#', 'p'],
        'pptx' => ['#^ppt/(slides/slide\d+|notesSlides/notesSlide\d+)\.xml$#', 'p'],
        'pptm' => ['#^ppt/(slides/slide\d+|notesSlides/notesSlide\d+)\.xml$#', 'p'],
        'ppsx' => ['#^ppt/(slides/slide\d+|notesSlides/notesSlide\d+)\.xml$#', 'p'],
        'vsdx' => ['#^visio/pages/page\d+\.xml$#', 'Text'],
        'odt' => ['#^(content|styles)\.xml$#', 'p'],
        'ods' => ['#^content\.xml$#', 'p'],
        'odp' => ['#^content\.xml$#', 'p'],
        'odg' => ['#^content\.xml$#', 'p'],
    ];

    public function supports(string $extension): bool
    {
        return isset(self::FORMATS[$extension]);
    }

    public function label(): string
    {
        return 'document text';
    }

    public function extract(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        [$partPattern, $paragraph] = self::FORMATS[$extension] ?? self::FORMATS['docx'];

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new AppException('Not a valid Office document package.');
        }

        try {
            $parts = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (preg_match($partPattern, $name)) {
                    $parts[] = $name;
                }
            }
            natsort($parts);
            // Main document first, then headers/footers/notes.
            usort($parts, fn ($a, $b) => [!str_contains($a, 'document') && !str_contains($a, 'slides/') && !str_contains($a, 'content'), $a]
                <=> [!str_contains($b, 'document') && !str_contains($b, 'slides/') && !str_contains($b, 'content'), $b]);

            $sections = [];
            foreach ($parts as $part) {
                $xml = $zip->getFromName($part);
                if ($xml === false) {
                    continue;
                }
                $text = self::paragraphs($xml, $paragraph);
                if ($text !== '') {
                    $sections[] = "===== $part =====\n$text";
                }
            }
        } finally {
            $zip->close();
        }

        if (!$sections) {
            throw new AppException('No text found in the document.');
        }
        return implode("\n\n", $sections) . "\n";
    }

    private static function paragraphs(string $xml, string $paragraphName): string
    {
        $dom = new DOMDocument();
        if (!@$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            return '';
        }
        $xpath = new DOMXPath($dom);
        $lines = [];
        foreach ($xpath->query("//*[local-name()='$paragraphName']") ?: [] as $node) {
            // Tabs and line breaks inside a paragraph.
            foreach ($xpath->query(".//*[local-name()='tab']", $node) ?: [] as $tab) {
                $tab->parentNode?->replaceChild($dom->createTextNode("\t"), $tab);
            }
            foreach ($xpath->query(".//*[local-name()='br']", $node) ?: [] as $br) {
                $br->parentNode?->replaceChild($dom->createTextNode("\n"), $br);
            }
            $text = trim((string) $node->textContent);
            if ($text !== '') {
                $lines[] = $text;
            }
        }
        return implode("\n", $lines);
    }
}
