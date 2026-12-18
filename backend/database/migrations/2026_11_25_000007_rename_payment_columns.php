<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ganti nama kolom khusus Snap menjadi nama netral agar dipakai integrasi Midtrans.
 * Tidak ada data transaksi saat migrasi ini dibuat, jadi rename aman.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->renameColumn('snap_token', 'payment_ref');
            $table->renameColumn('snap_redirect_url', 'payment_url');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->renameColumn('payment_ref', 'snap_token');
            $table->renameColumn('payment_url', 'snap_redirect_url');
        });
    }
};
