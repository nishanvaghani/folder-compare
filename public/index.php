<?php

declare(strict_types=1);

use App\Application;
use App\View\View;

/** @var Application $app */
$app = require dirname(__DIR__) . '/src/bootstrap.php';

View::render('index', [
    'allowServerPaths' => $app->config->allowServerPaths,
    'appState' => [
        'csrf' => $app->csrf()->token(),
        'version' => Application::VERSION,
        'sources' => $app->sources()->describe(),
        'files' => $app->fileSelection()->describe(),
        'allowServerPaths' => $app->config->allowServerPaths,
    ],
]);
