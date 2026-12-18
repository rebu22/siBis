<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

// kumpulan tes otomatis buat ngecek alur bayar Midtrans, keamanan laporan lunas, sama kuota paket premium (PHPUnit feature test) //
class PremiumTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-test';

    private const SNAP_URL = 'https://app.sandbox.midtrans.com/snap/v1/transactions';

    private const STATUS_URL = 'https://api.sandbox.midtrans.com/v2/*/status';

    // fungsi setUp(): gunanya buat nyiapin kunci Midtrans bohongan sama harga paket sebelum tiap tes dijalankan (test setup) //
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.midtrans.server_key', self::SERVER_KEY);
        config()->set('services.midtrans.client_key', 'SB-Mid-client-test');
        config()->set('services.midtrans.production', false);
        config()->set('services.midtrans.premium_price', 49000);
        config()->set('services.midtrans.premium_days', 30);
    }

    // fungsi user(): gunanya buat bikin akun pengguna biasa yang emailnya udah terverifikasi buat bahan tes (test helper) //
    private function user(array $attributes = []): User
    {
        $user = User::factory()->create(['email' => Str::uuid().'@sibis.test']);
        $user->forceFill($attributes + ['email_verified_at' => now()])->save();

        return $user;
    }

    // fungsi admin(): gunanya buat bikin akun admin yang udah lolos kode OTP buat ngetes halaman admin (test helper) //
    private function admin(): User
    {
        return $this->user(['role' => 'admin', 'two_factor_at' => now()]);
    }

    // fungsi transaksi(): gunanya buat bikin satu data tagihan contoh di database buat dites (test helper) //
    private function transaksi(User $user, string $status = 'pending'): Transaction
    {
        return Transaction::create([
            'user_id' => $user->id,
            'order_id' => 'SIBIS-TEST-'.Str::upper(Str::random(8)),
            'plan' => 'premium',
            'amount' => 49000,
            'days' => 30,
            'status' => $status,
        ]);
    }

    // fungsi signature(): gunanya buat bikin tanda tangan SHA-512 resmi Midtrans dari isi payload notifikasi (test helper) //
    private function signature(array $payload): string
    {
        return hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].self::SERVER_KEY
        );
    }

    // fungsi test_checkout_membuat_transaksi_pending_dan_mengarahkan_ke_midtrans(): gunanya buat mastiin pas user klik bayar, data tagihan kebikin di database terus diarahkan ke halaman Snap Midtrans //
    public function test_checkout_membuat_transaksi_pending_dan_mengarahkan_ke_midtrans(): void
    {
        $redirectUrl = 'https://app.sandbox.midtrans.com/snap/v4/redirection/abc-123';

        Http::fake([
            self::SNAP_URL => Http::response([
                'token' => 'snap-token-1',
                'redirect_url' => $redirectUrl,
            ]),
        ]);

        $user = $this->user();

        $this->actingAs($user)->post('/premium')
            ->assertRedirect($redirectUrl);

        $transaksi = Transaction::firstOrFail();

        $this->assertSame('pending', $transaksi->status);
        $this->assertSame(49000, $transaksi->amount);
        $this->assertSame(30, $transaksi->days);
        $this->assertSame('snap-token-1', $transaksi->payment_ref);
        $this->assertSame($redirectUrl, $transaksi->payment_url);

        Http::assertSent(function (Request $request) use ($transaksi) {
            return $request->url() === self::SNAP_URL
                && $request['transaction_details']['order_id'] === $transaksi->order_id
                && $request['transaction_details']['gross_amount'] === 49000;
        });
    }

    // fungsi test_checkout_berulang_memakai_ulang_invoice_pending(): gunanya buat mastiin klik bayar berulang ga bikin tagihan baru kalo masih ada tagihan pending (reuse invoice) //
    public function test_checkout_berulang_memakai_ulang_invoice_pending(): void
    {
        $user = $this->user();
        $pending = $this->transaksi($user);
        $pending->forceFill([
            'payment_ref' => 'snap-lama',
            'payment_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/lama',
        ])->save();

        Http::fake();

        $this->actingAs($user)->post('/premium')
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v4/redirection/lama');

        // mastiin jumlah transaksi tetep 1 dan ga nembak server Midtrans lagi //
        $this->assertDatabaseCount('transactions', 1);
        Http::assertNothingSent();
    }

    // fungsi test_invoice_pending_lebih_dari_15_menit_dibuat_baru(): gunanya buat mastiin kalo tagihan lama udah lewat 15 menit, sistem bikinin tagihan baru //
    public function test_invoice_pending_lebih_dari_15_menit_dibuat_baru(): void
    {
        $user = $this->user();
        $lama = $this->transaksi($user);
        $lama->forceFill([
            'payment_ref' => 'snap-lama',
            'payment_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/lama',
            'created_at' => now()->subMinutes(20),
        ])->save();

        $redirectBaru = 'https://app.sandbox.midtrans.com/snap/v4/redirection/baru';

        Http::fake([
            self::SNAP_URL => Http::response([
                'token' => 'snap-baru',
                'redirect_url' => $redirectBaru,
            ]),
        ]);

        $this->actingAs($user)->post('/premium')
            ->assertRedirect($redirectBaru);

        $this->assertDatabaseCount('transactions', 2);
    }

    // fungsi test_checkout_tanpa_kunci_midtrans_tidak_membuat_transaksi(): gunanya buat mastiin kalo kunci Midtrans belum diisi, tombol bayar ditolak dan ga nyampah data transaksi //
    public function test_checkout_tanpa_kunci_midtrans_tidak_membuat_transaksi(): void
    {
        config()->set('services.midtrans.server_key', '');

        $this->actingAs($this->user())->post('/premium')
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseCount('transactions', 0);
    }

    // fungsi test_webhook_lunas_mengaktifkan_premium_sekali_saja(): gunanya buat mastiin laporan lunas dari Midtrans ngaktifin paket premium 30 hari cukup sekali aja walaupun laporannya masuk berulang //
    public function test_webhook_lunas_mengaktifkan_premium_sekali_saja(): void
    {
        $user = $this->user();
        $transaksi = $this->transaksi($user);

        $payload = [
            'order_id' => $transaksi->order_id,
            'status_code' => '200',
            'gross_amount' => '49000.00',
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'settlement_time' => now()->toIso8601String(),
        ];
        $payload['signature_key'] = $this->signature($payload);

        $this->postJson('/midtrans/notification', $payload)->assertOk();

        $transaksi->refresh();
        $user->refresh();

        $this->assertSame('settlement', $transaksi->status);
        $this->assertSame('qris', $transaksi->payment_type);
        $this->assertNotNull($transaksi->paid_at);
        $this->assertSame('premium', $user->plan);
        $this->assertSame('premium', $user->effectivePlan());
        $this->assertTrue($user->premium_until->between(now()->addDays(29), now()->addDays(31)));
        $this->assertDatabaseHas('audit_logs', ['action' => 'transaction.paid']);

        $until = $user->premium_until->toDateTimeString();

        // laporan kedua dari Midtrans ga boleh nambah masa aktif 30 hari lagi //
        $this->postJson('/midtrans/notification', $payload)->assertOk();

        $this->assertSame($until, $user->fresh()->premium_until->toDateTimeString());
    }

    // fungsi test_webhook_dengan_signature_salah_ditolak(): gunanya buat mastiin laporan lunas yang tanda tangannya palsu langsung ditolak (HTTP 403) //
    public function test_webhook_dengan_signature_salah_ditolak(): void
    {
        $user = $this->user();
        $transaksi = $this->transaksi($user);

        $this->postJson('/midtrans/notification', [
            'order_id' => $transaksi->order_id,
            'status_code' => '200',
            'gross_amount' => '49000.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'palsu',
        ])->assertForbidden();

        $this->assertSame('pending', $transaksi->fresh()->status);
        $this->assertSame('free', $user->fresh()->effectivePlan());
    }

    // fungsi test_halaman_selesai_menanyakan_status_ke_midtrans(): gunanya buat mastiin pas user balik ke halaman selesai, sistem langsung tanya status lunas ke Midtrans dan ngaktifin premium //
    public function test_halaman_selesai_menanyakan_status_ke_midtrans(): void
    {
        $user = $this->user();
        $transaksi = $this->transaksi($user);
        $transaksi->forceFill(['payment_ref' => 'snap-token-1'])->save();

        Http::fake([
            self::STATUS_URL => Http::response([
                'order_id' => $transaksi->order_id,
                'status_code' => '200',
                'gross_amount' => '49000.00',
                'transaction_status' => 'settlement',
                'payment_type' => 'bank_transfer',
            ]),
        ]);

        $this->actingAs($user)
            ->get('/premium/selesai?order_id='.$transaksi->order_id)
            ->assertRedirect(route('premium.index'))
            ->assertSessionHas('success');

        $this->assertSame('premium', $user->fresh()->effectivePlan());
        $this->assertSame('settlement', $transaksi->fresh()->status);
    }

    // fungsi test_admin_bisa_melihat_monitoring_pembayaran_dan_user_biasa_tidak(): gunanya buat mastiin halaman pantau pembayaran cuma bisa dibuka admin dan ditolak buat user biasa //
    public function test_admin_bisa_melihat_monitoring_pembayaran_dan_user_biasa_tidak(): void
    {
        $admin = $this->admin();
        $pembeli = $this->user(['name' => 'Pembeli Premium']);
        $transaksi = $this->transaksi($pembeli, 'settlement');
        $transaksi->forceFill(['paid_at' => now(), 'payment_type' => 'qris'])->save();

        $this->actingAs($admin)->get('/admin/pembayaran')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Transactions')
                ->has('transactions.data', 1)
                ->where('transactions.data.0.buyer.email', $pembeli->email)
                ->where('summary.paid', 1)
                ->where('summary.revenue', 49000)
                ->where('summary.pending', 0));

        $this->actingAs($pembeli)->get('/admin/pembayaran')->assertForbidden();
    }

    // fungsi test_kuota_premium_100_dan_kembali_5_setelah_kedaluwarsa(): gunanya buat mastiin kuota tanya AI naik jadi 100/hari pas premium aktif dan balik ke 5/hari pas masa aktif habis //
    public function test_kuota_premium_100_dan_kembali_5_setelah_kedaluwarsa(): void
    {
        $user = $this->user(['plan' => 'premium']);
        $user->forceFill(['premium_until' => now()->addDays(10)])->save();

        $this->assertSame(100, $user->fresh()->dailyQuota());
        $this->assertSame('premium', $user->fresh()->effectivePlan());

        $user->forceFill(['premium_until' => now()->subDay()])->save();

        $this->assertSame(5, $user->fresh()->dailyQuota());
        $this->assertSame('free', $user->fresh()->effectivePlan());
    }

    // fungsi test_halaman_premium_menampilkan_paket_dan_riwayat(): gunanya buat mastiin tamu tetep bisa liat info harga paket tapi wajib login kalo mau bayar //
    public function test_halaman_premium_menampilkan_paket_dan_riwayat(): void
    {
        // pengunjung tanpa akun boleh liat halaman paket, tapi kalo klik bayar dilempar ke halaman login //
        $this->get('/premium')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Premium/Premium')
                ->where('isGuest', true)
                ->where('plan', 'free'));
        $this->post('/premium')->assertRedirect(route('login'));

        $user = $this->user();
        $this->transaksi($user);

        $this->actingAs($user)->get('/premium')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Premium/Premium')
                ->where('plan', 'free')
                ->where('price', 49000)
                ->where('days', 30)
                ->where('configured', true)
                ->has('transactions', 1));
    }

    // fungsi test_checkout_lewat_inertia_mengembalikan_lokasi_eksternal_tanpa_cors(): gunanya buat ngetes Bug #1 biar klik bayar dari tampilan Vue dapet kode 409 khusus pindah halaman luar supaya ga dicegat browser (Inertia::location / bebas CORS) //
    public function test_checkout_lewat_inertia_mengembalikan_lokasi_eksternal_tanpa_cors(): void
    {
        $redirectUrl = 'https://app.sandbox.midtrans.com/snap/v4/redirection/inertia';

        Http::fake([
            self::SNAP_URL => Http::response([
                'token' => 'snap-inertia',
                'redirect_url' => $redirectUrl,
            ]),
        ]);

        $user = $this->user();

        $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->post('/premium')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', $redirectUrl);

        // klik ulang pas tagihan masih pending juga wajib balikin kode 409 ke alamat tagihan yang sama //
        $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->post('/premium')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', $redirectUrl);

        $this->assertDatabaseCount('transactions', 1);
    }

    // fungsi test_webhook_ditolak_saat_kunci_server_di_pengaturan_masih_kosong(): gunanya buat ngetes Bug #2 biar kalo kunci verifikasi di .env lupa diisi, orang luar tetep ga bisa nembak laporan lunas palsu tanpa signature valid (cegah bypass) //
    public function test_webhook_ditolak_saat_kunci_server_di_pengaturan_masih_kosong(): void
    {
        config()->set('services.midtrans.server_key', '');

        $user = $this->user();
        $transaksi = $this->transaksi($user);

        $this->postJson('/midtrans/notification', [
            'order_id' => $transaksi->order_id,
            'status_code' => '200',
            'gross_amount' => '49000.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'apa-saja',
        ])->assertForbidden();

        $this->assertSame('pending', $transaksi->fresh()->status);
        $this->assertSame('free', $user->fresh()->effectivePlan());
    }

    // fungsi test_halaman_selesai_tetap_aman_dan_tidak_menimpa_data_saat_midtrans_gangguan(): gunanya buat ngetes Bug #3 biar kalo server Midtrans lagi error 500 pas ditanya, halaman selesai ga ikut rusak dan data asli transaksi ga ketimpa pesan error (HTTP error check) //
    public function test_halaman_selesai_tetap_aman_dan_tidak_menimpa_data_saat_midtrans_gangguan(): void
    {
        $user = $this->user();
        $transaksi = $this->transaksi($user);
        $dataAsli = ['token' => 'snap-token-1', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/abc'];
        $transaksi->forceFill([
            'payment_ref' => 'snap-token-1',
            'raw_response' => $dataAsli,
        ])->save();

        Http::fake([
            self::STATUS_URL => Http::response([
                'status_code' => '500',
                'status_message' => 'Midtrans sedang gangguan',
            ], 500),
        ]);

        $this->actingAs($user)
            ->get('/premium/selesai?order_id='.$transaksi->order_id)
            ->assertRedirect(route('premium.index'))
            ->assertSessionHas('error');

        $transaksi->refresh();
        $this->assertSame('pending', $transaksi->status);
        $this->assertSame($dataAsli, $transaksi->raw_response);
        $this->assertSame('free', $user->fresh()->effectivePlan());
    }
}
