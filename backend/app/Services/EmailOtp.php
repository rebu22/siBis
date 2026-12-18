<?php

// ============================================================
// File   : backend/app/Services/EmailOtp.php
// Peran  : Membuat, mengirim, dan memverifikasi OTP email.
// Alur   : Registrasi + verifikasi email berbasis OTP.
// ============================================================

namespace App\Services;

use App\Mail\OtpCodeMail;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/** Kode 6 digit sekali pakai untuk verifikasi email pendaftaran dan OTP admin. */
class EmailOtp
{
    public function send(User $user, string $purpose): void
    {
        $user->otpCodes()
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $user->otpCodes()->create([
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addSeconds(OtpCode::TTL_SECONDS),
        ]);

        Mail::to($user->email)->send(new OtpCodeMail(
            $code,
            $purpose,
            intdiv(OtpCode::TTL_SECONDS, 60),
        ));
    }

    /** Kembalikan pesan galat bila kode salah/kedaluwarsa; null bila berhasil. */
    public function verify(User $user, string $purpose, string $code): ?string
    {
        $otp = $user->otpCodes()
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($otp === null || ! $otp->isUsable()) {
            return 'Kode tidak valid atau sudah kedaluwarsa. Minta kode baru.';
        }

        $otp->increment('attempts');

        if (! Hash::check($code, $otp->code_hash)) {
            $remaining = max(0, OtpCode::MAX_ATTEMPTS - $otp->attempts);

            return "Kode salah. Sisa percobaan: {$remaining}.";
        }

        $otp->update(['consumed_at' => now()]);

        return null;
    }
}
