<script setup>
import { useI18n } from 'vue-i18n';

defineProps({ method: { type: String, default: 'cash' } });
const { t } = useI18n();
const tone = { cash: 'badge-green', original: 'badge-blue', exchange: 'badge-amber' };
</script>

<template>
    <span class="badge whitespace-nowrap" :class="tone[method] || 'badge-slate'">{{ t(`sales.refundMethods.${method}`) }}</span>
</template>
