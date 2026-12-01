<?php

declare(strict_types=1);

/*
 * GET api/file.php?side=master|customer&path=sub/image.png&token=<csrf>     (file in the compared folders)
 * GET api/file.php?side=master|customer&mode=selected&token=<csrf>          (file chosen in "Compare two files")
 * Serves one file of the active folders for in-browser previews (images).
 * Responses are sandboxed so an uploaded SVG/HTML file can never run scripts.
 */

use App\Application;
use App\Http\Request;
use App\Security\PathGuard;
use App\Source\Side;

/** @var Application $app */
$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';
ini_set('display_errors', '0');

const PREVIEW_TYPES = [
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
    'bmp' => 'image/bmp', 'webp' => 'image/webp', 'ico' => 'image/x-icon', 'avif' => 'image/avif',
];

try {
    $app->csrf()->verify(Request::query('token') ?? '');
    $side = Side::fromInput(Request::query('side'));

    if (Request::query('mode') === 'selected') {
        // File chosen in "Compare two files".
        $selected = $app->fileSelection()->get($side) ?? throw new RuntimeException('No file selected.');
        $file = $selected->path;
    } else {
        [$masterRoot, $customerRoot] = $app->sources()->roots();
        $root = $side === Side::Master ? $masterRoot : $customerRoot;
        $file = PathGuard::existingFile($root, PathGuard::relative(Request::query('path')));
    }
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

    header('Content-Type: ' . (PREVIEW_TYPES[$extension] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($file));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Cache-Control: no-store');
    if (!isset(PREVIEW_TYPES[$extension])) {
        header('Content-Disposition: attachment; filename="' . addcslashes(basename($file), '"\\') . '"');
    }
    readfile($file);
} catch (Throwable $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo $e->getMessage();
}
