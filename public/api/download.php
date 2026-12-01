<?php

declare(strict_types=1);

/*
 * GET api/download.php?side=customer&token=<csrf>
 * Download the active folder of one side as a ZIP (used after copying into an
 * uploaded CUSTOMER copy).
 */

use App\Application;
use App\Http\Request;
use App\Source\Side;

/** @var Application $app */
$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';
ini_set('display_errors', '0');
set_time_limit(0);

try {
    $app->csrf()->verify(Request::query('token') ?? '');
    $side = Side::fromInput(Request::query('side'));

    $root = realpath($app->sources()->active($side)->root);
    if ($root === false || !is_dir($root)) {
        throw new RuntimeException('Folder not found.');
    }

    $zipPath = $app->zipBuilder()->build($root);
    $fileName = $side->label() . '-' . date('Ymd-His') . '.zip';

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Length: ' . filesize($zipPath));
    header('Cache-Control: no-store');
    readfile($zipPath);
    @unlink($zipPath);
} catch (Throwable $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo $e->getMessage();
}
