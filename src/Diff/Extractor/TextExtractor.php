<?php

declare(strict_types=1);

namespace App\Diff\Extractor;

/**
 * Turns a document (PDF, Word, RTF, ...) into plain text so it can be line-diffed.
 */
interface TextExtractor
{
    /** Lower-case file extensions this extractor understands. */
    public function supports(string $extension): bool;

    /** Readable description used in the viewer, e.g. "PDF text". */
    public function label(): string;

    /** Extract plain text; throws when the file cannot be read. */
    public function extract(string $path): string;
}
