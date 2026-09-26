<script setup>
import Icon from '@/components/Icon.vue';

/** Frame for a dashboard chart: title row (+ optional toggle), fixed-height body, skeleton and empty state. */
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    loading: Boolean,
    empty: Boolean,
    emptyText: { type: String, default: '' },
    emptyHint: { type: String, default: '' },
    height: { type: String, default: 'h-64' }, // tailwind height class for the plot area
});
</script>

<template>
    <section class="card flex min-w-0 flex-col p-4 sm:p-5">
        <div class="mb-3 flex flex-wrap items-start gap-x-3 gap-y-2">
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-semibold text-slate-900">{{ title }}</h2>
                <p v-if="subtitle && !loading" class="num truncate text-xs text-slate-500">{{ subtitle }}</p>
            </div>
            <slot name="actions" />
        </div>

        <div v-if="loading" class="relative w-full animate-pulse overflow-hidden rounded-lg bg-slate-100" :class="height"></div>
        <div v-else-if="empty" class="flex w-full flex-col items-center justify-center rounded-lg bg-slate-50 px-6 text-center" :class="height">
            <span class="mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-white text-slate-400 shadow-sm"><Icon name="chart" /></span>
            <p class="text-sm font-medium text-slate-600">{{ emptyText }}</p>
            <p v-if="emptyHint" class="mt-0.5 text-xs text-slate-400">{{ emptyHint }}</p>
        </div>
        <slot v-else />
    </section>
</template>
