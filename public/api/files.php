<?php

declare(strict_types=1);

/*
 * Single-file comparison: choose File A (MASTER) and File B (CUSTOMER), then diff them.
 *
 * POST {"action": ...}
 *   state                    selected files
 *   input  {side, value}     local file path or web URL
 *   reset  {side}            clear a selection
 *   swap                     exchange File A and File B
 *   diff                     compare the two selected files -> {"diff": {...}}
 *
 * Uploads use api/source.php with {"action": "begin", "target": "file"}.
 * Every response includes the current "files".
 */

use App\AppException;
use App\Application;
use App\Http\Api;
use App\Http\Request;
use App\Source\Side;

$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::run($app, function (Application $app): array {
    $controller = $app->sourceController();
    $input = Request::json();
    $side = static fn (): Side => Side::fromInput($input['side'] ?? null);

    $result = match ($input['action'] ?? 'state') {
        'state' => [],
        'input' => $controller->useFileInput($side(), (string) ($input['value'] ?? '')),
        'reset' => $controller->resetFile($side()),
        'swap' => $app->fileSelection()->swap(),
        'diff' => (static function () use ($app): array {
            $diff = $app->diff()->diffFiles(...$app->fileSelection()->both());
            return ['diff' => $diff, 'history_id' => $app->historyRecorder()->fileComparison($diff)];
        })(),
        default => throw new AppException('Unknown action.'),
    };

    return ($result ?? []) + ['files' => $app->fileSelection()->describe()];
});
