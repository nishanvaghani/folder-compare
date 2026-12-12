<?php

declare(strict_types=1);

/*
 * GET api/compare.php
 * Compare the active MASTER and CUSTOMER folders.
 */

use App\Application;
use App\Http\Api;

$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::run($app, function (Application $app): array {
    [$source, $destination] = $app->sources()->roots();
    $result = $app->comparator()->compare($source, $destination);
    return $result + ['history_id' => $app->historyRecorder()->folderComparison($result)];
});
