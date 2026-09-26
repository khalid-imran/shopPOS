<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { money, qty as fmtQty, dateTime } from '@/utils/format';

/** Printed return slip: its own number plus the original invoice number. */
const props = defineProps({
    ret: { type: Object, required: true },
    shop: { type: Object, required: true },
    settings: { type: Object, required: true },
    paper: { type: String, default: null },
});
const { t } = useI18n();
const size = computed(() => props.paper || props.settings.paper_size || '80mm');
const number = computed(() => props.ret.return_no || props.ret.temp_return_no);
</script>

<template>
    <div class="receipt" :class="`paper-${size}`">
        <div style="text-align: center">
            <div style="font-size: 1.2em; font-weight: 700">{{ shop.name }}</div>
            <div v-if="settings.show_address && shop.address">{{ shop.address }}</div>
            <div v-if="settings.show_phone && shop.phone">{{ shop.phone }}</div>
            <div style="margin-top: 4px; font-weight: 700; letter-spacing: 1px">{{ t('returns.slipTitle') }}</div>
        </div>
        <div class="dash"></div>
        <table>
            <tr><td>{{ t('returns.returnNo') }}</td><td style="text-align: right; font-weight: 700">{{ number }}</td></tr>
            <tr><td>{{ t('returns.originalInvoice') }}</td><td style="text-align: right">{{ ret.sale?.invoice_no }}</td></tr>
            <tr><td>{{ t('common.date') }}</td><td style="text-align: right">{{ dateTime(ret.returned_at) }}</td></tr>
            <tr v-if="!ret.return_no"><td colspan="2" style="font-size: 0.9em">{{ t('returns.provisional') }}</td></tr>
        </table>
        <div class="dash"></div>
        <table>
            <tr v-for="item in ret.items" :key="item.id || item.sale_item_id">
                <td>
                    {{ item.title }}
                    <div style="font-size: 0.92em">
                        {{ fmtQty(item.qty, item.unit) }} · {{ t(`returns.reasons.${item.reason}`) }} ·
                        {{ item.resellable ? t('returns.resellable') : t('returns.notResellable') }}
                    </div>
                </td>
                <td style="text-align: right; white-space: nowrap">{{ money(item.amount, { symbol: false }) }}</td>
            </tr>
        </table>
        <div class="dash"></div>
        <table>
            <tr style="font-size: 1.15em; font-weight: 700">
                <td>{{ ret.refund_method === 'exchange' ? t('returns.creditApplied') : t('returns.refunded') }}</td>
                <td style="text-align: right">{{ money(ret.refund_total) }}</td>
            </tr>
            <tr v-for="(p, i) in ret.payments || []" :key="i">
                <td>{{ t(`common.methods.${p.method}`) }}</td>
                <td style="text-align: right">{{ money(p.amount) }}</td>
            </tr>
            <tr v-if="ret.exchange_sale"><td>{{ t('returns.exchangeInvoice') }}</td><td style="text-align: right">{{ ret.exchange_sale.invoice_no }}</td></tr>
        </table>
        <div v-if="settings.footer_text" style="text-align: center; margin-top: 6px; white-space: pre-line">{{ settings.footer_text }}</div>
    </div>
</template>
