<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Regulation;
use App\Models\RegulationChunk;
use App\Services\Metrics;
use App\Services\RagClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * Fase D: operasional.
 * - NFR-18/19: metrik latensi & status panggilan LLM
 * - NFR-16: redaksi PII sebelum teks dikirim ke LLM
 * - NFR-20: health check + alert
 * Backup (NFR-24) diuji terpisah di BackupTest karena VACUUM INTO
 * tidak boleh berjalan di dalam transaksi RefreshDatabase.
 * Jalankan: php artisan test --filter=Operations
 */
class OperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.llm.base_url' => 'https://llm.test/v1',
            'services.llm.model' => 'test-model',
            'services.llm.api_key' => 'test-key',
            'services.llm.fallback_base_url' => '',
            'services.llm.fallback_api_key' => '',
            'services.llm.fallback_model' => '',
        ]);
    }

    private function sumber(): void
    {
        Regulation::create([
            'title' => 'UU PT',
            'slug' => 'uu-pt',
            'status' => 'published',
            'published_at' => now(),
            'file_path' => 'kebijakan/uu-pt.pdf',
            'file_size' => 1024,
            'rag_doc_id' => 'doc-uu-pt',
        ]);

        RegulationChunk::create([
            'doc_id' => 'doc-uu-pt',
            'chunk_index' => 0,
            'title' => 'UU PT',
            'url' => 'https://example.test/uu-pt',
            'content' => 'Hubungi kantor pelayanan untuk pendirian perseroan terbatas.',
        ]);
    }

    public function test_pertanyaan_dan_riwayat_diredaksi_sebelum_dikirim_ke_llm(): void
    {
        $this->sumber();

        Http::fake([
            '*/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Jawaban dengan rujukan.']]],
            ]),
        ]);

        $metrics = Mockery::mock(Metrics::class);
        $metrics->shouldReceive('record')->once()->with('rag.ask', Mockery::on(
            fn (array $context) => $context['status'] === 'ok'
                && $context['sources'] === 1
                && $context['duration_ms'] >= 0
        ));
        $this->app->instance(Metrics::class, $metrics);

        $history = [new ChatMessage([
            'role' => 'user',
            'body' => 'Email saya budi@example.com',
        ])];

        $hasil = $this->app->make(RagClient::class)->ask(
            'Hubungi 081234567890, NIK 3174012509900001, NPWP 12.345.678.9-012.345',
            $history
        );

        $this->assertFalse($hasil['degraded']);
        $this->assertSame('Jawaban dengan rujukan.', $hasil['answer']);
        $this->assertSame('UU PT', $hasil['sources'][0]['title']);

        Http::assertSent(function (Request $request) {
            $messages = $request['messages'];

            return str_contains($messages[count($messages) - 1]['content'], 'Hubungi [telepon], NIK [nik], NPWP [npwp]')
                && $messages[1]['content'] === 'Email saya [email]';
        });
    }

    public function test_kegagalan_llm_dicatat_sebagai_metrik_error_dan_jawaban_degraded(): void
    {
        Http::fake([
            '*/chat/completions' => Http::response(['detail' => 'down'], 503),
        ]);

        $metrics = Mockery::mock(Metrics::class);
        $metrics->shouldReceive('record')->once()->with('rag.ask', Mockery::on(
            fn (array $context) => $context['status'] === 'error'
                && $context['http_status'] === 503
        ));
        $this->app->instance(Metrics::class, $metrics);

        $hasil = $this->app->make(RagClient::class)->ask('Apa itu PT Perorangan?');

        $this->assertTrue($hasil['degraded']);
        $this->assertSame(RagClient::DEGRADED_ANSWER, $hasil['answer']);
    }

    public function test_health_check_lolos_saat_semua_layanan_hidup(): void
    {
        Http::fake(['*/models' => Http::response(['data' => []])]);

        $this->artisan('sibis:health')->assertSuccessful();
    }

    public function test_health_check_gagal_saat_llm_tidak_sehat(): void
    {
        Http::fake(['*/models' => Http::response('down', 503)]);

        $this->artisan('sibis:health')->assertExitCode(1);
    }
}
