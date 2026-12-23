<?php

declare(strict_types=1);

/*
 * GET api/compare.php
 * Compare the active MASTER and CUSTOMER folders.
 */

use App\Application;
use App\Http\Api;
use App\Source\SourceManager;

$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::run($app, function (Application $app): array {
    [$source, $destination] = $app->sources()->roots();
    $result = $app->comparator()->compare($source, $destination);
    return $result + [
        'roots_id' => SourceManager::rootsId([$source, $destination]),
        'history_id' => $app->historyRecorder()->folderComparison($result),
    ];
});
