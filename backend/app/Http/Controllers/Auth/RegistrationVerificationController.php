<?php

// ============================================================
// File   : backend/app/Http/Controllers/Auth/RegistrationVerificationController.php
// Peran  : Memverifikasi kode OTP registrasi dan mengaktifkan email pengguna.
// Alur   : Registrasi + verifikasi email berbasis OTP.
// ============================================================

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\OtpCode;
use App\Services\EmailOtp;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Verifikasi akun baru memakai kode 6 digit yang dikirim ke email. */
class RegistrationVerificationController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('consultation.index');
        }

        return Inertia::render('Auth/VerifyEmail', [
            'email' => $request->user()->email,
            'status' => session('status'),
        ]);
    }

    public function verify(Request $request, EmailOtp $otp): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('consultation.index');
        }

        $error = $otp->verify(
            $user,
            OtpCode::PURPOSE_REGISTRATION,
            $request->string('code')->toString(),
        );

        if ($error !== null) {
            return back()->withErrors(['code' => $error])->withInput();
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()
            ->intended(route('consultation.index'))
            ->with('success', 'Email berhasil diverifikasi. Selamat menggunakan siBis.');
    }

    public function send(Request $request, EmailOtp $otp): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('consultation.index');
        }

        $otp->send($request->user(), OtpCode::PURPOSE_REGISTRATION);

        return back()->with(
            'status',
            'Kode 6 digit baru sudah dikirim ke '.$request->user()->email.'.',
        );
    }
}
