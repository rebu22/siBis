<?php

// ============================================================
// File   : backend/app/Models/Regulation.php
// Peran  : Model metadata kebijakan PDF dan scope pencariannya.
// Alur   : Perpustakaan regulasi + bahan referensi AI.
// ============================================================

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

// cetakan data dokumen kebijakan PDF; isi teksnya diproses sistem AI pencari dokumen, jadi tabel ini cuma nyimpen info file & ID penghubungnya (Eloquent Model & RAG) //
// daftar kolom tabel yang diizinin buat diisi sekaligus pas nyimpen atau ngubah data (fillable attributes) //
#[Fillable(['user_id', 'title', 'slug', 'category', 'excerpt', 'file_path', 'file_size', 'rag_doc_id', 'status', 'published_at'])]
class Regulation extends Model
{
    // fungsi casts(): gunanya buat ngubah kolom published_at dari teks biasa di database jadi objek tanggal-waktu otomatis (datetime casting) //
    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    // fungsi author(): gunanya buat nyambungin dokumen kebijakan ini ke akun admin yang nguploadnya (relasi BelongsTo) //
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // fungsi scopePublished(): gunanya buat nyaring data supaya yang tampil ke publik cuma dokumen yang udah resmi terbit & ada file PDF-nya (query scope) //
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')->whereNotNull('published_at')->whereNotNull('file_path');
    }

    // fungsi scopeSearch(): gunanya buat nyari kata di judul atau ringkasan tanpa peduli huruf besar/kecil biar aman di PostgreSQL (case-insensitive search) //
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        // apit kata kunci pake tanda % biar potongan kata di tengah kalimat tetep ikut ketemu (wildcard pencarian) //
        $like = '%'.$term.'%';

        return $query->where(fn (Builder $w) => $w
            ->whereLike('title', $like, caseSensitive: false)
            ->orWhereLike('excerpt', $like, caseSensitive: false));
    }

    // fungsi fileUrl(): gunanya buat bikinin link buka/download PDF langsung dari folder penyimpanan publik biar ga makan memori server (public storage URL) //
    public function fileUrl(): ?string
    {
        return $this->file_path ? Storage::disk('public')->url($this->file_path) : null;
    }

    // fungsi getRouteKeyName(): gunanya buat ngatur alamat link halaman pake teks judul seperti "aturan-pajak" ketimbang angka ID (route key slug) //
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
