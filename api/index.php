<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// arahin semua file cache bootstrap Laravel ke /tmp soalnya di Vercel cuma folder /tmp yang boleh ditulis (read-only filesystem) //
$caches = [
    'VIEW_COMPILED_PATH' => '/tmp/storage/framework/views',
    'APP_SERVICES_CACHE' => '/tmp/services.php',
    'APP_PACKAGES_CACHE' => '/tmp/packages.php',
    'APP_CONFIG_CACHE' => '/tmp/config.php',
    'APP_ROUTES_CACHE' => '/tmp/routes.php',
    'APP_EVENTS_CACHE' => '/tmp/events.php',
];

foreach ($caches as $key => $value) {
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
    putenv("{$key}={$value}");
}

// siapin subfolder penyimpanan sementara di /tmp/storage biar penulisan log, metrik AI, sama sesi ga pernah bikin crash 500 //
foreach ([
    '/tmp/storage/app/public',
    '/tmp/storage/framework/cache/data',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/framework/views',
    '/tmp/storage/logs',
] as $dir) {
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

// vendor dipasang di root repo oleh composer install saat build Vercel, jadi arahin Laravel ke situ juga //
$vendorDir = dirname(__DIR__).'/vendor';
$_ENV['COMPOSER_VENDOR_DIR'] = $vendorDir;
$_SERVER['COMPOSER_VENDOR_DIR'] = $vendorDir;
putenv("COMPOSER_VENDOR_DIR={$vendorDir}");

require $vendorDir.'/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../backend/bootstrap/app.php';

// pindahin seluruh storage_path() Laravel ke /tmp/storage khusus pas jalan di Vercel //
$app->useStoragePath('/tmp/storage');

$app->handleRequest(Request::capture());
