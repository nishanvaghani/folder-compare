<?php

declare(strict_types=1);

/*
 * POST api/copy.php   {"files": ["sub/file.txt", ...]}
 * Copy the selected files from MASTER to CUSTOMER.
 */

use App\AppException;
use App\Application;
use App\Http\Api;
use App\Http\Request;
use App\Source\SourceManager;

$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::run($app, function (Application $app): array {
    [$source, $destination] = $app->sources()->roots(requireWritableDestination: true);
    $input = Request::json();
    if (!hash_equals(SourceManager::rootsId([$source, $destination]), (string) ($input['roots_id'] ?? ''))) {
        throw new AppException('The MASTER or CUSTOMER folder changed since the comparison. Click "Compare folders" again before copying.');
    }
    $result = $app->copier()->copy($source, $destination, $input['files'] ?? null);
    $app->historyRecorder()->copied($result);
    return $result;
});
