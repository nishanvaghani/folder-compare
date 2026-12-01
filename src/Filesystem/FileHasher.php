<?php

declare(strict_types=1);

namespace App\Filesystem;

use App\AppException;

final class FileHasher
{
    public static function sha256(string $path): string
    {
        $hash = @hash_file('sha256', $path);
        if ($hash === false) {
            throw new AppException('Could not read file: ' . basename($path));
        }
        return $hash;
    }

    public static function equal(string $pathA, string $pathB): bool
    {
        return hash_equals(self::sha256($pathA), self::sha256($pathB));
    }
}
