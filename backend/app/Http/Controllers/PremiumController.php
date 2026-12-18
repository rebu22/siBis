<?php

// ============================================================
// File   : backend/app/Http/Controllers/PremiumController.php
// Peran  : Mengatur halaman paket premium, checkout, status pembayaran, dan webhook.
// Alur   : Sistematis pembayaran Midtrans: checkout -> Snap -> status/webhook -> aktivasi premium.
// ============================================================

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\User;
use App\Services\MidtransService;
use App\Support\GuestQuota;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

// pengatur halaman langganan paket premium lewat Midtrans beserta pengecekan status & riwayat bayar user //
class PremiumController extends Controller
{
    // batas umur maksimal (dalam menit) tagihan lama yang belum dibayar masih boleh dipake ulang (reuse window) //
    private const REUSE_MINUTES = 15;

    // fungsi index(): gunanya buat nampilin halaman paket premium, sisa kuota harian, tagihan gantung, sama 10 riwayat bayar terakhir //
    public function index(Request $request, MidtransService $midtrans): Response
    {
        $user = $request->user();
        $plan = $user ? $user->effectivePlan() : 'free';
        // kalo paket premiumnya udah aktif, jangan kirim info tagihan pending lagi biar ga muncul tombol bayar ulang //
        $pending = ($user && $plan !== 'premium') ? $this->pendingInvoice($user) : null;

        // kirim data paket & riwayat ke halaman tampilan Vue Premium/Premium.vue (Inertia render) //
        return Inertia::render('Premium/Premium', [
            'plan' => $plan,
            'premiumUntil' => $user?->premium_until?->toDateTimeString(),
            'quota' => $user
                ? ['remaining' => $user->quotaRemaining(), 'limit' => $user->dailyQuota()]
                : ['remaining' => GuestQuota::remaining($request), 'limit' => GuestQuota::DAILY_LIMIT],
            'price' => (int) config('services.midtrans.premium_price'),
            'days' => (int) config('services.midtrans.premium_days'),
            'configured' => $midtrans->configured(),
            'isGuest' => $user === null,
            'pending' => $pending ? [
                'order_id' => $pending->order_id,
                'payment_url' => $pending->payment_url,
                'created_at' => $pending->created_at?->toDateTimeString(),
                'reuse_minutes' => self::REUSE_MINUTES,
            ] : null,
            'transactions' => $user ? $user->transactions()
                ->latest('id')
                ->take(10)
                ->get()
                ->map(fn (Transaction $transaction) => [
                    'order_id' => $transaction->order_id,
                    'amount' => $transaction->amount,
                    'days' => $transaction->days,
                    'status' => $transaction->status,
                    'payment_type' => $transaction->payment_type,
                    'paid_at' => $transaction->paid_at?->toDateTimeString(),
                    'created_at' => $transaction->created_at?->toDateTimeString(),
                ]) : [],
        ]);
    }

    // fungsi checkout(): gunanya buat bikin tagihan baru di database terus ngarahin user ke halaman pembayaran Midtrans //
    // pake tipe balikan umum biar aman buat pindah halaman luar dari tampilan Vue maupun browser biasa (SymfonyResponse) //
    // [Sistematis pembayaran Midtrans] checkout: buat transaksi pending lalu arahkan ke halaman Snap.
    public function checkout(Request $request, MidtransService $midtrans): SymfonyResponse
    {
        // cegah user yang paket premiumnya masih aktif biar ga bisa bayar dobel (active plan guard) //
        if ($request->user()->effectivePlan() === 'premium') {
            return back()->with('error', 'Paket Premium kamu sudah aktif.');
        }

        if (! $midtrans->configured()) {
            return back()->with('error', 'Pembayaran belum dikonfigurasi. Hubungi admin lewat menu Bantuan.');
        }

        $price = (int) config('services.midtrans.premium_price');

        if ($price < 1) {
            return back()->with('error', 'Harga paket premium belum diatur.');
        }

        // kunci bentar per akun user biar kalo tombol bayar kepencet dobel ga bikin dua tagihan kembar (cache lock) //
        $lock = Cache::lock('premium-checkout:'.$request->user()->id, 10);

        try {
            $lock->block(3);
        } catch (LockTimeoutException) {
            return back()->with('error', 'Permintaan pembayaran lain sedang diproses. Tunggu sebentar, lalu coba lagi.');
        }

        try {
            // kalo masih ada tagihan belum dibayar yang umurnya di bawah 15 menit, buka lagi aja halaman itu biar ga bikin tagihan baru (reuse pending invoice) //
            if ($pending = $this->pendingInvoice($request->user())) {
                // lempar ke halaman bayar Midtrans tanpa dicegat aturan keamanan antar-domain browser (Inertia::location / bebas CORS) //
                return Inertia::location($pending->payment_url);
            }

            $transaction = Transaction::create([
                'user_id' => $request->user()->id,
                'order_id' => 'SIBIS-'.now()->format('YmdHis').'-'.Str::upper(Str::random(6)),
                'plan' => 'premium',
                'amount' => $price,
                'days' => (int) config('services.midtrans.premium_days'),
                'status' => 'pending',
                'expires_at' => now()->addDay(),
            ]);

            try {
                $snap = $midtrans->createSnap($transaction);

                $transaction->update([
                    'payment_ref' => $snap['token'] ?? null,
                    'payment_url' => $snap['redirect_url'] ?? null,
                    'raw_response' => $snap,
                ]);
            } catch (Throwable $e) {
                $transaction->update([
                    'status' => 'failure',
                    'raw_response' => ['error' => $e->getMessage()],
                ]);

                Log::warning('Checkout Midtrans gagal', [
                    'order_id' => $transaction->order_id,
                    'reason' => $e->getMessage(),
                ]);

                return back()->with('error', 'Gagal memulai pembayaran. Coba lagi beberapa saat lagi.');
            }

            if (! $transaction->payment_url) {
                return back()->with('error', 'Midtrans tidak mengembalikan halaman pembayaran. Coba lagi.');
            }

            // lempar ke halaman bayar Midtrans tanpa dicegat aturan keamanan antar-domain browser (Inertia::location / bebas CORS) //
            return Inertia::location($transaction->payment_url);
        } finally {
            $lock->release();
        }
    }

    // fungsi pendingInvoice(): gunanya buat nyari tagihan user yang statusnya masih pending dan dibuat belum lewat dari 15 menit //
    private function pendingInvoice(User $user): ?Transaction
    {
        return $user->transactions()
            ->where('status', 'pending')
            ->whereNotNull('payment_url')
            ->where('created_at', '>=', now()->subMinutes(self::REUSE_MINUTES))
            ->latest('id')
            ->first();
    }

    // fungsi finish(): gunanya buat nanya langsung status lunas ke server Midtrans pas user balik ke aplikasi habis bayar (polling fallback) //
    // [Sistematis pembayaran Midtrans] finish: cek status terakhir ke Midtrans saat user kembali dari halaman bayar.
    public function finish(Request $request, MidtransService $midtrans): RedirectResponse
    {
        $orderId = (string) $request->query('order_id', '');

        $transaction = $request->user()->transactions()
            ->where('order_id', $orderId)
            ->first();

        abort_if(! $transaction || $orderId === '', 404);

        $midtrans->safeStatus($transaction);

        $transaction->refresh();

        if ($transaction->isPaid()) {
            $until = $request->user()->fresh()?->premium_until?->format('d M Y');

            return redirect()->route('premium.index')
                ->with('success', 'Pembayaran diterima. Paket Premium aktif sampai '.$until.'.');
        }

        return redirect()->route('premium.index')->with(
            'error',
            'Pembayaran belum terkonfirmasi (status: '.Transaction::label($transaction->status).'). '
            .'Selesaikan pembayaran, lalu buka halaman ini lagi.'
        );
    }

    // fungsi notification(): gunanya buat nerima laporan otomatis dari server Midtrans pas user selesai bayar walaupun user udah tutup browser (webhook endpoint) //
    // [Sistematis pembayaran Midtrans] webhook: terima notifikasi Midtrans, verifikasi signature, lalu sinkronkan order.
    public function notification(Request $request, MidtransService $midtrans): JsonResponse
    {
        try {
            $transaction = $midtrans->handleNotification($request->all());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        if (! $transaction) {
            return response()->json(['message' => 'Order tidak dikenal.'], 404);
        }

        return response()->json(['status' => 'ok']);
    }
}
