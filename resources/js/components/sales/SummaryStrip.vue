<script setup>
/** Row of small stat tiles: [{ label, value, tone? }] */
defineProps({ items: { type: Array, required: true }, loading: Boolean });
</script>

<template>
    <div class="grid gap-3" :class="items.length >= 3 ? 'grid-cols-3' : 'grid-cols-2'">
        <div v-for="item in items" :key="item.label" class="card min-w-0 px-3 py-3 sm:px-4">
            <div class="truncate text-xs font-medium text-slate-500">{{ item.label }}</div>
            <div v-if="loading" class="mt-1.5 h-6 w-3/4 animate-pulse rounded bg-slate-200"></div>
            <div v-else class="num mt-0.5 truncate text-base font-semibold sm:text-xl" :class="item.tone || 'text-slate-900'">{{ item.value }}</div>
        </div>
    </div>
</template>
