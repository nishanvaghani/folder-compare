<?php

declare(strict_types=1);

namespace App\Diff;

use App\Diff\Extractor\TextExtractor;
use App\Filesystem\FileHasher;
use App\Security\PathGuard;
use Throwable;

/**
 * Shows the differences of one changed file, for every file format.
 *
 * Viewers are tried from most to least specific; when one cannot read the file
 * the next one is used. The last one (BinaryDiff) works for any file, so the
 * user always gets a comparison instead of an error.
 *
 *   Excel workbooks            -> ExcelDiff      (cell by cell)
 *   PDF / Word / PPT / RTF ... -> TextExtractor  (extracted text, line diff)
 *   ZIP archives               -> ArchiveDiff    (entries added/removed/changed)
 *   Images                     -> ImageDiff      (side by side + pixel overlay in the browser)
 *   Text of any extension      -> TextDiff       (line diff)
 *   Anything else              -> BinaryDiff     (embedded text + hex differences)
 */
final class DiffService
{
    private const EXCEL_EXTENSIONS = ['xlsx', 'xlsm', 'xltx', 'xltm', 'xls', 'xlt', 'ods'];

    /**
     * Container/binary formats whose raw bytes are never readable text. (".xls" is not listed:
     * many tools export HTML or tab-separated text with that extension.)
     */
    private const NEVER_TEXT_EXTENSIONS = [
        'pdf', 'xlsx', 'xlsm', 'xltx', 'xltm', 'xlsb', 'ods',
        'docx', 'docm', 'dotx', 'pptx', 'pptm', 'ppsx', 'vsdx', 'odt', 'odp', 'odg',
        'zip', 'jar', 'war', 'apk', 'nupkg', 'vsix', 'xpi', 'epub', 'kmz', '3mf', 'rar', '7z',
        'png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp', 'ico', 'avif', 'tif', 'tiff',
    ];

    /**
     * @param list<TextExtractor> $extractors
     */
    public function __construct(
        private readonly TextDiff $text,
        private readonly ExcelDiff $excel,
        private readonly ArchiveDiff $archive,
        private readonly ImageDiff $image,
        private readonly BinaryDiff $binary,
        private readonly array $extractors,
    ) {
    }

    /**
     * @param mixed $file Browser path of the file ("sub/file.txt").
     * @return array<string, mixed> Result with "type": excel | text | archive | image | binary
     */
    public function diff(string $sourceRoot, string $destinationRoot, mixed $file): array
    {
        $relative = PathGuard::relative($file);
        $master = PathGuard::existingFile($sourceRoot, $relative);
        $customer = PathGuard::existingFile($destinationRoot, $relative);

        return $this->run(PathGuard::toUrlPath($relative), $master, $customer);
    }

    /**
     * Compare two individual files; their names and extensions may differ
     * (e.g. "BOM rev A.xls" against "BOM rev B.xlsx").
     *
     * @return array<string, mixed> Same result types as diff(), plus "identical".
     */
    public function diffFiles(string $master, string $customer): array
    {
        $nameA = basename($master);
        $nameB = basename($customer);
        $display = $nameA === $nameB ? $nameA : "$nameA ↔ $nameB";

        if (filesize($master) === filesize($customer) && FileHasher::equal($master, $customer)) {
            return [
                'type' => 'identical',
                'file' => $display,
                'source_size' => (int) filesize($master),
                'source_hash' => FileHasher::sha256($master),
            ];
        }
        return $this->run($display, $master, $customer);
    }

    /**
     * @return array<string, mixed>
     */
    private function run(string $path, string $master, string $customer): array
    {
        $extensions = array_unique([
            strtolower(pathinfo($master, PATHINFO_EXTENSION)),
            strtolower(pathinfo($customer, PATHINFO_EXTENSION)),
        ]);

        $problems = [];
        foreach ($this->viewersFor($extensions) as $name => $viewer) {
            try {
                $result = $viewer($path, $master, $customer);
                if ($result !== null) {
                    if ($problems) {
                        $result['notice'] = trim(($result['notice'] ?? '') . ' ' . implode(' ', $problems));
                    }
                    return $result;
                }
            } catch (Throwable $e) {
                $problems[] = "$name viewer could not be used ({$e->getMessage()}), showing the next best comparison.";
            }
        }

        return $this->binary->compare($path, $master, $customer, $problems ? implode(' ', $problems) : null);
    }

    /**
     * Viewers to try for the files' extensions, in order.
     *
     * @param list<string> $extensions
     * @return array<string, callable(string, string, string): (array<string, mixed>|null)>
     */
    private function viewersFor(array $extensions): array
    {
        $viewers = [];
        $matches = fn (array $list): bool => array_intersect($extensions, $list) !== [];

        if ($matches(self::EXCEL_EXTENSIONS)) {
            $viewers['Excel'] = $this->excel->compare(...);
        }
        foreach ($this->extractors as $extractor) {
            if (array_filter($extensions, $extractor->supports(...))) {
                $viewers[ucfirst($extractor->label())] = fn (string $path, string $m, string $c) =>
                    $this->text->compareStrings($path, $extractor->extract($m), $extractor->extract($c))
                    + ['notice' => 'Comparing the ' . $extractor->label() . ' (formatting and images are not compared).'];
            }
        }
        if ($matches(ArchiveDiff::EXTENSIONS)) {
            $viewers['Archive'] = $this->archive->compare(...);
        }
        if ($matches(ImageDiff::EXTENSIONS)) {
            $viewers['Image'] = $this->image->compare(...);
        }
        // Any other extension may still be text (Gerber, CSV, PnP, XML, code, ...). Formats that are
        // never plain text skip this: their raw bytes (PDF operators, ZIP data) mean nothing to a reader,
        // so they go straight to the binary view (embedded text + hex) instead.
        if (!$matches(self::NEVER_TEXT_EXTENSIONS)) {
            $viewers['Text'] = $this->text->compare(...);
        }

        return $viewers;
    }
}
