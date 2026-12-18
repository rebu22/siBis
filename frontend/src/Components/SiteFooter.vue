<!-- ============================================================
     File   : frontend/src/Components/SiteFooter.vue
     Peran  : Footer adaptif yang menampilkan tautan dan kontak sesuai peran pengguna.
     Alur   : Footer adaptif: pengunjung/user/admin; kontak email dan nomor admin.
     ============================================================ -->

<script setup>
// [Footer adaptif] tautan dan kontak menyesuaikan peran pengunjung, pengguna, atau admin.
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const isAdmin = computed(() => page.props.auth.user?.role === 'admin');
</script>

<template>
    <footer class="mt-16 border-t border-slate-200 bg-white sm:mt-24">
        <div
            class="mx-auto grid max-w-7xl gap-10 px-4 py-16 sm:px-6 lg:py-24"
            :class="isAdmin ? 'sm:grid-cols-3' : 'sm:grid-cols-2 lg:grid-cols-4'"
        >
            <div>
                <p class="gradient-text text-sub-sm font-extrabold">siBis</p>
                <p class="mt-4 max-w-xs text-body-sm text-slate-500">
                    Informasi edukasi awal, bukan nasihat mengikat. Konsultasikan ke advokat
                    berlisensi.
                </p>
                <p class="mt-4 max-w-xs text-caption text-slate-500">
                    Data percakapan diperlakukan sebagai data pribadi (UU No. 27 Tahun 2022).
                </p>
            </div>

            <div>
                <p class="text-body-sm font-semibold text-slate-900">Navigasi</p>
                <ul class="mt-4 space-y-3">
                    <li>
                        <Link :href="route('consultation.index')" class="footer-link"
                            >Konsultasi</Link
                        >
                    </li>
                    <li>
                        <Link :href="route('history.index')" class="footer-link"
                            >Riwayat</Link
                        >
                    </li>
                    <li>
                        <Link href="/kebijakan" class="footer-link">Kebijakan</Link>
                    </li>
                    <li>
                        <Link :href="route('premium.index')" class="footer-link"
                            >Premium</Link
                        >
                    </li>
                    <li v-if="!isAdmin">
                        <Link :href="route('contact.create')" class="footer-link"
                            >Bantuan</Link
                        >
                    </li>
                </ul>
            </div>

            <div v-if="!isAdmin">
                <p class="text-body-sm font-semibold text-slate-900">Jika ada kendala</p>
                <ul class="mt-4 space-y-3">
                    <li>
                        <Link :href="route('bug.create')" class="footer-link"
                            >Lapor bug</Link
                        >
                    </li>
                    <li>
                        <Link :href="route('contact.create')" class="footer-link"
                            >Hubungi admin</Link
                        >
                    </li>
                </ul>
            </div>

            <div>
                <p class="text-body-sm font-semibold text-slate-900">Kontak</p>
                <ul class="mt-4 space-y-3 text-body-sm text-slate-500">
                    <li>
                        <a href="mailto:pasyapahlev129@gmail.com" class="footer-link"
                            >pasyapahlev129@gmail.com</a
                        >
                    </li>
                    <li>
                        <a href="tel:082253044857" class="footer-link">082253044857</a>
                    </li>
                </ul>
            </div>
        </div>

        <div class="mx-auto max-w-7xl border-t border-slate-200 px-4 py-6 sm:px-6">
            <p class="text-caption text-slate-500">
                © {{ new Date().getFullYear() }} siBis. Sistem Informasi Konsultasi Hukum Bisnis
                Berbasis AI.
            </p>
        </div>
    </footer>
</template>
