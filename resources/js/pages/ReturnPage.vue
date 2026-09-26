<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';
import CameraScanner from '@/components/CameraScanner.vue';
import api, { errorMessage, isNetworkError } from '@/api';
import db from '@/db';
import { useCart } from '@/stores/cart';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { findLocal, findLocalByMobile, saveInvoice } from '@/services/invoices';
import { refundFor } from '@/utils/calc';
import { allowsDecimal, dateTime, money, qty as fmtQty } from '@/utils/format';
import { nextTempReturnNo, uuid } from '@/utils/device';
import { printReturn } from '@/utils/printing';
import { beepError, beepOk } from '@/utils/feedback';
import { listenForScans } from '@/utils/scanner';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const cart = useCart();
const catalog = useCatalog();
const sync = useSync();
const ui = useUi();

const REASONS = ['damaged', 'wrong_item', 'changed_mind', 'expired', 'other'];

const code = ref('');
const finding = ref(false);
const findError = ref('');
const matches = ref([]);
const sale = ref(null);
const selections = reactive({});
const refundMethod = ref('cash');
const note = ref('');
const busy = ref(false);
const result = ref(null);
const cameraOpen = ref(false);

const returnableItems = computed(() => (sale.value?.items || []).filter((i) => returnable(i) > 0));
const selectedItems = computed(() => (sale.value?.items || []).filter((i) => Number(selections[i.id]?.qty) > 0));
const refundTotal = computed(() => selectedItems.value.reduce((s, i) => s + estimate(i), 0));
const originalMethod = computed(() => {
    const payments = (sale.value?.payments || []).filter((p) => p.method !== 'exchange');
    return payments.sort((a, b) => b.amount - a.amount)[0]?.method ?? 'cash';
});

function returnable(item) {
    return Number(item.returnable_qty ?? Math.round((item.qty - (item.returned_qty || 0)) * 1000) / 1000);
}

function estimate(item) {
    const q = Number(selections[item.id]?.qty || 0);
    return q > 0 ? refundFor(item.net_total, item.refunded_amount || 0, item.qty, item.returned_qty || 0, q) : 0;
}

function perUnit(item) {
    return Math.round(item.net_total / item.qty);
}

function loadSale(s) {
    if (s.offline && !s.synced) {
        findError.value = t('returns.offlineSaleNotSynced');
        return;
    }
    sale.value = s;
    matches.value = [];
    findError.value = '';
    Object.keys(selections).forEach((k) => delete selections[k]);
    for (const item of s.items) {
        selections[item.id] = { qty: 0, reason: 'changed_mind', reason_note: '', resellable: true };
    }
    // One returnable line: preselect it for speed.
    const lines = s.items.filter((i) => returnable(i) > 0);
    if (lines.length === 1 && !allowsDecimal(lines[0].unit)) selections[lines[0].id].qty = Math.min(1, returnable(lines[0]));
    beepOk();
}

async function find(raw = code.value) {
    const c = String(raw || '').trim();
    if (!c) return;
    finding.value = true;
    findError.value = '';
    matches.value = [];
    try {
        if (navigator.onLine) {
            try {
                const { data } = await api.get('/sales/find', { params: { code: c } });
                if (data.matches) matches.value = data.matches;
                else loadSale(data);
                return;
            } catch (e) {
                if (!isNetworkError(e)) {
                    const local = await findLocal(c);
                    if (local?.offline && !local.synced) findError.value = t('returns.offlineSaleNotSynced');
                    else findError.value = e.response?.status === 404 ? t('returns.notFound') : errorMessage(e);
                    beepError();
                    return;
                }
            }
        }
        // Offline: only invoices cached on this device.
        const local = await findLocal(c);
        if (local) return loadSale(local);
        const byMobile = await findLocalByMobile(c);
        if (byMobile.length) {
            matches.value = byMobile;
            return;
        }
        findError.value = t('returns.notCachedOffline');
        beepError();
    } finally {
        finding.value = false;
    }
}

async function pickMatch(m) {
    if (m.items) return loadSale(m);
    finding.value = true;
    try {
        const { data } = await api.get(`/sales/${m.id}`);
        loadSale(data);
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        finding.value = false;
    }
}

async function loadById(id) {
    finding.value = true;
    try {
        if (navigator.onLine) {
            const { data } = await api.get(`/sales/${id}`);
            return loadSale(data);
        }
    } catch (e) {
        if (!isNetworkError(e)) {
            findError.value = errorMessage(e);
            return;
        }
    } finally {
        finding.value = false;
    }
    const cached = (await db.all('invoices')).find((i) => String(i.id) === String(id));
    if (cached) loadSale(cached);
    else findError.value = t('returns.notCachedOffline');
}

function setQty(item, value) {
    const max = returnable(item);
    let q = Number(value);
    if (!allowsDecimal(item.unit)) q = Math.round(q);
    selections[item.id].qty = Math.max(0, Math.min(max, Math.round(q * 1000) / 1000));
}

function buildPayload() {
    return {
        sale_id: sale.value.id,
        client_uuid: uuid(),
        refund_method: refundMethod.value,
        note: note.value || null,
        items: selectedItems.value.map((i) => ({
            sale_item_id: i.id,
            qty: Number(selections[i.id].qty),
            reason: selections[i.id].reason,
            reason_note: selections[i.id].reason === 'other' ? selections[i.id].reason_note || null : null,
            resellable: selections[i.id].resellable,
        })),
    };
}

async function confirm() {
    if (!selectedItems.value.length) {
        ui.error(t('returns.selectSomething'));
        return;
    }
    const payload = buildPayload();

    if (refundMethod.value === 'exchange') {
        if (!navigator.onLine) return ui.error(t('returns.exchangeOffline'));
        const { refund_method, ...returnPayload } = payload;
        cart.startExchange({
            return_payload: returnPayload,
            credit: refundTotal.value,
            invoice_no: sale.value.invoice_no,
            customer_name: sale.value.customer_name,
            customer_mobile: sale.value.customer_mobile,
        });
        router.push({ name: 'pos' });
        return;
    }

    busy.value = true;
    try {
        let ret;
        let offline = false;
        if (navigator.onLine) {
            try {
                const { data } = await api.post('/returns', payload, { timeout: 10000 });
                ret = data;
                try {
                    const { data: fresh } = await api.get(`/sales/${sale.value.id}`);
                    await saveInvoice(fresh);
                } catch {
                    /* cache refresh is best effort */
                }
            } catch (e) {
                if (!isNetworkError(e)) throw e;
                offline = true;
            }
        } else {
            offline = true;
        }

        if (offline) ret = await saveOffline(payload);

        for (const item of payload.items) {
            const line = sale.value.items.find((i) => i.id === item.sale_item_id);
            if (item.resellable && line?.product_id) await catalog.applyStockDelta(line.product_id, item.qty);
        }

        result.value = { ret, offline };
        ui.toast(offline ? t('returns.queuedOffline') : t('returns.done'), offline ? 'info' : 'success');
        await printReturn(ret);
    } catch (e) {
        beepError();
        ui.error(errorMessage(e, t('common.somethingWrong')));
    } finally {
        busy.value = false;
    }
}

/** Queue the return and update the cached invoice so it can't be over-returned from this device. */
async function saveOffline(payload) {
    const queued = { ...payload, offline: true, returned_at: new Date().toISOString() };
    await sync.enqueue('return', queued);

    const cached = JSON.parse(JSON.stringify(sale.value));
    const items = payload.items.map((p) => {
        const line = cached.items.find((i) => i.id === p.sale_item_id);
        const amount = refundFor(line.net_total, line.refunded_amount || 0, line.qty, line.returned_qty || 0, p.qty);
        line.returned_qty = Math.round(((line.returned_qty || 0) + p.qty) * 1000) / 1000;
        line.refunded_amount = (line.refunded_amount || 0) + amount;
        line.returnable_qty = Math.round((line.qty - line.returned_qty) * 1000) / 1000;
        return { ...p, title: line.title_snapshot, unit: line.unit, amount };
    });
    const total = items.reduce((s, i) => s + i.amount, 0);
    cached.refunded_total = (cached.refunded_total || 0) + total;
    cached.status = cached.items.every((i) => i.returnable_qty <= 0) ? 'returned' : 'partially_returned';
    await saveInvoice(cached);

    return {
        temp_return_no: nextTempReturnNo(),
        return_no: null,
        sale: { id: cached.id, invoice_no: cached.invoice_no },
        items,
        refund_total: total,
        refund_method: payload.refund_method,
        payments: [{ method: payload.refund_method === 'original' ? originalMethod.value : 'cash', amount: total }],
        returned_at: queued.returned_at,
    };
}

function reset() {
    sale.value = null;
    result.value = null;
    code.value = '';
    note.value = '';
    refundMethod.value = 'cash';
    matches.value = [];
    router.replace({ name: 'return-new' });
}

let stopScan = () => {};
onMounted(() => {
    if (route.query.sale) loadById(route.query.sale);
    else if (route.query.code) {
        code.value = String(route.query.code);
        find();
    }
    stopScan = listenForScans((scanned) => {
        if (!sale.value && !cameraOpen.value) {
            code.value = scanned;
            find(scanned);
        }
    });
});
onBeforeUnmount(() => stopScan());
</script>

<template>
    <div class="mx-auto max-w-4xl p-4 sm:p-6">
        <PageHeader :title="t('returns.title')" :back="sale && !result ? null : { name: 'pos' }">
            <template v-if="sale && !result" #actions>
                <button class="btn btn-ghost" @click="reset"><Icon name="x" :size="18" /> {{ t('common.cancel') }}</button>
            </template>
        </PageHeader>

        <!-- Step 1: find the invoice -->
        <div v-if="!sale" class="card p-4 sm:p-6">
            <h2 class="font-semibold">{{ t('returns.findInvoice') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ t('returns.findHint') }}</p>
            <form class="mt-4 flex gap-2" @submit.prevent="find()">
                <input v-model="code" class="input h-12 min-w-0 flex-1 text-base" :placeholder="t('returns.searchPlaceholder')" autofocus autocomplete="off" />
                <button type="button" class="btn btn-secondary h-12" :title="t('common.scan')" @click="cameraOpen = true"><Icon name="camera" /></button>
                <button class="btn btn-primary h-12" :disabled="finding || !code.trim()">{{ t('returns.find') }}</button>
            </form>
            <p v-if="findError" class="mt-3 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-800">{{ findError }}</p>

            <div v-if="matches.length" class="mt-4">
                <h3 class="mb-2 text-sm font-medium text-slate-600">{{ t('returns.multipleMatches') }}</h3>
                <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200">
                    <li v-for="m in matches" :key="m.id || m.key">
                        <button class="flex min-h-12 w-full items-center gap-3 px-3 py-2 text-left hover:bg-slate-50" @click="pickMatch(m)">
                            <span class="font-mono text-sm font-medium">{{ m.invoice_no || m.temp_invoice_no }}</span>
                            <span class="flex-1 truncate text-sm text-slate-500">{{ dateTime(m.sold_at) }} · {{ m.customer_name }}</span>
                            <span class="num font-semibold">{{ money(m.total) }}</span>
                            <Icon name="chevron-right" :size="16" class="text-slate-400" />
                        </button>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Done -->
        <div v-else-if="result" class="card p-6 text-center">
            <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700"><Icon name="check" :size="28" /></div>
            <h2 class="text-lg font-semibold">{{ result.offline ? t('returns.queuedOffline') : t('returns.done') }}</h2>
            <p class="num mt-1 font-mono text-sm text-slate-500">{{ result.ret.return_no || result.ret.temp_return_no }} · {{ sale.invoice_no }}</p>
            <p class="num mt-3 text-3xl font-bold">{{ money(result.ret.refund_total) }}</p>
            <div class="mt-6 flex flex-wrap justify-center gap-2">
                <button class="btn btn-secondary" @click="printReturn(result.ret)"><Icon name="printer" /> {{ t('returns.printSlip') }}</button>
                <RouterLink v-if="sale.id" class="btn btn-secondary" :to="`/sales/${sale.id}`">{{ t('returns.viewInvoice') }}</RouterLink>
                <button class="btn btn-secondary" @click="reset">{{ t('returns.another') }}</button>
                <RouterLink class="btn btn-primary" :to="{ name: 'pos' }">{{ t('pos.newSale') }}</RouterLink>
            </div>
        </div>

        <!-- Step 2: pick items -->
        <template v-else>
            <div class="card mb-4 flex flex-wrap items-center gap-x-6 gap-y-1 p-4">
                <div>
                    <div class="text-xs text-slate-500">{{ t('returns.originalInvoice') }}</div>
                    <div class="font-mono font-semibold">{{ sale.invoice_no }}</div>
                </div>
                <div class="text-sm text-slate-600">{{ dateTime(sale.sold_at) }}</div>
                <div v-if="sale.customer_name || sale.customer_mobile" class="text-sm text-slate-600">
                    <Icon name="user" :size="14" class="inline" /> {{ [sale.customer_name, sale.customer_mobile].filter(Boolean).join(' · ') }}
                </div>
                <div class="num ml-auto text-lg font-bold">{{ money(sale.total) }}</div>
            </div>

            <p v-if="!returnableItems.length" class="card p-6 text-center text-sm text-slate-600">{{ t('returns.fullyReturned') }}</p>

            <template v-else>
                <h2 class="mb-2 font-semibold">{{ t('returns.pickItems') }}</h2>
                <ul class="space-y-2">
                    <li
                        v-for="item in sale.items"
                        :key="item.id"
                        class="card p-3 sm:p-4"
                        :class="{ 'opacity-50': returnable(item) <= 0, 'ring-2 ring-brand-600/40': selections[item.id]?.qty > 0 }"
                    >
                        <div class="flex flex-wrap items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium">{{ item.title_snapshot }}</div>
                                <div class="num text-xs text-slate-500">
                                    {{ t('returns.sold') }} {{ fmtQty(item.qty, item.unit) }} · {{ t('returns.returnable') }} {{ fmtQty(returnable(item), item.unit) }} ·
                                    {{ t('returns.paidPerUnit', { amount: money(perUnit(item)) }) }}
                                </div>
                            </div>
                            <div v-if="returnable(item) > 0" class="flex items-center gap-1">
                                <button v-if="!allowsDecimal(item.unit)" class="flex h-11 w-11 items-center justify-center rounded-lg bg-slate-100" @click="setQty(item, selections[item.id].qty - 1)"><Icon name="minus" /></button>
                                <input
                                    :value="selections[item.id].qty"
                                    type="number"
                                    min="0"
                                    :max="returnable(item)"
                                    :step="allowsDecimal(item.unit) ? 0.001 : 1"
                                    inputmode="decimal"
                                    class="input num h-11 w-20 text-center"
                                    @change="setQty(item, $event.target.value)"
                                />
                                <button v-if="!allowsDecimal(item.unit)" class="flex h-11 w-11 items-center justify-center rounded-lg bg-slate-100" @click="setQty(item, selections[item.id].qty + 1)"><Icon name="plus" /></button>
                            </div>
                            <div class="num w-24 text-right font-semibold" :class="estimate(item) ? 'text-slate-900' : 'text-slate-300'">{{ money(estimate(item)) }}</div>
                        </div>

                        <div v-if="selections[item.id]?.qty > 0" class="mt-3 grid gap-3 border-t border-slate-100 pt-3 sm:grid-cols-2">
                            <div>
                                <label class="label">{{ t('returns.reason') }}</label>
                                <select v-model="selections[item.id].reason" class="input">
                                    <option v-for="r in REASONS" :key="r" :value="r">{{ t(`returns.reasons.${r}`) }}</option>
                                </select>
                                <input v-if="selections[item.id].reason === 'other'" v-model="selections[item.id].reason_note" class="input mt-2" :placeholder="t('returns.reasonNote')" />
                            </div>
                            <div>
                                <label class="label">{{ t('returns.condition') }}</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        class="rounded-lg border px-3 py-2 text-left text-sm"
                                        :class="selections[item.id].resellable ? 'border-emerald-600 bg-emerald-50 text-emerald-900' : 'border-slate-300'"
                                        @click="selections[item.id].resellable = true"
                                    >
                                        <div class="font-medium">{{ t('returns.resellable') }}</div>
                                        <div class="text-xs opacity-75">{{ t('returns.resellableHint') }}</div>
                                    </button>
                                    <button
                                        class="rounded-lg border px-3 py-2 text-left text-sm"
                                        :class="!selections[item.id].resellable ? 'border-red-500 bg-red-50 text-red-900' : 'border-slate-300'"
                                        @click="selections[item.id].resellable = false"
                                    >
                                        <div class="font-medium">{{ t('returns.notResellable') }}</div>
                                        <div class="text-xs opacity-75">{{ t('returns.notResellableHint') }}</div>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>

                <div class="card mt-4 p-4">
                    <label class="label">{{ t('returns.refundMethod') }}</label>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <button
                            v-for="m in ['cash', 'original', 'exchange']"
                            :key="m"
                            class="min-h-12 rounded-lg border px-3 text-sm font-medium"
                            :class="refundMethod === m ? 'border-brand-700 bg-brand-50 text-brand-900' : 'border-slate-300 text-slate-700'"
                            :disabled="m === 'exchange' && !sync.online"
                            @click="refundMethod = m"
                        >
                            {{ t(`returns.refundMethods.${m}`) }}
                            <span v-if="m === 'original'" class="block text-xs font-normal text-slate-500">{{ t(`common.methods.${originalMethod}`) }}</span>
                        </button>
                    </div>
                    <p v-if="refundMethod === 'exchange'" class="mt-2 text-xs text-slate-500">{{ t('returns.exchangeHint') }}</p>
                    <p v-else-if="!sync.online" class="mt-2 text-xs text-slate-500">{{ t('returns.exchangeOffline') }}</p>
                    <input v-model="note" class="input mt-3" :placeholder="t('returns.note') + ' (' + t('common.optional') + ')'" />
                </div>

                <div class="sticky bottom-20 mt-4 lg:bottom-4">
                    <div class="card flex items-center gap-4 p-3 shadow-lg">
                        <div class="flex-1">
                            <div class="text-xs text-slate-500">{{ refundMethod === 'exchange' ? t('returns.creditApplied') : t('returns.refundTotal') }}</div>
                            <div class="num text-2xl font-bold">{{ money(refundTotal) }}</div>
                        </div>
                        <button class="btn btn-primary btn-lg" :disabled="busy || !selectedItems.length" @click="confirm">
                            {{ busy ? t('returns.processing') : refundMethod === 'exchange' ? t('returns.continueExchange') : t('returns.confirm') }}
                        </button>
                    </div>
                </div>
            </template>
        </template>

        <CameraScanner v-if="cameraOpen" :title="t('returns.findInvoice')" @detected="(c) => { code = c; find(c); }" @close="cameraOpen = false" />
    </div>
</template>
