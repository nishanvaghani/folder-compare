<?php

declare(strict_types=1);

/*
 * POST api/diff.php   {"file": "sub/file.txt"}
 * Show the differences of one file (Excel cells, text lines or binary summary).
 */

use App\Application;
use App\Http\Api;
use App\Http\Request;

$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::run($app, function (Application $app): array {
    [$source, $destination] = $app->sources()->roots();
    $file = Request::json()['file'] ?? null;
    $result = $app->diff()->diff($source, $destination, $file);
    $app->historyRecorder()->folderFileViewed((string) $file, $result);
    return $result;
});
