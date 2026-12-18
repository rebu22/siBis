<?php

// ============================================================
// File   : backend/app/Services/RegulationIndexer.php
// Peran  : Mengindeks, mencari, dan menghapus potongan dokumen kebijakan PDF.
// Alur   : AI: penyediaan konteks regulasi untuk jawaban.
// ============================================================

namespace App\Services;

use App\Models\Regulation;
use App\Models\RegulationChunk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;

/**
 * Ekstraksi teks PDF kebijakan + penyimpanan potongan ke tabel regulation_chunks.
 * Menggantikan layanan Python (Chroma/FTS): pencarian konteks chatbot sekarang
 * memakai full-text index PostgreSQL (atau LIKE saat test memakai SQLite).
 */
class RegulationIndexer
{
    private const SIZE = 800;

    private const OVERLAP = 120;

    private const MIN_CHARS = 200;

    public const TOP_K = 6;

    /** Singkatan umum hukum bisnis yang perlu dipetakan ke istilah di dalam PDF. */
    private const EXPANSIONS = [
        'pt' => ['perseroan'],
        'cv' => ['komanditer'],
        'umkm' => ['mikro', 'kecil', 'menengah'],
        'pdp' => ['pelindungan', 'pribadi'],
        'pkwt' => ['perjanjian', 'kerja', 'waktu', 'tertentu'],
        'pkwtt' => ['perjanjian', 'kerja', 'waktu', 'tidak', 'tertentu'],
        'nib' => ['berusaha'],
        'ppn' => ['pertambahan', 'nilai'],
        'pph' => ['penghasilan'],
        'mendirikan' => ['pendirian', 'didirikan', 'berdirinya'],
        'pendirian' => ['mendirikan', 'didirikan', 'berdirinya'],
        'didirikan' => ['pendirian', 'mendirikan', 'berdirinya'],
        'pembubaran' => ['membubarkan', 'dibubarkan'],
        'membubarkan' => ['pembubaran', 'dibubarkan'],
        'pajak' => ['perpajakan'],
        'kewajiban' => ['wajib'],
    ];

    /** Kata tanya dan kata sambung yang tidak membantu pencarian rujukan. */
    private const STOPWORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'pada', 'dalam', 'dengan', 'atau',
        'juga', 'ini', 'itu', 'adalah', 'ialah', 'akan', 'sudah', 'telah', 'sedang',
        'belum', 'tidak', 'bukan', 'bisa', 'dapat', 'harus', 'mau', 'ingin', 'saya',
        'aku', 'kami', 'kita', 'anda', 'kamu', 'dia', 'mereka', 'apa', 'apakah', 'saja',
        'bagaimana', 'gimana', 'cara', 'kenapa', 'mengapa', 'kapan', 'siapa', 'dimana',
        'mana', 'berapa', 'tentang', 'mengenai', 'sebagai', 'oleh', 'agar', 'supaya',
        'jika', 'kalau', 'maka', 'karena', 'sebab', 'namun', 'tetapi', 'tapi', 'serta',
        'bahwa', 'para', 'si', 'sang', 'suatu', 'sebuah', 'setiap', 'semua', 'banyak',
        'sedikit', 'lebih', 'paling', 'sangat', 'boleh', 'perlu', 'ada', 'tanpa', 'bagi',
        'buat', 'hingga', 'sampai', 'sejak', 'sebelum', 'sesudah', 'setelah', 'ketika',
        'saat', 'lagi', 'masih', 'pernah', 'hanya', 'cuma', 'pun', 'nya', 'dong', 'sih',
        'deh', 'ya', 'yah', 'min', 'kak', 'tolong', 'mohon', 'terima', 'kasih', 'halo',
        'hai', 'hi', 'selamat', 'pagi', 'siang', 'sore', 'malam', 'pak', 'bu', 'mas',
        'bisakah', 'bolehkah', 'bagaimanakah', 'adakah', 'manakah', 'siapakah', 'kapankah',
        'sebutkan', 'jelaskan', 'berikan', 'tuliskan', 'sih', 'kok', 'kan', 'loh', 'lho',
    ];

    /**
     * Baca isi berkas PDF, potong teksnya, dan simpan ke database.
     * Potongan lama dihapus sesudah yang baru siap (semua dalam satu transaksi).
     *
     * @return int jumlah potongan yang tersimpan
     *
     * @throws \RuntimeException saat PDF korup atau tidak memuat teks
     */
    public function index(Regulation $regulation, string $pdfContent, string $url): int
    {
        $chunks = $this->chunks($this->extract($pdfContent));

        if ($chunks === []) {
            throw new \RuntimeException('PDF tidak memuat teks yang bisa dibaca (hasil pindai?).');
        }

        $docId = (string) Str::uuid();
        $lama = $regulation->rag_doc_id;
        $now = now();

        DB::transaction(function () use ($regulation, $chunks, $docId, $lama, $url, $now) {
            if ($lama) {
                RegulationChunk::query()->where('doc_id', $lama)->delete();
            }

            $rows = [];
            foreach ($chunks as $index => $content) {
                $rows[] = [
                    'doc_id' => $docId,
                    'chunk_index' => $index,
                    'title' => Str::limit($regulation->title, 250, ''),
                    'url' => Str::limit($url, 490, ''),
                    'content' => $content,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 200) as $batch) {
                RegulationChunk::query()->insert($batch);
            }

            $regulation->update(['rag_doc_id' => $docId]);
        });

        return count($chunks);
    }

    /** Hapus semua potongan milik satu dokumen. */
    public function delete(string $docId): void
    {
        if ($docId !== '') {
            RegulationChunk::query()->where('doc_id', $docId)->delete();
        }
    }

    /**
     * Cari potongan paling relevan dari regulasi yang sudah terbit.
     *
     * @return array<int, array{title: string, url: string, snippet: string, passage: string}>
     */
    public function search(string $question, int $limit = self::TOP_K): array
    {
        $terms = $this->terms($question);

        if ($terms === []) {
            return [];
        }

        $base = fn () => DB::table('regulation_chunks')
            ->join('regulations', 'regulations.rag_doc_id', '=', 'regulation_chunks.doc_id')
            ->where('regulations.status', 'published')
            ->whereNotNull('regulations.published_at');

        $columns = [
            'regulation_chunks.title',
            'regulation_chunks.url',
            'regulation_chunks.content',
        ];

        if (DB::connection()->getDriverName() === 'pgsql') {
            $tsquery = implode(' | ', array_map(fn (string $term) => $term.':*', $terms));
            $vector = "setweight(to_tsvector('simple', coalesce(regulation_chunks.title, '')), 'A')"
                ." || setweight(to_tsvector('simple', coalesce(regulations.excerpt, '')), 'C')"
                ." || setweight(to_tsvector('simple', coalesce(regulation_chunks.content, '')), 'B')";

            $rows = $base()
                ->select($columns)
                ->selectRaw("ts_rank_cd({$vector}, to_tsquery('simple', ?)) as search_rank", [$tsquery])
                ->whereRaw("{$vector} @@ to_tsquery('simple', ?)", [$tsquery])
                ->orderByRaw("search_rank DESC")
                ->orderBy('regulation_chunks.id')
                ->limit(max($limit * 10, 40))
                ->get();
        } else {
            $rows = $base()
                ->where(function ($where) use ($terms) {
                    foreach ($terms as $term) {
                        $like = '%'.$term.'%';
                        $where->orWhere(fn ($inner) => $inner
                            ->whereLike('regulation_chunks.content', $like, caseSensitive: false)
                            ->orWhereLike('regulation_chunks.title', $like, caseSensitive: false));
                    }
                })
                ->orderBy('regulation_chunks.id')
                ->limit(max($limit * 10, 40))
                ->get($columns);
        }

        // Utamakan potongan yang memuat lebih banyak kata kunci berbeda, baru kepadatan kemunculan.
        $ranked = $rows->map(function ($row) use ($terms) {
            $content = (string) $row->content;
            $coverage = 0;

            foreach ($terms as $term) {
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'/iu', $content)) {
                    $coverage++;
                }
            }

            return [
                'row' => $row,
                'coverage' => $coverage,
                'rank' => (float) ($row->search_rank ?? 0),
            ];
        })->sort(function (array $a, array $b) {
            $coverage = $b['coverage'] <=> $a['coverage'];

            return $coverage !== 0 ? $coverage : $b['rank'] <=> $a['rank'];
        })->take($limit);

        return $ranked->map(fn (array $item) => [
            'title' => (string) $item['row']->title,
            'url' => (string) ($item['row']->url ?? ''),
            'snippet' => $this->snippet((string) $item['row']->content, $terms),
            'passage' => (string) $item['row']->content,
        ])->values()->all();
    }

    /** @return string teks mentah dari PDF */
    private function extract(string $content): string
    {
        try {
            return (new Parser)->parseContent($content)->getText();
        } catch (\Throwable) {
            throw new \RuntimeException('PDF tidak bisa dibaca.');
        }
    }

    /** @return array<int, string> */
    private function chunks(string $text): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $length = mb_strlen($text);
        $parts = [];
        $start = 0;

        while ($start < $length) {
            $end = min($start + self::SIZE, $length);

            // Akhiri potongan di batas kata supaya kutipan tidak terputus di tengah kata.
            if ($end < $length) {
                $slice = mb_substr($text, $start, self::SIZE);
                $lastSpace = mb_strrpos($slice, ' ');

                if ($lastSpace !== false && $lastSpace > (int) (self::SIZE * 0.6)) {
                    $end = $start + $lastSpace;
                }
            }

            $part = trim(mb_substr($text, $start, $end - $start));

            if (mb_strlen($part) > self::MIN_CHARS) {
                $parts[] = $part;
            }

            if ($end >= $length) {
                break;
            }

            // Mulai potongan berikutnya setelah batas kata, tetap menyisakan tumpang tindih.
            $next = max($start + 1, $end - self::OVERLAP);
            $prevSpace = mb_strrpos(mb_substr($text, 0, $next), ' ');

            if ($prevSpace !== false && $next - $prevSpace < 30) {
                $next = $prevSpace + 1;
            }

            $start = $next;
        }

        return $parts;
    }

    /**
     * Potongan ringkas untuk kartu rujukan: utamakan jendela yang memuat kata kunci
     * pertanyaan, lalu rapikan batas awal/akhir di batas kata.
     *
     * @param  array<int, string>  $terms
     */
    private function snippet(string $content, array $terms, int $max = 320): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $content) ?? '');

        if ($text === '') {
            return '';
        }

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $lower = mb_strtolower($text);
        $starts = [0];

        foreach ($terms as $term) {
            $pos = mb_strpos($lower, $term);

            if ($pos !== false) {
                $starts[] = max(0, $pos - 70);
            }
        }

        $bestStart = 0;
        $bestScore = -1;

        foreach ($starts as $candidate) {
            if ($candidate > 0) {
                $space = mb_strpos($text, ' ', $candidate);

                if ($space !== false && $space - $candidate < 30) {
                    $candidate = $space + 1;
                }
            }

            $window = mb_strtolower(mb_substr($text, $candidate, $max));
            $score = 0;

            foreach ($terms as $term) {
                if (str_contains($window, $term)) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestStart = $candidate;
            }
        }

        $window = mb_substr($text, $bestStart, $max);
        $hasMore = ($bestStart + $max) < mb_strlen($text);

        if ($hasMore) {
            $lastSpace = mb_strrpos($window, ' ');

            if ($lastSpace !== false && $lastSpace > (int) ($max * 0.6)) {
                $window = mb_substr($window, 0, $lastSpace);
            }
        }

        return ($bestStart > 0 ? '... ' : '').trim($window).($hasMore ? ' ...' : '');
    }

    /** @return array<int, string> kata kunci unik untuk pencarian */
    private function terms(string $question): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [];
        $stopwords = array_flip(self::STOPWORDS);

        $terms = [];

        foreach ($words as $word) {
            if (mb_strlen($word) < 2 || isset($stopwords[$word]) || ctype_digit($word)) {
                continue;
            }

            $terms[$word] = true;

            foreach (self::EXPANSIONS[$word] ?? [] as $synonym) {
                if (! isset($stopwords[$synonym])) {
                    $terms[$synonym] = true;
                }
            }
        }

        return array_slice(array_keys($terms), 0, 12);
    }
}
