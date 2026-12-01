<?php

declare(strict_types=1);

namespace App\Support;

final class Format
{
    /** 1536 -> "1.5 KB" */
    public static function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float) $bytes;
        $unit = 0;
        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }
        return round($size, 1) . ' ' . $units[$unit];
    }

    /** Make a string safe to use as a single file name on Windows and Linux. */
    public static function fileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F<>:"\/\\\\|?*]/', '_', $name) ?? '';
        $name = trim($name, ' .');
        if (strlen($name) > 200) {
            $name = substr($name, 0, 200);
        }
        return $name === '' ? 'download' : $name;
    }
}
