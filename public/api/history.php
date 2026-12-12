<?php

declare(strict_types=1);

/*
 * Comparison history (History tab).
 *
 * POST {"action": ...}
 *   list    {query?, type?, limit?, offset?}  newest first -> {"total", "items"}
 *   get     {id}                              full entry incl. saved results -> {"entry"}
 *   note    {id, note}                        save a note on an entry
 *   delete  {id}                              remove an entry
 */

use App\AppException;
use App\Application;
use App\Http\Api;
use App\Http\Request;

$app = require dirname(__DIR__, 2) . '/src/bootstrap.php';

Api::run($app, function (Application $app): array {
    $store = $app->history();
    $input = Request::json();
    $id = static function () use ($input, $store): string {
        $id = $input['id'] ?? null;
        if (!$store->isValidId($id)) {
            throw new AppException('Invalid history entry.');
        }
        return $id;
    };

    switch ($input['action'] ?? 'list') {
        case 'list':
            $type = (string) ($input['type'] ?? '');
            return $store->list(
                query: mb_substr(trim((string) ($input['query'] ?? '')), 0, 200),
                type: in_array($type, ['folders', 'files'], true) ? $type : '',
                limit: (int) ($input['limit'] ?? 50),
                offset: (int) ($input['offset'] ?? 0),
            );
        case 'get':
            return ['entry' => $store->get($id()) ?? throw new AppException('This history entry no longer exists.')];
        case 'note':
            $note = mb_substr(trim((string) ($input['note'] ?? '')), 0, 2000);
            $store->update($id(), function (array $entry) use ($note) {
                $entry['note'] = $note;
                return $entry;
            });
            return ['message' => 'Note saved.'];
        case 'delete':
            $store->delete($id());
            return ['message' => 'Entry deleted.'];
        default:
            throw new AppException('Unknown action.');
    }
});
