<?php

// ============================================================
// File   : backend/routes/web.php
// Peran  : Daftar route utama web, admin, konsultasi, premium, dan webhook Midtrans.
// Alur   : Sistematis pembayaran Midtrans (webhook), AI konsultasi, auth, dan area admin.
// ============================================================

use App\Http\Controllers\AdminController;
use App\Http\Controllers\ConsultationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PremiumController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegulationController;
use App\Http\Controllers\SupportController;
use Illuminate\Support\Facades\Route;

// halaman publik yang bebas dibuka siapa aja: beranda & daftar dokumen kebijakan //
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/kebijakan', [RegulationController::class, 'index'])->name('regulations.index');
Route::get('/kebijakan/{regulation}', [RegulationController::class, 'show'])->name('regulations.show');
Route::get('/kebijakan/{regulation}/cari', [RegulationController::class, 'search'])->name('regulations.search');

// pusat bantuan: boleh dikirim pengunjung tanpa login (cukup isi nama & email), dibatasi 5x per menit biar ga kena spam (rate limiting) //
Route::get('/lapor-bug', [SupportController::class, 'bugForm'])->name('bug.create');
Route::post('/lapor-bug', [SupportController::class, 'bugStore'])->middleware('throttle:5,1')->name('bug.store');
Route::get('/hubungi-admin', [SupportController::class, 'contactForm'])->name('contact.create');
Route::post('/hubungi-admin', [SupportController::class, 'contactStore'])->middleware('throttle:5,1')->name('contact.store');

// jalur laporan otomatis dari server Midtrans pas ada pembayaran lunas; ga pake login karena dicek pake tanda tangan digital (webhook SHA-512) //
Route::post('/midtrans/notification', [PremiumController::class, 'notification'])->name('midtrans.notification');

// halaman konsultasi AI, riwayat chat, sama info paket premium; tamu tanpa akun tetep boleh coba pake penanda tamu (guest-token middleware) //
Route::middleware('guest-token')->group(function () {
    Route::get('/konsultasi', [ConsultationController::class, 'index'])->name('consultation.index');
    Route::post('/konsultasi/sesi', [ConsultationController::class, 'storeSession'])->name('consultation.new');
    Route::post('/konsultasi', [ConsultationController::class, 'ask'])->middleware('throttle:consult')->name('consultation.ask');

    Route::get('/riwayat', [ConsultationController::class, 'history'])->name('history.index');
    Route::get('/riwayat/{session}', [ConsultationController::class, 'show'])->name('history.show');
    Route::delete('/riwayat', [ConsultationController::class, 'destroyAll'])->name('history.destroyAll');
    Route::delete('/riwayat/{session}', [ConsultationController::class, 'destroy'])->name('history.destroy');

    Route::post('/jawaban/{message}/nilai', [ConsultationController::class, 'rate'])->name('answers.rate');
    Route::post('/jawaban/{message}/lapor', [ConsultationController::class, 'report'])->name('answers.report');

    Route::get('/premium', [PremiumController::class, 'index'])->name('premium.index');
});

Route::middleware('auth')->group(function () {
    // proses beli paket premium cukup login dulu tanpa dicegat verifikasi email ulang biar masa aktif langganannya kesimpen ke akun user //
    Route::post('/premium', [PremiumController::class, 'checkout'])->middleware('throttle:6,1')->name('premium.checkout');
    Route::get('/premium/selesai', [PremiumController::class, 'finish'])->name('premium.finish');

    Route::get('/dashboard', fn () => redirect()->route('consultation.index'))->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// seluruh halaman khusus admin; wajib login, email terverifikasi, berstatus admin, & lolos kode OTP (middleware admin) //
Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('admin.dashboard');
    Route::get('/pengguna', [AdminController::class, 'users'])->name('admin.users');

    Route::get('/profil', [AdminController::class, 'editProfile'])->name('admin.profile.edit');
    Route::patch('/profil', [AdminController::class, 'updateProfile'])->name('admin.profile.update');

    Route::get('/laporan', [AdminController::class, 'reports'])->name('admin.reports');
    Route::patch('/laporan/{report}', [AdminController::class, 'updateReport'])->name('admin.reports.update');

    Route::get('/audit', [AdminController::class, 'audit'])->name('admin.audit');

    Route::get('/laporan-bug', [AdminController::class, 'bugReports'])->name('admin.bugs');
    Route::patch('/laporan-bug/{bugReport}', [AdminController::class, 'updateBugReport'])->name('admin.bugs.update');

    Route::get('/pesan', [AdminController::class, 'messages'])->name('admin.messages');
    Route::patch('/pesan/{message}', [AdminController::class, 'updateMessage'])->name('admin.messages.update');

    Route::get('/pembayaran', [AdminController::class, 'transactions'])->name('admin.transactions');

    Route::get('/kebijakan', [AdminController::class, 'regulations'])->name('admin.regulations');
    Route::post('/kebijakan', [AdminController::class, 'storeRegulation'])->name('admin.regulations.store');
    Route::post('/kebijakan/unggah-url', [AdminController::class, 'uploadUrl'])->name('admin.regulations.upload-url');
    Route::post('/kebijakan/{regulation}/indeks', [AdminController::class, 'reindexRegulation'])->name('admin.regulations.reindex');
    Route::patch('/kebijakan/{regulation}', [AdminController::class, 'updateRegulation'])->name('admin.regulations.update');
    Route::delete('/kebijakan/{regulation}', [AdminController::class, 'destroyRegulation'])->name('admin.regulations.destroy');
    Route::get('/verifikasi', [AdminController::class, 'showTwoFactor'])->name('admin.2fa');
    Route::post('/verifikasi/kirim', [AdminController::class, 'sendOtp'])->middleware('throttle:6,1')->name('admin.2fa.send');
    Route::post('/verifikasi', [AdminController::class, 'verifyOtp'])->name('admin.2fa.verify');
});

require __DIR__.'/auth.php';
