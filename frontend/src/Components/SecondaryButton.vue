<!-- ============================================================
     File   : frontend/src/Components/SecondaryButton.vue
     Peran  : Tombol aksi sekunder.
     Alur   : Komponen UI dasar.
     ============================================================ -->

<script setup>
defineProps({
    type: {
        type: String,
        default: 'button',
    },
});
</script>

<template>
    <button :type="type" class="btn-ghost">
        <slot />
    </button>
</template>
