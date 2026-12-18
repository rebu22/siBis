<?php

namespace Tests\Feature;

use App\Models\Regulation;
use App\Models\RegulationChunk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\FakePdf;
use Tests\TestCase;

/**
 * Risiko yang dijaga: CMS admin tidak boleh dipakai user biasa, unggah wajib PDF,
 * slug tetap unik walau dikosongkan, draf tidak tampil publik, dan menghapus kebijakan
 * benar-benar mencabut rujukannya dari basis pengetahuan chatbot.
 * Jalankan: php artisan test --filter=AdminCms
 */
class AdminCmsTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create(['email' => Str::uuid().'@sibis.test']);
        $user->forceFill($attributes + ['email_verified_at' => now()])->save();

        return $user;
    }

    private function admin(): User
    {
        return $this->user(['role' => 'admin', 'two_factor_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function payload(array $attributes = []): array
    {
        return $attributes + [
            'file' => UploadedFile::fake()->createWithContent('regulasi.pdf', FakePdf::make(FakePdf::text())),
            'title' => 'Memilih Badan Usaha',
            'category' => 'Badan Usaha',
            'excerpt' => 'Ringkasan.',
            'status' => 'published',
        ];
    }

    public function test_pengguna_biasa_tidak_bisa_membuka_monitoring_atau_menulis_kebijakan(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get('/admin/pengguna')->assertForbidden();
        $this->actingAs($user)->get('/admin/kebijakan')->assertForbidden();
        $this->actingAs($user)->post('/admin/kebijakan', $this->payload())->assertForbidden();
        // Slug harus ada supaya yang diuji benar-benar gerbang admin, bukan 404 dari route binding.
        $tersimpan = Regulation::create([
            'title' => 'Kebijakan Rahasia', 'slug' => 'kebijakan-rahasia',
            'status' => 'published', 'published_at' => now(),
        ]);

        $this->actingAs($user)->delete("/admin/kebijakan/{$tersimpan->slug}")->assertForbidden();

        $this->assertDatabaseCount('regulations', 1);
    }

    public function test_admin_bisa_melihat_daftar_pengguna_beserta_pemakaian_kuota(): void
    {
        $admin = $this->admin();
        $this->user(['plan' => 'premium', 'quota_used' => 7, 'quota_date' => now()]);

        $this->actingAs($admin)->get('/admin/pengguna')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Users')
                ->where('summary.total', 2)
                ->where('summary.premium', 2)
                ->where('summary.asked_today', 7)
                ->has('users.data', 2));
    }

    public function test_admin_mendapat_kuota_premium_100_dan_tampil_di_dasbor(): void
    {
        $admin = $this->admin();
        $admin->forceFill([
            'plan' => 'free',
            'quota_used' => 3,
            'quota_date' => now(),
        ])->save();

        $admin->refresh();

        $this->assertSame('premium', $admin->effectivePlan());
        $this->assertSame(100, $admin->dailyQuota());
        $this->assertSame(97, $admin->quotaRemaining());

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Dashboard')
                ->where('account.plan', 'premium')
                ->where('account.quota_remaining', 97)
                ->where('account.quota_limit', 100)
                ->where('stats.premium_users', 1));

        $this->actingAs($admin)->get('/konsultasi')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Consultation/Index')
                ->where('quota.plan', 'premium')
                ->where('quota.limit', 100)
                ->where('quota.remaining', 97));
    }

    public function test_unggah_pdf_menyimpan_berkas_sekaligus_mengindeksnya_ke_chatbot(): void
    {
        Storage::fake('public');

        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/kebijakan', $this->payload())
            ->assertRedirect()
            ->assertSessionHas('success');

        $regulation = Regulation::firstOrFail();

        $this->assertSame('memilih-badan-usaha', $regulation->slug);
        $this->assertSame($admin->id, $regulation->user_id);
        $this->assertNotNull($regulation->published_at);
        $this->assertNotNull($regulation->rag_doc_id);
        $this->assertSame('kebijakan/memilih-badan-usaha.pdf', $regulation->file_path);
        Storage::disk('public')->assertExists($regulation->file_path);

        $this->assertDatabaseHas('regulation_chunks', [
            'doc_id' => $regulation->rag_doc_id,
            'title' => 'Memilih Badan Usaha',
        ]);
        $this->assertGreaterThan(0, RegulationChunk::query()->where('doc_id', $regulation->rag_doc_id)->count());

        // Draf tidak boleh muncul di halaman publik.
        $this->actingAs($admin)->post('/admin/kebijakan', $this->payload([
            'title' => 'Masih Draf',
            'status' => 'draft',
            'file' => UploadedFile::fake()->createWithContent('draf.pdf', FakePdf::make(FakePdf::text())),
        ]))->assertRedirect();

        $this->get('/kebijakan')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Kebijakan/Index')
            ->has('regulations.data', 1));
    }

    public function test_pdf_yang_diunggah_langsung_ke_storage_diekstrak_dari_path(): void
    {
        Storage::fake('public');
        $path = 'kebijakan/unggah-langsung.pdf';
        Storage::disk('public')->put($path, FakePdf::make(FakePdf::text()));

        $this->actingAs($this->admin())->post('/admin/kebijakan', [
            'title' => 'Unggah Langsung',
            'status' => 'published',
            'uploaded_path' => $path,
        ])->assertRedirect()->assertSessionHas('success');

        $regulation = Regulation::firstOrFail();

        $this->assertSame($path, $regulation->file_path);
        $this->assertNotNull($regulation->rag_doc_id);
        $this->assertDatabaseHas('regulation_chunks', ['doc_id' => $regulation->rag_doc_id]);
    }

    public function test_path_unggahan_langsung_di_luar_folder_kebijakan_ditolak(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())->post('/admin/kebijakan', [
            'title' => 'Path Aneh',
            'status' => 'published',
            'uploaded_path' => '../.env',
        ])->assertSessionHasErrors('uploaded_path');
    }

    public function test_hanya_pdf_yang_diterima_dan_pdf_pindai_tidak_jadi_galat_500(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/kebijakan', $this->payload([
            'file' => UploadedFile::fake()->create('catatan.docx', 20, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ]))->assertSessionHasErrors('file');

        // PDF tanpa teks (hasil pindai): berkas tetap tersimpan, tapi ditandai belum terindeks.
        $this->actingAs($admin)->post('/admin/kebijakan', $this->payload([
            'title' => 'Kebijakan Pindai',
            'file' => UploadedFile::fake()->createWithContent('pindai.pdf', FakePdf::make('')),
        ]))->assertRedirect()->assertSessionHas('error');

        $regulation = Regulation::firstOrFail();
        $this->assertNull($regulation->rag_doc_id);
        Storage::disk('public')->assertExists($regulation->file_path);
        $this->assertDatabaseCount('regulation_chunks', 0);
    }

    public function test_pdf_korup_ditolak_dengan_pesan_yang_jelas(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())->post('/admin/kebijakan', $this->payload([
            'file' => UploadedFile::fake()->createWithContent('rusak.pdf', 'bukan pdf sama sekali'),
        ]))->assertRedirect()->assertSessionHas('error', fn (string $pesan) => str_contains($pesan, 'PDF tidak bisa dibaca'));

        $this->assertNull(Regulation::firstOrFail()->rag_doc_id);
    }

    public function test_kebijakan_belum_terindeks_bisa_diindeks_ulang_tanpa_unggah_ulang(): void
    {
        Storage::fake('public');

        $regulation = Regulation::create([
            'title' => 'Kebijakan Pindai', 'slug' => 'kebijakan-pindai', 'status' => 'published',
            'published_at' => now(), 'file_path' => 'kebijakan/kebijakan-pindai.pdf', 'file_size' => 1024,
        ]);
        Storage::disk('public')->put($regulation->file_path, FakePdf::make(FakePdf::text()));

        $this->actingAs($this->admin())
            ->post("/admin/kebijakan/{$regulation->slug}/indeks")
            ->assertRedirect()
            ->assertSessionHas('success');

        $docId = $regulation->fresh()->rag_doc_id;
        $this->assertNotNull($docId);
        $this->assertDatabaseHas('regulation_chunks', ['doc_id' => $docId]);

        // Berkasnya hilang dari disk: jangan 500, beri tahu admin untuk unggah ulang.
        Storage::disk('public')->delete($regulation->file_path);

        $this->actingAs($this->admin())
            ->post("/admin/kebijakan/{$regulation->slug}/indeks")
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_kategori_disamakan_huruf_besar_kecilnya(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())->post('/admin/kebijakan', $this->payload([
            'category' => '  perizinan USAHA ',
            'status' => 'draft',
        ]))->assertRedirect();

        $this->assertSame('Perizinan usaha', Regulation::firstOrFail()->category);
    }

    public function test_daftar_kebijakan_admin_bisa_dicari_dan_dipaginasi(): void
    {
        foreach (range(1, 12) as $n) {
            Regulation::create(['title' => "Kebijakan Nomor {$n}", 'slug' => "kebijakan-{$n}", 'status' => 'draft']);
        }

        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/kebijakan')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/Regulations')
                ->has('regulations.data', 10)
                ->where('regulations.total', 12));

        $this->actingAs($admin)->get('/admin/kebijakan?q=Nomor 7')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('regulations.data', 1)
                ->where('regulations.data.0.title', 'Kebijakan Nomor 7'));
    }

    public function test_judul_sama_menghasilkan_slug_berbeda(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $payload = $this->payload(['status' => 'draft', 'title' => 'Kewajiban Data Pribadi']);

        $this->actingAs($admin)->post('/admin/kebijakan', $payload)->assertRedirect();
        $this->actingAs($admin)->post('/admin/kebijakan', $payload + [
            'file' => UploadedFile::fake()->createWithContent('kedua.pdf', FakePdf::make(FakePdf::text())),
        ])->assertRedirect();

        $this->assertSame(
            ['kewajiban-data-pribadi', 'kewajiban-data-pribadi-2'],
            Regulation::orderBy('id')->pluck('slug')->all(),
        );
    }

    public function test_mengubah_tanpa_berkas_baru_mempertahankan_indeks_lama(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/kebijakan', $this->payload(['status' => 'draft']))->assertRedirect();

        $regulation = Regulation::firstOrFail();
        $docId = $regulation->rag_doc_id;
        $this->assertNotNull($docId);

        $this->actingAs($admin)->patch("/admin/kebijakan/{$regulation->slug}", [
            'title' => 'Memilih Badan Usaha (Revisi)',
            'slug' => $regulation->slug,
            'status' => 'published',
        ])->assertRedirect();

        $regulation->refresh();
        $this->assertSame('Memilih Badan Usaha (Revisi)', $regulation->title);
        $this->assertSame('published', $regulation->status);
        $this->assertNotNull($regulation->published_at);
        $this->assertSame($docId, $regulation->rag_doc_id);
        $this->assertDatabaseHas('regulation_chunks', ['doc_id' => $docId]);
    }

    public function test_menghapus_kebijakan_membuang_pdf_dan_rujukannya(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/kebijakan', $this->payload())->assertRedirect();

        $regulation = Regulation::firstOrFail();
        $path = $regulation->file_path;
        $docId = $regulation->rag_doc_id;

        $this->actingAs($admin)->delete("/admin/kebijakan/{$regulation->slug}")->assertRedirect();

        $this->assertDatabaseCount('regulations', 0);
        $this->assertDatabaseCount('regulation_chunks', 0);
        Storage::disk('public')->assertMissing($path);
    }
}
