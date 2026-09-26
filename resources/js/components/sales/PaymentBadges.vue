<script setup>
import { useI18n } from 'vue-i18n';

defineProps({ methods: { type: Array, default: () => [] } });
const { t } = useI18n();

const tone = { cash: 'badge-green', card: 'badge-blue', bkash: 'bg-pink-100 text-pink-800', nagad: 'bg-orange-100 text-orange-800', rocket: 'bg-violet-100 text-violet-800' };
</script>

<template>
    <span class="inline-flex flex-wrap gap-1">
        <span v-for="m in methods" :key="m" class="badge" :class="tone[m] || 'badge-slate'">{{ t(`common.methods.${m}`) }}</span>
    </span>
</template>
