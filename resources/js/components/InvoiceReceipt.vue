<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import QrCode from './QrCode.vue';
import { money, qty as fmtQty, dateTime } from '@/utils/format';

/**
 * The printed invoice. Works for server invoices and for offline sales that
 * only have a temporary number. Layout follows Settings → Invoice settings.
 */
const props = defineProps({
    sale: { type: Object, required: true },
    shop: { type: Object, required: true },
    settings: { type: Object, required: true },
    paper: { type: String, default: null },
});

const { t } = useI18n();
const size = computed(() => props.paper || props.settings.paper_size || '80mm');
const number = computed(() => props.sale.invoice_no || props.sale.temp_invoice_no);
const provisional = computed(() => !props.sale.invoice_no);
const deviceShort = computed(() => (props.sale.device_id || '').replace(/-/g, '').slice(0, 4).toUpperCase());
const payments = computed(() => (props.sale.payments || []).filter((p) => p.amount > 0));
const lineDiscounts = computed(() => (props.sale.items || []).reduce((s, i) => s + (i.discount || 0), 0));
</script>

<template>
    <div class="receipt" :class="`paper-${size}`">
        <div style="text-align: center">
            <img v-if="settings.show_logo && shop.logo_url" :src="shop.logo_url" alt="" style="max-height: 56px; max-width: 60%; margin: 0 auto 4px; display: block" />
            <div style="font-size: 1.25em; font-weight: 700">{{ shop.name }}</div>
            <div v-if="settings.show_address && shop.address">{{ shop.address }}</div>
            <div v-if="settings.show_phone && shop.phone">{{ t('pos.receipt.phone') }}: {{ shop.phone }}</div>
            <div v-if="settings.header_text" style="margin-top: 4px; white-space: pre-line">{{ settings.header_text }}</div>
        </div>

        <div class="dash"></div>
        <table>
            <tr>
                <td>{{ t('pos.receipt.invoice') }}</td>
                <td style="text-align: right; font-weight: 700">{{ number }}</td>
            </tr>
            <tr>
                <td>{{ t('common.date') }}</td>
                <td style="text-align: right">{{ dateTime(sale.sold_at) }}</td>
            </tr>
            <tr v-if="provisional">
                <td colspan="2" style="font-size: 0.9em">{{ t('pos.receipt.provisional', { device: deviceShort }) }}</td>
            </tr>
            <tr v-if="sale.customer_name || sale.customer_mobile">
                <td>{{ t('pos.receipt.customer') }}</td>
                <td style="text-align: right">{{ [sale.customer_name, sale.customer_mobile].filter(Boolean).join(' · ') }}</td>
            </tr>
        </table>

        <div class="dash"></div>
        <table>
            <thead>
                <tr style="font-weight: 700">
                    <th style="text-align: left">{{ t('pos.receipt.item') }}</th>
                    <th v-if="size === 'A4'" style="text-align: right">{{ t('common.qty') }}</th>
                    <th v-if="size === 'A4'" style="text-align: right">{{ t('common.price') }}</th>
                    <th style="text-align: right">{{ t('common.total') }}</th>
                </tr>
            </thead>
            <tbody>
                <template v-for="item in sale.items" :key="item.id || item.key">
                    <tr>
                        <td>
                            {{ item.title_snapshot || item.title }}
                            <div v-if="size !== 'A4'" style="font-size: 0.92em">{{ fmtQty(item.qty, item.unit) }} × {{ money(item.unit_price, { symbol: false }) }}</div>
                            <div v-if="item.discount > 0" style="font-size: 0.92em">{{ t('common.discount') }} −{{ money(item.discount, { symbol: false }) }}</div>
                        </td>
                        <td v-if="size === 'A4'" style="text-align: right">{{ fmtQty(item.qty, item.unit) }}</td>
                        <td v-if="size === 'A4'" style="text-align: right">{{ money(item.unit_price, { symbol: false }) }}</td>
                        <td style="text-align: right; white-space: nowrap">{{ money(item.line_total, { symbol: false }) }}</td>
                    </tr>
                </template>
            </tbody>
        </table>

        <div class="dash"></div>
        <table>
            <tr>
                <td>{{ t('common.subtotal') }}</td>
                <td style="text-align: right">{{ money(sale.subtotal) }}</td>
            </tr>
            <tr v-if="sale.discount > 0">
                <td>{{ t('common.discount') }}</td>
                <td style="text-align: right">−{{ money(sale.discount) }}</td>
            </tr>
            <tr v-if="settings.show_tax && sale.tax > 0">
                <td>{{ t('common.tax') }}</td>
                <td style="text-align: right">{{ money(sale.tax) }}</td>
            </tr>
            <tr style="font-size: 1.2em; font-weight: 700">
                <td>{{ t('pos.receipt.grandTotal') }}</td>
                <td style="text-align: right">{{ money(sale.total) }}</td>
            </tr>
            <tr v-if="lineDiscounts > 0">
                <td colspan="2" style="font-size: 0.9em">{{ t('pos.receipt.youSaved', { amount: money(lineDiscounts + (sale.discount || 0)) }) }}</td>
            </tr>
        </table>

        <div class="dash"></div>
        <table>
            <tr v-for="(p, i) in payments" :key="i">
                <td>{{ t(`common.methods.${p.method}`) }}<span v-if="p.txn_ref"> ({{ p.txn_ref }})</span></td>
                <td style="text-align: right">{{ money(p.amount) }}</td>
            </tr>
            <tr v-if="sale.tendered > 0">
                <td>{{ t('pos.receipt.paid') }}</td>
                <td style="text-align: right">{{ money(sale.tendered + payments.filter((p) => p.method !== 'cash').reduce((s, p) => s + p.amount, 0)) }}</td>
            </tr>
            <tr v-if="sale.change > 0" style="font-weight: 700">
                <td>{{ t('pos.receipt.change') }}</td>
                <td style="text-align: right">{{ money(sale.change) }}</td>
            </tr>
        </table>

        <div v-if="settings.show_qr && number" style="text-align: center; margin-top: 6px">
            <QrCode :value="number" :size="size === '58mm' ? 72 : 88" style="margin: 0 auto" />
        </div>
        <div v-if="settings.footer_text" style="text-align: center; margin-top: 6px; white-space: pre-line">{{ settings.footer_text }}</div>
        <div style="text-align: center; margin-top: 4px; font-size: 0.85em">{{ t('pos.receipt.thanks') }}</div>
    </div>
</template>
