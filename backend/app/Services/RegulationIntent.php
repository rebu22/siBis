<?php

// ============================================================
// File   : backend/app/Services/RegulationIntent.php
// Peran  : Mengklasifikasikan apakah pertanyaan membahas regulasi/hukum bisnis.
// Alur   : AI: penyesuaian jawaban di sini (gerbang referensi dan penolakan di luar cakupan).
// ============================================================

namespace App\Services;

/**
 * Menentukan apakah pertanyaan pengguna membahas regulasi/hukum bisnis.
 * Referensi hanya dicari dan ditampilkan untuk pertanyaan yang lolos gerbang ini.
 */
class RegulationIntent
{
    /** Istilah hukum/regulasi yang cukup kuat untuk berdiri sendiri. */
    private const TERMS = [
        'regulasi', 'peraturan', 'undang', 'uu', 'uud', 'pasal', 'ayat', 'hukum',
        'legal', 'legalitas', 'ilegal', 'aturan', 'mengatur', 'diatur', 'pengaturan',
        'izin', 'perizinan', 'berizin', 'lisensi', 'sertifikat', 'sertifikasi',
        'nib', 'npwp', 'siup', 'oss', 'pkp', 'ppn', 'pph', 'pbb', 'bphtb', 'pajak',
        'perpajakan', 'pemajakan', 'retribusi', 'kepabeanan', 'cukai',
        'kontrak', 'perjanjian', 'kesepakatan', 'klausul', 'somasi', 'gugatan', 'sengketa',
        'arbitrase', 'mediasi', 'wanprestasi', 'pengadilan', 'advokat', 'notaris', 'ppat',
        'sanksi', 'denda', 'pelanggaran', 'pengaduan',
        'perseroan', 'pt', 'cv', 'firma', 'koperasi', 'akta', 'rups', 'direksi', 'komisaris',
        'pembubaran', 'likuidasi', 'pailit', 'kepailitan', 'merger', 'akuisisi', 'konsolidasi',
        'penggabungan', 'pengambilalihan', 'ketenagakerjaan', 'phk', 'pesangon', 'pkwt',
        'pkwtt', 'bpjs', 'k3', 'pdp', 'monopoli', 'kartel', 'antitrust', 'kuhperdata', 'kuhp',
        'regulation', 'law', 'compliance', 'tax', 'contract', 'permit', 'license',
    ];

    /** Frasa hukum/regulasi yang harus dicocokkan utuh. */
    private const PHRASES = [
        'hak cipta', 'data pribadi', 'perlindungan data', 'perlindungan konsumen',
        'hak konsumen', 'persaingan usaha', 'praktik monopoli', 'badan usaha', 'badan hukum',
        'tenaga kerja', 'hubungan kerja', 'kontrak kerja', 'perjanjian kerja', 'upah minimum',
        'jaminan sosial', 'keselamatan kerja', 'kesehatan kerja', 'serikat pekerja',
        'pemutusan hubungan kerja', 'anggaran dasar', 'rapat umum pemegang saham',
        'pemegang saham', 'tanggung jawab', 'ganti rugi', 'izin usaha', 'izin edar',
        'izin lingkungan', 'tata ruang', 'bangunan gedung', 'kekayaan intelektual',
        'hak kekayaan intelektual', 'merek dagang', 'rahasia dagang', 'desain industri',
        'sertifikat tanah', 'bea cukai', 'pajak daerah', 'retribusi daerah', 'faktur pajak',
        'nomor induk berusaha', 'pengadilan niaga', 'perseroan terbatas', 'jual beli',
        'sewa menyewa', 'utang piutang', 'perlindungan hukum', 'kepastian hukum',
        'syarat sah', 'hukum bisnis',
    ];

    /** Konteks usaha yang belum cukup tanpa penanda kewajiban/regulasi. */
    private const BUSINESS_TERMS = [
        'usaha', 'bisnis', 'perusahaan', 'toko', 'warung', 'kafe', 'restoran', 'dagang',
        'berdagang', 'jualan', 'berjualan', 'produk', 'jasa', 'karyawan', 'pekerja', 'buruh',
        'lembur', 'upah', 'gaji', 'umkm', 'merek', 'paten', 'cipta', 'saham', 'modal',
        'investasi', 'investor', 'omzet', 'penjualan', 'pelanggan', 'konsumen', 'iklan',
        'promosi', 'pemasaran', 'distributor', 'reseller', 'agen', 'supplier', 'mitra',
        'kerjasama', 'franchise', 'waralaba', 'impor', 'ekspor', 'pabrik', 'produksi',
        'layanan', 'aplikasi', 'startup', 'online', 'olshop', 'marketplace', 'kantor',
        'sewa', 'menyewa', 'ruko', 'gedung', 'parkir', 'lingkungan', 'limbah', 'kemasan',
        'label', 'halal', 'business', 'company', 'product', 'employee', 'customer',
        'consumer', 'import', 'export', 'brand', 'trademark', 'copyright',
    ];

    /** Penanda pertanyaan aturan/kewajiban saat dikombinasikan dengan konteks usaha. */
    private const COMPLIANCE_TERMS = [
        'boleh', 'dilarang', 'wajib', 'harus', 'syarat', 'persyaratan', 'ketentuan',
        'kewajiban', 'daftar', 'mendaftar', 'mendaftarkan', 'pendaftaran', 'terdaftar',
        'dilindungi', 'melindungi', 'perlindungan', 'resmi', 'keabsahan',
        'must', 'required', 'allowed', 'permitted', 'forbidden', 'obligation', 'rights',
        'liability', 'liable', 'register', 'registration',
    ];

    // [AI: penyesuaian jawaban di sini] gerbang ini menentukan apakah pertanyaan layak mendapat referensi regulasi.
    public static function matches(string $question): bool
    {
        $tokens = self::tokens($question);

        if ($tokens === []) {
            return false;
        }

        $lookup = array_flip($tokens);

        foreach (self::TERMS as $term) {
            if (isset($lookup[$term])) {
                return true;
            }
        }

        $padded = ' '.implode(' ', $tokens).' ';

        foreach (self::PHRASES as $phrase) {
            if (str_contains($padded, ' '.$phrase.' ')) {
                return true;
            }
        }

        return self::hasAny($lookup, self::BUSINESS_TERMS)
            && self::hasAny($lookup, self::COMPLIANCE_TERMS);
    }

    /** @return array<int, string> */
    private static function tokens(string $question): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [];
        $tokens = [];

        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }

            foreach (['nya', 'kah', 'lah'] as $suffix) {
                if (str_ends_with($word, $suffix) && mb_strlen($word) > mb_strlen($suffix) + 2) {
                    $word = mb_substr($word, 0, -mb_strlen($suffix));
                    break;
                }
            }

            $tokens[] = $word;
        }

        return $tokens;
    }

    /**
     * @param  array<string, int>  $lookup
     * @param  array<int, string>  $terms
     */
    private static function hasAny(array $lookup, array $terms): bool
    {
        foreach ($terms as $term) {
            if (isset($lookup[$term])) {
                return true;
            }
        }

        return false;
    }
}
