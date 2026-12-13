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

// kumpulan tes otomatis buat ngecek alur bayar Xendit, keamanan laporan lunas, sama kuota paket premium (PHPUnit feature test) //
class PremiumTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET_KEY = 'xnd_development_test';

    private const CALLBACK_TOKEN = 'callback-token-test';

    // fungsi setUp(): gunanya buat nyiapin kunci Xendit bohongan sama harga paket sebelum tiap tes dijalankan (test setup) //
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', self::SECRET_KEY);
        config()->set('services.xendit.callback_token', self::CALLBACK_TOKEN);
        config()->set('services.xendit.premium_price', 49000);
        config()->set('services.xendit.premium_days', 30);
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

    // fungsi test_checkout_membuat_transaksi_pending_dan_mengarahkan_ke_xendit(): gunanya buat mastiin pas user klik bayar, data tagihan kebikin di database terus diarahkan ke alamat Xendit //
    public function test_checkout_membuat_transaksi_pending_dan_mengarahkan_ke_xendit(): void
    {
        Http::fake([
            'api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv-1',
                'invoice_url' => 'https://checkout.xendit.co/web/inv-1',
                'status' => 'PENDING',
            ]),
        ]);

        $user = $this->user();

        $this->actingAs($user)->post('/premium')
            ->assertRedirect('https://checkout.xendit.co/web/inv-1');

        $transaksi = Transaction::firstOrFail();

        $this->assertSame('pending', $transaksi->status);
        $this->assertSame(49000, $transaksi->amount);
        $this->assertSame(30, $transaksi->days);
        $this->assertSame('inv-1', $transaksi->payment_ref);
        $this->assertSame('https://checkout.xendit.co/web/inv-1', $transaksi->payment_url);

        Http::assertSent(function (Request $request) use ($transaksi) {
            return $request->url() === 'https://api.xendit.co/v2/invoices'
                && $request['external_id'] === $transaksi->order_id
                && $request['amount'] === 49000;
        });
    }

    // fungsi test_checkout_berulang_memakai_ulang_invoice_pending(): gunanya buat mastiin klik bayar berulang ga bikin tagihan baru kalo masih ada tagihan pending (reuse invoice) //
    public function test_checkout_berulang_memakai_ulang_invoice_pending(): void
    {
        $user = $this->user();
        $pending = $this->transaksi($user);
        $pending->forceFill([
            'payment_ref' => 'inv-lama',
            'payment_url' => 'https://checkout.xendit.co/web/inv-lama',
        ])->save();

        Http::fake();

        $this->actingAs($user)->post('/premium')
            ->assertRedirect('https://checkout.xendit.co/web/inv-lama');

        // mastiin jumlah transaksi tetep 1 dan ga nembak server Xendit lagi //
        $this->assertDatabaseCount('transactions', 1);
        Http::assertNothingSent();
    }

    // fungsi test_invoice_pending_lebih_dari_15_menit_dibuat_baru(): gunanya buat mastiin kalo tagihan lama udah lewat 15 menit, sistem bikinin tagihan baru //
    public function test_invoice_pending_lebih_dari_15_menit_dibuat_baru(): void
    {
        $user = $this->user();
        $lama = $this->transaksi($user);
        $lama->forceFill([
            'payment_ref' => 'inv-lama',
            'payment_url' => 'https://checkout.xendit.co/web/inv-lama',
            'created_at' => now()->subMinutes(20),
        ])->save();

        Http::fake([
            'api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv-baru',
                'invoice_url' => 'https://checkout.xendit.co/web/inv-baru',
            ]),
        ]);

        $this->actingAs($user)->post('/premium')
            ->assertRedirect('https://checkout.xendit.co/web/inv-baru');

        $this->assertDatabaseCount('transactions', 2);
    }

    // fungsi test_checkout_tanpa_kunci_xendit_tidak_membuat_transaksi(): gunanya buat mastiin kalo kunci Xendit belum diisi, tombol bayar ditolak dan ga nyampah data transaksi //
    public function test_checkout_tanpa_kunci_xendit_tidak_membuat_transaksi(): void
    {
        config()->set('services.xendit.secret_key', '');

        $this->actingAs($this->user())->post('/premium')
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseCount('transactions', 0);
    }

    // fungsi test_webhook_lunas_mengaktifkan_premium_sekali_saja(): gunanya buat mastiin laporan lunas dari Xendit ngaktifin paket premium 30 hari cukup sekali aja walaupun laporannya masuk berulang //
    public function test_webhook_lunas_mengaktifkan_premium_sekali_saja(): void
    {
        $user = $this->user();
        $transaksi = $this->transaksi($user);

        $payload = [
            'external_id' => $transaksi->order_id,
            'status' => 'PAID',
            'payment_method' => 'QRIS',
            'paid_at' => now()->toIso8601String(),
        ];

        $this->withHeader('x-callback-token', self::CALLBACK_TOKEN)
            ->postJson('/xendit/webhook', $payload)->assertOk();

        $transaksi->refresh();
        $user->refresh();

        $this->assertSame('paid', $transaksi->status);
        $this->assertSame('QRIS', $transaksi->payment_type);
        $this->assertNotNull($transaksi->paid_at);
        $this->assertSame('premium', $user->plan);
        $this->assertSame('premium', $user->effectivePlan());
        $this->assertTrue($user->premium_until->between(now()->addDays(29), now()->addDays(31)));
        $this->assertDatabaseHas('audit_logs', ['action' => 'transaction.paid']);

        $until = $user->premium_until->toDateTimeString();

        // laporan kedua dari Xendit (PAID terus SETTLED) ga boleh nambah masa aktif 30 hari lagi //
        $this->withHeader('x-callback-token', self::CALLBACK_TOKEN)
            ->postJson('/xendit/webhook', $payload + ['status' => 'SETTLED'])->assertOk();

        $this->assertSame($until, $user->fresh()->premium_until->toDateTimeString());
    }

    // fungsi test_webhook_dengan_callback_token_salah_ditolak(): gunanya buat mastiin laporan lunas yang kunci rahasianya palsu langsung ditolak (HTTP 403) //
    public function test_webhook_dengan_callback_token_salah_ditolak(): void
    {
        $user = $this->user();
        $transaksi = $this->transaksi($user);

        $this->withHeader('x-callback-token', 'palsu')
            ->postJson('/xendit/webhook', [
                'external_id' => $transaksi->order_id,
                'status' => 'PAID',
            ])->assertForbidden();

        $this->assertSame('pending', $transaksi->fresh()->status);
        $this->assertSame('free', $user->fresh()->effectivePlan());
    }

    // fungsi test_halaman_selesai_menanyakan_status_ke_xendit(): gunanya buat mastiin pas user balik ke halaman selesai, sistem langsung tanya status lunas ke Xendit dan ngaktifin premium //
    public function test_halaman_selesai_menanyakan_status_ke_xendit(): void
    {
        $user = $this->user();
        $transaksi = $this->transaksi($user);
        $transaksi->forceFill(['payment_ref' => 'inv-1'])->save();

        Http::fake([
            'api.xendit.co/v2/invoices/inv-1' => Http::response([
                'id' => 'inv-1',
                'external_id' => $transaksi->order_id,
                'status' => 'PAID',
                'payment_method' => 'BCA',
            ]),
        ]);

        $this->actingAs($user)
            ->get('/premium/selesai?order_id='.$transaksi->order_id)
            ->assertRedirect(route('premium.index'))
            ->assertSessionHas('success');

        $this->assertSame('premium', $user->fresh()->effectivePlan());
        $this->assertSame('paid', $transaksi->fresh()->status);
    }

    // fungsi test_admin_bisa_melihat_monitoring_pembayaran_dan_user_biasa_tidak(): gunanya buat mastiin halaman pantau pembayaran cuma bisa dibuka admin dan ditolak buat user biasa //
    public function test_admin_bisa_melihat_monitoring_pembayaran_dan_user_biasa_tidak(): void
    {
        $admin = $this->admin();
        $pembeli = $this->user(['name' => 'Pembeli Premium']);
        $transaksi = $this->transaksi($pembeli, 'paid');
        $transaksi->forceFill(['paid_at' => now(), 'payment_type' => 'QRIS'])->save();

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
        Http::fake([
            'api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv-inertia',
                'invoice_url' => 'https://checkout.xendit.co/web/inv-inertia',
                'status' => 'PENDING',
            ]),
        ]);

        $user = $this->user();

        $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->post('/premium')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://checkout.xendit.co/web/inv-inertia');

        // klik ulang pas tagihan masih pending juga wajib balikin kode 409 ke alamat tagihan yang sama //
        $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->post('/premium')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://checkout.xendit.co/web/inv-inertia');

        $this->assertDatabaseCount('transactions', 1);
    }

    // fungsi test_webhook_ditolak_saat_callback_token_di_pengaturan_masih_kosong(): gunanya buat ngetes Bug #2 biar kalo kunci verifikasi di .env lupa diisi, orang luar tetep ga bisa nembak laporan lunas palsu tanpa header token (cegah bypass token kosong) //
    public function test_webhook_ditolak_saat_callback_token_di_pengaturan_masih_kosong(): void
    {
        config()->set('services.xendit.callback_token', '');

        $user = $this->user();
        $transaksi = $this->transaksi($user);

        $this->postJson('/xendit/webhook', [
            'external_id' => $transaksi->order_id,
            'status' => 'PAID',
        ])->assertForbidden();

        $this->assertSame('pending', $transaksi->fresh()->status);
        $this->assertSame('free', $user->fresh()->effectivePlan());
    }

    // fungsi test_halaman_selesai_tetap_aman_dan_tidak_menimpa_data_saat_xendit_gangguan(): gunanya buat ngetes Bug #3 biar kalo server Xendit lagi error 500 pas ditanya, halaman selesai ga ikut rusak dan data asli transaksi ga ketimpa pesan error (HTTP error check) //
    public function test_halaman_selesai_tetap_aman_dan_tidak_menimpa_data_saat_xendit_gangguan(): void
    {
        $user = $this->user();
        $transaksi = $this->transaksi($user);
        $dataAsli = ['id' => 'inv-1', 'invoice_url' => 'https://checkout.xendit.co/web/inv-1'];
        $transaksi->forceFill([
            'payment_ref' => 'inv-1',
            'raw_response' => $dataAsli,
        ])->save();

        Http::fake([
            'api.xendit.co/v2/invoices/inv-1' => Http::response([
                'error_code' => 'SERVER_ERROR',
                'message' => 'Xendit sedang gangguan',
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
