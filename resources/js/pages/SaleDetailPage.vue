<script setup>
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import db from '@/db';
import { useAuth } from '@/stores/auth';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { localInvoice } from '@/services/invoices';
import { printInvoice, invoicePdf, whatsappLink, smsLink } from '@/utils/printing';
import { money, qty as fmtQty, dateTime } from '@/utils/format';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import InvoiceReceipt from '@/components/InvoiceReceipt.vue';
import PaperPreview from '@/components/sales/PaperPreview.vue';
import SaleStatusBadge from '@/components/sales/SaleStatusBadge.vue';
import { isInvoiceRecord, isUnsynced, saleNumber } from '@/components/sales/helpers';

const props = defineProps({ id: { type: String, required: true } });

const { t } = useI18n();
const router = useRouter();
const auth = useAuth();
const sync = useSync();
const ui = useUi();

const sale = ref(null);
const loading = ref(true);
const notFound = ref(false);
const fromCache = ref(false);
const pdfBusy = ref(false);
const printBusy = ref(false);

const localKey = computed(() => (props.id.startsWith('local-') ? props.id.slice(6) : null));
const numericId = computed(() => (/^\d+$/.test(props.id) ? Number(props.id) : null));

async function findCached() {
    if (localKey.value) {
        const direct = await localInvoice(localKey.value);
        if (direct) return direct;
    }
    const all = (await db.all('invoices')).filter(isInvoiceRecord);
    return all.find((i) => (numericId.value !== null && i.id === numericId.value) || (localKey.value && (i.key === localKey.value || i.client_uuid === localKey.value))) || null;
}

async function load() {
    loading.value = true;
    notFound.value = false;
    fromCache.value = false;
    try {
        if (localKey.value) {
            const cached = await findCached();
            // A cached offline sale that has since synced → show the server copy by its real id.
            if (cached?.id && sync.online) {
                router.replace({ name: 'sale', params: { id: String(cached.id) } });
                return;
            }
            sale.value = cached;
            fromCache.value = true;
            notFound.value = !cached;
            return;
        }
        if (numericId.value === null) {
            notFound.value = true;
            return;
        }
        if (!sync.online) {
            sale.value = await findCached();
            fromCache.value = true;
            notFound.value = !sale.value;
            return;
        }
        try {
            const { data } = await api.get(`/sales/${numericId.value}`);
            sale.value = data;
        } catch (e) {
            if (isNetworkError(e)) {
                sale.value = await findCached();
                fromCache.value = true;
                notFound.value = !sale.value;
            } else if (e.response?.status === 404) {
                notFound.value = true;
            } else {
                ui.error(errorMessage(e));
                notFound.value = !sale.value;
            }
        }
    } catch (e) {
        ui.error(errorMessage(e));
        notFound.value = !sale.value;
    } finally {
        loading.value = false;
    }
}

watch(() => props.id, load, { immediate: true });
// Offline copy synced while the page is open → reload to pick up the real number.
watch(
    () => sync.items.length,
    (n, o) => {
        if (n < o && sale.value && isUnsynced(sale.value)) load();
    },
);

const shop = computed(() => auth.shop || {});
const settings = computed(() => auth.invoiceSettings || {});
const unsynced = computed(() => isUnsynced(sale.value));
const number = computed(() => saleNumber(sale.value));
const deviceShort = computed(() => (sale.value?.device_id || '').replace(/-/g, '').slice(0, 4).toUpperCase());
const items = computed(() => sale.value?.items || []);
const payments = computed(() => (sale.value?.payments || []).filter((p) => (p.amount ?? 0) > 0));
const returns = computed(() => sale.value?.returns || []);
const lineDiscounts = computed(() => items.value.reduce((s, i) => s + (i.discount || 0), 0));
const anyReturned = computed(() => items.value.some((i) => Number(i.returned_qty) > 0));
const canReturn = computed(() => sale.value && !unsynced.value && sale.value.id && sale.value.status !== 'returned');
const failedError = computed(() => {
    const key = sale.value?.key || sale.value?.client_uuid;
    return key ? sync.failed.find((i) => i.client_uuid === key)?.error || null : null;
});

async function reprint() {
    printBusy.value = true;
    try {
        await printInvoice(sale.value);
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        printBusy.value = false;
    }
}

async function downloadPdf() {
    pdfBusy.value = true;
    try {
        await invoicePdf(sale.value);
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        pdfBusy.value = false;
    }
}

function startReturn() {
    router.push({ name: 'return-new', query: { sale: sale.value.id } });
}

const refundLabel = (m) => t(`sales.refundMethods.${m}`);
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader :title="sale ? t('sales.detail.title', { no: number }) : t('sales.detail.titlePlain')" :subtitle="sale ? dateTime(sale.sold_at) : ''" back="/sales">
            <template v-if="sale" #actions>
                <button v-if="canReturn" type="button" class="btn btn-primary" @click="startReturn"><Icon name="undo" :size="18" />{{ t('sales.detail.return') }}</button>
            </template>
        </PageHeader>

        <!-- Loading -->
        <div v-if="loading && !sale" class="grid gap-4 lg:grid-cols-3" aria-busy="true">
            <div class="space-y-4 lg:col-span-2">
                <div class="card h-28 animate-pulse bg-slate-100"></div>
                <div class="card h-64 animate-pulse bg-slate-100"></div>
            </div>
            <div class="card h-80 animate-pulse bg-slate-100"></div>
        </div>

        <div v-else-if="notFound || !sale" class="card">
            <EmptyState
                :icon="!sync.online ? 'wifi-off' : 'receipt'"
                :title="t('sales.detail.notFound')"
                :body="!sync.online ? t('sales.detail.notCached') : ''"
            >
                <RouterLink to="/sales" class="btn btn-secondary">{{ t('sales.detail.backToList') }}</RouterLink>
            </EmptyState>
        </div>

        <template v-else>
            <!-- Notices -->
            <div v-if="fromCache && !unsynced" class="mb-4 flex items-start gap-3 rounded-xl bg-slate-800 px-4 py-3 text-sm text-white">
                <Icon name="wifi-off" :size="18" class="mt-0.5" />
                <p>{{ t('sales.detail.cachedNotice') }}</p>
            </div>
            <div v-if="unsynced" class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <Icon name="clock" :size="18" class="mt-0.5" />
                <div>
                    <p class="font-medium">{{ t('sales.detail.unsyncedTitle') }}</p>
                    <p class="mt-0.5">{{ t('sales.detail.unsyncedBody', { device: deviceShort || '—' }) }}</p>
                    <p v-if="failedError" class="mt-1 text-red-700">{{ t('sales.syncFailed') }}: {{ failedError }}</p>
                </div>
            </div>

            <!-- Actions -->
            <div class="mb-4 flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary" :disabled="printBusy" @click="reprint"><Icon name="printer" :size="18" />{{ t('common.reprint') }}</button>
                <button type="button" class="btn btn-secondary" :disabled="pdfBusy" @click="downloadPdf">
                    <Icon :name="pdfBusy ? 'refresh' : 'download'" :size="18" :class="{ 'animate-spin': pdfBusy }" />{{ t('sales.detail.pdf') }}
                </button>
                <a :href="whatsappLink(sale, shop)" target="_blank" rel="noopener" class="btn btn-secondary"><Icon name="whatsapp" :size="18" />WhatsApp</a>
                <a :href="smsLink(sale, shop)" class="btn btn-secondary"><Icon name="phone" :size="18" />SMS</a>
                <p v-if="unsynced" class="flex min-h-11 items-center gap-1.5 text-sm text-slate-500"><Icon name="info" :size="16" />{{ t('sales.detail.syncFirst') }}</p>
            </div>

            <div class="grid items-start gap-4 lg:grid-cols-3">
                <div class="min-w-0 space-y-4 lg:col-span-2">
                    <!-- Header -->
                    <section class="card p-4">
                        <div class="flex flex-wrap items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-medium text-slate-500">{{ unsynced ? t('sales.detail.tempNo') : t('sales.detail.invoiceNo') }}</div>
                                <div class="num text-lg font-semibold break-all text-slate-900">{{ number }}</div>
                                <div class="num mt-0.5 text-sm text-slate-500">{{ dateTime(sale.sold_at) }}</div>
                                <div v-if="!unsynced && sale.synced_offline && sale.temp_invoice_no" class="num mt-1 text-xs text-slate-500">
                                    {{ t('sales.detail.madeOffline', { no: sale.temp_invoice_no }) }}
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <span v-if="unsynced" class="badge badge-amber"><Icon name="clock" :size="12" />{{ t('sales.waitingToSync') }}</span>
                                <SaleStatusBadge :status="sale.status || 'completed'" show-completed />
                            </div>
                        </div>
                        <div class="mt-4 flex items-center gap-3 border-t border-slate-100 pt-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-500"><Icon name="user" :size="20" /></div>
                            <div class="min-w-0">
                                <div class="truncate font-medium text-slate-900">{{ sale.customer_name || (sale.customer_mobile ? t('sales.customer') : t('sales.walkIn')) }}</div>
                                <a v-if="sale.customer_mobile" :href="`tel:${sale.customer_mobile}`" class="num text-sm text-brand-700 hover:underline">{{ sale.customer_mobile }}</a>
                            </div>
                        </div>
                    </section>

                    <!-- Items -->
                    <section class="card overflow-hidden">
                        <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700">{{ t('sales.detail.items', { n: items.length }, items.length) }}</h2>
                        <!-- Phones -->
                        <ul class="divide-y divide-slate-100 sm:hidden">
                            <li v-for="item in items" :key="item.id || item.key || item.product_id" class="flex gap-3 px-4 py-3">
                                <div class="min-w-0 flex-1">
                                    <div class="font-medium text-slate-900">{{ item.title_snapshot || item.title }}</div>
                                    <div class="num text-sm text-slate-500">{{ fmtQty(item.qty, item.unit) }} × {{ money(item.unit_price) }}</div>
                                    <div v-if="item.discount > 0" class="num text-xs text-emerald-700">{{ t('common.discount') }} −{{ money(item.discount) }}</div>
                                    <div v-if="Number(item.returned_qty) > 0" class="mt-1">
                                        <span class="badge badge-amber">{{ t('sales.detail.returnedQty', { qty: fmtQty(item.returned_qty, item.unit) }) }}</span>
                                    </div>
                                </div>
                                <div class="num shrink-0 text-right font-semibold">{{ money(item.line_total) }}</div>
                            </li>
                        </ul>
                        <!-- Larger screens -->
                        <div class="hidden overflow-x-auto sm:block">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>{{ t('sales.detail.item') }}</th>
                                        <th class="text-right">{{ t('common.qty') }}</th>
                                        <th class="text-right">{{ t('sales.detail.unitPrice') }}</th>
                                        <th class="text-right">{{ t('common.discount') }}</th>
                                        <th class="text-right">{{ t('sales.detail.lineTotal') }}</th>
                                        <th v-if="anyReturned" class="text-right">{{ t('sales.detail.returned') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="item in items" :key="item.id || item.key || item.product_id">
                                        <td class="font-medium text-slate-900">{{ item.title_snapshot || item.title }}</td>
                                        <td class="num text-right whitespace-nowrap">{{ fmtQty(item.qty, item.unit) }}</td>
                                        <td class="num text-right whitespace-nowrap">{{ money(item.unit_price) }}</td>
                                        <td class="num text-right whitespace-nowrap text-slate-500">{{ item.discount > 0 ? `−${money(item.discount)}` : '—' }}</td>
                                        <td class="num text-right font-semibold whitespace-nowrap">{{ money(item.line_total) }}</td>
                                        <td v-if="anyReturned" class="num text-right whitespace-nowrap">
                                            <span v-if="Number(item.returned_qty) > 0" class="text-amber-700">{{ fmtQty(item.returned_qty, item.unit) }}</span>
                                            <span v-else class="text-slate-400">—</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Totals -->
                        <dl class="num space-y-1.5 border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ t('common.subtotal') }}</dt>
                                <dd>{{ money(sale.subtotal) }}</dd>
                            </div>
                            <div v-if="sale.discount > 0" class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ t('sales.detail.cartDiscount') }}</dt>
                                <dd class="text-emerald-700">−{{ money(sale.discount) }}</dd>
                            </div>
                            <div v-if="sale.tax > 0" class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ t('common.tax') }}</dt>
                                <dd>{{ money(sale.tax) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 border-t border-slate-200 pt-2 text-base font-semibold text-slate-900">
                                <dt>{{ t('sales.detail.grandTotal') }}</dt>
                                <dd>{{ money(sale.total) }}</dd>
                            </div>
                            <div v-if="lineDiscounts + (sale.discount || 0) > 0" class="flex justify-between gap-4 text-xs text-slate-500">
                                <dt>{{ t('sales.detail.totalSaved') }}</dt>
                                <dd>{{ money(lineDiscounts + (sale.discount || 0)) }}</dd>
                            </div>
                            <div v-if="sale.refunded_total > 0" class="flex justify-between gap-4 text-red-600">
                                <dt>{{ t('sales.summary.refunded') }}</dt>
                                <dd>−{{ money(sale.refunded_total) }}</dd>
                            </div>
                        </dl>
                    </section>

                    <!-- Payments -->
                    <section class="card overflow-hidden">
                        <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700">{{ t('sales.detail.payments') }}</h2>
                        <ul class="divide-y divide-slate-100 text-sm">
                            <li v-for="(p, i) in payments" :key="i" class="flex items-center justify-between gap-3 px-4 py-3">
                                <div class="min-w-0">
                                    <div class="font-medium text-slate-900">{{ t(`common.methods.${p.method}`) }}</div>
                                    <div v-if="p.txn_ref" class="num truncate text-xs text-slate-500">{{ t('sales.detail.txnRef') }}: {{ p.txn_ref }}</div>
                                </div>
                                <div class="num font-semibold">{{ money(p.amount) }}</div>
                            </li>
                            <li v-if="!payments.length" class="px-4 py-3 text-slate-500">{{ t('common.none') }}</li>
                        </ul>
                        <dl v-if="sale.tendered > 0" class="num space-y-1.5 border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500">{{ t('sales.detail.tendered') }}</dt>
                                <dd>{{ money(sale.tendered) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 font-semibold">
                                <dt>{{ t('sales.detail.change') }}</dt>
                                <dd>{{ money(sale.change) }}</dd>
                            </div>
                        </dl>
                    </section>

                    <!-- Linked returns -->
                    <section v-if="returns.length" class="card overflow-hidden">
                        <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-700">{{ t('sales.detail.returns') }}</h2>
                        <ul class="divide-y divide-slate-100">
                            <li v-for="r in returns" :key="r.id">
                                <RouterLink :to="`/returns/${r.id}`" class="flex min-h-14 items-center gap-3 px-4 py-2.5 hover:bg-slate-50">
                                    <Icon name="undo" :size="18" class="text-slate-400" />
                                    <div class="min-w-0 flex-1">
                                        <div class="num font-medium text-brand-700">{{ r.return_no }}</div>
                                        <div class="num text-xs text-slate-500">{{ dateTime(r.returned_at) }} · {{ refundLabel(r.refund_method) }}</div>
                                    </div>
                                    <div class="num font-semibold text-red-600">−{{ money(r.refund_total) }}</div>
                                    <Icon name="chevron-right" :size="18" class="text-slate-300" />
                                </RouterLink>
                            </li>
                        </ul>
                    </section>
                </div>

                <!-- Receipt preview -->
                <div class="min-w-0 lg:sticky lg:top-4">
                    <PaperPreview :title="t('sales.detail.preview')">
                        <InvoiceReceipt :sale="sale" :shop="shop" :settings="settings" />
                    </PaperPreview>
                </div>
            </div>
        </template>
    </div>
</template>
