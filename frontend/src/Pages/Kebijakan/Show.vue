<!-- ============================================================
     File   : frontend/src/Pages/Kebijakan/Show.vue
     Peran  : Detail kebijakan PDF beserta pratinjau.
     Alur   : Perpustakaan regulasi publik.
     ============================================================ -->

<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ regulation: { type: Object, required: true } });

const kata = ref('');
const mencari = ref(false);
const galat = ref('');
const hasil = ref(null);

function escapeRegex(s) {
    return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function potonganTeks(teks, q) {
    const parts = teks.split(new RegExp(`(${escapeRegex(q)})`, 'gi'));

    return parts.map((part) =>
        part.toLowerCase() === q.toLowerCase()
            ? { teks: part, cocok: true }
            : { teks: part, cocok: false },
    );
}

async function cariKata() {
    const q = kata.value.trim();

    if (q.length < 2) {
        galat.value = 'Ketik minimal 2 huruf.';
        hasil.value = null;

        return;
    }

    mencari.value = true;
    galat.value = '';

    try {
        const res = await fetch(
            route('regulations.search', props.regulation.slug) +
                '?q=' +
                encodeURIComponent(q),
            { headers: { Accept: 'application/json' } },
        );

        if (!res.ok) throw new Error('Pencarian gagal, coba lagi.');

        hasil.value = await res.json();
    } catch (e) {
        galat.value = e.message;
        hasil.value = null;
    } finally {
        mencari.value = false;
    }
}

function bersihkan() {
    kata.value = '';
    hasil.value = null;
    galat.value = '';
}
</script>

<template>
    <PublicLayout>
        <Head :title="regulation.title" />

        <article class="mx-auto max-w-[900px] px-6 py-16 sm:py-20 lg:py-24">
            <Link :href="route('regulations.index')" class="link-quiet text-body-sm"
                >← Semua kebijakan</Link
            >

            <p class="eyebrow mt-10">
                {{ regulation.category ?? 'Umum' }} · {{ regulation.published_at }} ·
                {{ regulation.size_kb }} KB
            </p>

            <h1 class="mt-4 text-h-sm font-bold text-slate-900 sm:text-h-md">
                {{ regulation.title }}
            </h1>

            <p v-if="regulation.excerpt" class="mt-4 max-w-2xl text-body text-slate-500">
                {{ regulation.excerpt }}
            </p>

            <div class="mt-8 flex flex-wrap gap-3">
                <a
                    :href="regulation.file_url"
                    download
                    class="btn-primary btn-sm"
                    >Unduh PDF</a
                >
                <a
                    :href="regulation.file_url"
                    target="_blank"
                    rel="noopener"
                    class="btn-ghost btn-sm"
                    >Buka di tab baru</a
                >
            </div>

            <!-- Pencarian kata memakai potongan teks hasil ekstraksi PDF (sama dengan yang dipakai chatbot). -->
            <form
                class="mt-8 flex flex-wrap items-center gap-2"
                @submit.prevent="cariKata"
            >
                <input
                    v-model="kata"
                    type="search"
                    placeholder="Cari kata di dalam dokumen ini…"
                    class="input w-full max-w-md"
                    aria-label="Cari kata di dalam dokumen"
                />
                <button type="submit" class="btn-ghost btn-sm" :disabled="mencari">
                    {{ mencari ? 'Mencari…' : 'Cari' }}
                </button>
                <button
                    v-if="hasil || galat"
                    type="button"
                    class="link-quiet text-body-sm"
                    @click="bersihkan"
                >
                    Bersihkan
                </button>
            </form>

            <p v-if="galat" class="mt-3 text-body-sm text-red-600">{{ galat }}</p>

            <div
                v-if="hasil"
                class="mt-4 rounded-card border border-slate-200 bg-white p-5 shadow-soft"
            >
                <p class="text-body-sm text-slate-500">
                    <template v-if="hasil.total">
                        Ditemukan {{ hasil.total }} potongan teks yang memuat
                        "{{ hasil.q }}".
                    </template>
                    <template v-else>
                        Kata "{{ hasil.q }}" tidak ditemukan di dokumen ini.
                    </template>
                </p>

                <ul v-if="hasil.results.length" class="mt-4 max-h-[420px] space-y-3 overflow-y-auto pr-2">
                    <li
                        v-for="item in hasil.results"
                        :key="item.chunk_index"
                        class="rounded-lg border border-slate-100 bg-slate-50 p-3 text-body-sm text-slate-700"
                    >
                        <p class="eyebrow mb-1">Bagian {{ item.chunk_index + 1 }}</p>
                        <p class="whitespace-pre-line">
                            <template
                                v-for="(part, i) in potonganTeks(item.content, hasil.q)"
                                :key="i"
                            >
                                <mark
                                    v-if="part.cocok"
                                    class="rounded bg-amber-200 px-0.5 text-slate-900"
                                    >{{ part.teks }}</mark
                                ><template v-else>{{ part.teks }}</template>
                            </template>
                        </p>
                    </li>
                </ul>
                <p
                    v-if="hasil.total > hasil.results.length"
                    class="mt-3 text-caption text-slate-500"
                >
                    Menampilkan {{ hasil.results.length }} dari {{ hasil.total }} potongan.
                </p>
            </div>

            <!-- PDF pratinjau. Peramban yang tidak bisa menampilkannya tetap punya tombol unduh/buka di atas. -->
            <iframe
                v-if="regulation.file_url"
                :src="regulation.file_url"
                :title="`Pratinjau PDF: ${regulation.title}`"
                class="mt-8 h-[80vh] min-h-[480px] w-full rounded-card border border-slate-200 bg-white shadow-soft"
            />

            <div class="mt-12 rounded-card border border-slate-100 bg-white p-6 shadow-soft">
                <p class="eyebrow">Catatan</p>
                <p class="mt-3 text-body-sm text-slate-500">
                    Dokumen ini dipakai chatbot sebagai rujukan jawaban. Isinya
                    informasi umum, bukan nasihat hukum untuk kasus tertentu.
                    Konsultasikan dokumen Anda ke advokat berlisensi.
                </p>
            </div>
        </article>
    </PublicLayout>
</template>
