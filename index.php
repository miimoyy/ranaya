<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Pastikan folder runtime ada (beberapa extractor zip tidak membuat folder kosong).
foreach ([
    __DIR__.'/ranaya/storage/app/private',
    __DIR__.'/ranaya/storage/fonts',
    __DIR__.'/ranaya/storage/framework/cache/data',
    __DIR__.'/ranaya/storage/framework/cache/locks',
    __DIR__.'/ranaya/storage/framework/sessions',
    __DIR__.'/ranaya/storage/framework/views',
    __DIR__.'/ranaya/storage/logs',
    __DIR__.'/ranaya/bootstrap/cache',
] as $directory) {
    if (! is_dir($directory)) {
        @mkdir($directory, 0775, true);
    }
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/ranaya/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/ranaya/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/ranaya/bootstrap/app.php';

$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
