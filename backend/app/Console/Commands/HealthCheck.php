<?php

// ============================================================
// File   : backend/app/Console/Commands/HealthCheck.php
// Peran  : Memeriksa kesehatan database dan layanan AI/RAG.
// Alur   : Operasional health check dan alerting (NFR-20).
// ============================================================

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * NFR-20: pemeriksaan kesehatan dasar + jalur alerting.
 * Kegagalan dicatat `critical`; arahkan LOG_STACK ke Slack/email bila perlu.
 */
class HealthCheck extends Command
{
    protected $signature = 'sibis:health';

    protected $description = 'Periksa database dan penyedia LLM, catat alert bila tidak sehat';

    public function handle(): int
    {
        $sehat = true;

        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            $sehat = false;
            Log::critical('Database tidak sehat', ['reason' => $e->getMessage()]);
            $this->error('Database: gagal');
        }

        $base = rtrim((string) config('services.llm.base_url'), '/');
        $model = (string) config('services.llm.model');

        if ($base === '' || $model === '') {
            $sehat = false;
            Log::critical('LLM belum dikonfigurasi');
            $this->error('LLM: belum dikonfigurasi');
        } else {
            $url = $base.'/models';

            try {
                $request = Http::timeout(5);
                $apiKey = (string) config('services.llm.api_key');

                if ($apiKey !== '') {
                    $request = $request->withToken($apiKey);
                }

                $response = $request->get($url);

                if (! $response->successful()) {
                    $sehat = false;
                    Log::critical('Layanan LLM tidak sehat', ['status' => $response->status(), 'url' => $url]);
                    $this->error('LLM: HTTP '.$response->status());
                }
            } catch (Throwable $e) {
                $sehat = false;
                Log::critical('Layanan LLM tidak bisa dihubungi', ['reason' => $e->getMessage(), 'url' => $url]);
                $this->error('LLM: tidak bisa dihubungi');
            }
        }

        $this->info($sehat ? 'Semua layanan sehat.' : 'Ada layanan bermasalah; lihat log.');

        return $sehat ? self::SUCCESS : self::FAILURE;
    }
}
