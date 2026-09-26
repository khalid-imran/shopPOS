<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { qty as fmtQty } from '@/utils/format';

/** Green (OK) / amber (low) / red (out) stock badge. */
const props = defineProps({
    stock: { type: Number, required: true },
    threshold: { type: Number, default: 0 },
    unit: { type: String, default: 'pcs' },
    showQty: { type: Boolean, default: true },
});
const { t } = useI18n();

const status = computed(() => (props.stock <= 0 ? 'out' : props.stock <= props.threshold ? 'low' : 'ok'));
const cls = computed(() => ({ ok: 'badge-green', low: 'badge-amber', out: 'badge-red' })[status.value]);
</script>

<template>
    <span class="badge num" :class="cls">
        <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
        <template v-if="showQty">{{ fmtQty(stock, unit) }}</template>
        <template v-else>{{ t(`common.stock.${status}`) }}</template>
    </span>
</template>
