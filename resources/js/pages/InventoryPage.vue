<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import StockBadge from '@/components/StockBadge.vue';
import Icon from '@/components/Icon.vue';
import CameraScanner from '@/components/CameraScanner.vue';
import ProductCard from '@/components/inventory/ProductCard.vue';
import ProductThumb from '@/components/inventory/ProductThumb.vue';
import StockInModal from '@/components/inventory/StockInModal.vue';
import ImportModal from '@/components/inventory/ImportModal.vue';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { money, date as fmtDate } from '@/utils/format';
import { hasOffer, offerLabel, offerPrice } from '@/utils/discount';
import { storage } from '@/utils/device';
import { createScanDetector, listenForScans } from '@/utils/scanner';
import { beepError, beepOk } from '@/utils/feedback';

const PER_PAGE = 36;
const SORTS = {
    name: { sort: 'name', dir: 'asc' },
    name_desc: { sort: 'name', dir: 'desc' },
    price_asc: { sort: 'price', dir: 'asc' },
    price_desc: { sort: 'price', dir: 'desc' },
    stock_asc: { sort: 'stock', dir: 'asc' },
    stock_desc: { sort: 'stock', dir: 'desc' },
    updated: { sort: 'updated', dir: 'desc' },
    best_selling: { sort: 'best_selling', dir: 'desc' },
};
const STOCK_FILTERS = ['', 'in', 'low', 'out'];

const route = useRoute();
const router = useRouter();
const { t } = useI18n();
const catalog = useCatalog();
const sync = useSync();
const ui = useUi();

// ---------- Filters live in the URL ----------
const filters = computed(() => {
    const q = route.query;
    return {
        q: String(q.q ?? ''),
        category_id: q.category_id ? String(q.category_id) : '',
        brand_id: q.brand_id ? String(q.brand_id) : '',
        stock: ['in', 'low', 'out'].includes(q.stock) ? q.stock : '',
        status: ['active', 'inactive'].includes(q.status) ? q.status : 'all',
        sort: Object.values(SORTS).some((s) => s.sort === q.sort) ? q.sort : 'name',
        dir: q.dir === 'desc' ? 'desc' : 'asc',
        page: Math.max(1, Number(q.page) || 1),
    };
});

function setFilters(patch, { resetPage = true } = {}) {
    const next = { ...filters.value, ...(resetPage ? { page: 1 } : {}), ...patch };
    const query = {};
    if (next.q) query.q = next.q;
    if (next.category_id) query.category_id = next.category_id;
    if (next.brand_id) query.brand_id = next.brand_id;
    if (next.stock) query.stock = next.stock;
    if (next.status !== 'all') query.status = next.status;
    if (next.sort !== 'name' || next.dir !== 'asc') {
        query.sort = next.sort;
        query.dir = next.dir;
    }
    if (next.page > 1) query.page = String(next.page);
    router.replace({ query });
}

const sortKey = computed({
    get: () => Object.keys(SORTS).find((k) => SORTS[k].sort === filters.value.sort && (SORTS[k].dir === filters.value.dir || ['updated', 'best_selling'].includes(k))) || 'name',
    set: (k) => setFilters(SORTS[k]),
});

const hasFilters = computed(() => {
    const f = filters.value;
    return !!(f.q || f.category_id || f.brand_id || f.stock || f.status !== 'all');
});
const advancedCount = computed(() => {
    const f = filters.value;
    return [f.category_id, f.brand_id, f.status !== 'all' ? f.status : ''].filter(Boolean).length;
});

function clearFilters() {
    search.value = '';
    router.replace({ query: {} });
}

// ---------- Search (debounced) + barcode scanning ----------
const search = ref(filters.value.q);
const detector = createScanDetector();
let searchTimer = null;

watch(search, (v) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        if (v.trim() !== filters.value.q) setFilters({ q: v.trim() });
    }, 300);
});
watch(
    () => filters.value.q,
    (q) => {
        if (q !== search.value.trim()) search.value = q;
    },
);

function onSearchKey(e) {
    detector.key(e);
}

async function onSearchEnter() {
    const term = search.value.trim();
    const fromScanner = detector.wasScan(term.length);
    detector.reset();
    if (!term) return;
    const handled = await openByCode(term, fromScanner || /^\d{8,14}$/.test(term));
    if (!handled) {
        clearTimeout(searchTimer);
        if (term !== filters.value.q) setFilters({ q: term });
    }
}

/** Jump to the product with this barcode/SKU; offer to create it if it looks like an unknown barcode. */
async function openByCode(code, looksLikeBarcode) {
    const clean = String(code).trim();
    if (!clean) return false;
    const local = catalog.findByCode(clean);
    let product = local;
    if (!product && online.value && (looksLikeBarcode || !/\s/.test(clean))) {
        try {
            const { data } = await api.get('/products/lookup', { params: { code: clean } });
            product = data;
        } catch {
            /* not found */
        }
    }
    if (product) {
        beepOk();
        search.value = '';
        router.push({ name: 'product', params: { id: product.id } });
        return true;
    }
    if (!looksLikeBarcode) return false;

    beepError();
    if (!online.value) {
        ui.error(t('inventory.notFoundCode', { code: clean }));
        return true;
    }
    const ok = await ui.confirm({
        title: t('inventory.notFoundCode', { code: clean }),
        message: t('inventory.addWithBarcodeBody', { code: clean }),
        confirmText: t('inventory.addWithBarcode'),
    });
    if (ok) router.push({ name: 'product-new', query: { barcode: clean } });
    return true;
}

const scanning = ref(false);
let stopScanListener = null;

// ---------- Data ----------
const networkFailed = ref(false);
const online = computed(() => sync.online && !networkFailed.value);

const serverPage = ref(null);
const loading = ref(false);
const loadError = ref('');
let requestSeq = 0;

async function load() {
    if (!sync.online) return;
    const seq = ++requestSeq;
    loading.value = true;
    loadError.value = '';
    const f = filters.value;
    try {
        const { data } = await api.get('/products', {
            params: {
                q: f.q || undefined,
                category_id: f.category_id || undefined,
                brand_id: f.brand_id || undefined,
                stock: f.stock || undefined,
                status: f.status,
                sort: f.sort,
                dir: f.dir,
                page: f.page,
                per_page: PER_PAGE,
            },
        });
        if (seq !== requestSeq) return;
        serverPage.value = data;
        networkFailed.value = false;
        if (data.last_page && f.page > data.last_page) setFilters({ page: data.last_page }, { resetPage: false });
    } catch (e) {
        if (seq !== requestSeq) return;
        if (isNetworkError(e)) networkFailed.value = true;
        else loadError.value = errorMessage(e);
    } finally {
        if (seq === requestSeq) loading.value = false;
    }
}

const categoryName = computed(() => new Map(catalog.categories.map((c) => [c.id, c.name])));
const brandName = computed(() => new Map(catalog.brands.map((b) => [b.id, b.name])));

/** Offline: filter / sort / paginate the IndexedDB catalogue on the device. */
const offlinePage = computed(() => {
    const f = filters.value;
    const q = f.q.toLowerCase();
    const cat = f.category_id ? Number(f.category_id) : null;
    const brand = f.brand_id ? Number(f.brand_id) : null;

    let list = catalog.products.filter((p) => {
        if (q && !(p.title.toLowerCase().includes(q) || p.sku?.toLowerCase().startsWith(q) || p.barcode === f.q)) return false;
        if (cat && p.category_id !== cat) return false;
        if (brand && p.brand_id !== brand) return false;
        if (f.status !== 'all' && p.status !== f.status) return false;
        const s = Number(p.stock_qty);
        if (f.stock === 'out' && s > 0) return false;
        if (f.stock === 'in' && s <= 0) return false;
        if (f.stock === 'low' && !(s > 0 && s <= Number(p.low_stock_threshold))) return false;
        return true;
    });

    const dir = f.dir === 'desc' ? -1 : 1;
    const cmp = {
        name: (a, b) => a.title.localeCompare(b.title) * dir,
        price: (a, b) => (a.price - b.price) * dir,
        stock: (a, b) => (a.stock_qty - b.stock_qty) * dir,
        updated: (a, b) => String(b.updated_at || '').localeCompare(String(a.updated_at || '')),
        best_selling: (a, b) => (b.sold_qty || 0) - (a.sold_qty || 0),
    }[f.sort];
    if (!(f.sort === 'name' && dir === 1)) list = [...list].sort(cmp); // catalogue is already sorted by title

    const total = list.length;
    const lastPage = Math.max(1, Math.ceil(total / PER_PAGE));
    const page = Math.min(f.page, lastPage);
    const start = (page - 1) * PER_PAGE;
    const data = list.slice(start, start + PER_PAGE).map((p) => ({
        ...p,
        category: categoryName.value.get(p.category_id) ?? null,
        brand: brandName.value.get(p.brand_id) ?? null,
    }));
    return { data, current_page: page, last_page: lastPage, from: total ? start + 1 : null, to: start + data.length, total };
});

const result = computed(() => (online.value ? serverPage.value : offlinePage.value));
const products = computed(() => result.value?.data ?? []);

watch(
    () => route.query,
    () => {
        if (route.name === 'inventory' && online.value) load();
    },
    { deep: true },
);
watch(
    () => sync.online,
    (v) => {
        if (v) {
            networkFailed.value = false;
            load();
            loadIssues();
        }
    },
);

// ---------- Stock issues count ----------
const serverIssues = ref(null);
const issuesCount = computed(() => (online.value && serverIssues.value !== null ? serverIssues.value : catalog.products.filter((p) => Number(p.stock_qty) < 0).length));

async function loadIssues() {
    if (!sync.online) return;
    try {
        const { data } = await api.get('/stock/issues');
        serverIssues.value = Array.isArray(data) ? data.length : 0;
    } catch {
        serverIssues.value = null;
    }
}

// ---------- View + selection ----------
const view = ref(storage.get('sk_inventory_view', 'grid') === 'table' ? 'table' : 'grid');
watch(view, (v) => storage.set('sk_inventory_view', v));
const showFilters = ref(false);

const selected = ref([]);
const selectedSet = computed(() => new Set(selected.value));
const allOnPageSelected = computed(() => products.value.length > 0 && products.value.every((p) => selectedSet.value.has(p.id)));

function toggle(id) {
    selected.value = selectedSet.value.has(id) ? selected.value.filter((x) => x !== id) : [...selected.value, id];
}
function toggleAllOnPage() {
    const ids = products.value.map((p) => p.id);
    if (allOnPageSelected.value) selected.value = selected.value.filter((id) => !ids.includes(id));
    else selected.value = [...new Set([...selected.value, ...ids])];
}

const bulkBusy = ref(false);
async function bulkStatus(status) {
    if (!selected.value.length) return;
    bulkBusy.value = true;
    try {
        const { data } = await api.post('/products/bulk-status', { ids: selected.value, status });
        ui.success(t('inventory.bulkUpdated', data.updated ?? selected.value.length));
        selected.value = [];
        await load();
        catalog.refresh().catch(() => {});
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        bulkBusy.value = false;
    }
}

function printSelected() {
    router.push({ name: 'labels', query: selected.value.length ? { ids: selected.value.join(',') } : {} });
}

// ---------- Export / import / stock in ----------
const exportUrl = computed(() => {
    const f = filters.value;
    const params = new URLSearchParams();
    for (const key of ['q', 'category_id', 'brand_id', 'stock']) if (f[key]) params.set(key, f[key]);
    params.set('status', f.status);
    return `/api/products/export?${params.toString()}`;
});

const moreOpen = ref(false);
const importing = ref(false);
const stockIn = ref(false);

const stockInInitial = computed(() => {
    const pageMap = new Map(products.value.map((p) => [p.id, p]));
    return selected.value.map((id) => catalog.byId.get(id) || pageMap.get(id)).filter(Boolean);
});

function onImported() {
    load();
    loadIssues();
    catalog.refresh().catch(() => {});
}

function onStockSaved() {
    selected.value = [];
    load();
    loadIssues();
}

function goPage(page) {
    setFilters({ page }, { resetPage: false });
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

onMounted(() => {
    load();
    loadIssues();
    stopScanListener = listenForScans((code) => openByCode(code, true));
});
onBeforeUnmount(() => {
    clearTimeout(searchTimer);
    stopScanListener?.();
});
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader :title="t('inventory.title')" :subtitle="result ? t('inventory.subtitle', result.total ?? 0) : ''">
            <template #actions>
                <template v-if="online">
                    <button type="button" class="btn btn-secondary" @click="stockIn = true">
                        <Icon name="download" :size="18" />
                        <span>{{ t('inventory.stockIn') }}</span>
                    </button>
                    <RouterLink :to="{ name: 'product-new' }" class="btn btn-primary">
                        <Icon name="plus" :size="18" />
                        <span>{{ t('inventory.addProduct') }}</span>
                    </RouterLink>
                </template>
                <div class="relative">
                    <button type="button" class="btn btn-secondary px-3" :aria-label="t('inventory.more')" :aria-expanded="moreOpen" @click="moreOpen = !moreOpen">
                        <Icon name="more" />
                    </button>
                    <template v-if="moreOpen">
                        <div class="fixed inset-0 z-20" @click="moreOpen = false"></div>
                        <div class="absolute right-0 z-30 mt-1 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg" @click="moreOpen = false">
                            <button v-if="online" type="button" class="flex min-h-11 w-full items-center gap-3 px-4 text-left text-sm hover:bg-slate-50" @click="importing = true">
                                <Icon name="upload" :size="18" class="text-slate-500" /> {{ t('inventory.importCsv') }}
                            </button>
                            <a v-if="online" :href="exportUrl" download class="flex min-h-11 w-full items-center gap-3 px-4 text-sm hover:bg-slate-50">
                                <Icon name="download" :size="18" class="text-slate-500" /> {{ t('inventory.exportCsv') }}
                            </a>
                            <button type="button" class="flex min-h-11 w-full items-center gap-3 px-4 text-left text-sm hover:bg-slate-50" @click="printSelected">
                                <Icon name="barcode" :size="18" class="text-slate-500" /> {{ t('inventory.printLabels') }}
                            </button>
                            <RouterLink :to="{ name: 'stock-issues' }" class="flex min-h-11 w-full items-center gap-3 px-4 text-sm hover:bg-slate-50">
                                <Icon name="alert" :size="18" class="text-slate-500" /> {{ t('inventory.issues.link') }}
                                <span v-if="issuesCount" class="badge badge-red ml-auto">{{ issuesCount }}</span>
                            </RouterLink>
                        </div>
                    </template>
                </div>
            </template>
        </PageHeader>

        <!-- Offline notice -->
        <div v-if="!online" class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <Icon name="wifi-off" :size="20" class="mt-0.5" />
            <div>
                <p class="font-medium">{{ t('common.offlineReadOnly') }}</p>
                <p class="text-amber-800">{{ t('inventory.offlineList') }}</p>
            </div>
        </div>

        <!-- Negative stock banner -->
        <RouterLink
            v-if="issuesCount > 0"
            :to="{ name: 'stock-issues' }"
            class="mb-4 flex min-h-11 items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 hover:bg-red-100"
        >
            <Icon name="alert" :size="20" />
            <span class="flex-1">{{ t('inventory.issuesBanner', issuesCount) }}</span>
            <span class="font-semibold">{{ t('inventory.review') }}</span>
            <Icon name="chevron-right" :size="18" />
        </RouterLink>

        <!-- Search + view -->
        <div class="flex gap-2">
            <div class="relative min-w-0 flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><Icon name="search" :size="18" /></span>
                <input
                    v-model="search"
                    type="search"
                    class="input pl-10"
                    :placeholder="t('inventory.searchPlaceholder')"
                    :title="t('inventory.scanHint')"
                    autocomplete="off"
                    enterkeyhint="search"
                    @keydown="onSearchKey"
                    @keydown.enter.prevent="onSearchEnter"
                />
            </div>
            <button type="button" class="btn btn-secondary px-3" :aria-label="t('common.scanBarcode')" @click="scanning = true">
                <Icon name="scan" />
                <span class="hidden md:inline">{{ t('common.scan') }}</span>
            </button>
            <button type="button" class="btn btn-secondary relative px-3 sm:hidden" :aria-label="t('common.filters')" :aria-expanded="showFilters" @click="showFilters = !showFilters">
                <Icon name="filter" />
                <span v-if="advancedCount" class="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-700 px-1 text-xs text-white">{{ advancedCount }}</span>
            </button>
            <button
                type="button"
                class="btn btn-secondary px-3 sm:hidden"
                :aria-label="view === 'grid' ? t('inventory.tableView') : t('inventory.gridView')"
                @click="view = view === 'grid' ? 'table' : 'grid'"
            >
                <Icon :name="view === 'grid' ? 'list' : 'grid'" />
            </button>
            <div class="hidden rounded-lg border border-slate-300 bg-white p-0.5 sm:flex">
                <button
                    type="button"
                    class="flex h-10 w-10 items-center justify-center rounded-md"
                    :class="view === 'grid' ? 'bg-brand-50 text-brand-800' : 'text-slate-500'"
                    :aria-label="t('inventory.gridView')"
                    :aria-pressed="view === 'grid'"
                    @click="view = 'grid'"
                >
                    <Icon name="grid" />
                </button>
                <button
                    type="button"
                    class="flex h-10 w-10 items-center justify-center rounded-md"
                    :class="view === 'table' ? 'bg-brand-50 text-brand-800' : 'text-slate-500'"
                    :aria-label="t('inventory.tableView')"
                    :aria-pressed="view === 'table'"
                    @click="view = 'table'"
                >
                    <Icon name="list" />
                </button>
            </div>
        </div>

        <!-- Stock chips -->
        <div class="-mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
            <button
                v-for="s in STOCK_FILTERS"
                :key="s || 'all'"
                type="button"
                class="chip"
                :class="{ 'chip-active': filters.stock === s }"
                @click="setFilters({ stock: s })"
            >
                {{ t(`inventory.stockFilter.${s || 'all'}`) }}
            </button>
        </div>

        <!-- Other filters -->
        <div class="mt-3 grid-cols-2 gap-2 sm:grid lg:grid-cols-5" :class="showFilters ? 'grid' : 'hidden'">
            <select :value="filters.category_id" class="input" :aria-label="t('inventory.category')" @change="setFilters({ category_id: $event.target.value })">
                <option value="">{{ t('inventory.allCategories') }}</option>
                <option v-for="c in catalog.categories" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
            </select>
            <select :value="filters.brand_id" class="input" :aria-label="t('inventory.brand')" @change="setFilters({ brand_id: $event.target.value })">
                <option value="">{{ t('inventory.allBrands') }}</option>
                <option v-for="b in catalog.brands" :key="b.id" :value="String(b.id)">{{ b.name }}</option>
            </select>
            <select :value="filters.status" class="input" :aria-label="t('common.status')" @change="setFilters({ status: $event.target.value })">
                <option value="all">{{ t('inventory.allStatuses') }}</option>
                <option value="active">{{ t('common.active') }}</option>
                <option value="inactive">{{ t('common.inactive') }}</option>
            </select>
            <select v-model="sortKey" class="input" :aria-label="t('inventory.sortBy')">
                <option v-for="(v, k) in SORTS" :key="k" :value="k">{{ t(`inventory.sort.${k}`) }}</option>
            </select>
            <button v-if="hasFilters" type="button" class="btn btn-ghost col-span-2 lg:col-span-1" @click="clearFilters">
                <Icon name="x" :size="18" /> {{ t('inventory.clearFilters') }}
            </button>
        </div>

        <!-- Selection bar -->
        <div
            v-if="selected.length"
            class="sticky top-16 z-10 mt-3 flex flex-wrap lg:top-2 items-center gap-2 rounded-xl border border-brand-100 bg-brand-50 px-3 py-2 shadow-sm"
        >
            <span class="num text-sm font-semibold text-brand-900">{{ t('inventory.selected', { n: selected.length }) }}</span>
            <div class="ml-auto flex flex-wrap gap-2">
                <template v-if="online">
                    <button type="button" class="btn btn-secondary btn-sm" :disabled="bulkBusy" @click="bulkStatus('active')">{{ t('inventory.markActive') }}</button>
                    <button type="button" class="btn btn-secondary btn-sm" :disabled="bulkBusy" @click="bulkStatus('inactive')">{{ t('inventory.markInactive') }}</button>
                    <button type="button" class="btn btn-secondary btn-sm" @click="stockIn = true">{{ t('inventory.stockIn') }}</button>
                </template>
                <button type="button" class="btn btn-secondary btn-sm" @click="printSelected">
                    <Icon name="barcode" :size="16" /> {{ t('inventory.printLabels') }}
                </button>
                <button type="button" class="btn btn-ghost btn-sm" @click="selected = []">{{ t('inventory.clearSelection') }}</button>
            </div>
        </div>

        <!-- Content -->
        <div class="mt-4">
            <div v-if="loadError && online" class="card">
                <EmptyState icon="alert" :title="t('inventory.loadFailed')" :body="loadError">
                    <button type="button" class="btn btn-secondary" @click="load"><Icon name="refresh" :size="18" /> {{ t('common.retry') }}</button>
                </EmptyState>
            </div>

            <!-- First load skeleton -->
            <div v-else-if="!result && loading" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                <div v-for="n in 12" :key="n" class="card animate-pulse overflow-hidden">
                    <div class="aspect-square bg-slate-100"></div>
                    <div class="space-y-2 p-3">
                        <div class="h-3 rounded bg-slate-100"></div>
                        <div class="h-3 w-2/3 rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>

            <div v-else-if="result && !products.length" class="card">
                <EmptyState v-if="hasFilters" icon="search" :title="t('inventory.noMatches')" :body="t('inventory.noMatchesBody')">
                    <button type="button" class="btn btn-secondary" @click="clearFilters">{{ t('inventory.clearFilters') }}</button>
                </EmptyState>
                <EmptyState v-else icon="box" :title="t('inventory.noProducts')" :body="t('inventory.noProductsBody')">
                    <div v-if="online" class="flex flex-wrap justify-center gap-2">
                        <RouterLink :to="{ name: 'product-new' }" class="btn btn-primary"><Icon name="plus" :size="18" /> {{ t('inventory.addProduct') }}</RouterLink>
                        <button type="button" class="btn btn-secondary" @click="importing = true"><Icon name="upload" :size="18" /> {{ t('inventory.importCsv') }}</button>
                    </div>
                </EmptyState>
            </div>

            <template v-else-if="result">
                <div class="transition-opacity" :class="{ 'pointer-events-none opacity-60': loading }">
                    <!-- Grid -->
                    <template v-if="view === 'grid'">
                        <label class="mb-2 inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-slate-600">
                            <input type="checkbox" class="h-5 w-5 rounded accent-brand-700" :checked="allOnPageSelected" @change="toggleAllOnPage" />
                            {{ t('inventory.selectAll') }}
                        </label>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                            <ProductCard v-for="p in products" :key="p.id" :product="p" :selected="selectedSet.has(p.id)" @toggle="toggle" />
                        </div>
                    </template>

                    <!-- Table -->
                    <div v-else class="card overflow-x-auto">
                        <table class="table min-w-[720px]">
                            <thead>
                                <tr>
                                    <th class="w-12">
                                        <input type="checkbox" class="h-5 w-5 rounded accent-brand-700" :checked="allOnPageSelected" :aria-label="t('inventory.selectAll')" @change="toggleAllOnPage" />
                                    </th>
                                    <th>{{ t('inventory.cols.product') }}</th>
                                    <th>{{ t('inventory.cols.category') }}</th>
                                    <th class="text-right">{{ t('inventory.cols.price') }}</th>
                                    <th class="text-right">{{ t('inventory.cols.cost') }}</th>
                                    <th>{{ t('inventory.cols.stock') }}</th>
                                    <th>{{ t('inventory.cols.status') }}</th>
                                    <th>{{ t('inventory.cols.updated') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="p in products"
                                    :key="p.id"
                                    class="cursor-pointer hover:bg-slate-50"
                                    :class="{ 'bg-brand-50/60': selectedSet.has(p.id) }"
                                    @click="router.push({ name: 'product', params: { id: p.id } })"
                                >
                                    <td @click.stop>
                                        <input type="checkbox" class="h-5 w-5 rounded accent-brand-700" :checked="selectedSet.has(p.id)" :aria-label="t('inventory.select')" @change="toggle(p.id)" />
                                    </td>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <ProductThumb :src="p.thumb" size="sm" />
                                            <div class="min-w-0">
                                                <p class="max-w-xs truncate font-medium text-slate-800">{{ p.title }}</p>
                                                <p class="truncate text-xs text-slate-400">{{ p.sku }}<template v-if="p.barcode"> · {{ p.barcode }}</template></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-slate-600">
                                        {{ p.category || '—' }}
                                        <span v-if="p.brand" class="block text-xs text-slate-400">{{ p.brand }}</span>
                                    </td>
                                    <td class="num text-right font-medium">
                                        <template v-if="hasOffer(p)">
                                            <span class="text-rose-700">{{ money(offerPrice(p)) }}</span>
                                            <span class="ml-1 rounded bg-rose-100 px-1 text-[11px] font-semibold text-rose-700">{{ offerLabel(p) }}</span>
                                            <s class="block text-xs font-normal text-slate-400">{{ money(p.price) }}</s>
                                        </template>
                                        <template v-else>{{ money(p.price) }}</template>
                                    </td>
                                    <td class="num text-right text-slate-500">{{ money(p.cost_price) }}</td>
                                    <td><StockBadge :stock="Number(p.stock_qty)" :threshold="Number(p.low_stock_threshold)" :unit="p.unit" /></td>
                                    <td>
                                        <span class="badge" :class="p.status === 'active' ? 'badge-green' : 'badge-slate'">{{ t(`common.${p.status}`) }}</span>
                                    </td>
                                    <td class="text-xs whitespace-nowrap text-slate-500">{{ fmtDate(p.updated_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <Pagination :meta="result" @page="goPage" />
            </template>
        </div>

        <CameraScanner v-if="scanning" @detected="(code) => openByCode(code, true)" @close="scanning = false" />
        <StockInModal v-if="stockIn" :initial="stockInInitial" @close="stockIn = false" @saved="onStockSaved" />
        <ImportModal v-if="importing" @close="importing = false" @imported="onImported" />
    </div>
</template>
