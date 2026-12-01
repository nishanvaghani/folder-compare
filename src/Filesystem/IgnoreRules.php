<?php

declare(strict_types=1);

namespace App\Filesystem;

/**
 * Decides which files are never compared, copied or uploaded.
 */
final class IgnoreRules
{
    /** @var list<string> */
    private readonly array $names;

    /**
     * @param list<string> $names File names to ignore, case-insensitive (e.g. "desktop.ini").
     */
    public function __construct(array $names)
    {
        $this->names = array_map('strtolower', $names);
    }

    public function isIgnored(string $fileName): bool
    {
        return in_array(strtolower($fileName), $this->names, true)
            || str_starts_with($fileName, '~$')                      // Office lock files
            || preg_match('/\.tmp-[0-9a-f]{16}$/', $fileName) === 1;  // interrupted copy temp files
    }
}
