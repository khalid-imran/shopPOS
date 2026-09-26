<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import PaymentBadges from './PaymentBadges.vue';
import SaleStatusBadge from './SaleStatusBadge.vue';
import { money, dateTime } from '@/utils/format';
import { isUnsynced, paymentMethods, saleLink, saleNumber } from './helpers';

/** Invoices as a card list on phones and a table on larger screens. Accepts server or device-cached sales. */
const props = defineProps({
    sales: { type: Array, required: true },
    // Map of client_uuid → error message for sales rejected by the server.
    failed: { type: Object, default: () => ({}) },
});
const { t } = useI18n();

const rows = computed(() =>
    props.sales.map((s) => ({
        key: s.id ? `s${s.id}` : `l${s.key || s.client_uuid}`,
        to: saleLink(s),
        number: saleNumber(s),
        unsynced: isUnsynced(s),
        error: props.failed[s.key || s.client_uuid] || null,
        soldAt: s.sold_at,
        name: s.customer_name,
        mobile: s.customer_mobile,
        itemsCount: s.items_count ?? s.items?.length ?? 0,
        methods: paymentMethods(s),
        total: s.total,
        refunded: s.refunded_total || 0,
        status: s.status || 'completed',
    })),
);
</script>

<template>
    <!-- Phones -->
    <ul class="divide-y divide-slate-100 md:hidden">
        <li v-for="r in rows" :key="r.key">
            <RouterLink :to="r.to" class="flex min-h-16 items-start gap-3 px-4 py-3 active:bg-slate-50">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="num font-semibold text-slate-900">{{ r.number }}</span>
                        <span v-if="r.error" class="badge badge-red">{{ t('sales.syncFailed') }}</span>
                        <span v-else-if="r.unsynced" class="badge badge-amber"><Icon name="clock" :size="12" />{{ t('sales.waitingToSync') }}</span>
                        <SaleStatusBadge :status="r.status" />
                    </div>
                    <div class="mt-0.5 truncate text-sm text-slate-500">
                        {{ dateTime(r.soldAt) }} · {{ r.name || r.mobile || t('sales.walkIn') }}
                    </div>
                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                        <span>{{ t('sales.itemsCount', { n: r.itemsCount }, r.itemsCount) }}</span>
                        <PaymentBadges :methods="r.methods" />
                    </div>
                </div>
                <div class="shrink-0 text-right">
                    <div class="num font-semibold text-slate-900">{{ money(r.total) }}</div>
                    <div v-if="r.refunded" class="num text-xs text-red-600">−{{ money(r.refunded) }}</div>
                </div>
            </RouterLink>
        </li>
    </ul>

    <!-- Tablet / desktop -->
    <div class="hidden overflow-x-auto md:block">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ t('sales.columns.invoice') }}</th>
                    <th>{{ t('sales.columns.time') }}</th>
                    <th>{{ t('sales.columns.customer') }}</th>
                    <th class="text-right">{{ t('sales.columns.items') }}</th>
                    <th>{{ t('sales.columns.payment') }}</th>
                    <th class="text-right">{{ t('sales.columns.total') }}</th>
                    <th>{{ t('sales.columns.status') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in rows" :key="r.key" class="hover:bg-slate-50">
                    <td class="whitespace-nowrap">
                        <RouterLink :to="r.to" class="num font-semibold text-brand-700 hover:underline">{{ r.number }}</RouterLink>
                    </td>
                    <td class="num whitespace-nowrap text-slate-600">{{ dateTime(r.soldAt) }}</td>
                    <td class="max-w-56">
                        <div class="truncate">{{ r.name || (r.mobile ? '' : t('sales.walkIn')) }}</div>
                        <div v-if="r.mobile" class="num truncate text-xs text-slate-500">{{ r.mobile }}</div>
                    </td>
                    <td class="num text-right">{{ r.itemsCount }}</td>
                    <td><PaymentBadges :methods="r.methods" /></td>
                    <td class="num whitespace-nowrap text-right">
                        <div class="font-semibold">{{ money(r.total) }}</div>
                        <div v-if="r.refunded" class="text-xs text-red-600">−{{ money(r.refunded) }}</div>
                    </td>
                    <td>
                        <div class="flex flex-wrap gap-1">
                            <span v-if="r.error" class="badge badge-red">{{ t('sales.syncFailed') }}</span>
                            <span v-else-if="r.unsynced" class="badge badge-amber whitespace-nowrap"><Icon name="clock" :size="12" />{{ t('sales.waitingToSync') }}</span>
                            <SaleStatusBadge :status="r.status" show-completed />
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
