<script setup>
defineProps({ rows: { type: Number, default: 6 } });
</script>

<template>
    <div class="divide-y divide-slate-100" aria-busy="true">
        <div v-for="n in rows" :key="n" class="flex items-center gap-3 px-4 py-3.5">
            <div class="min-w-0 flex-1 space-y-2">
                <div class="h-4 w-32 animate-pulse rounded bg-slate-200"></div>
                <div class="h-3 w-48 max-w-full animate-pulse rounded bg-slate-100"></div>
            </div>
            <div class="h-5 w-16 animate-pulse rounded bg-slate-200"></div>
        </div>
    </div>
</template>
