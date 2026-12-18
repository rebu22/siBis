<!-- ============================================================
     File   : frontend/src/Components/InputLabel.vue
     Peran  : Label untuk field input.
     Alur   : Komponen UI dasar.
     ============================================================ -->

<script setup>
defineProps({
    value: {
        type: String,
    },
});
</script>

<template>
    <label class="block text-body-sm font-semibold text-slate-700">
        <span v-if="value">{{ value }}</span>
        <span v-else><slot /></span>
    </label>
</template>
