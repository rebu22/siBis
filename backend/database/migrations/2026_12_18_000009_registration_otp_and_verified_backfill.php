<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kode verifikasi kini dipakai untuk dua tujuan: OTP admin dan kode 6 digit
 * pendaftaran akun baru. Akun yang sudah terdaftar sebelum perubahan ini
 * langsung dianggap terverifikasi agar tidak diminta verifikasi ulang saat login.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->string('purpose', 20)->default('admin')->after('user_id');
            $table->index(['user_id', 'purpose', 'expires_at']);
        });

        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'purpose', 'expires_at']);
            $table->dropColumn('purpose');
        });
    }
};
