<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// potongan teks isi PDF kebijakan yang dipakai pencarian konteks chatbot langsung dari database //
#[Fillable(['doc_id', 'chunk_index', 'title', 'url', 'content'])]
class RegulationChunk extends Model
{
    //
}
