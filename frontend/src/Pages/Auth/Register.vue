<!-- ============================================================
     File   : frontend/src/Pages/Auth/Register.vue
     Peran  : Halaman registrasi akun baru.
     Alur   : Registrasi + verifikasi email OTP.
     ============================================================ -->

<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

// kotak isian formulir daftar akun baru beserta info usaha user (Inertia form) //
const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    business_name: '',
    business_type: '',
    city: '',
});

// penanda buat nampilin atau nyembunyiin kata sandi dan ulangi kata sandi pas tombol Lihat diklik (password visibility toggle) //
const tampilSandi = ref(false);
const tampilKonfirmasi = ref(false);

// fungsi submit(): gunanya buat ngirim data pendaftaran akun ke backend pas tombol Daftar diklik, terus ngosongin kolom sandi lagi //
const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout wide>
        <Head title="Daftar" />

        <p class="eyebrow">Akun baru</p>
        <h1 class="mt-2 text-sub font-bold text-slate-900">Daftar</h1>
        <p class="mt-2 max-w-xl text-body-sm text-slate-500">
            Gratis 5 pertanyaan per hari. Email dipakai untuk verifikasi akun dan tidak dikirim
            ke model bahasa.
        </p>

        <form class="mt-6 space-y-6" @submit.prevent="submit">
            <section class="space-y-4">
                <div>
                    <h2 class="text-body-sm font-semibold text-slate-900">Data akun</h2>
                    <p class="mt-1 text-caption text-slate-500">
                        Gunakan email aktif agar tautan verifikasi bisa dibuka.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel for="name" value="Nama lengkap" />

                        <TextInput
                            id="name"
                            type="text"
                            class="mt-2 block w-full"
                            v-model="form.name"
                            required
                            autofocus
                            autocomplete="name"
                        />

                        <InputError class="mt-2" :message="form.errors.name" />
                    </div>

                    <div>
                        <InputLabel for="email" value="Email" />

                        <TextInput
                            id="email"
                            type="email"
                            class="mt-2 block w-full"
                            v-model="form.email"
                            required
                            autocomplete="username"
                        />

                        <InputError class="mt-2" :message="form.errors.email" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel for="password" value="Kata sandi" />

                        <div class="relative mt-2">
                            <TextInput
                                id="password"
                                :type="tampilSandi ? 'text' : 'password'"
                                class="block w-full pr-24"
                                v-model="form.password"
                                required
                                autocomplete="new-password"
                            />

                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-caption font-semibold text-slate-500 hover:text-indigo-600"
                                @click="tampilSandi = !tampilSandi"
                            >
                                {{ tampilSandi ? 'Sembunyikan' : 'Lihat' }}
                            </button>
                        </div>

                        <p class="mt-1 text-caption text-slate-500">Minimal 8 karakter.</p>
                        <InputError class="mt-2" :message="form.errors.password" />
                    </div>

                    <div>
                        <InputLabel for="password_confirmation" value="Ulangi kata sandi" />

                        <div class="relative mt-2">
                            <TextInput
                                id="password_confirmation"
                                :type="tampilKonfirmasi ? 'text' : 'password'"
                                class="block w-full pr-24"
                                v-model="form.password_confirmation"
                                required
                                autocomplete="new-password"
                            />

                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-caption font-semibold text-slate-500 hover:text-indigo-600"
                                @click="tampilKonfirmasi = !tampilKonfirmasi"
                            >
                                {{ tampilKonfirmasi ? 'Sembunyikan' : 'Lihat' }}
                            </button>
                        </div>

                        <InputError
                            class="mt-2"
                            :message="form.errors.password_confirmation"
                        />
                    </div>
                </div>
            </section>

            <section class="space-y-4 border-t border-slate-100 pt-6">
                <div>
                    <h2 class="text-body-sm font-semibold text-slate-900">Profil usaha</h2>
                    <p class="mt-1 text-caption text-slate-500">
                        Dipakai untuk menyesuaikan konteks jawaban. Tidak ikut dikirim ke model
                        bahasa.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <InputLabel for="business_name" value="Nama usaha" />

                        <TextInput
                            id="business_name"
                            type="text"
                            class="mt-2 block w-full"
                            v-model="form.business_name"
                            required
                            autocomplete="organization"
                        />

                        <InputError class="mt-2" :message="form.errors.business_name" />
                    </div>

                    <div>
                        <InputLabel for="business_type" value="Bidang usaha (opsional)" />

                        <TextInput
                            id="business_type"
                            type="text"
                            class="mt-2 block w-full"
                            v-model="form.business_type"
                        />

                        <InputError class="mt-2" :message="form.errors.business_type" />
                    </div>

                    <div>
                        <InputLabel for="city" value="Kota (opsional)" />

                        <TextInput
                            id="city"
                            type="text"
                            class="mt-2 block w-full"
                            v-model="form.city"
                        />

                        <InputError class="mt-2" :message="form.errors.city" />
                    </div>
                </div>
            </section>

            <div
                class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <Link
                    :href="route('login')"
                    class="link-quiet inline-flex min-h-[44px] items-center text-body-sm"
                >
                    Sudah punya akun?
                </Link>

                <PrimaryButton
                    class="w-full justify-center sm:w-auto"
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    Daftar
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
