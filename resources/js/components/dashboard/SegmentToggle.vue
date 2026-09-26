<script setup>
/** Small two/three-way segmented switch used on chart cards. */
defineProps({
    modelValue: { type: String, required: true },
    options: { type: Array, required: true }, // [{ value, label }]
    label: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <div class="inline-flex shrink-0 rounded-lg bg-slate-100 p-0.5" role="radiogroup" :aria-label="label || undefined">
        <button
            v-for="o in options"
            :key="o.value"
            type="button"
            role="radio"
            :aria-checked="modelValue === o.value"
            class="min-h-9 rounded-md px-3 text-xs font-medium transition"
            :class="modelValue === o.value ? 'bg-white text-brand-800 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
            @click="emit('update:modelValue', o.value)"
        >
            {{ o.label }}
        </button>
    </div>
</template>
