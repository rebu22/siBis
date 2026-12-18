<!-- ============================================================
     File   : frontend/src/Pages/Auth/VerifyEmail.vue
     Peran  : Halaman verifikasi email dengan kode OTP.
     Alur   : Registrasi + verifikasi email OTP.
     ============================================================ -->

<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    email: { type: String, default: '' },
    status: { type: String, default: '' },
});

const form = useForm({ code: '' });
const mengirimUlang = ref(false);

function verifikasi() {
    form.post(route('verification.verify'), {
        preserveScroll: true,
        onError: () => form.reset('code'),
    });
}

function kirimUlang() {
    if (mengirimUlang.value) return;

    mengirimUlang.value = true;
    router.post(route('verification.send'), {}, {
        preserveScroll: true,
        onFinish: () => (mengirimUlang.value = false),
    });
}
</script>

<template>
    <GuestLayout>
        <Head title="Verifikasi email" />

        <p class="eyebrow">Verifikasi</p>
        <h1 class="mt-2 text-sub font-bold text-slate-900">Masukkan kode 6 digit</h1>

        <p class="mt-3 max-w-xl text-body-sm text-slate-600">
            Kode verifikasi sudah dikirim ke
            <span class="font-semibold text-slate-900">{{ email }}</span
            >. Masukkan 6 angka dari email tersebut untuk mengaktifkan akun.
        </p>

        <div
            v-if="status"
            class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-body-sm text-emerald-700"
            role="status"
        >
            {{ status }}
        </div>

        <form class="mt-6 space-y-5" @submit.prevent="verifikasi">
            <div>
                <InputLabel for="code" value="Kode verifikasi" />

                <TextInput
                    id="code"
                    v-model="form.code"
                    type="text"
                    inputmode="numeric"
                    pattern="[0-9]*"
                    maxlength="6"
                    autocomplete="one-time-code"
                    placeholder="000000"
                    class="mt-2 block w-full text-center text-h-sm font-bold tracking-[0.5em] tabular-nums"
                    required
                    autofocus
                />

                <InputError class="mt-2" :message="form.errors.code" />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <button
                    type="button"
                    class="link-quiet inline-flex min-h-[44px] items-center text-body-sm disabled:opacity-50"
                    :disabled="mengirimUlang"
                    @click="kirimUlang"
                >
                    {{ mengirimUlang ? 'Mengirim ulang...' : 'Kirim ulang kode' }}
                </button>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="link-quiet inline-flex min-h-[44px] items-center text-body-sm"
                    >Keluar</Link
                >
            </div>

            <PrimaryButton
                class="w-full justify-center"
                :class="{ 'opacity-25': form.processing }"
                :disabled="form.processing"
            >
                {{ form.processing ? 'Memeriksa...' : 'Verifikasi akun' }}
            </PrimaryButton>
        </form>

        <p class="mt-5 text-caption text-slate-500">
            Kode berlaku 5 menit. Jika email belum masuk, periksa folder spam atau kirim ulang
            kode.
        </p>
    </GuestLayout>
</template>
