<?php

declare(strict_types=1);

/*
 * Choose what each side (MASTER / CUSTOMER) is compared from.
 *
 * JSON actions, POST {"action": ..., ...}:
 *   state                          current sources
 *   input   {side, value}          local folder, local .zip or web URL
 *   begin   {side, target?}        start a browser upload -> {upload_id, chunk_size}
 *                                  target: "folder" (default) or "file" (single-file comparison)
 *   finish  {upload_id, zip, name} complete an upload (zip=true extracts the uploaded .zip)
 *   reset   {side}                 back to the folder in config/config.php
 *   hydrate                        download Dropbox/OneDrive online-only files
 *
 * Upload chunk, POST raw bytes:
 *   api/source.php?action=chunk&upload_id=..&path=sub/file.txt&offset=N
 *
 * Every JSON action responds with the current "sources".
 */

use App\AppException;
use App\Application;
use App\Http\Api;
use App\Http\Request;
use App\Source\Side;

$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::run($app, function (Application $app): array {
    $controller = $app->sourceController();

    if (Request::query('action') === 'chunk') {
        $controller->receiveChunk(
            Request::query('upload_id'),
            Request::query('path'),
            Request::query('offset'),
            Request::rawBody($controller->chunkSize()),
        );
        return [];
    }

    $input = Request::json();
    $side = static fn (): Side => Side::fromInput($input['side'] ?? null);

    $result = match ($input['action'] ?? 'state') {
        'state' => [],
        'input' => $controller->useInput($side(), (string) ($input['value'] ?? '')),
        'begin' => $controller->beginUpload($side(), (string) ($input['target'] ?? 'folder')),
        'finish' => $controller->finishUpload($input['upload_id'] ?? null, !empty($input['zip']), (string) ($input['name'] ?? 'upload')),
        'reset' => $controller->reset($side()),
        'hydrate' => ['hydration' => $controller->hydrateCloudFiles()],
        default => throw new AppException('Unknown action.'),
    };

    return ($result ?? []) + [
        'sources' => $app->sources()->describe(),
        'files' => $app->fileSelection()->describe(),
    ];
});
