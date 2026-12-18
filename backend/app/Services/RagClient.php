<?php

// ============================================================
// File   : backend/app/Services/RagClient.php
// Peran  : Klien LLM/retrieval untuk pertanyaan, penolakan di luar cakupan, dan pembersihan jawaban.
// Alur   : AI: penyesuaian jawaban di sini (intent, prompt, sumber, plain text, jawaban fallback).
// ============================================================

namespace App\Services;

use App\Models\ChatMessage;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Penjawab chatbot: ambil konteks dari regulation_chunks (database) lalu panggil LLM
 * kompatibel OpenAI langsung dari Laravel — tanpa layanan Python terpisah.
 *
 * - NFR-16: PiiFilter meredaksi email/telepon/NIK/NPWP sebelum dikirim ke LLM.
 * - NFR-17: LLM mati/timeout => jawaban degraded, bukan exception. Pemanggil tidak memotong kuota.
 * - NFR-18/19: metrik durasi & status per panggilan (tanpa isi pertanyaan), plus alert bila lambat.
 */
class RagClient
{
    public const DEGRADED_ANSWER = 'Layanan konsultasi sementara tidak tersedia. Silakan coba beberapa saat lagi.';

    public const OUT_OF_SCOPE_ANSWER = 'Maaf, pertanyaan tersebut di luar cakupan layanan siBis. Saya hanya dapat membantu pertanyaan seputar regulasi dan hukum bisnis di Indonesia. Silakan ajukan pertanyaan yang berkaitan dengan regulasi bisnis Anda.';

    private const DISCLAIMER = 'Jawaban ini bersifat edukasi, bukan nasihat hukum untuk kasus tertentu.';

    /** ponytail: model kecil di CPU lambat kalau prompt panjang. 4 giliran terakhir cukup untuk menyambung percakapan; naikkan kalau pindah ke model/host lebih cepat. */
    private const HISTORY_TURNS = 4;

    private const HISTORY_CHAR_LIMIT = 400;

    /** Batas total percobaan LLM; lebih pendek dari timeout HTTP Laravel agar jawaban cadangan tetap terkirim. */
    private const DEADLINE_SECONDS = 45;

    public function __construct(
        private Metrics $metrics,
        private RegulationIndexer $indexer,
    ) {}

    /** @param  iterable<int, ChatMessage>  $history  pesan sebelum pertanyaan baru
     *  @return array{answer: string, sources: array<int, array<string, mixed>>, degraded: bool, rejected?: bool} */
    // [AI: penyesuaian jawaban di sini] gerbang regulasi, ambil konteks, panggil LLM, lalu bersihkan jawaban.
    public function ask(string $question, iterable $history = []): array
    {
        $mulai = microtime(true);

        if (! RegulationIntent::matches($question)) {
            $this->metrics->record('rag.ask', [
                'status' => 'rejected',
                'http_status' => null,
                'duration_ms' => $this->durasi($mulai),
                'sources' => 0,
                'answer_chars' => mb_strlen(self::OUT_OF_SCOPE_ANSWER),
            ]);

            return [
                'answer' => self::OUT_OF_SCOPE_ANSWER,
                'sources' => [],
                'degraded' => false,
                'rejected' => true,
            ];
        }

        $sources = $this->indexer->search($question);
        $messages = $this->messages($question, $history, $sources);

        try {
            $jawaban = self::plainText($this->complete($messages));
            $durasi = $this->durasi($mulai);
            $sumber = $this->sources($sources);

            $this->metrics->record('rag.ask', [
                'status' => 'ok',
                'http_status' => 200,
                'duration_ms' => $durasi,
                'sources' => count($sumber),
                'answer_chars' => mb_strlen($jawaban),
            ]);
            $this->alertLambat($durasi);

            return [
                'answer' => $jawaban,
                'sources' => $sumber,
                'degraded' => false,
            ];
        } catch (\Throwable $e) {
            $status = $e->getCode();

            $this->metrics->record('rag.ask', [
                'status' => $status > 0 ? 'error' : 'exception',
                'http_status' => $status > 0 ? $status : null,
                'duration_ms' => $this->durasi($mulai),
                'reason' => $status > 0 ? 'llm' : class_basename($e),
            ]);

            return $this->degraded($e->getMessage());
        }
    }

    /** @param  array<int, array<string, string>>  $messages
     *  @throws \RuntimeException kode = status HTTP bila penyedia menolak, 0 bila koneksi gagal */
    private function complete(array $messages): string
    {
        $routes = $this->routes();

        if ($routes === []) {
            throw new \RuntimeException('LLM belum dikonfigurasi');
        }

        $lastError = 'tidak ada respons';
        $lastStatus = 0;
        $deadline = microtime(true) + self::DEADLINE_SECONDS;

        foreach ($routes as [$baseUrl, $apiKey, $model]) {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                if (microtime(true) >= $deadline) {
                    break;
                }

                try {
                    $request = Http::acceptJson()->timeout((int) min(20, max(5, $deadline - microtime(true))));

                    if ($apiKey !== '') {
                        $request = $request->withToken($apiKey);
                    }

                    $response = $request->post(rtrim($baseUrl, '/').'/chat/completions', [
                        'model' => $model,
                        'messages' => $messages,
                        'temperature' => 0.2,
                        'max_tokens' => 400,
                    ]);

                    if (in_array($response->status(), [429, 500, 502, 503, 504], true)) {
                        $lastError = $model.': HTTP '.$response->status().' '.mb_substr($response->body(), 0, 160);
                        $lastStatus = $response->status();
                        $this->backoff($attempt);

                        continue;
                    }

                    if ($response->failed()) {
                        throw new \RuntimeException(
                            $model.': HTTP '.$response->status().' '.mb_substr($response->body(), 0, 160),
                            $response->status()
                        );
                    }

                    $content = $this->content($response);

                    if ($content !== '') {
                        return $content;
                    }

                    $lastError = $model.': respons tanpa isi';
                    $lastStatus = 0;
                    break;
                } catch (\RuntimeException $e) {
                    if ($e->getCode() > 0) {
                        $lastError = $e->getMessage();
                        $lastStatus = $e->getCode();
                        break;
                    }

                    $lastError = $model.': '.$e->getMessage();
                    $lastStatus = 0;
                    $this->backoff($attempt);
                }
            }
        }

        Log::error('LLM gagal setelah percobaan ulang: '.$lastError);

        throw new \RuntimeException($lastError, $lastStatus);
    }

    private function content(Response $response): string
    {
        $content = $response->json('choices.0.message.content');

        return is_string($content) ? trim($content) : '';
    }

    private function backoff(int $attempt): void
    {
        if ($attempt >= 2 || app()->environment('testing')) {
            return;
        }

        usleep(2_000_000 * ($attempt + 1));
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> jalur utama lalu cadangan */
    private function routes(): array
    {
        $config = config('services.llm');
        $routes = [[$config['base_url'] ?? '', $config['api_key'] ?? '', $config['model'] ?? '']];

        if (! empty($config['fallback_model'])) {
            $routes[] = [
                $config['fallback_base_url'] ?: ($config['base_url'] ?? ''),
                $config['fallback_api_key'] ?: ($config['api_key'] ?? ''),
                $config['fallback_model'],
            ];
        }

        return array_values(array_filter(
            $routes,
            fn (array $route) => $route[0] !== '' && $route[2] !== ''
        ));
    }

    /**
     * @param  iterable<int, ChatMessage>  $history
     * @param  array<int, array<string, string>>  $sources
     * @return array<int, array{role: string, content: string}>
     */
    // [AI: penyesuaian jawaban di sini] susun prompt: identitas asisten, aturan referensi, konteks, dan riwayat.
    private function messages(string $question, iterable $history, array $sources): array
    {
        $context = collect($sources)
            ->map(fn (array $source, int $index) => '['.($index + 1).'] '.$source['title'].': '.($source['passage'] ?? ''))
            ->implode("\n\n");

        $system = 'Anda asisten siBis, pendamping hukum bisnis untuk pemilik usaha kecil di Indonesia. '
            ."KONTEKS berisi potongan peraturan yang mungkin relevan.\n"
            ."Aturan:\n"
            ."1. Jawab berdasarkan KONTEKS dan tulis nomor rujukan seperti [1] setiap kali menyebut dasar hukum.\n"
            ."2. Jangan mengarang pasal, angka, atau nama peraturan yang tidak ada di KONTEKS.\n"
            ."3. Jika KONTEKS kosong atau tidak memuat jawabannya, katakan terus terang bahwa perpustakaan regulasi belum memuatnya, tanpa mengarang rujukan.\n"
            ."4. Jangan membuka jawaban dengan sapaan atau perkenalan diri; langsung ke inti.\n"
            ."5. Gunakan teks polos tanpa format Markdown: jangan memakai tanda bintang (**), garis bawah (__), pagar (#), atau backtick.\n"
            .'6. Ringkas, tanpa janji hasil. Bila jawaban memuat dasar hukum, tutup dengan: '.self::DISCLAIMER;

        $messages = [['role' => 'system', 'content' => $system]];

        foreach (collect($history)->slice(-self::HISTORY_TURNS) as $message) {
            if (! in_array($message->role, ['user', 'assistant'], true)) {
                continue;
            }

            $messages[] = [
                'role' => $message->role,
                'content' => PiiFilter::redact(mb_substr((string) $message->body, 0, self::HISTORY_CHAR_LIMIT)),
            ];
        }

        $messages[] = [
            'role' => 'user',
            'content' => "KONTEKS:\n".($context ?: '(kosong)')."\n\nPERTANYAAN: ".PiiFilter::redact($question),
        ];

        return $messages;
    }

    /** Buang penanda Markdown agar jawaban tampil polos seperti teks yang dikirim model. */
    // [AI: penyesuaian jawaban di sini] ubah output LLM menjadi teks polos tanpa penanda Markdown.
    public static function plainText(string $text): string
    {
        $text = preg_replace('/^(\s*)\*\s+/mu', '$1- ', $text) ?? $text;
        $text = preg_replace('/(\*\*|__)(.+?)\1/su', '$2', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*(?!\*)([^*\n]+)\*(?!\*)/u', '$1', $text) ?? $text;
        $text = preg_replace('/^\s{0,3}#{1,6}\s+/mu', '', $text) ?? $text;

        return trim(str_replace(['**', '`'], '', $text));
    }

    private function durasi(float $mulai): int
    {
        return (int) round((microtime(true) - $mulai) * 1000);
    }

    private function alertLambat(int $durasi): void
    {
        $batas = (int) config('services.llm.slow_ms', 10000);

        if ($durasi >= $batas) {
            Log::warning('LLM lambat', ['duration_ms' => $durasi, 'threshold_ms' => $batas]);
        }
    }

    /** @return array{answer: string, sources: array<int, array<string, mixed>>, degraded: bool} */
    private function degraded(string $reason): array
    {
        Log::warning('LLM tidak tersedia', ['reason' => $reason]);

        return ['answer' => self::DEGRADED_ANSWER, 'sources' => [], 'degraded' => true];
    }

    /** Referensi tidak pernah dipercaya mentah-mentah; ambil kunci yang dikenal saja. */
    private function sources(array $sources): array
    {
        return collect($sources)
            ->filter(fn ($source) => is_array($source) && filled($source['title'] ?? null))
            ->map(fn (array $source) => [
                'title' => (string) $source['title'],
                'url' => (string) ($source['url'] ?? ''),
                'snippet' => (string) ($source['snippet'] ?? ''),
            ])
            ->take(RegulationIndexer::TOP_K)
            ->values()
            ->all();
    }
}
