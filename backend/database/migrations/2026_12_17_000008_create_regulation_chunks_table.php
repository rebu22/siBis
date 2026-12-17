<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// tabel penyimpan potongan teks isi PDF kebijakan di Supabase biar AI bisa nyari pasal langsung dari database tanpa server Python terpisah //
return new class extends Migration
{
    // fungsi up(): gunanya buat bikin tabel regulation_chunks beserta indeks pencarian cepat di PostgreSQL //
    public function up(): void
    {
        Schema::create('regulation_chunks', function (Blueprint $table) {
            $table->id();
            $table->string('doc_id', 64)->index();
            $table->unsignedInteger('chunk_index')->default(0);
            $table->string('title', 255);
            $table->string('url', 500)->nullable();
            $table->text('content');
            $table->timestamps();
        });

        // pasang indeks pencarian kata cepat khusus kalau databasenya PostgreSQL Supabase (GIN full-text index) //
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("CREATE INDEX regulation_chunks_fts_idx ON regulation_chunks USING GIN (to_tsvector('simple', coalesce(title, '') || ' ' || coalesce(content, '')))");
        }
    }

    // fungsi down(): gunanya buat ngehapus tabel regulation_chunks kalau migrasi dibatalin //
    public function down(): void
    {
        Schema::dropIfExists('regulation_chunks');
    }
};
