<!-- ============================================================
     File   : frontend/src/Layouts/PublicLayout.vue
     Peran  : Layout halaman publik dan konsultasi.
     Alur   : Navigasi publik/user + footer adaptif.
     ============================================================ -->

<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import SiteFooter from '@/Components/SiteFooter.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const menuOpen = ref(false);

watch(
    () => page.url,
    () => {
        menuOpen.value = false;
    },
);
</script>

<template>
    <div class="relative min-h-screen overflow-x-hidden bg-slate-50 text-slate-900">
        <Head>
            <meta
                name="description"
                content="siBis: konsultasi hukum bisnis berbasis AI dengan rujukan regulasi resmi untuk pelaku usaha di Indonesia."
            />
        </Head>

        <!-- Top bar tunggal: logo kiri, menu tengah, CTA kanan -->
        <header
            class="sticky top-0 z-30 border-b border-slate-200 bg-white/80 backdrop-blur-md"
            @keydown.escape.window="menuOpen = false"
        >
            <div
                class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-6 sm:py-4"
            >
                <Link href="/" class="flex items-baseline gap-2">
                    <span class="gradient-text text-sub-sm font-extrabold tracking-tight"
                        >siBis</span
                    >
                    <span class="hidden text-caption font-semibold text-slate-500 sm:inline"
                        >Hukum bisnis</span
                    >
                </Link>

                <nav class="hidden items-center gap-6 lg:flex" aria-label="Navigasi utama">
                    <Link
                        :href="route('consultation.index')"
                        :class="route().current('consultation.*') ? 'nav-link-active' : 'nav-link'"
                        >Konsultasi</Link
                    >
                    <Link
                        :href="route('history.index')"
                        :class="route().current('history.*') ? 'nav-link-active' : 'nav-link'"
                        >Riwayat</Link
                    >
                    <Link
                        href="/kebijakan"
                        :class="route().current('regulations.*') ? 'nav-link-active' : 'nav-link'"
                        >Kebijakan</Link
                    >
                    <Link
                        :href="route('premium.index')"
                        :class="route().current('premium.*') ? 'nav-link-active' : 'nav-link'"
                        >Premium</Link
                    >
                    <Link
                        v-if="user?.role !== 'admin'"
                        :href="route('contact.create')"
                        :class="route().current('contact.*') ? 'nav-link-active' : 'nav-link'"
                        >Bantuan</Link
                    >
                    <Link
                        v-if="user?.role === 'admin'"
                        :href="route('admin.dashboard')"
                        :class="route().current('admin.*') ? 'nav-link-active' : 'nav-link'"
                        >Admin</Link
                    >
                </nav>

                <div class="hidden items-center gap-4 lg:flex">
                    <template v-if="user">
                        <span class="text-body-sm font-medium text-slate-500">{{
                            user.name
                        }}</span>
                        <Link :href="route('profile.edit')" class="nav-link">Profil</Link>
                        <Link
                            :href="route('logout')"
                            method="post"
                            as="button"
                            class="btn-ghost btn-sm"
                            >Keluar</Link
                        >
                    </template>
                    <template v-else>
                        <Link :href="route('login')" class="nav-link">Masuk</Link>
                        <Link :href="route('register')" class="btn-primary btn-sm"
                            >Daftar gratis</Link
                        >
                    </template>
                </div>

                <button
                    type="button"
                    class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200 text-slate-600 transition-colors hover:bg-slate-50 lg:hidden"
                    :aria-expanded="menuOpen"
                    aria-controls="mobile-menu"
                    :aria-label="menuOpen ? 'Tutup menu' : 'Buka menu'"
                    @click="menuOpen = !menuOpen"
                >
                    <svg
                        v-if="!menuOpen"
                        class="h-5 w-5"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <path d="M4 7h16M4 12h16M4 17h16" />
                    </svg>
                    <svg
                        v-else
                        class="h-5 w-5"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        aria-hidden="true"
                    >
                        <path d="m6 6 12 12M18 6 6 18" />
                    </svg>
                </button>
            </div>

            <div
                v-if="menuOpen"
                id="mobile-menu"
                class="border-t border-slate-200 bg-white lg:hidden"
            >
                <div class="mx-auto max-w-7xl px-4 py-4 sm:px-6">
                    <nav class="grid gap-1" aria-label="Navigasi seluler">
                        <Link
                            :href="route('consultation.index')"
                            class="mobile-nav-link"
                            :class="route().current('consultation.*') ? 'mobile-nav-link-active' : ''"
                            >Konsultasi</Link
                        >
                        <Link
                            :href="route('history.index')"
                            class="mobile-nav-link"
                            :class="route().current('history.*') ? 'mobile-nav-link-active' : ''"
                            >Riwayat</Link
                        >
                        <Link
                            href="/kebijakan"
                            class="mobile-nav-link"
                            :class="route().current('regulations.*') ? 'mobile-nav-link-active' : ''"
                            >Kebijakan</Link
                        >
                        <Link
                            :href="route('premium.index')"
                            class="mobile-nav-link"
                            :class="route().current('premium.*') ? 'mobile-nav-link-active' : ''"
                            >Premium</Link
                        >
                        <Link
                            v-if="user?.role !== 'admin'"
                            :href="route('contact.create')"
                            class="mobile-nav-link"
                            :class="route().current('contact.*') ? 'mobile-nav-link-active' : ''"
                            >Bantuan</Link
                        >
                        <Link
                            v-if="user?.role === 'admin'"
                            :href="route('admin.dashboard')"
                            class="mobile-nav-link"
                            :class="route().current('admin.*') ? 'mobile-nav-link-active' : ''"
                            >Admin</Link
                        >
                    </nav>

                    <div class="mt-4 border-t border-slate-200 pt-4">
                        <template v-if="user">
                            <p class="px-3 text-caption text-slate-500">
                                Masuk sebagai <span class="font-semibold text-slate-700">{{ user.name }}</span>
                            </p>
                            <div class="mt-2 grid gap-1">
                                <Link :href="route('profile.edit')" class="mobile-nav-link"
                                    >Profil</Link
                                >
                                <Link
                                    :href="route('logout')"
                                    method="post"
                                    as="button"
                                    class="mobile-nav-link text-left"
                                    >Keluar</Link
                                >
                            </div>
                        </template>
                        <template v-else>
                            <div class="grid gap-2">
                                <Link :href="route('login')" class="mobile-nav-link"
                                    >Masuk</Link
                                >
                                <Link :href="route('register')" class="btn-primary w-full"
                                    >Daftar gratis</Link
                                >
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </header>

        <div
            v-if="page.props.flash?.error || page.props.flash?.success"
            class="mx-auto max-w-7xl px-4 pt-6 sm:px-6"
            role="status"
        >
            <div
                class="flex items-start gap-3 rounded-card border px-5 py-4 shadow-soft"
                :class="
                    page.props.flash?.error
                        ? 'border-red-200 bg-red-50'
                        : 'border-emerald-200 bg-emerald-50'
                "
            >
                <span
                    class="mt-1 h-2 w-2 shrink-0 rounded-full"
                    :class="page.props.flash?.error ? 'bg-red-600' : 'bg-emerald-500'"
                    aria-hidden="true"
                />
                <div>
                    <p
                        class="text-caption font-semibold uppercase tracking-eyebrow"
                        :class="page.props.flash?.error ? 'text-red-600' : 'text-emerald-700'"
                    >
                        {{ page.props.flash?.error ? 'Perhatian' : 'Tersimpan' }}
                    </p>
                    <p class="mt-1 text-body-sm text-slate-700">
                        {{ page.props.flash?.error ?? page.props.flash?.success }}
                    </p>
                </div>
            </div>
        </div>

        <header
            v-if="$slots.header"
            class="relative overflow-hidden border-b border-slate-200 bg-white"
        >
            <!-- Blob atmosfer: memberi kedalaman tanpa mengganggu keterbacaan. -->
            <div
                class="orb -left-24 -top-32 h-[400px] w-[400px] bg-indigo-200 opacity-40"
                aria-hidden="true"
            />
            <div
                class="orb -right-24 -top-40 h-[500px] w-[500px] bg-violet-200 opacity-30"
                aria-hidden="true"
            />
            <div class="relative mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-12">
                <slot name="header" />
            </div>
        </header>

        <main>
            <slot />
        </main>

        <SiteFooter />

        <!-- Ikon chatbot kanan-bawah (wajib SRS 3.1) -->
        <Link
            v-if="!route().current('consultation.*') && !route().current('premium.*')"
            :href="route('consultation.index')"
            class="btn-primary fixed bottom-5 right-4 z-40 min-h-[48px] shadow-button sm:bottom-6 sm:right-6"
            aria-label="Buka konsultasi AI"
        >
            <svg
                class="h-5 w-5"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M8 10h8M8 14h5m-9 6V6a2 2 0 012-2h12a2 2 0 012 2v9a2 2 0 01-2 2H7l-3 3z" />
            </svg>
            Tanya AI
        </Link>
    </div>
</template>
