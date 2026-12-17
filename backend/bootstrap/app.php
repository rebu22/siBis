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
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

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

        // galat di request Inertia dirender jadi halaman biasa (Error.vue), soalnya popup iframe bawaan Inertia ga bisa pindah halaman (sandbox) //
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $teks = [
                403 => ['Akses ditolak', 'Halaman ini hanya untuk pemilik data atau admin.'],
                404 => ['Halaman tidak ditemukan', 'Alamat salah, atau datanya sudah tidak ada.'],
                419 => ['Sesi kedaluwarsa', 'Muat ulang halaman lalu kirim formulirnya sekali lagi.'],
                500 => ['Terjadi gangguan', 'Kesalahan di sisi server. Coba lagi sebentar lagi.'],
                503 => ['Sedang pemeliharaan', 'Layanan sementara tidak tersedia. Coba lagi sebentar lagi.'],
            ];

            $status = $response->getStatusCode();

            if (! $request->header('X-Inertia') || ! isset($teks[$status])) {
                return $response;
            }

            return Inertia::render('Error', [
                'status' => $status,
                'title' => $teks[$status][0],
                'hint' => $teks[$status][1],
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
