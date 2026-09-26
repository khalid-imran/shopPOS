<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import db from '@/db';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import KpiCard from '@/components/dashboard/KpiCard.vue';
import DashboardFilters from '@/components/dashboard/DashboardFilters.vue';
import TrendChart from '@/components/dashboard/TrendChart.vue';
import TopProductsChart from '@/components/dashboard/TopProductsChart.vue';
import ShareChart from '@/components/dashboard/ShareChart.vue';
import PaymentMethodsChart from '@/components/dashboard/PaymentMethodsChart.vue';
import LowStockTable from '@/components/dashboard/LowStockTable.vue';
import { useAuth } from '@/stores/auth';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { storage } from '@/utils/device';
import { date, dateTime, money, number, time } from '@/utils/format';

const FILTERS_KEY = 'sk_dashboard_filters';
const CACHE_KEY = 'dashboard_cache';
const CACHE_LIMIT = 6;
const REFRESH_MS = 60 * 1000;
const RANGES = ['today', 'yesterday', 'last_7_days', 'this_month', 'last_month', 'this_year', 'custom'];

const { t } = useI18n();
const auth = useAuth();
const catalog = useCatalog();
const sync = useSync();

/* ---------- Filters (remembered on this device) ---------- */

function restoreFilters() {
    const saved = storage.get(FILTERS_KEY);
    const f = { range: 'today', from: null, to: null, category_id: null, brand_id: null, payment_method: null, ...(saved && typeof saved === 'object' ? saved : {}) };
    if (!RANGES.includes(f.range) || (f.range === 'custom' && !(f.from && f.to))) f.range = 'today';
    return f;
}

const filters = ref(restoreFilters());

const params = computed(() => {
    const f = filters.value;
    const p = { range: f.range };
    if (f.range === 'custom') Object.assign(p, { from: f.from, to: f.to });
    if (f.category_id) p.category_id = f.category_id;
    if (f.brand_id) p.brand_id = f.brand_id;
    if (f.payment_method) p.payment_method = f.payment_method;
    return p;
});
const filtersKey = computed(() => JSON.stringify(params.value));

/* ---------- Data + offline cache ---------- */

const data = ref(null);
const dataKey = ref(null);
const fetchedAt = ref(null);
const loading = ref(true);
const stale = ref(false); // showing cached figures because we could not reach the server
const error = ref('');
let seq = 0;
let timer = null;

async function readCache(key) {
    try {
        const cache = await db.meta(CACHE_KEY);
        if (!cache || typeof cache !== 'object') return null;
        if (cache.key) return cache.key === key ? cache : null; // single-entry shape
        return cache[key] ?? null;
    } catch {
        return null;
    }
}

async function writeCache(key, payload, at) {
    try {
        let cache = await db.meta(CACHE_KEY);
        if (!cache || typeof cache !== 'object' || cache.key) cache = {};
        cache[key] = { key, data: payload, at };
        const keys = Object.keys(cache).sort((a, b) => String(cache[b].at).localeCompare(String(cache[a].at)));
        keys.slice(CACHE_LIMIT).forEach((k) => delete cache[k]);
        await db.meta(CACHE_KEY, cache);
    } catch {
        /* storage full / private mode: not critical */
    }
}

async function load() {
    const id = ++seq;
    const key = filtersKey.value;
    const query = params.value;
    error.value = '';

    // Show what we have for these filters straight away (fast start + offline).
    if (dataKey.value !== key) {
        const cached = await readCache(key);
        if (id !== seq) return;
        if (cached) {
            data.value = cached.data;
            fetchedAt.value = cached.at;
        } else {
            data.value = null;
            fetchedAt.value = null;
        }
        dataKey.value = key;
    }

    if (!navigator.onLine) {
        stale.value = !!data.value;
        loading.value = false;
        return;
    }

    loading.value = true;
    try {
        const res = await api.get('/dashboard', { params: query });
        if (id !== seq) return;
        const at = new Date().toISOString();
        await writeCache(key, res.data, at);
        data.value = res.data;
        fetchedAt.value = at;
        stale.value = false;
    } catch (e) {
        if (id !== seq) return;
        if (isNetworkError(e)) {
            stale.value = !!data.value;
        } else {
            error.value = errorMessage(e, t('dashboard.loadFailed'));
        }
    } finally {
        if (id === seq) loading.value = false;
    }
}

watch(
    filters,
    (f) => {
        storage.set(FILTERS_KEY, f);
        load();
    },
    { deep: true },
);

watch(
    () => sync.online,
    (online) => {
        if (online) load();
        else if (data.value) stale.value = true;
    },
);

function onVisible() {
    if (document.visibilityState !== 'visible') return;
    const age = fetchedAt.value ? Date.now() - new Date(fetchedAt.value).getTime() : Infinity;
    if (age >= REFRESH_MS) load();
}

onMounted(() => {
    load();
    timer = setInterval(() => {
        if (document.visibilityState === 'visible') load();
    }, REFRESH_MS);
    document.addEventListener('visibilitychange', onVisible);
    if (!catalog.categories.length && !catalog.brands.length) catalog.load().catch(() => {});
});

onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', onVisible);
    seq++;
});

/* ---------- Presentation ---------- */

const skeleton = computed(() => !data.value && loading.value);
const kpis = computed(() => data.value?.kpis ?? null);
const range = computed(() => filters.value.range);

const greeting = computed(() => {
    const hour = Number(new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Dhaka', hour: 'numeric', hourCycle: 'h23' }).format(new Date()));
    const part = hour < 12 ? 'morning' : hour < 17 ? 'afternoon' : 'evening';
    const name = (auth.user?.name || '').trim().split(/\s+/)[0] || '';
    return t(`dashboard.greeting.${part}`, { name }).replace(/,\s*$/, '');
});

const periodText = computed(() => {
    const p = data.value?.period;
    if (!p) return '';
    return p.from === p.to ? date(p.from) : t('dashboard.period', { from: date(p.from), to: date(p.to) });
});

const subtitle = computed(() => [auth.shop?.name, periodText.value].filter(Boolean).join(' · '));

const salesLabel = computed(() => {
    if (range.value === 'today') return t('dashboard.kpi.todaySales');
    const label = range.value === 'custom' ? periodText.value || t('common.ranges.custom') : t(`common.ranges.${range.value}`);
    return t('dashboard.kpi.salesRange', { range: label });
});

function rangeQuery() {
    const f = filters.value;
    return f.range === 'custom' ? { from: f.from, to: f.to } : { range: f.range };
}

const plural = (key, n) => t(key, { n: number(n) }, n);

const cards = computed(() => {
    const k = kpis.value;
    if (!k) return [];
    return [
        {
            key: 'sales',
            hero: true,
            label: salesLabel.value,
            value: money(k.sales.net),
            sub: plural('dashboard.kpi.invoices', k.sales.invoices),
            change: k.sales.change_pct ?? null,
            changeLabel: t('dashboard.kpi.vsPrevious'),
            icon: 'receipt',
            to: { path: '/sales', query: rangeQuery() },
        },
        {
            key: 'month',
            label: t('dashboard.kpi.monthlyRevenue'),
            value: money(k.monthly_revenue.net),
            change: k.monthly_revenue.change_pct ?? null,
            changeLabel: t('dashboard.kpi.vsLastMonth'),
            icon: 'chart',
            to: { path: '/sales', query: { range: 'this_month' } },
        },
        {
            key: 'profit',
            label: t('dashboard.kpi.grossProfit'),
            value: money(k.gross_profit_month.value),
            sub:
                k.gross_profit_month.margin_pct === null || k.gross_profit_month.margin_pct === undefined
                    ? t('dashboard.kpi.noMargin')
                    : t('dashboard.kpi.margin', { pct: `${number(k.gross_profit_month.margin_pct, 1)}%` }),
            icon: 'wallet',
        },
        {
            key: 'basket',
            label: t('dashboard.kpi.averageBasket'),
            value: money(k.average_basket),
            sub: t('dashboard.kpi.perInvoice'),
            icon: 'cart',
            tone: 'slate',
        },
        {
            key: 'returns',
            label: t('dashboard.kpi.returns'),
            value: money(k.returns.value),
            sub: plural('dashboard.kpi.returnsCount', k.returns.count),
            icon: 'undo',
            tone: 'slate',
            to: { path: '/returns', query: rangeQuery() },
        },
        {
            key: 'low',
            label: t('dashboard.kpi.lowStock'),
            value: number(k.low_stock),
            sub: k.low_stock ? t('dashboard.kpi.needsRestock') : t('dashboard.kpi.allGood'),
            icon: 'alert',
            tone: k.low_stock ? 'amber' : 'slate',
            to: { path: '/inventory', query: { stock: 'low' } },
        },
        {
            key: 'out',
            label: t('dashboard.kpi.outOfStock'),
            value: number(k.out_of_stock),
            sub: plural('dashboard.kpi.products', k.out_of_stock),
            icon: 'box',
            tone: k.out_of_stock ? 'red' : 'slate',
            to: { path: '/inventory', query: { stock: 'out' } },
        },
    ];
});

const isToday = computed(() => range.value === 'today');
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader :title="greeting" :subtitle="subtitle">
            <template #actions>
                <span v-if="fetchedAt" class="num hidden text-xs text-slate-500 sm:inline">{{ t('common.lastUpdated', { time: time(fetchedAt) }) }}</span>
                <button
                    type="button"
                    class="btn btn-secondary px-3"
                    :disabled="loading || !sync.online"
                    :aria-label="t('dashboard.refreshNow')"
                    :title="t('dashboard.refreshNow')"
                    @click="load"
                >
                    <Icon name="refresh" :size="18" :class="{ 'animate-spin': loading && !skeleton }" />
                    <span class="hidden md:inline">{{ t('common.refresh') }}</span>
                </button>
            </template>
        </PageHeader>

        <p v-if="fetchedAt" class="num -mt-2 mb-3 text-xs text-slate-500 sm:hidden">{{ t('common.lastUpdated', { time: time(fetchedAt) }) }}</p>

        <div v-if="stale && data" class="mb-4 flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900" role="status">
            <Icon name="wifi-off" :size="18" />
            <span>{{ t('common.offlineBanner', { time: dateTime(fetchedAt) }) }}</span>
        </div>

        <div v-if="error && data" class="mb-4 flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-800" role="alert">
            <Icon name="alert" :size="18" />
            <span class="flex-1">{{ error }}</span>
            <button type="button" class="btn btn-ghost btn-sm text-red-800" @click="load">{{ t('common.retry') }}</button>
        </div>

        <DashboardFilters v-model="filters" :categories="catalog.categories" :brands="catalog.brands" class="mb-4" />

        <!-- Nothing to show: offline with no cache, or the request failed -->
        <div v-if="!data && !loading" class="card">
            <EmptyState
                v-if="error"
                icon="alert"
                :title="t('dashboard.loadFailed')"
                :body="error"
            >
                <button type="button" class="btn btn-primary" @click="load"><Icon name="refresh" :size="18" />{{ t('common.retry') }}</button>
            </EmptyState>
            <EmptyState v-else icon="wifi-off" :title="t('dashboard.offlineEmpty')" :body="t('dashboard.offlineEmptyHint')">
                <button type="button" class="btn btn-secondary" :disabled="!sync.online" @click="load"><Icon name="refresh" :size="18" />{{ t('common.retry') }}</button>
            </EmptyState>
        </div>

        <template v-else>
            <!-- KPI cards: 2 per row on phones, 4 per row from lg; the sales card spans two -->
            <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                <template v-if="skeleton">
                    <KpiCard v-for="i in 7" :key="i" label="" loading :hero="i === 1" :class="i === 1 ? 'col-span-2' : ''" />
                </template>
                <KpiCard
                    v-for="c in cards"
                    v-else
                    :key="c.key"
                    :label="c.label"
                    :value="c.value"
                    :sub="c.sub"
                    :change="c.change"
                    :change-label="c.changeLabel"
                    :icon="c.icon"
                    :tone="c.tone"
                    :to="c.to"
                    :hero="c.hero"
                    :class="c.hero ? 'col-span-2' : ''"
                />
            </div>

            <div class="mt-4 grid gap-4 lg:grid-cols-3">
                <TrendChart
                    class="lg:col-span-2"
                    :trend="data?.trend || []"
                    :granularity="data?.period?.granularity || 'day'"
                    :is-today="isToday"
                    :loading="skeleton"
                />
                <PaymentMethodsChart :methods="data?.payment_methods || []" :loading="skeleton" />
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <TopProductsChart :top="data?.top_products || { by_qty: [], by_revenue: [] }" :loading="skeleton" />
                <ShareChart :by-category="data?.by_category || []" :by-brand="data?.by_brand || []" :loading="skeleton" />
            </div>

            <LowStockTable
                class="mt-4"
                :items="data?.low_stock_items || []"
                :count="(kpis?.low_stock || 0) + (kpis?.out_of_stock || 0)"
                :loading="skeleton"
            />
        </template>
    </div>
</template>
