<?php

// ============================================================
// File   : backend/app/Mail/OtpCodeMail.php
// Peran  : Menyusun email berisi kode OTP.
// Alur   : Registrasi + verifikasi email berbasis OTP.
// ============================================================

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public string $purpose,
        public int $ttlMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->purpose === 'admin'
                ? 'Kode verifikasi admin siBis'
                : 'Kode verifikasi pendaftaran siBis',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.otp',
            with: [
                'code' => $this->code,
                'ttlMinutes' => $this->ttlMinutes,
                'isAdmin' => $this->purpose === 'admin',
            ],
        );
    }
}
