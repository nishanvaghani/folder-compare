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

// Built-in PHP server (installed app, run.bat): refuse requests whose Host header is a domain name,
// so other web pages cannot reach the local server via DNS rebinding.
if (PHP_SAPI === 'cli-server') {
    if (!\App\Http\Request::isTrustedHost((string) ($_SERVER['HTTP_HOST'] ?? ''))) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit("Forbidden\n");
    }
}

return new Application(
    Config::load(dirname(__DIR__) . '/config/config.php'),
    Session::start(),
);
