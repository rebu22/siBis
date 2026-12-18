<!-- ============================================================
     File   : frontend/src/Pages/Error.vue
     Peran  : Halaman galat yang konsisten dengan tema aplikasi.
     Alur   : Penanganan error UI.
     ============================================================ -->

<script setup>
import { Head, Link } from '@inertiajs/vue3';

// data kiriman dari backend pas ada galat: kode status, judul, sama petunjuk singkat buat user (Inertia props) //
defineProps({
    status: { type: Number, default: 500 },
    title: { type: String, default: 'Terjadi gangguan' },
    hint: { type: String, default: 'Coba lagi sebentar lagi.' },
});
</script>

<template>
    <Head :title="`${status} - siBis`" />

    <!-- halaman galat sebagai halaman Inertia biasa (bukan modal iframe) biar tombol baliknya beneran bisa diklik -->
    <div class="flex min-h-screen items-center justify-center bg-slate-50 px-6 py-10">
        <main class="w-full max-w-[520px] rounded-card border border-slate-100 bg-white p-10 shadow-soft">
            <p class="eyebrow">Galat</p>
            <p class="gradient-text mt-4 text-[72px] font-extrabold leading-none">
                {{ status }}
            </p>
            <h1 class="mt-3 text-sub font-bold text-slate-900">{{ title }}</h1>
            <p class="mt-3 text-body text-slate-500">{{ hint }}</p>

            <div class="mt-7 flex flex-wrap items-center gap-4">
                <Link href="/" class="btn-primary">Kembali ke beranda</Link>
                <Link :href="route('consultation.index')" class="link-quiet text-body-sm">
                    Ke halaman konsultasi
                </Link>
            </div>
        </main>
    </div>
</template>
