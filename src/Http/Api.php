<?php

declare(strict_types=1);

namespace App\Http;

use App\AppException;
use App\Application;
use Throwable;

/**
 * Runs a JSON API endpoint with consistent headers, CSRF protection and error handling.
 *
 * Response shape: {"success": true, ...data} or {"success": false, "message": "..."}
 */
final class Api
{
    /**
     * @param callable(Application): array<string, mixed> $handler
     */
    public static function run(Application $app, callable $handler): never
    {
        // PHP notices must go to the log, never into the JSON body.
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);
        set_time_limit(0);

        try {
            $app->csrf()->verify(Request::header('X-CSRF-TOKEN'));
            self::send(['success' => true] + $handler($app));
        } catch (AppException $e) {
            self::send(['success' => false, 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log((string) $e);
            self::send(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function send(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
