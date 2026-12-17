<?php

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

    public const TOP_K = 4;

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
            $vector = "to_tsvector('simple', coalesce(regulation_chunks.title, '') || ' ' || coalesce(regulation_chunks.content, ''))";

            $rows = $base()
                ->whereRaw("{$vector} @@ to_tsquery('simple', ?)", [$tsquery])
                ->orderByRaw("ts_rank({$vector}, to_tsquery('simple', ?)) DESC", [$tsquery])
                ->limit($limit)
                ->get($columns);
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
                ->limit($limit)
                ->get($columns);
        }

        return $rows->map(fn ($row) => [
            'title' => (string) $row->title,
            'url' => (string) ($row->url ?? ''),
            'snippet' => mb_substr((string) $row->content, 0, 400),
            'passage' => (string) $row->content,
        ])->all();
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
        $step = self::SIZE - self::OVERLAP;
        $parts = [];

        for ($start = 0; $start < $length; $start += $step) {
            $part = mb_substr($text, $start, self::SIZE);

            if (mb_strlen($part) > self::MIN_CHARS) {
                $parts[] = $part;
            }

            if ($start + self::SIZE >= $length) {
                break;
            }
        }

        return $parts;
    }

    /** @return array<int, string> kata kunci unik untuk pencarian */
    private function terms(string $question): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [];

        return array_slice(array_values(array_unique(array_filter(
            $words,
            fn (string $word) => mb_strlen($word) > 2
        ))), 0, 8);
    }
}
