<?php

namespace Tests\Feature\Auth;

use App\Mail\OtpCodeMail;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\EmailOtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_verifikasi_kode_bisa_dibuka(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/verify-email')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/VerifyEmail')
                ->where('email', $user->email));
    }

    public function test_pengguna_terverifikasi_langsung_diarahkan_ke_konsultasi(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/verify-email')
            ->assertRedirect(route('consultation.index'));
    }

    public function test_kode_6_digit_memverifikasi_email(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create();
        app(EmailOtp::class)->send($user, OtpCode::PURPOSE_REGISTRATION);

        $code = null;
        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return $mail->purpose === OtpCode::PURPOSE_REGISTRATION;
        });

        $this->actingAs($user)->post('/verify-email', ['code' => $code])
            ->assertRedirect(route('consultation.index'))
            ->assertSessionHas('success');

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_kode_salah_tidak_memverifikasi_email(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create();
        app(EmailOtp::class)->send($user, OtpCode::PURPOSE_REGISTRATION);

        $this->actingAs($user)->post('/verify-email', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_kode_registrasi_tidak_bisa_dipakai_untuk_otp_admin(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        app(EmailOtp::class)->send($admin, OtpCode::PURPOSE_REGISTRATION);

        $code = null;
        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        $this->actingAs($admin)->post('/admin/verifikasi', ['code' => $code])
            ->assertSessionHas('error');

        $this->assertNull($admin->fresh()->two_factor_at);
    }

    public function test_kirim_ulang_kode_membuat_kode_baru(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post('/email/verification-notification')
            ->assertSessionHas('status');

        Mail::assertSent(OtpCodeMail::class, 1);
        $this->assertDatabaseHas('otp_codes', [
            'user_id' => $user->id,
            'purpose' => OtpCode::PURPOSE_REGISTRATION,
        ]);
    }
}
