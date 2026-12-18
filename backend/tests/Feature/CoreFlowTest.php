<?php

namespace Tests\Feature;

use App\Mail\OtpCodeMail;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Regulation;
use App\Models\RegulationChunk;
use App\Models\User;
use App\Services\RagClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Pemeriksaan yang mewakili risiko utama desain: injeksi SQL pada pencarian,
 * IDOR pada riwayat/penilaian, kuota saat layanan AI mati, brute-force login,
 * dan gerbang admin. Jalankan: php artisan test --filter=CoreFlow
 */
class CoreFlowTest extends TestCase
{
    use RefreshDatabase;

    /** role/plan/email_verified_at tidak mass-assignable, jadi harus lewat forceFill. */
    private function user(array $attributes = []): User
    {
        $user = User::factory()->create(['email' => Str::uuid().'@sibis.test']);
        $user->forceFill($attributes + ['email_verified_at' => now()])->save();

        return $user;
    }

    private function kebijakan(string $status = 'published', string $title = 'Panduan Mendirikan PT'): Regulation
    {
        return Regulation::create([
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::random(4),
            'category' => 'Badan Usaha',
            'excerpt' => 'Ringkasan singkat.',
            'file_path' => 'kebijakan/panduan.pdf',
            'file_size' => 2048,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    public function test_pencarian_kebijakan_kebal_injeksi_sql_dan_tidak_membocorkan_draft(): void
    {
        $this->kebijakan();
        $this->kebijakan('draft', 'Draf Internal');

        // Muatan klasik: bila ada penggabungan string SQL, ini akan mengembalikan semua baris.
        $this->get('/kebijakan?q='.urlencode("' OR 1=1 --"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Kebijakan/Index')
                ->has('regulations.data', 0));

        $this->get('/kebijakan?q='.urlencode('%'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('regulations.data', 1));

        $this->get('/kebijakan?q=Panduan')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('regulations.data', 1));

        $this->get('/kebijakan/'.Str::slug('Draf Internal'))->assertNotFound();
    }

    public function test_cari_kata_di_dalam_dokumen_memakai_chunks_dan_menolak_draft(): void
    {
        $regulation = $this->kebijakan();
        $regulation->update(['rag_doc_id' => 'doc-uji']);

        RegulationChunk::create([
            'doc_id' => 'doc-uji',
            'chunk_index' => 3,
            'title' => $regulation->title,
            'url' => '/kebijakan/'.$regulation->slug,
            'content' => 'Pasal 7 mengatur tarif Pajak Penghasilan bagi Wajib Pajak orang pribadi.',
        ]);

        $this->getJson('/kebijakan/'.$regulation->slug.'/cari?q=penghasilan')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('results.0.chunk_index', 3)
            ->assertJsonFragment(['chunk_index' => 3]);

        $this->getJson('/kebijakan/'.$regulation->slug.'/cari?q=tidakada')
            ->assertOk()
            ->assertJsonPath('total', 0);

        $this->getJson('/kebijakan/'.$regulation->slug.'/cari?q=x')
            ->assertStatus(422);

        $draft = $this->kebijakan('draft', 'Draf Pajak');
        $this->getJson('/kebijakan/'.$draft->slug.'/cari?q=pajak')->assertNotFound();
    }

    public function test_riwayat_dan_penilaian_milik_orang_lain_tidak_bisa_diakses(): void
    {
        $other = $this->user();
        $session = ChatSession::create(['user_id' => $other->id, 'title' => 'Milik orang lain']);
        $message = ChatMessage::create(['chat_session_id' => $session->id, 'role' => 'assistant', 'body' => 'Jawaban']);

        $me = $this->user();

        $this->actingAs($me)->get("/riwayat/{$session->id}")->assertNotFound();
        $this->actingAs($me)->post("/jawaban/{$message->id}/nilai", ['score' => 5])->assertNotFound();
        $this->actingAs($me)->post("/jawaban/{$message->id}/lapor", ['reason' => 'usang'])->assertNotFound();

        $this->actingAs($other)->get("/riwayat/{$session->id}")->assertOk();
    }

    public function test_jawaban_degraded_tidak_memotong_kuota_dan_tidak_menyimpan_sumber(): void
    {
        Regulation::create([
            'title' => 'KUH Perdata Pasal 1320',
            'slug' => 'kuh-perdata-1320',
            'status' => 'published',
            'published_at' => now(),
            'file_path' => 'kebijakan/kuhp.pdf',
            'file_size' => 2048,
            'rag_doc_id' => 'doc-kuhp',
        ]);
        RegulationChunk::create([
            'doc_id' => 'doc-kuhp',
            'chunk_index' => 0,
            'title' => 'KUH Perdata Pasal 1320',
            'url' => 'https://example.test/kuhp',
            'content' => 'Empat syarat sah perjanjian. Perjanjian lisan sah bila memenuhi syarat subjektif dan objektif.',
        ]);

        // Satu fake untuk kedua skenario: layanan belum siap (503) lalu jawaban normal.
        Http::fake(function (Request $request) {
            $messages = $request->data()['messages'] ?? [];
            $question = Str::after((string) (end($messages)['content'] ?? ''), 'PERTANYAAN: ');

            return Str::contains($question, 'lisan')
                ? Http::response(['choices' => [['message' => ['content' => 'Perjanjian sah bila memenuhi syarat subjektif dan objektif.']]]])
                : Http::response(['detail' => 'LLM belum dikonfigurasi'], 503);
        });

        $user = $this->user();

        $this->actingAs($user)->post('/konsultasi', ['question' => 'Apa syarat sah perjanjian?'])->assertRedirect();

        $message = ChatMessage::where('role', 'assistant')->firstOrFail();
        $this->assertTrue($message->degraded);
        $this->assertSame([], $message->sources);
        $this->assertSame(User::DAILY_QUOTA['free'], $user->fresh()->quotaRemaining(), 'kuota tidak boleh terpotong saat degraded');

        $this->actingAs($user)->post('/konsultasi', ['question' => 'Bagaimana dengan perjanjian lisan?'])->assertRedirect();

        $ok = ChatMessage::where('role', 'assistant')->where('degraded', false)->firstOrFail();
        $this->assertSame('KUH Perdata Pasal 1320', $ok->sources[0]['title']);
        $this->assertSame(User::DAILY_QUOTA['free'] - 1, $user->fresh()->quotaRemaining());
    }

    public function test_pertanyaan_non_regulasi_tidak_mendapat_referensi_regulasi(): void
    {
        $regulation = $this->kebijakan('published', 'UU Kesehatan');
        $regulation->update(['rag_doc_id' => 'doc-kesehatan']);

        RegulationChunk::create([
            'doc_id' => 'doc-kesehatan',
            'chunk_index' => 0,
            'title' => 'UU Kesehatan',
            'url' => 'https://example.test/kesehatan',
            'content' => 'Mengatur testis, tester kelembapan, dan perjanjian kerja.',
        ]);

        Http::fake([
            '*/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Halo, ada yang bisa dibantu?']]],
            ]),
        ]);

        $user = $this->user();

        $this->actingAs($user)->post('/konsultasi', ['question' => 'test'])->assertRedirect();

        $assistant = ChatMessage::where('role', 'assistant')->latest('id')->firstOrFail();
        $this->assertSame(RagClient::OUT_OF_SCOPE_ANSWER, $assistant->body);
        $this->assertSame([], $assistant->sources);
        $this->assertFalse($assistant->degraded);
        $this->assertSame(User::DAILY_QUOTA['free'], $user->fresh()->quotaRemaining(), 'penolakan tidak boleh memotong kuota');

        $this->actingAs($user)->post('/konsultasi', ['question' => 'Apa syarat sah perjanjian?'])
            ->assertRedirect();

        $regulatory = ChatMessage::where('role', 'assistant')->latest('id')->firstOrFail();
        $this->assertSame('UU Kesehatan', $regulatory->sources[0]['title']);
        $this->assertSame(User::DAILY_QUOTA['free'] - 1, $user->fresh()->quotaRemaining());

        // Pertanyaan "test" ditolak tanpa memanggil LLM; hanya pertanyaan regulasi yang dikirim ke LLM.
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $messages = $request['messages'];
            $prompt = (string) (end($messages)['content'] ?? '');

            return str_contains($prompt, 'KONTEKS:')
                && str_contains($prompt, 'PERTANYAAN: Apa syarat sah perjanjian?');
        });
    }

    public function test_referensi_lama_untuk_pertanyaan_non_regulasi_tidak_ditampilkan(): void
    {
        $user = $this->user();
        $session = ChatSession::create(['user_id' => $user->id, 'title' => 'test']);
        $source = [['title' => 'UU Kesehatan', 'url' => '/kebijakan/uu-kesehatan', 'snippet' => 'Testis']];

        ChatMessage::create(['chat_session_id' => $session->id, 'role' => 'user', 'body' => 'test']);
        ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'assistant',
            'body' => 'Halo!',
            'sources' => $source,
        ]);
        ChatMessage::create(['chat_session_id' => $session->id, 'role' => 'user', 'body' => 'Apa syarat sah perjanjian?']);
        ChatMessage::create([
            'chat_session_id' => $session->id,
            'role' => 'assistant',
            'body' => '**Perjanjian** sah memenuhi syarat.',
            'sources' => $source,
        ]);

        $this->actingAs($user)->get("/konsultasi?session={$session->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Consultation/Index')
                ->where('messages.1.body', RagClient::OUT_OF_SCOPE_ANSWER)
                ->where('messages.1.sources', [])
                ->where('messages.1.degraded', false)
                ->where('messages.3.body', 'Perjanjian sah memenuhi syarat.')
                ->has('messages.3.sources', 1));
    }

    public function test_jawaban_ai_dibersihkan_dari_penanda_markdown(): void
    {
        $regulation = $this->kebijakan('published', 'Panduan PT');
        $regulation->update(['rag_doc_id' => 'doc-pt']);

        RegulationChunk::create([
            'doc_id' => 'doc-pt',
            'chunk_index' => 0,
            'title' => 'Panduan PT',
            'url' => 'https://example.test/pt',
            'content' => 'Syarat mendirikan PT meliputi akta notaris dan pengesahan badan hukum.',
        ]);

        Http::fake([
            '*/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => "### Kriteria Usaha\n1. **Usaha Mikro:** modal sampai Rp1.000.000.000.\n2. __Usaha Kecil:__ modal lebih besar.\n\n* Catatan penting",
                    ],
                ]],
            ]),
        ]);

        $user = $this->user();

        $this->actingAs($user)->post('/konsultasi', ['question' => 'Apa syarat mendirikan PT?'])
            ->assertRedirect();

        $assistant = ChatMessage::where('role', 'assistant')->latest('id')->firstOrFail();

        $this->assertStringContainsString('1. Usaha Mikro: modal sampai Rp1.000.000.000.', $assistant->body);
        $this->assertStringContainsString('2. Usaha Kecil: modal lebih besar.', $assistant->body);
        $this->assertStringContainsString('- Catatan penting', $assistant->body);
        $this->assertStringNotContainsString('**', $assistant->body);
        $this->assertStringNotContainsString('__', $assistant->body);
        $this->assertStringNotContainsString('###', $assistant->body);
    }

    public function test_login_terkunci_setelah_percobaan_berulang(): void
    {
        $user = $this->user();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah-terus']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'salah-terus'])
            ->assertSessionHasErrors('email');

        // Kredensial yang benar pun ditolak selama kunci belum lewat.
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_area_admin_wajib_admin_dan_otp_baru(): void
    {
        $this->actingAs($this->user())->get('/admin')->assertForbidden();

        $admin = $this->user(['role' => 'admin']);
        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/verifikasi');

        $admin->forceFill(['two_factor_at' => now()])->save();
        $this->actingAs($admin)->get('/admin')->assertOk();

        // OTP lama/milik user lain tidak bisa dipakai: kode dikirim ke email admin.
        $this->actingAs($admin)->post('/admin/verifikasi', ['code' => '000000'])
            ->assertSessionHas('error');
    }

    public function test_register_membuat_profil_usaha_dan_selalu_plan_free(): void
    {
        Mail::fake();

        $this->post('/register', [
            'name' => 'Pelaku Usaha',
            'email' => 'baru@sibis.test',
            'password' => 'kata-sandi-panjang',
            'password_confirmation' => 'kata-sandi-panjang',
            'business_name' => 'CV Baru Jaya',
            'city' => 'Medan',
            'role' => 'admin', // diabaikan: role tidak mass-assignable
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'baru@sibis.test')->firstOrFail();

        $this->assertSame('free', $user->plan);
        $this->assertSame('user', $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('CV Baru Jaya', $user->businessProfile->business_name);
        Mail::assertSent(OtpCodeMail::class);
    }

    public function test_konsultasi_bisa_membuka_sesi_baru_dan_menjawab_di_sesi_terpilih(): void
    {
        Http::fake(['*' => Http::response([
            'choices' => [['message' => ['content' => 'Jawaban edukasi awal.']]],
        ])]);

        $user = $this->user();

        $this->actingAs($user)->post('/konsultasi', ['question' => 'Pertanyaan sesi pertama?'])
            ->assertRedirect();
        $pertama = ChatSession::query()->latest('id')->firstOrFail();

        $this->actingAs($user)->post('/konsultasi/sesi')->assertRedirect();

        $kedua = ChatSession::query()->latest('id')->firstOrFail();
        $this->assertNotSame($pertama->id, $kedua->id);

        $this->actingAs($user)->get("/konsultasi?session={$kedua->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Consultation/Index')
                ->where('session.id', $kedua->id)
                ->has('messages', 0));

        $this->actingAs($user)->post('/konsultasi', [
            'question' => 'Pertanyaan sesi kedua?',
            'session_id' => $kedua->id,
        ])->assertRedirect();

        $this->assertSame(2, $kedua->fresh()->messages()->count());
        $this->assertSame(2, $pertama->fresh()->messages()->count());

        // Sesi milik orang lain tidak bisa dibuka lewat parameter session.
        $this->actingAs($this->user())->get("/konsultasi?session={$kedua->id}")->assertNotFound();
    }

    public function test_halaman_galat_pakai_tema_sendiri_bukan_halaman_putih_laravel(): void
    {
        $this->get('/halaman-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Galat')
            ->assertSee('#f8fafc', false)
            ->assertDontSee('bg-white');
    }
}
