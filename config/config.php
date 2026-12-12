<?php

declare(strict_types=1);

/*
 * Application settings.
 *
 * All paths are filesystem paths on the computer running PHP
 * (Windows example: 'D:/Jobs/MASTER', Linux example: '/home/account/dropbox/MASTER').
 *
 * Installed Windows app: the launcher (FolderCompare.exe) sets FOLDER_COMPARE_DATA to the
 * per-user data folder (%LOCALAPPDATA%\FolderCompare). Settings there override the ones below
 * when a "config.php" returning an array is placed in that folder, e.g.
 *     <?php return ['source_folder' => 'D:/Jobs/MASTER', 'destination_folder' => 'D:/Jobs/CUSTOMER'];
 */

$projectRoot = dirname(__DIR__);
$dataDir = getenv('FOLDER_COMPARE_DATA') ?: null;

$config = [
    // Folders compared when the user has not chosen another source in the UI.
    'source_folder'      => $dataDir !== null ? $dataDir . '/Demo/MASTER' : $projectRoot . '/test-data/MASTER',
    'destination_folder' => $dataDir !== null ? $dataDir . '/Demo/CUSTOMER' : $projectRoot . '/test-data/CUSTOMER',

    // Let users type folder paths on this computer. Disable on shared/public hosting.
    'allow_server_paths' => true,

    // Allow URL downloads from localhost / private networks (SSRF risk on servers).
    'allow_private_urls' => false,

    // OS / tool generated files that are never compared or copied (case-insensitive).
    // Office lock files (~$*) and interrupted copy temp files are always ignored.
    'ignored_file_names' => ['desktop.ini', 'thumbs.db', '.ds_store'],

    // Uploaded / downloaded folders are stored here. Must NOT be inside public/.
    'workspace' => [
        'dir' => $dataDir !== null
            ? $dataDir . DIRECTORY_SEPARATOR . 'workspaces'
            : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'folder-compare-workspaces',
        'ttl' => 24 * 3600, // seconds before an unused workspace is deleted
    ],

    // Comparison history (History tab). Must NOT be inside public/. On a shared server every
    // user sees the same history; each entry records the name typed in the History tab.
    'history' => [
        'dir' => $dataDir !== null
            ? $dataDir . DIRECTORY_SEPARATOR . 'history'
            : $projectRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'history',
        'max_entries'      => 1000,               // oldest entries beyond this are removed
        'max_days'         => 365,                // entries older than this are removed
        'max_result_bytes' => 5 * 1024 * 1024,    // larger results: only the summary is kept
    ],

    'limits' => [
        'max_file_size'      => 500 * 1024 * 1024,  // largest file that can be copied/uploaded
        'max_copy_files'     => 1000,               // files per copy request
        'max_text_diff_size' => 1024 * 1024,        // largest text file shown as a line diff
        'max_source_bytes'   => 2 * 1024 ** 3,      // per uploaded/downloaded folder
        'max_source_files'   => 20000,              // per uploaded/downloaded folder
        'excel_max_bytes'    => 25_000_000,         // largest workbook compared cell-by-cell
        'excel_max_cells'    => 150_000,            // non-empty cells per workbook
        'excel_max_changes'  => 2000,               // cell differences returned per request
    ],
];

$userFile = $dataDir !== null ? $dataDir . DIRECTORY_SEPARATOR . 'config.php' : null;
if ($userFile !== null && is_file($userFile)) {
    $overrides = require $userFile;
    if (is_array($overrides)) {
        $config = array_replace_recursive($config, $overrides);
    }
}

return $config;
