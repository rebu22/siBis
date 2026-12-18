<!-- ============================================================
     File   : frontend/src/Pages/Consultation/Index.vue
     Peran  : Halaman konsultasi AI: kirim pertanyaan, tampilkan jawaban/sumber/penolakan, rating, dan laporan.
     Alur   : AI: penyesuaian jawaban di sini (tampilan jawaban, referensi, dan mode tamu/akun).
     ============================================================ -->

<script setup>
// [AI: penyesuaian jawaban di sini] tampilan jawaban, sumber referensi, penolakan di luar cakupan, rating, dan laporan.
import PublicLayout from '@/Layouts/PublicLayout.vue';
import InputError from '@/Components/InputError.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps({
    messages: { type: Array, default: () => [] },
    quota: { type: Object, required: true },
    session: { type: Object, default: null },
});

const form = useForm({ question: '', session_id: props.session?.id ?? null });
const scroller = ref(null);
const pendingQuestion = ref('');
const creatingSession = ref(false);

const REASONS = [
    ['salah_pasal', 'Menyebut pasal yang salah'],
    ['tidak_relevan', 'Tidak relevan dengan pertanyaan'],
    ['tidak_ada_sumber', 'Tidak ada rujukan sumber'],
    ['usang', 'Rujukan sudah usang'],
    ['lainnya', 'Lainnya'],
];

const openReport = ref(null);
const report = useForm({ reason: 'salah_pasal', note: '' });

// Pertanyaan langsung tampil di kotak chat agar pengguna tahu pesannya sudah terkirim.
const displayMessages = computed(() => {
    if (!pendingQuestion.value) return props.messages;

    return [
        ...props.messages,
        {
            id: 'pending-question',
            role: 'user',
            body: pendingQuestion.value,
            sources: [],
            degraded: false,
            optimistic: true,
            my_score: null,
        },
    ];
});

// Gulir kotak chat saja, bukan halaman: kolom tanya tetap terlihat tanpa scroll.
const scrollDown = () =>
    nextTick(() => {
        if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
    });

watch(
    () => props.session?.id,
    (id) => {
        form.session_id = id ?? null;
    },
);
watch(() => props.messages.length, scrollDown);

function send() {
    if (form.processing || props.quota.remaining < 1) return;

    const question = form.question.trim();
    if (question.length < 3) return;

    form.question = question;
    form.session_id = props.session?.id ?? null;
    pendingQuestion.value = question;
    scrollDown();

    form.post(route('consultation.ask'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('question');
            pendingQuestion.value = '';
            scrollDown();
        },
        onError: () => {
            pendingQuestion.value = '';
        },
        onFinish: () => {
            pendingQuestion.value = '';
        },
    });
}

function newSession() {
    if (creatingSession.value || form.processing) return;

    creatingSession.value = true;
    router.post(
        route('consultation.new'),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                creatingSession.value = false;
            },
        },
    );
}

function rate(messageId, score) {
    router.post(route('answers.rate', messageId), { score }, { preserveScroll: true });
}

function sendReport(messageId) {
    report.post(route('answers.report', messageId), {
        preserveScroll: true,
        onSuccess: () => {
            report.reset('note');
            openReport.value = null;
        },
    });
}

scrollDown();
</script>

<template>
    <PublicLayout>
        <Head title="Konsultasi Hukum Bisnis" />

        <template #header>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="eyebrow">Konsultasi</p>
                    <h1 class="mt-3 text-h-sm font-bold text-slate-900">
                        Tanya hukum bisnis Anda
                    </h1>
                    <p class="mt-2 text-body-sm text-slate-500">
                        Jawaban bersifat edukasi awal, bukan nasihat mengikat.
                    </p>
                    <p v-if="quota.plan === 'tamu'" class="mt-2 text-caption text-slate-500">
                        Mode tamu: kuota 5 pertanyaan/hari, riwayat tersimpan 30 hari di
                        browser ini. Setelah
                        <Link :href="route('register')" class="link-quiet">daftar gratis</Link>,
                        percakapan baru tersimpan di akun.
                    </p>
                </div>

                <div class="flex flex-col items-start gap-3 sm:items-end">
                    <p class="text-caption text-slate-500">
                        Kuota hari ini:
                        <span class="font-semibold text-slate-900">{{ quota.remaining }}</span>
                        / {{ quota.limit }} · paket {{ quota.plan }}
                    </p>
                    <button
                        type="button"
                        class="btn-ghost btn-sm min-h-[44px]"
                        :disabled="creatingSession || form.processing"
                        @click="newSession"
                    >
                        {{ creatingSession ? 'Menyiapkan sesi...' : 'Sesi baru' }}
                    </button>
                </div>
            </div>
        </template>

        <div class="mx-auto max-w-[880px] px-4 py-8 sm:px-6 sm:py-10">
            <!-- Satu kotak berbingkai: daftar pesan menggulir di dalamnya, kolom tanya menetap di bawah. -->
            <div
                class="flex flex-col overflow-hidden rounded-card border border-slate-200 bg-white shadow-soft"
            >
                <div
                    v-if="session"
                    class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 sm:px-7"
                >
                    <p class="text-caption text-slate-500">Sesi aktif</p>
                    <p class="truncate text-body-sm font-semibold text-slate-700">
                        {{ session.title || 'Percakapan baru' }}
                    </p>
                </div>

                <div
                    ref="scroller"
                    class="flex-1 space-y-6 p-5 sm:max-h-[60vh] sm:overflow-y-auto sm:overscroll-contain sm:p-7"
                >
                    <p
                        v-if="!displayMessages.length"
                        class="rounded-card border border-slate-100 bg-slate-50 p-8 text-body-sm text-slate-500"
                    >
                        {{
                            session
                                ? 'Sesi baru siap. Tulis pertanyaan pertama untuk topik ini.'
                                : 'Belum ada percakapan. Tulis pertanyaan pertama Anda, misalnya “Apa syarat sah perjanjian kerja sama usaha?” atau “Dokumen apa yang disiapkan untuk mendirikan PT Perorangan?”.'
                        }}
                    </p>

                    <ol class="space-y-6">
                        <li
                            v-for="message in displayMessages"
                            :key="message.id"
                            :class="message.role === 'user' ? 'flex justify-end' : 'flex'"
                        >
                            <div class="w-full max-w-[88%]">
                                <div
                                    class="rounded-card px-5 py-4"
                                    :class="
                                        message.role === 'user'
                                            ? 'bg-gradient-to-r from-indigo-600 to-violet-600 shadow-button'
                                            : message.degraded
                                              ? 'border border-slate-300 bg-white shadow-soft'
                                              : 'border border-slate-200 bg-white shadow-soft'
                                    "
                                >
                                    <!-- Teks AI dirender sebagai teks, bukan HTML. -->
                                    <p
                                        class="whitespace-pre-line text-body-sm"
                                        :class="
                                            message.role === 'user'
                                                ? 'text-white'
                                                : 'text-slate-900'
                                        "
                                    >
                                        {{ message.body }}
                                    </p>
                                </div>

                                <p
                                    v-if="message.optimistic"
                                    class="mt-1.5 text-right text-caption text-slate-500"
                                >
                                    Terkirim ke AI
                                </p>

                                <div
                                    v-if="message.role === 'assistant' && message.sources.length"
                                    class="mt-3 rounded-card border border-slate-100 bg-slate-50 p-5"
                                >
                                    <p class="eyebrow">Referensi</p>
                                    <ol class="mt-3 grid gap-3 sm:grid-cols-2">
                                        <li
                                            v-for="(source, index) in message.sources"
                                            :key="`${source.url}-${index}`"
                                            class="rounded-lg border border-slate-200 bg-white p-3 text-caption text-slate-500"
                                        >
                                            <p class="font-medium text-slate-700">
                                                [{{ index + 1 }}] {{ source.title }}
                                            </p>
                                            <p
                                                v-if="source.snippet"
                                                class="line-clamp-3 mt-1 leading-relaxed"
                                            >
                                                {{ source.snippet }}
                                            </p>
                                            <a
                                                v-if="source.url"
                                                :href="source.url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="link-quiet mt-2 inline-flex min-h-[32px] items-center text-caption"
                                                >Buka regulasi</a
                                            >
                                        </li>
                                    </ol>
                                </div>

                                <p
                                    v-if="message.role === 'assistant'"
                                    class="mt-3 text-caption text-slate-500"
                                >
                                    Informasi edukasi awal, bukan nasihat mengikat.
                                </p>

                                <div
                                    v-if="message.role === 'assistant' && message.degraded"
                                    class="mt-3 text-caption text-slate-700"
                                >
                                    Jawaban cadangan saat layanan AI tidak tersedia. Kuota
                                    Anda tidak dipotong.
                                </div>

                                <div
                                    v-if="message.role === 'assistant' && !message.degraded"
                                    class="mt-3 flex flex-wrap items-center gap-3"
                                >
                                    <span class="text-caption text-slate-500"
                                        >Seberapa membantu?</span
                                    >
                                    <div class="flex gap-1">
                                        <button
                                            v-for="score in 5"
                                            :key="score"
                                            type="button"
                                            :aria-label="`Nilai ${score} dari 5`"
                                            class="btn-sm h-11 w-11"
                                            :class="
                                                message.my_score === score
                                                    ? 'btn-primary'
                                                    : 'btn-ghost'
                                            "
                                            @click="rate(message.id, score)"
                                        >
                                            {{ score }}
                                        </button>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn-quiet min-h-[44px] text-caption"
                                        @click="
                                            openReport =
                                                openReport === message.id ? null : message.id
                                        "
                                    >
                                        Laporkan jawaban
                                    </button>
                                </div>

                                <form
                                    v-if="openReport === message.id"
                                    class="mt-3 space-y-3 rounded-card border border-slate-200 bg-white p-5 shadow-soft"
                                    @submit.prevent="sendReport(message.id)"
                                >
                                    <label class="eyebrow" :for="`reason-${message.id}`">
                                        Alasan laporan
                                    </label>
                                    <select
                                        :id="`reason-${message.id}`"
                                        v-model="report.reason"
                                        class="input"
                                    >
                                        <option
                                            v-for="[value, label] in REASONS"
                                            :key="value"
                                            :value="value"
                                        >
                                            {{ label }}
                                        </option>
                                    </select>
                                    <textarea
                                        v-model="report.note"
                                        rows="2"
                                        maxlength="500"
                                        placeholder="Catatan tambahan (opsional)"
                                        class="input"
                                    />
                                    <InputError
                                        :message="report.errors.reason || report.errors.note"
                                    />
                                    <button
                                        type="submit"
                                        class="btn-primary btn-sm"
                                        :disabled="report.processing"
                                    >
                                        Kirim laporan
                                    </button>
                                </form>
                            </div>
                        </li>

                        <li
                            v-if="form.processing && pendingQuestion"
                            class="flex"
                            role="status"
                            aria-live="polite"
                        >
                            <div class="w-full max-w-[88%]">
                                <div
                                    class="rounded-card border border-slate-200 bg-white px-5 py-4 shadow-soft"
                                >
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="inline-flex h-2.5 w-2.5 rounded-full bg-indigo-500 motion-safe:animate-pulse"
                                            aria-hidden="true"
                                        />
                                        <p class="text-body-sm font-medium text-slate-700">
                                            AI sedang menyusun jawaban...
                                        </p>
                                    </div>
                                    <p class="mt-1.5 text-caption text-slate-500">
                                        Pertanyaan Anda sudah diterima. Jawaban lengkap muncul
                                        di sini setelah selesai diproses.
                                    </p>
                                </div>
                            </div>
                        </li>
                    </ol>
                </div>

                <form
                    class="shrink-0 border-t border-slate-200 bg-slate-50/60 p-5 sm:p-6"
                    @submit.prevent="send"
                >
                    <label for="question" class="eyebrow">Pertanyaan Anda</label>
                    <textarea
                        id="question"
                        v-model="form.question"
                        rows="2"
                        maxlength="1000"
                        required
                        :disabled="quota.remaining < 1 || form.processing"
                        class="input mt-3"
                        placeholder="Tulis pertanyaan hukum bisnis Anda"
                        @keydown.enter.exact.prevent="send"
                    />
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-caption text-slate-500" :aria-live="form.processing ? 'polite' : 'off'">
                            <template v-if="form.processing">
                                Pertanyaan sudah terkirim ke AI. Menunggu jawaban...
                            </template>
                            <template v-else>
                                {{ form.question.length }}/1000 · Enter mengirim, Shift+Enter
                                baris baru
                            </template>
                        </p>
                        <button
                            type="submit"
                            class="btn-primary"
                            :disabled="form.processing || quota.remaining < 1"
                        >
                            {{ form.processing ? 'Menunggu jawaban...' : 'Kirim pertanyaan' }}
                        </button>
                    </div>
                    <InputError class="mt-3" :message="form.errors.question" />

                    <p v-if="quota.remaining < 1" class="mt-4 text-body-sm text-slate-700">
                        Kuota harian habis. Riwayat tetap bisa dibaca.
                        <Link :href="route('premium.index')" class="link-quiet"
                            >Paket Premium</Link
                        >
                        menaikkan kuota menjadi 100 pertanyaan per hari.
                    </p>
                </form>
            </div>
        </div>
    </PublicLayout>
</template>
