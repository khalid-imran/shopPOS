<script setup>
/** A full-width, touch-friendly on/off switch row. */
defineProps({
    modelValue: Boolean,
    label: { type: String, required: true },
    hint: { type: String, default: '' },
    disabled: Boolean,
});
const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <button
        type="button"
        role="switch"
        :aria-checked="modelValue"
        :disabled="disabled"
        class="flex min-h-12 w-full items-center gap-3 rounded-lg px-1 py-2 text-left transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-brand-600/40 focus-visible:outline-none disabled:opacity-60"
        @click="emit('update:modelValue', !modelValue)"
    >
        <span class="min-w-0 flex-1">
            <span class="block text-sm font-medium text-slate-800">{{ label }}</span>
            <span v-if="hint" class="block text-xs text-slate-500">{{ hint }}</span>
        </span>
        <span class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition" :class="modelValue ? 'bg-brand-600' : 'bg-slate-300'">
            <span class="absolute left-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform" :class="modelValue ? 'translate-x-5' : 'translate-x-0'"></span>
        </span>
    </button>
</template>
