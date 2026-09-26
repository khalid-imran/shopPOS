<script setup>
import Icon from './Icon.vue';

defineProps({ title: { type: String, required: true }, subtitle: { type: String, default: '' }, back: { type: [String, Object], default: null } });
</script>

<template>
    <div class="flex flex-wrap items-center gap-3 pb-4">
        <RouterLink v-if="back" :to="back" class="btn-icon -ml-2" aria-label="Back"><Icon name="chevron-left" /></RouterLink>
        <div class="min-w-0 flex-1">
            <h1 class="truncate text-xl font-semibold text-slate-900 sm:text-2xl">{{ title }}</h1>
            <p v-if="subtitle" class="truncate text-sm text-slate-500">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
