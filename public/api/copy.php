<?php

declare(strict_types=1);

/*
 * POST api/copy.php   {"files": ["sub/file.txt", ...]}
 * Copy the selected files from MASTER to CUSTOMER.
 */

use App\Application;
use App\Http\Api;
use App\Http\Request;

$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::run($app, function (Application $app): array {
    [$source, $destination] = $app->sources()->roots(requireWritableDestination: true);
    $result = $app->copier()->copy($source, $destination, Request::json()['files'] ?? null);
    $app->historyRecorder()->copied($result);
    return $result;
});
