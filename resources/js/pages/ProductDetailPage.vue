<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import StockBadge from '@/components/StockBadge.vue';
import Barcode from '@/components/Barcode.vue';
import Icon from '@/components/Icon.vue';
import ProductThumb from '@/components/inventory/ProductThumb.vue';
import SalesChart from '@/components/inventory/SalesChart.vue';
import StockInModal from '@/components/inventory/StockInModal.vue';
import AdjustModal from '@/components/inventory/AdjustModal.vue';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { dateTime, money, number, qty as fmtQty } from '@/utils/format';
import { hasOffer, offerLabel, offerPrice } from '@/utils/discount';

const props = defineProps({ id: { type: [String, Number], required: true } });

const router = useRouter();
const { t, te } = useI18n();
const catalog = useCatalog();
const sync = useSync();

const product = ref(null);
const fromCache = ref(false);
const loading = ref(false);
const loadError = ref('');
const notFound = ref(false);
const activeImage = ref(0);
const stockIn = ref(false);
const adjusting = ref(false);

const TYPE_BADGE = {
    opening: 'badge-slate',
    sale: 'badge-blue',
    return: 'badge-amber',
    restock: 'badge-green',
    adjustment: 'badge-slate',
    damaged: 'badge-red',
};

function loadCached() {
    const p = catalog.byId.get(Number(props.id));
    if (!p) {
        notFound.value = true;
        product.value = null;
        return;
    }
    product.value = {
        ...p,
        category: catalog.categories.find((c) => c.id === p.category_id)?.name ?? null,
        brand: catalog.brands.find((b) => b.id === p.brand_id)?.name ?? null,
        effective_tax_rate: p.tax_rate,
        images: p.thumb ? [{ id: 0, url: p.thumb }] : [],
    };
    fromCache.value = true;
}

async function load() {
    loadError.value = '';
    notFound.value = false;
    if (!sync.online) return loadCached();
    loading.value = true;
    try {
        const { data } = await api.get(`/products/${props.id}`);
        product.value = data;
        fromCache.value = false;
        if (activeImage.value >= (data.images?.length || 0)) activeImage.value = 0;
    } catch (e) {
        if (e.response?.status === 404) {
            notFound.value = true;
            product.value = null;
        } else if (isNetworkError(e)) {
            loadCached();
        } else {
            loadError.value = errorMessage(e);
        }
    } finally {
        loading.value = false;
    }
}

const p = computed(() => product.value);
const images = computed(() => p.value?.images ?? []);
const canEdit = computed(() => sync.online && !fromCache.value);

const margin = computed(() => {
    if (!p.value || !p.value.price) return null;
    const amount = p.value.price - (p.value.cost_price || 0);
    return { amount, pct: number((amount / p.value.price) * 100, 1) };
});

const taxText = computed(() => {
    if (!p.value) return '';
    const rate = `${number(p.value.effective_tax_rate ?? p.value.tax_rate ?? 0, 2)}%`;
    return !fromCache.value && (p.value.tax_rate === null || p.value.tax_rate === undefined) ? `${rate} (${t('inventory.detail.shopDefault')})` : rate;
});

const sales30Total = computed(() => (p.value?.sales_30d ?? []).reduce((sum, d) => sum + (Number(d.qty) || 0), 0));

function reasonText(reason) {
    if (!reason) return '';
    return te(`inventory.reasons.${reason}`) ? t(`inventory.reasons.${reason}`) : reason;
}

function typeText(type) {
    return te(`inventory.types.${type}`) ? t(`inventory.types.${type}`) : type;
}

function refLink(m) {
    if (!m.ref_id) return null;
    if (m.ref_type === 'sale') return { to: `/sales/${m.ref_id}`, label: t('inventory.detail.viewSale', { id: m.ref_id }) };
    if (m.ref_type === 'return') return { to: `/returns/${m.ref_id}`, label: t('inventory.detail.viewReturn', { id: m.ref_id }) };
    return null;
}

function printLabel() {
    router.push({ name: 'labels', query: { ids: String(props.id) } });
}

watch(() => props.id, () => {
    activeImage.value = 0;
    load();
});
watch(
    () => sync.online,
    (v) => v && fromCache.value && load(),
);
onMounted(load);
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader :title="p?.title || t('inventory.title')" :subtitle="p ? [p.sku, p.category].filter(Boolean).join(' · ') : ''" :back="{ name: 'inventory' }">
            <template v-if="p" #actions>
                <template v-if="canEdit">
                    <RouterLink :to="{ name: 'product-edit', params: { id } }" class="btn btn-secondary">
                        <Icon name="pencil" :size="18" /> {{ t('common.edit') }}
                    </RouterLink>
                    <button type="button" class="btn btn-secondary" @click="adjusting = true">
                        <Icon name="swap" :size="18" /> {{ t('inventory.adjust') }}
                    </button>
                    <button type="button" class="btn btn-primary" @click="stockIn = true">
                        <Icon name="download" :size="18" /> {{ t('inventory.stockIn') }}
                    </button>
                </template>
                <button type="button" class="btn btn-secondary" @click="printLabel">
                    <Icon name="printer" :size="18" /> <span class="hidden sm:inline">{{ t('inventory.detail.printLabel') }}</span>
                </button>
            </template>
        </PageHeader>

        <div v-if="loading && !p" class="grid animate-pulse gap-4 lg:grid-cols-3">
            <div class="card aspect-square bg-slate-100"></div>
            <div class="card space-y-3 p-6 lg:col-span-2">
                <div class="h-5 w-1/3 rounded bg-slate-100"></div>
                <div class="h-4 w-1/2 rounded bg-slate-100"></div>
                <div class="h-4 w-2/3 rounded bg-slate-100"></div>
            </div>
        </div>

        <div v-else-if="notFound" class="card">
            <EmptyState icon="box" :title="t('inventory.detail.notFound')" :body="t('inventory.detail.notFoundBody')">
                <RouterLink :to="{ name: 'inventory' }" class="btn btn-secondary">{{ t('common.back') }}</RouterLink>
            </EmptyState>
        </div>

        <div v-else-if="loadError" class="card">
            <EmptyState icon="alert" :title="t('inventory.form.loadFailed')" :body="loadError">
                <button type="button" class="btn btn-secondary" @click="load"><Icon name="refresh" :size="18" /> {{ t('common.retry') }}</button>
            </EmptyState>
        </div>

        <template v-else-if="p">
            <div v-if="fromCache" class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                <Icon name="wifi-off" :size="20" class="mt-0.5" />
                {{ t('inventory.detail.offlineDetail') }}
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <!-- Photos -->
                <div class="space-y-2">
                    <div class="card aspect-square overflow-hidden">
                        <ProductThumb :src="images[activeImage]?.url" :alt="p.title" size="fill" />
                    </div>
                    <div v-if="images.length > 1" class="grid grid-cols-4 gap-2">
                        <button
                            v-for="(img, i) in images"
                            :key="img.id"
                            type="button"
                            class="aspect-square overflow-hidden rounded-lg border-2"
                            :class="i === activeImage ? 'border-brand-600' : 'border-transparent'"
                            @click="activeImage = i"
                        >
                            <img :src="img.url" alt="" class="h-full w-full object-cover" loading="lazy" />
                        </button>
                    </div>
                </div>

                <!-- Key facts -->
                <div class="card p-4 sm:p-5 lg:col-span-2">
                    <div class="flex flex-wrap items-start gap-x-8 gap-y-4">
                        <div>
                            <p class="text-xs text-slate-500">{{ t('inventory.detail.price') }}</p>
                            <p class="num text-2xl font-semibold text-slate-900">{{ money(p.price) }}</p>
                        </div>
                        <div v-if="hasOffer(p)">
                            <p class="text-xs text-slate-500">{{ t('inventory.detail.offer') }}</p>
                            <p class="num flex items-baseline gap-2">
                                <span class="text-2xl font-semibold text-rose-700">{{ money(offerPrice(p)) }}</span>
                                <span class="rounded-full bg-rose-600 px-2 py-0.5 text-xs font-bold text-white">{{ offerLabel(p) }}</span>
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">{{ t('inventory.detail.cost') }}</p>
                            <p class="num text-lg font-medium text-slate-700">{{ money(p.cost_price) }}</p>
                        </div>
                        <div v-if="margin">
                            <p class="text-xs text-slate-500">{{ t('inventory.detail.margin') }}</p>
                            <p class="num text-lg font-medium" :class="margin.amount < 0 ? 'text-red-600' : 'text-emerald-700'">
                                {{ money(margin.amount) }} <span class="text-sm">({{ margin.pct }}%)</span>
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">{{ t('inventory.detail.stock') }}</p>
                            <div class="mt-1 flex items-center gap-2">
                                <StockBadge :stock="Number(p.stock_qty)" :threshold="Number(p.low_stock_threshold)" :unit="p.unit" class="text-sm" />
                                <StockBadge :stock="Number(p.stock_qty)" :threshold="Number(p.low_stock_threshold)" :unit="p.unit" :show-qty="false" />
                            </div>
                        </div>
                    </div>

                    <dl class="mt-5 grid grid-cols-1 gap-x-6 gap-y-3 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2">
                        <div class="flex justify-between gap-3 sm:block">
                            <dt class="text-slate-500">{{ t('inventory.detail.threshold') }}</dt>
                            <dd class="num font-medium text-slate-800">{{ fmtQty(p.low_stock_threshold, p.unit) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 sm:block">
                            <dt class="text-slate-500">{{ t('inventory.detail.sku') }}</dt>
                            <dd class="font-medium break-all text-slate-800">{{ p.sku || '—' }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 sm:block">
                            <dt class="text-slate-500">{{ t('inventory.detail.category') }}</dt>
                            <dd class="font-medium text-slate-800">{{ p.category || t('inventory.noCategory') }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 sm:block">
                            <dt class="text-slate-500">{{ t('inventory.detail.brand') }}</dt>
                            <dd class="font-medium text-slate-800">{{ p.brand || t('inventory.noBrand') }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 sm:block">
                            <dt class="text-slate-500">{{ t('inventory.detail.tax') }}</dt>
                            <dd class="num font-medium text-slate-800">{{ taxText }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 sm:block">
                            <dt class="text-slate-500">{{ t('inventory.detail.status') }}</dt>
                            <dd>
                                <span class="badge" :class="p.status === 'active' ? 'badge-green' : 'badge-slate'">{{ t(`common.${p.status}`) }}</span>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3 sm:block">
                            <dt class="text-slate-500">{{ t('inventory.detail.sold') }}</dt>
                            <dd class="num font-medium text-slate-800">{{ fmtQty(p.sold_qty || 0, p.unit) }}</dd>
                        </div>
                        <div v-if="!fromCache" class="flex justify-between gap-3 sm:block">
                            <dt class="text-slate-500">{{ t('inventory.detail.lastSold') }}</dt>
                            <dd class="font-medium text-slate-800">{{ p.last_sold_at ? dateTime(p.last_sold_at) : t('inventory.detail.never') }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="mb-1 text-slate-500">{{ t('inventory.detail.barcode') }}</dt>
                            <dd>
                                <div v-if="p.barcode" class="inline-block rounded-lg border border-slate-200 bg-white p-3">
                                    <Barcode :value="p.barcode" :height="50" />
                                </div>
                                <span v-else class="text-slate-400">{{ t('inventory.detail.noBarcode') }}</span>
                            </dd>
                        </div>
                        <div v-if="p.description" class="sm:col-span-2">
                            <dt class="mb-1 text-slate-500">{{ t('inventory.detail.description') }}</dt>
                            <dd class="whitespace-pre-line text-slate-700">{{ p.description }}</dd>
                        </div>
                    </dl>
                </div>
            </div>

            <template v-if="!fromCache">
                <div class="mt-4 grid gap-4 lg:grid-cols-3">
                    <!-- 30-day sales -->
                    <section class="card p-4 sm:p-5 lg:col-span-2">
                        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                            <h2 class="font-semibold text-slate-800">{{ t('inventory.detail.sales30') }}</h2>
                            <span class="num text-sm text-slate-500">{{ t('inventory.detail.sales30Total', { qty: fmtQty(sales30Total, p.unit) }) }}</span>
                        </div>
                        <SalesChart v-if="sales30Total > 0" :series="p.sales_30d || []" :unit="p.unit" />
                        <p v-else class="py-8 text-center text-sm text-slate-400">{{ t('inventory.detail.noSales30') }}</p>
                    </section>

                    <!-- Price log -->
                    <section class="card p-4 sm:p-5">
                        <h2 class="mb-3 font-semibold text-slate-800">{{ t('inventory.detail.priceLog') }}</h2>
                        <ul v-if="p.price_changes?.length" class="max-h-72 divide-y divide-slate-100 overflow-y-auto text-sm">
                            <li v-for="(c, i) in p.price_changes" :key="c.id ?? i" class="py-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-600">{{ t(`inventory.detail.fields.${c.field}`) }}</span>
                                    <span class="num font-medium">
                                        <span class="text-slate-400 line-through">{{ money(c.old_value) }}</span>
                                        <Icon name="chevron-right" :size="14" class="mx-0.5 inline text-slate-400" />
                                        <span class="text-slate-900">{{ money(c.new_value) }}</span>
                                    </span>
                                </div>
                                <p class="text-xs text-slate-400">{{ dateTime(c.created_at) }}</p>
                            </li>
                        </ul>
                        <p v-else class="py-6 text-center text-sm text-slate-400">{{ t('inventory.detail.noPriceChanges') }}</p>
                    </section>
                </div>

                <!-- Movement history -->
                <section class="card mt-4 overflow-hidden">
                    <h2 class="px-4 pt-4 pb-3 font-semibold text-slate-800 sm:px-5">{{ t('inventory.detail.movements') }}</h2>
                    <div v-if="p.movements?.length" class="overflow-x-auto">
                        <table class="table min-w-[640px]">
                            <thead>
                                <tr>
                                    <th>{{ t('inventory.detail.when') }}</th>
                                    <th>{{ t('inventory.detail.type') }}</th>
                                    <th class="text-right">{{ t('inventory.detail.change') }}</th>
                                    <th class="text-right">{{ t('inventory.detail.stockAfter') }}</th>
                                    <th>{{ t('inventory.detail.details') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="m in p.movements" :key="m.id">
                                    <td class="text-xs whitespace-nowrap text-slate-500">{{ dateTime(m.created_at) }}</td>
                                    <td><span class="badge" :class="TYPE_BADGE[m.type] || 'badge-slate'">{{ typeText(m.type) }}</span></td>
                                    <td
                                        class="num text-right font-semibold whitespace-nowrap"
                                        :class="m.qty_change > 0 ? 'text-emerald-700' : m.qty_change < 0 ? 'text-red-600' : 'text-slate-400'"
                                    >
                                        {{ m.qty_change > 0 ? '+' : '' }}{{ fmtQty(m.qty_change, p.unit) }}
                                    </td>
                                    <td class="num text-right whitespace-nowrap" :class="m.stock_after < 0 ? 'text-red-600' : 'text-slate-700'">{{ fmtQty(m.stock_after, p.unit) }}</td>
                                    <td class="text-slate-600">
                                        <RouterLink v-if="refLink(m)" :to="refLink(m).to" class="mr-2 font-medium text-brand-700 hover:underline">{{ refLink(m).label }}</RouterLink>
                                        <span v-if="m.reason">{{ reasonText(m.reason) }}</span>
                                        <span v-if="m.reason && m.note"> · </span>
                                        <span v-if="m.note" class="text-slate-500">{{ m.note }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="px-4 pb-6 text-center text-sm text-slate-400">{{ t('inventory.detail.noMovements') }}</p>
                </section>
            </template>
        </template>

        <StockInModal v-if="stockIn && p" :initial="[p]" @close="stockIn = false" @saved="load" />
        <AdjustModal v-if="adjusting && p" :product="p" @close="adjusting = false" @saved="load" />
    </div>
</template>
