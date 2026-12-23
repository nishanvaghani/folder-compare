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
        $left = [];
        foreach ($contents['files'] as $relative => $info) {
            $relative = (string) $relative; // numeric names become int array keys
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if ($info['offline'] || !is_readable($path)) {
                $left[] = $relative . ($info['offline'] ? '  (online-only: not downloaded to this computer)' : '  (could not be read)');
                continue;
            }
            $zip->addFile($path, $relative);
        }
        foreach ($contents['unreadable'] as $folder) {
            $left[] = $folder . '/  (folder could not be opened)';
        }
        if ($left) {
            $zip->addFromString('_NOT-INCLUDED.txt', "These items are NOT in this ZIP:\r\n\r\n" . implode("\r\n", $left) . "\r\n");
        }
        if (!$zip->close()) {
            @unlink($zipPath);
            throw new AppException('Could not create the ZIP file (a file may be locked by another program).');
        }

        return $zipPath;
    }
}
