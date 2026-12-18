<!-- ============================================================
     File   : frontend/src/Components/Checkbox.vue
     Peran  : Komponen checkbox yang kompatibel dengan v-model.
     Alur   : Komponen UI dasar.
     ============================================================ -->

<script setup>
import { computed } from 'vue';

const emit = defineEmits(['update:checked']);

const props = defineProps({
    checked: {
        type: [Array, Boolean],
        required: true,
    },
    value: {
        default: null,
    },
});

const proxyChecked = computed({
    get() {
        return props.checked;
    },

    set(val) {
        emit('update:checked', val);
    },
});
</script>

<template>
    <!-- text-indigo-600 eksplisit: @tailwindcss/forms mewarnai centang lewat bg-current. -->
    <input
        type="checkbox"
        :value="value"
        v-model="proxyChecked"
        class="h-4 w-4 shrink-0 rounded border-slate-300 text-indigo-600 transition focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2"
    />
</template>
