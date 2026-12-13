<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\GuestToken;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // percaya semua perantara jaringan pas jalan lewat tunnel/proxy, nanti batasi ke IP server asli kalo udah rilis di VPS (trusted proxies) //
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);

        // laporan otomatis dari server Midtrans ga bawa token form browser, jadi lewatin pengecekan CSRF karena keasliannya udah dijaga tanda tangan SHA-512 //
        $middleware->validateCsrfTokens(except: ['midtrans/notification']);

        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'guest-token' => GuestToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
