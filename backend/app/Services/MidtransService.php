<?php

// ============================================================
// File   : backend/app/Services/MidtransService.php
// Peran  : Integrasi Midtrans Snap, cek status, verifikasi webhook, dan sinkronisasi transaksi.
// Alur   : Sistematis pembayaran Midtrans: Snap -> webhook/status -> aktivasi premium.
// ============================================================

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

// penghubung aplikasi sama Midtrans (default mode Sandbox): mulai dari bikin halaman bayar, cek status, sampe terima laporan lunas otomatis (Midtrans Snap & Core API) //
class MidtransService
{
    // fungsi configured(): gunanya buat ngecek apakah kunci rahasia Midtrans udah diisi di file .env atau belum (server key check) //
    public function configured(): bool
    {
        return filled($this->serverKey());
    }

    /** @return array{token?: string, redirect_url?: string} */
    // fungsi createSnap(): gunanya buat minta Midtrans bikinin halaman pembayaran baru beserta kode transaksinya (POST Snap /transactions) //
    // [Sistematis pembayaran Midtrans] buat transaksi Snap dan dapatkan token + redirect_url.
    public function createSnap(Transaction $transaction): array
    {
        $transaction->loadMissing('user');

        $response = Http::withBasicAuth($this->serverKey(), '')
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->post($this->snapBase().'/transactions', [
                'transaction_details' => [
                    'order_id' => $transaction->order_id,
                    'gross_amount' => $transaction->amount,
                ],
                'item_details' => [[
                    'id' => $transaction->plan,
                    'price' => $transaction->amount,
                    'quantity' => 1,
                    'name' => 'siBis Premium '.$transaction->days.' hari',
                ]],
                'customer_details' => [
                    'first_name' => $transaction->user?->name ?? 'Pengguna siBis',
                    'email' => $transaction->user?->email,
                ],
                'callbacks' => [
                    'finish' => route('premium.finish'),
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                'Midtrans menolak permintaan: '
                .($response->json('error_messages.0') ?? $response->status())
            );
        }

        return $response->json() ?? [];
    }

    // fungsi status(): gunanya buat nanya status pembayaran terbaru langsung ke server Midtrans pake nomor pesanan (GET /v2/{order_id}/status) //
    public function status(string $orderId): array
    {
        $response = Http::withBasicAuth($this->serverKey(), '')
            ->acceptJson()
            ->timeout(20)
            ->get($this->apiBase().'/'.rawurlencode($orderId).'/status');

        if ($response->serverError()) {
            throw new RuntimeException('Gagal mengecek status Midtrans: '.$response->status());
        }

        return $response->json() ?? [];
    }

    // fungsi handleNotification(): gunanya buat nerima laporan otomatis dari Midtrans sekaligus ngecek tanda tangan keamanannya biar ga bisa dipalsuin (webhook SHA-512 signature) //
    // [Sistematis pembayaran Midtrans] verifikasi signature SHA-512 dan nominal sebelum memproses webhook.
    public function handleNotification(array $payload): ?Transaction
    {
        if (! $this->configured()) {
            throw new InvalidArgumentException('Kunci server Midtrans belum diatur.');
        }

        // rumus resmi Midtrans buat mastiin laporan ini beneran asli dari Midtrans (SHA-512 hash verification) //
        $expected = hash(
            'sha512',
            ($payload['order_id'] ?? '')
            .($payload['status_code'] ?? '')
            .($payload['gross_amount'] ?? '')
            .$this->serverKey()
        );

        if (! hash_equals($expected, (string) ($payload['signature_key'] ?? ''))) {
            throw new InvalidArgumentException('Signature Midtrans tidak valid.');
        }

        $transaction = Transaction::query()
            ->where('order_id', (string) ($payload['order_id'] ?? ''))
            ->first();

        if (! $transaction) {
            return null;
        }

        // tolak kalo nominal uang di laporan beda sama harga tagihan kita di database (validasi gross_amount) //
        if (isset($payload['gross_amount']) && (int) round((float) $payload['gross_amount']) !== (int) $transaction->amount) {
            throw new InvalidArgumentException('Nominal pembayaran Midtrans tidak cocok dengan tagihan.');
        }

        return $this->sync($transaction, $payload);
    }

    // fungsi sync(): gunanya buat nyamain status transaksi di database kita sama data dari Midtrans & ngaktifin paket premium user sekali aja kalo udah lunas //
    // [Sistematis pembayaran Midtrans] sinkronkan status order dan aktifkan premium sekali saja.
    public function sync(Transaction $transaction, array $payload): Transaction
    {
        $rawStatus = strtolower((string) ($payload['transaction_status'] ?? ''));

        // kalo user baru buka halaman bayar tapi belum milih metode bayar, Midtrans belum punya transaction_status jadi biarin tetep pending //
        if ($rawStatus === '') {
            return $transaction;
        }

        $fraud = $payload['fraud_status'] ?? null;

        $paid = $rawStatus === 'settlement'
            || ($rawStatus === 'capture' && ($fraud === null || $fraud === 'accept'));

        $status = match (true) {
            $paid => 'settlement',
            $rawStatus === 'partial_refund' => 'refund',
            default => $rawStatus,
        };

        // kunci baris transaksi di database bentar biar kalo user balik ke web barengan sama laporan Midtrans masuk, masa aktifnya ga nambah dua kali (row lock) //
        return DB::transaction(function () use ($transaction, $payload, $status, $paid) {
            $fresh = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $wasPaid = $fresh->isPaid();

            // kalo sebelumnya udah tercatat lunas, jangan sampe laporan telat berstatus pending nimpa status lunasnya (anti-downgrade) //
            if ($wasPaid && ! $paid && $status !== 'refund') {
                return $fresh;
            }

            $waktuBayar = ! empty($payload['settlement_time'])
                ? Carbon::parse($payload['settlement_time'])
                : now();

            $fresh->forceFill([
                'status' => $status,
                'payment_type' => $payload['payment_type'] ?? $fresh->payment_type,
                'paid_at' => $paid ? ($fresh->paid_at ?? $waktuBayar) : $fresh->paid_at,
                'raw_response' => $payload,
            ])->save();

            if ($paid && ! $wasPaid) {
                $fresh->user?->activatePremium($fresh->days);

                AuditLog::record('transaction.paid', $fresh, [
                    'order_id' => $fresh->order_id,
                    'amount' => $fresh->amount,
                ]);
            }

            return $fresh;
        });
    }

    // fungsi safeStatus(): gunanya buat ngecek status ke Midtrans dengan aman supaya kalo jaringan gangguan halaman web ga ikutan error (graceful fallback) //
    public function safeStatus(Transaction $transaction): void
    {
        if (! $this->configured() || $transaction->isPaid()) {
            return;
        }

        try {
            $this->sync($transaction, $this->status($transaction->order_id));
        } catch (Throwable $e) {
            Log::warning('Sinkronisasi status Midtrans gagal', [
                'order_id' => $transaction->order_id,
                'reason' => $e->getMessage(),
            ]);
        }
    }

    // fungsi serverKey(): gunanya buat ngambil kunci rahasia server Midtrans dari konfigurasi aplikasi //
    private function serverKey(): string
    {
        return (string) config('services.midtrans.server_key');
    }

    // fungsi snapBase(): gunanya buat nentuin alamat server pembuatan halaman bayar, otomatis pake alamat Sandbox kalo bukan mode produksi //
    private function snapBase(): string
    {
        return config('services.midtrans.production')
            ? 'https://app.midtrans.com/snap/v1'
            : 'https://app.sandbox.midtrans.com/snap/v1';
    }

    // fungsi apiBase(): gunanya buat nentuin alamat server pengecekan status transaksi, otomatis pake alamat Sandbox kalo bukan mode produksi //
    private function apiBase(): string
    {
        return config('services.midtrans.production')
            ? 'https://api.midtrans.com/v2'
            : 'https://api.sandbox.midtrans.com/v2';
    }
}
