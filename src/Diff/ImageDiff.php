<?php

declare(strict_types=1);

namespace App\Diff;

use App\AppException;

/**
 * Image comparison. The server reports dimensions; the browser loads both images
 * (api/file.php) and computes a pixel-difference overlay.
 */
final class ImageDiff
{
    /** Formats browsers can display. */
    public const EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp', 'ico', 'avif'];

    /**
     * @return array<string, mixed>
     */
    public function compare(string $displayPath, string $master, string $customer): array
    {
        $old = @getimagesize($master);
        $new = @getimagesize($customer);
        if ($old === false || $new === false) {
            throw new AppException('Not a readable image.');
        }

        return [
            'type' => 'image',
            'file' => $displayPath,
            'master' => ['width' => $old[0], 'height' => $old[1], 'mime' => $old['mime'], 'size' => (int) filesize($master)],
            'customer' => ['width' => $new[0], 'height' => $new[1], 'mime' => $new['mime'], 'size' => (int) filesize($customer)],
        ];
    }
}
