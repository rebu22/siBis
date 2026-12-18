<?php

namespace Tests\Unit;

use App\Services\RegulationIntent;
use PHPUnit\Framework\TestCase;

class RegulationIntentTest extends TestCase
{
    public function test_pertanyaan_regulasi_bisnis_dikenali(): void
    {
        $questions = [
            'Apa syarat mendirikan PT?',
            'Apakah karyawan kontrak boleh diperpanjang?',
            'Bagaimana aturan pajak UMKM?',
            'Apakah saya perlu izin usaha?',
            'Apa syarat sah perjanjian?',
            'Bagaimana cara mendaftarkan merek?',
            'Apakah data pribadi pelanggan boleh dibagikan?',
            'Apa itu NIB?',
        ];

        foreach ($questions as $question) {
            $this->assertTrue(
                RegulationIntent::matches($question),
                "Seharusnya dianggap pertanyaan regulasi: {$question}",
            );
        }
    }

    public function test_obrolan_dan_pertanyaan_non_regulasi_tidak_dianggap_regulasi(): void
    {
        $questions = [
            'test',
            'halo',
            'apa kabar',
            'resep kue',
            'tips marketing bisnis',
            'bisnis saya sepi',
            'karyawan saya malas',
            'terima kasih',
            'besok beli makan dimana ya enaknya soalnya lapar',
            'bagaimana cara membuat kue',
        ];

        foreach ($questions as $question) {
            $this->assertFalse(
                RegulationIntent::matches($question),
                "Tidak boleh dianggap pertanyaan regulasi: {$question}",
            );
        }
    }
}
