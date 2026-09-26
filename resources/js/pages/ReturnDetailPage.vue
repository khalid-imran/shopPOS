<script setup>
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import { useAuth } from '@/stores/auth';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { printReturn } from '@/utils/printing';
import { money, qty as fmtQty, dateTime } from '@/utils/format';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import ReturnSlip from '@/components/ReturnSlip.vue';
import PaperPreview from '@/components/sales/PaperPreview.vue';
import RefundMethodBadge from '@/components/sales/RefundMethodBadge.vue';
import SaleStatusBadge from '@/components/sales/SaleStatusBadge.vue';

const props = defineProps({ id: { type: String, required: true } });

const { t } = useI18n();
const auth = useAuth();
const sync = useSync();
const ui = useUi();

const ret = ref(null);
const loading = ref(true);
const offline = ref(false);
const notFound = ref(false);
const printBusy = ref(false);

async function load() {
    notFound.value = false;
    if (!sync.online) {
        offline.value = true;
        loading.value = false;
        return;
    }
    loading.value = true;
    try {
        const { data } = await api.get(`/returns/${props.id}`);
        ret.value = data;
        offline.value = false;
    } catch (e) {
        if (isNetworkError(e)) offline.value = true;
        else if (e.response?.status === 404) notFound.value = true;
        else ui.error(errorMessage(e));
    } finally {
        loading.value = false;
    }
}

watch(() => props.id, load, { immediate: true });
watch(
    () => sync.online,
    (on) => {
        if (on && !ret.value) load();
    },
);

const shop = computed(() => auth.shop || {});
const settings = computed(() => auth.invoiceSettings || {});
const items = computed(() => ret.value?.items || []);
const payments = computed(() => (ret.value?.payments || []).filter((p) => (p.amount ?? 0) > 0));

const reasonLabel = (item) => t(`sales.reasons.${item.reason}`) + (item.reason_note ? ` — ${item.reason_note}` : '');

async function reprint() {
    printBusy.value = true;
    try {
        await printReturn(ret.value);
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        printBusy.value = false;
    }
}
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader
            :title="ret ? t('sales.returnDetail.title', { no: ret.return_no }) : t('sales.returnDetail.titlePlain')"
            :subtitle="ret ? dateTime(ret.returned_at) : ''"
            back="/returns"
        >
            <template v-if="ret" #actions>
                <button type="button" class="btn btn-secondary" :disabled="printBusy" @click="reprint"><Icon name="printer" :size="18" />{{ t('sales.returnDetail.reprint') }}</button>
            </template>
        </PageHeader>

        <div v-if="loading && !ret" class="grid gap-4 lg:grid-cols-3" aria-busy="true">
            <div class="space-y-4 lg:col-span-2">
                <div class="card h-28 animate-pulse bg-slate-100"></div>
                <div class="card h-56 animate-pulse bg-slate-100"></div>
            </div>
            <div class="card h-72 animate-pulse bg-slate-100"></div>
        </div>

        <div v-else-if="offline && !ret" class="card">
            <EmptyState icon="wifi-off" :title="t('common.noConnection')" :body="t('common.needsConnection')">
                <button type="button" class="btn btn-secondary" @click="load"><Icon name="refresh" :size="16" />{{ t('common.retry') }}</button>
            </EmptyState>
        </div>

        <div v-else-if="notFound || !ret" class="card">
            <EmptyState icon="undo" :title="t('sales.returnDetail.notFound')">
                <RouterLink to="/returns" class="btn btn-secondary">{{ t('sales.returnDetail.backToList') }}</RouterLink>
            </EmptyState>
        </div>

        <div v-else class="grid items-start gap-4 lg:grid-cols-3">
            <div class="min-w-0 space-y-4 lg:col-span-2">
                <!-- Header -->
                <section class="card p-4">
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="text-xs font-medium text-slate-500">{{ t('sales.returnsList.returnNo') }}</div>
                            <div class="num text-lg font-semibold break-all text-slate-900">{{ ret.return_no }}</div>
                            <div class="num mt-0.5 text-sm text-slate-500">{{ dateTime(ret.returned_at) }}</div>
                        </div>
                        <div class="text-right">
                            <div class="text-xs font-medium text-slate-500">{{ ret.refund_method === 'exchange' ? t('sales.returnDetail.credit') : t('sales.returnDetail.refunded') }}</div>
                            <div class="num text-lg font-semibold text-red-600">{{ money(ret.refund_total) }}</div>
                            <RefundMethodBadge class="mt-1" :method="ret.refund_method" />
                        </div>
                    </div>

                    <dl class="mt-4 grid gap-3 border-t border-slate-100 pt-3 text-sm sm:grid-cols-2">
                        <div v-if="ret.sale">
                            <dt class="text-xs font-medium text-slate-500">{{ t('sales.returnsList.invoice') }}</dt>
                            <dd class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                <RouterLink :to="`/sales/${ret.sale.id}`" class="num inline-flex min-h-8 items-center font-medium text-brand-700 hover:underline">
                                    {{ ret.sale.invoice_no }}
                                </RouterLink>
                                <SaleStatusBadge :status="ret.sale.status" />
                            </dd>
                            <dd class="num text-xs text-slate-500">{{ dateTime(ret.sale.sold_at) }} · {{ money(ret.sale.total) }}</dd>
                        </div>
                        <div v-if="ret.sale && (ret.sale.customer_name || ret.sale.customer_mobile)">
                            <dt class="text-xs font-medium text-slate-500">{{ t('sales.columns.customer') }}</dt>
                            <dd class="mt-0.5 font-medium text-slate-900">{{ ret.sale.customer_name || '—' }}</dd>
                            <dd v-if="ret.sale.customer_mobile">
                                <a :href="`tel:${ret.sale.customer_mobile}`" class="num text-brand-700 hover:underline">{{ ret.sale.customer_mobile }}</a>
                            </dd>
                        </div>
                        <div v-if="ret.note" class="sm:col-span-2">
                            <dt class="text-xs font-medium text-slate-500">{{ t('common.note') }}</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-slate-700">{{ ret.note }}</dd>
                        </div>
                    </dl>
                </section>

                <!-- Items -->
                <section class="card overflow-hidden">
                    <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700">
                        {{ t('sales.returnDetail.items', { n: items.length }, items.length) }}
                    </h2>
                    <ul class="divide-y divide-slate-100 sm:hidden">
                        <li v-for="item in items" :key="item.id" class="flex gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium text-slate-900">{{ item.title }}</div>
                                <div class="num text-sm text-slate-500">
                                    {{ fmtQty(item.qty, item.unit) }}<template v-if="item.unit_price"> × {{ money(item.unit_price) }}</template>
                                </div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                                    <span>{{ reasonLabel(item) }}</span>
                                    <span class="badge" :class="item.resellable ? 'badge-green' : 'badge-red'">
                                        {{ item.resellable ? t('sales.resellable') : t('sales.notResellable') }}
                                    </span>
                                </div>
                            </div>
                            <div class="num shrink-0 text-right font-semibold">{{ money(item.amount) }}</div>
                        </li>
                    </ul>
                    <div class="hidden overflow-x-auto sm:block">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>{{ t('sales.detail.item') }}</th>
                                    <th class="text-right">{{ t('common.qty') }}</th>
                                    <th>{{ t('common.reason') }}</th>
                                    <th>{{ t('sales.returnDetail.condition') }}</th>
                                    <th class="text-right">{{ t('common.amount') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in items" :key="item.id">
                                    <td class="font-medium text-slate-900">{{ item.title }}</td>
                                    <td class="num text-right whitespace-nowrap">{{ fmtQty(item.qty, item.unit) }}</td>
                                    <td class="text-slate-600">{{ reasonLabel(item) }}</td>
                                    <td>
                                        <span class="badge whitespace-nowrap" :class="item.resellable ? 'badge-green' : 'badge-red'">
                                            {{ item.resellable ? t('sales.resellable') : t('sales.notResellable') }}
                                        </span>
                                    </td>
                                    <td class="num text-right font-semibold whitespace-nowrap">{{ money(item.amount) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="num flex justify-between gap-4 border-t border-slate-200 bg-slate-50 px-4 py-3 text-base font-semibold">
                        <span>{{ t('common.total') }}</span>
                        <span>{{ money(ret.refund_total) }}</span>
                    </div>
                </section>

                <!-- Refund payments -->
                <section class="card overflow-hidden">
                    <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700">{{ t('sales.returnDetail.refundPayments') }}</h2>
                    <ul class="divide-y divide-slate-100 text-sm">
                        <li v-for="(p, i) in payments" :key="i" class="flex items-center justify-between gap-3 px-4 py-3">
                            <span class="font-medium text-slate-900">{{ t(`common.methods.${p.method}`) }}</span>
                            <span class="num font-semibold">{{ money(p.amount) }}</span>
                        </li>
                        <li v-if="!payments.length" class="px-4 py-3 text-slate-500">
                            {{ ret.refund_method === 'exchange' ? t('sales.returnDetail.noCashExchange') : t('common.none') }}
                        </li>
                    </ul>
                </section>

                <!-- Exchange -->
                <section v-if="ret.exchange_sale" class="card overflow-hidden">
                    <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700">{{ t('sales.returnDetail.exchange') }}</h2>
                    <RouterLink :to="`/sales/${ret.exchange_sale.id}`" class="flex min-h-14 items-center gap-3 px-4 py-3 hover:bg-slate-50">
                        <Icon name="swap" :size="18" class="text-slate-400" />
                        <div class="min-w-0 flex-1">
                            <div class="num font-medium text-brand-700">{{ ret.exchange_sale.invoice_no }}</div>
                            <div class="text-xs text-slate-500">
                                {{ t('sales.itemsCount', { n: ret.exchange_sale.items?.length || 0 }, ret.exchange_sale.items?.length || 0) }}
                            </div>
                        </div>
                        <div class="num font-semibold">{{ money(ret.exchange_sale.total) }}</div>
                        <Icon name="chevron-right" :size="18" class="text-slate-300" />
                    </RouterLink>
                    <div v-if="ret.exchange_sale.total > ret.refund_total" class="num flex justify-between gap-4 border-t border-slate-100 px-4 py-2.5 text-sm text-slate-600">
                        <span>{{ t('sales.returnDetail.customerPaid') }}</span>
                        <span>{{ money(ret.exchange_sale.total - ret.refund_total) }}</span>
                    </div>
                </section>
            </div>

            <div class="min-w-0 lg:sticky lg:top-4">
                <PaperPreview :title="t('sales.returnDetail.preview')">
                    <ReturnSlip :ret="ret" :shop="shop" :settings="settings" />
                </PaperPreview>
            </div>
        </div>
    </div>
</template>
