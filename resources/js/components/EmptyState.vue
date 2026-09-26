<script setup>
import Icon from './Icon.vue';

defineProps({ icon: { type: String, default: 'box' }, title: { type: String, required: true }, body: { type: String, default: '' } });
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
        <div class="mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-400">
            <Icon :name="icon" :size="28" />
        </div>
        <h3 class="font-semibold text-slate-700">{{ title }}</h3>
        <p v-if="body" class="mt-1 max-w-sm text-sm text-slate-500">{{ body }}</p>
        <div v-if="$slots.default" class="mt-4"><slot /></div>
    </div>
</template>
