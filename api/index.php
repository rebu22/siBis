<?php

// arahin semua folder cache sementara Laravel ke /tmp soalnya di Vercel cuma /tmp yang bisa ditulis pas jalan (read-only filesystem) //
$_ENV['VIEW_COMPILED_PATH'] = '/tmp';
$_ENV['APP_SERVICES_CACHE'] = '/tmp/services.php';
$_ENV['APP_PACKAGES_CACHE'] = '/tmp/packages.php';
$_ENV['APP_CONFIG_CACHE'] = '/tmp/config.php';
$_ENV['APP_ROUTES_CACHE'] = '/tmp/routes.php';
$_ENV['APP_EVENTS_CACHE'] = '/tmp/events.php';

// terusin semua permintaan halaman web ke pintu masuk asli Laravel di backend/public/index.php //
require __DIR__ . '/../backend/public/index.php';
