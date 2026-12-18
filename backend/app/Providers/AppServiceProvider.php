<?php

// ============================================================
// File   : backend/app/Providers/AppServiceProvider.php
// Peran  : Mendaftarkan konfigurasi global dan rate limiter aplikasi.
// Alur   : Konfigurasi layanan backend.
// ============================================================

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // paksa semua link & pengecekan tanda tangan URL pake https pas APP_URL diawali https (biar verifikasi email di Vercel ga kena 403) //
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);

        // Di lokal: gagalkan (bukan diam-diam buang) atribut yang tidak fillable,
        // supaya bug sepeti role/email_verified_at yang "hilang" langsung terlihat.
        Model::preventSilentlyDiscardingAttributes($this->app->environment('local'));

        // Lapisan kedua selain kuota harian: batasi burst ke endpoint LLM (10 tanya/menit/user).
        RateLimiter::for('consult', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
    }
}
