<!-- ============================================================
     File   : frontend/src/Components/TextInput.vue
     Peran  : Komponen input teks dengan auto-focus opsional.
     Alur   : Komponen UI dasar.
     ============================================================ -->

<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    type: String,
    required: true,
});

const input = ref(null);

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <input class="input" v-model="model" ref="input" />
</template>
