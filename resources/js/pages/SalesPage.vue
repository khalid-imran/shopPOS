<script setup>
import { computed, ref, toRaw, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import db from '@/db';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { offlineInvoices, localInvoice } from '@/services/invoices';
import { money, dateTime, number } from '@/utils/format';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import Icon from '@/components/Icon.vue';
import DateRangeFilter from '@/components/sales/DateRangeFilter.vue';
import SummaryStrip from '@/components/sales/SummaryStrip.vue';
import SalesList from '@/components/sales/SalesList.vue';
import ListSkeleton from '@/components/sales/ListSkeleton.vue';
import {
    PAYMENT_FILTERS,
    STATUSES,
    RANGES,
    cleanQuery,
    filterLocal,
    isInvoiceRecord,
    newestFirst,
    paginateLocal,
    useDebounce,
} from '@/components/sales/helpers';

const PER_PAGE = 25;

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const sync = useSync();
const ui = useUi();

// ---- Filters live in the URL (?q=&payment_method=&status=&range=&from=&to=&page=) ----
const str = (v) => (typeof v === 'string' ? v : '');
const filters = computed(() => ({
    q: str(route.query.q),
    payment_method: PAYMENT_FILTERS.includes(route.query.payment_method) ? route.query.payment_method : '',
    status: STATUSES.includes(route.query.status) ? route.query.status : '',
    range: RANGES.includes(route.query.range) ? route.query.range : '',
    from: str(route.query.from),
    to: str(route.query.to),
}));
const page = computed(() => Math.max(1, Number(route.query.page) || 1));
const hasFilters = computed(() => Object.values(filters.value).some(Boolean));

function setQuery(patch) {
    router.replace({ query: cleanQuery({ ...route.query, page: undefined, ...patch }) });
}

const search = ref(filters.value.q);
const pushSearch = useDebounce((value) => {
    if (value.trim() !== filters.value.q) setQuery({ q: value.trim() });
}, 300);
watch(search, (v) => pushSearch(v));

function clearFilters() {
    search.value = '';
    pushSearch.cancel();
    router.replace({ query: {} });
}

// ---- Data ----
const loading = ref(true);
const offlineMode = ref(false);
const result = ref(null); // { data, meta, summary }
const pendingAll = ref([]); // unsynced offline invoices on this device
const failedLocal = ref({}); // client_uuid → cached invoice for failed outbox sales
const retrying = ref(null);

const failedSales = computed(() => sync.failed.filter((i) => i.type === 'sale'));
const failedMap = computed(() => Object.fromEntries(failedSales.value.map((i) => [i.client_uuid, i.error || t('common.somethingWrong')])));

const pendingShown = computed(() => {
    if (offlineMode.value || page.value !== 1) return [];
    return filterLocal(pendingAll.value, filters.value).filter((s) => !failedMap.value[s.key]);
});

async function refreshLocal() {
    try {
        pendingAll.value = await offlineInvoices();
        const pairs = await Promise.all(failedSales.value.map(async (i) => [i.client_uuid, await localInvoice(i.client_uuid)]));
        failedLocal.value = Object.fromEntries(pairs);
    } catch {
        pendingAll.value = [];
    }
}

let requestId = 0;

async function load() {
    const id = ++requestId;
    loading.value = true;
    await refreshLocal();
    if (!sync.online) return loadOffline(id);
    try {
        const { data } = await api.get('/sales', { params: { ...cleanQuery(filters.value), page: page.value, per_page: PER_PAGE } });
        if (id !== requestId) return;
        offlineMode.value = false;
        result.value = {
            data: data.data,
            meta: { current_page: data.current_page, last_page: data.last_page, from: data.from, to: data.to, total: data.total },
            summary: data.summary,
        };
    } catch (e) {
        if (id !== requestId) return;
        if (isNetworkError(e)) return loadOffline(id);
        ui.error(errorMessage(e));
        if (!result.value) result.value = { data: [], meta: { total: 0 }, summary: { count: 0, total: 0, refunded: 0 } };
    } finally {
        if (id === requestId) loading.value = false;
    }
}

async function loadOffline(id) {
    let all = [];
    try {
        all = (await db.all('invoices')).filter(isInvoiceRecord).sort(newestFirst);
    } catch {
        /* IndexedDB unavailable */
    }
    if (id !== requestId) return;
    const matched = filterLocal(all, filters.value);
    const { data, meta } = paginateLocal(matched, page.value, PER_PAGE);
    offlineMode.value = true;
    result.value = {
        data,
        meta,
        summary: {
            count: matched.length,
            total: matched.reduce((s, i) => s + (i.total || 0), 0),
            refunded: matched.reduce((s, i) => s + (i.refunded_total || 0), 0),
        },
    };
    loading.value = false;
}

watch(
    () => route.query,
    () => {
        if (route.name !== 'sales') return;
        if (search.value.trim() !== filters.value.q) search.value = filters.value.q;
        load();
    },
    { immediate: true },
);

// Connection changed → switch between server list and device cache.
watch(() => sync.online, () => load());

// Queue changed (a sale synced / failed) → refresh the offline section, and the list when something landed.
watch(
    () => sync.items.length,
    (n, o) => {
        refreshLocal();
        if (n < o && sync.online) load();
    },
);
watch(() => failedSales.value.length, () => refreshLocal());

async function retry(item) {
    retrying.value = item.client_uuid;
    try {
        await sync.retry(toRaw(item));
        const still = sync.failed.find((i) => i.client_uuid === item.client_uuid);
        if (still) ui.error(still.error || t('common.somethingWrong'));
        else if (!sync.items.some((i) => i.client_uuid === item.client_uuid)) ui.success(t('sales.syncedOk'));
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        retrying.value = null;
    }
}

function changePage(p) {
    setQuery({ page: p });
}

const summaryItems = computed(() => {
    const s = result.value?.summary || { count: 0, total: 0, refunded: 0 };
    return [
        { label: t('sales.summary.invoices'), value: number(s.count) },
        { label: t('sales.summary.total'), value: money(s.total) },
        { label: t('sales.summary.refunded'), value: money(s.refunded), tone: s.refunded ? 'text-red-600' : 'text-slate-900' },
    ];
});

const rows = computed(() => result.value?.data || []);
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader :title="t('sales.title')" :subtitle="offlineMode ? t('sales.subtitleOffline') : t('sales.subtitle')">
            <template #actions>
                <RouterLink to="/pos" class="btn btn-primary"><Icon name="cart" :size="18" />{{ t('sales.newSale') }}</RouterLink>
            </template>
        </PageHeader>

        <div v-if="offlineMode" class="mb-4 flex items-start gap-3 rounded-xl bg-slate-800 px-4 py-3 text-sm text-white">
            <Icon name="wifi-off" :size="18" class="mt-0.5" />
            <p>{{ t('sales.offlineNotice') }}</p>
        </div>

        <!-- Filters -->
        <div class="card space-y-3 p-4">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-[minmax(0,1fr)_11rem_11rem]">
                <div class="relative col-span-2 sm:col-span-1">
                    <Icon name="search" :size="18" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="search"
                        type="search"
                        inputmode="search"
                        class="input pr-11 pl-10"
                        :placeholder="t('sales.searchPlaceholder')"
                        :aria-label="t('common.search')"
                    />
                    <button
                        v-if="search"
                        type="button"
                        class="absolute top-0 right-0 flex h-11 w-11 items-center justify-center text-slate-400 hover:text-slate-600"
                        :aria-label="t('common.clear')"
                        @click="search = ''"
                    >
                        <Icon name="x" :size="18" />
                    </button>
                </div>
                <select class="input" :value="filters.payment_method" :aria-label="t('sales.filters.method')" @change="setQuery({ payment_method: $event.target.value })">
                    <option value="">{{ t('sales.filters.allMethods') }}</option>
                    <option v-for="m in PAYMENT_FILTERS" :key="m" :value="m">{{ t(`common.methods.${m}`) }}</option>
                </select>
                <select class="input" :value="filters.status" :aria-label="t('sales.filters.status')" @change="setQuery({ status: $event.target.value })">
                    <option value="">{{ t('sales.filters.allStatuses') }}</option>
                    <option v-for="s in STATUSES" :key="s" :value="s">{{ t(`sales.statuses.${s}`) }}</option>
                </select>
            </div>
            <DateRangeFilter :range="filters.range" :from="filters.from" :to="filters.to" @change="setQuery($event)" />
        </div>

        <SummaryStrip class="mt-4" :items="summaryItems" :loading="loading && !result" />

        <!-- Sales the server rejected -->
        <section v-if="failedSales.length" class="card mt-4 overflow-hidden border-red-200">
            <div class="flex items-center gap-2 border-b border-red-100 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">
                <Icon name="alert" :size="18" />
                {{ t('sales.failedTitle', { n: failedSales.length }, failedSales.length) }}
            </div>
            <p class="px-4 pt-3 text-xs text-slate-500">{{ t('sales.failedHint') }}</p>
            <ul class="divide-y divide-slate-100">
                <li v-for="item in failedSales" :key="item.client_uuid" class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                            <span class="num font-semibold text-slate-900">
                                {{ failedLocal[item.client_uuid]?.temp_invoice_no || item.payload?.temp_invoice_no || item.client_uuid.slice(0, 8) }}
                            </span>
                            <span class="text-xs text-slate-500">{{ dateTime(item.payload?.sold_at || item.created_at) }}</span>
                            <span v-if="failedLocal[item.client_uuid]" class="num text-sm font-medium text-slate-700">{{ money(failedLocal[item.client_uuid].total) }}</span>
                        </div>
                        <p class="mt-0.5 text-sm break-words text-red-700">{{ item.error || t('common.somethingWrong') }}</p>
                    </div>
                    <div class="flex gap-2">
                        <RouterLink v-if="failedLocal[item.client_uuid]" :to="`/sales/local-${item.client_uuid}`" class="btn btn-secondary">
                            {{ t('sales.view') }}
                        </RouterLink>
                        <button type="button" class="btn btn-primary" :disabled="!sync.online || sync.syncing || retrying === item.client_uuid" @click="retry(item)">
                            <Icon name="refresh" :size="16" :class="{ 'animate-spin': retrying === item.client_uuid }" />
                            {{ t('common.retry') }}
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <!-- Offline sales still waiting to reach the server -->
        <section v-if="pendingShown.length" class="card mt-4 overflow-hidden border-amber-200">
            <div class="flex flex-wrap items-center gap-2 border-b border-amber-100 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-900">
                <Icon name="clock" :size="18" />
                <span class="flex-1 py-1.5">{{ t('sales.pendingTitle', { n: pendingShown.length }, pendingShown.length) }}</span>
                <button v-if="sync.online" type="button" class="btn btn-ghost -mr-2 text-amber-900" :disabled="sync.syncing" @click="sync.flush()">
                    <Icon name="refresh" :size="16" :class="{ 'animate-spin': sync.syncing }" />
                    {{ sync.syncing ? t('common.syncing') : t('common.syncNow') }}
                </button>
            </div>
            <SalesList :sales="pendingShown" />
        </section>

        <!-- Main list -->
        <section class="card mt-4 overflow-hidden">
            <ListSkeleton v-if="loading && !result" />
            <EmptyState
                v-else-if="!rows.length"
                icon="receipt"
                :title="hasFilters ? t('sales.empty') : offlineMode ? t('sales.emptyOffline') : t('sales.emptyAll')"
                :body="hasFilters ? t('sales.emptyBody') : offlineMode ? '' : t('sales.emptyAllBody')"
            >
                <button v-if="hasFilters" type="button" class="btn btn-secondary" @click="clearFilters">{{ t('sales.filters.clear') }}</button>
                <RouterLink v-else-if="!offlineMode" to="/pos" class="btn btn-primary">{{ t('sales.newSale') }}</RouterLink>
            </EmptyState>
            <div v-else class="transition-opacity" :class="{ 'opacity-60': loading }">
                <SalesList :sales="rows" :failed="failedMap" />
            </div>
        </section>
        <Pagination v-if="result?.meta" :meta="result.meta" @page="changePage" />
    </div>
</template>
