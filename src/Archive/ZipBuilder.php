<?php

declare(strict_types=1);

namespace App\Archive;

use App\AppException;
use App\Filesystem\FolderScanner;
use ZipArchive;

/**
 * Packs a folder into a temporary ZIP file (used for "Download CUSTOMER").
 */
final class ZipBuilder
{
    public function __construct(private readonly FolderScanner $scanner)
    {
    }

    /** Returns the path of a temporary ZIP file; the caller deletes it. */
    public function build(string $root): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new AppException('The PHP zip extension is not enabled.');
        }

        $contents = $this->scanner->scan($root);
        $zipPath = (string) tempnam(sys_get_temp_dir(), 'fcz');
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
            throw new AppException('Could not create ZIP file.');
        }

        foreach ($contents['folders'] as $folder) {
            $zip->addEmptyDir($folder);
        }
        foreach ($contents['files'] as $relative => $info) {
            $relative = (string) $relative; // numeric names become int array keys
            if ($info['offline']) {
                continue; // cloud placeholder: content is not on this computer
            }
            $zip->addFile($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative), $relative);
        }
        $zip->close();

        return $zipPath;
    }
}
