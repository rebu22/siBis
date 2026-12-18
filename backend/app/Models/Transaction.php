<?php

// ============================================================
// File   : backend/app/Models/Transaction.php
// Peran  : Model transaksi pembayaran paket premium.
// Alur   : Sistematis pembayaran Midtrans: status order, metode, dan respons mentah.
// ============================================================

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// cetakan data catatan pembayaran paket premium lewat Midtrans; satu baris artinya satu kali percobaan bayar (Eloquent Model) //
// daftar kolom tabel transactions yang boleh diisi sekaligus pas bikin atau ngubah data tagihan (fillable attributes) //
#[Fillable([
    'user_id', 'order_id', 'plan', 'amount', 'days', 'status', 'payment_type',
    'payment_ref', 'payment_url', 'paid_at', 'expires_at', 'raw_response',
])]
class Transaction extends Model
{
    // daftar pilihan status dari Midtrans yang dipake buat tombol filter di halaman admin //
    public const STATUSES = ['pending', 'settlement', 'expire', 'cancel', 'deny', 'failure', 'refund'];

    // fungsi casts(): gunanya buat ngubah kolom waktu jadi format tanggal otomatis & kolom raw_response dari teks JSON jadi array PHP (attribute casting) //
    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'raw_response' => 'array',
        ];
    }

    // fungsi user(): gunanya buat nyambungin catatan pembayaran ini ke akun pembeli yang bersangkutan (relasi BelongsTo) //
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // fungsi isPaid(): gunanya buat ngecek gampang apakah tagihan ini udah beneran lunas atau belum dari terisinya waktu bayar //
    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    // fungsi label(): gunanya buat nerjemahin kode status bahasa Inggris dari Midtrans jadi tulisan bahasa Indonesia yang enak dibaca user //
    public static function label(string $status): string
    {
        return [
            'pending' => 'Menunggu pembayaran',
            'settlement' => 'Lunas',
            'capture' => 'Lunas',
            'paid' => 'Lunas',
            'expire' => 'Kedaluwarsa',
            'expired' => 'Kedaluwarsa',
            'cancel' => 'Dibatalkan',
            'deny' => 'Ditolak',
            'failure' => 'Gagal',
            'refund' => 'Dikembalikan',
        ][$status] ?? $status;
    }
}
