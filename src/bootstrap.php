<?php

declare(strict_types=1);

/*
 * Shared entry point for every page and API endpoint.
 * Returns the configured Application instance.
 */

use App\Application;
use App\Config;
use App\Http\Session;

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Dependencies are not installed. Run \"composer install\" in the project folder.\n");
}
require_once $autoload;

// Installed Windows app: the server listens on 127.0.0.1 only. Also refuse requests whose
// Host header is not that address, so other web pages cannot reach it via DNS rebinding.
if (getenv('FOLDER_COMPARE_DESKTOP') === '1' && PHP_SAPI === 'cli-server') {
    $port = (string) ($_SERVER['SERVER_PORT'] ?? '');
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (!in_array($host, ["127.0.0.1:$port", "localhost:$port"], true)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit("Forbidden\n");
    }
}

return new Application(
    Config::load(dirname(__DIR__) . '/config/config.php'),
    Session::start(),
);
