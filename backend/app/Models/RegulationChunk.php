<?php

// ============================================================
// File   : backend/app/Models/RegulationChunk.php
// Peran  : Model potongan teks kebijakan untuk pencarian dan konteks AI.
// Alur   : AI: sumber referensi dari dokumen regulasi.
// ============================================================

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// potongan teks isi PDF kebijakan yang dipakai pencarian konteks chatbot langsung dari database //
#[Fillable(['doc_id', 'chunk_index', 'title', 'url', 'content'])]
class RegulationChunk extends Model
{
    //
}
