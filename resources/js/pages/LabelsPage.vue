<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api from '@/api';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import ProductPicker from '@/components/inventory/ProductPicker.vue';
import ProductThumb from '@/components/inventory/ProductThumb.vue';
import LabelSheet from '@/components/inventory/LabelSheet.vue';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { money } from '@/utils/format';
import { storage } from '@/utils/device';
import { printComponent } from '@/utils/printing';

const PREVIEW_LIMIT = 60;
const MAX_COPIES = 500;

const route = useRoute();
const { t } = useI18n();
const catalog = useCatalog();
const sync = useSync();
const ui = useUi();

const items = ref([]); // [{ product, qty }]
const layout = ref(storage.get('sk_label_layout', 'sheet') === 'single' ? 'single' : 'sheet');
const showPrice = ref(storage.get('sk_label_price', true) !== false);
const loading = ref(false);
const printing = ref(false);

watch(layout, (v) => storage.set('sk_label_layout', v));
watch(showPrice, (v) => storage.set('sk_label_price', v));

const totalLabels = computed(() => items.value.reduce((sum, i) => sum + Math.max(0, Math.floor(Number(i.qty) || 0)), 0));

function add(product) {
    const existing = items.value.find((i) => i.product.id === product.id);
    if (existing) existing.qty = Math.min(MAX_COPIES, (Number(existing.qty) || 0) + 1);
    else items.value.push({ product, qty: 1 });
}

function step(item, delta) {
    item.qty = Math.min(MAX_COPIES, Math.max(1, (Number(item.qty) || 0) + delta));
}

function clampQty(item) {
    const n = Math.floor(Number(item.qty) || 0);
    item.qty = Math.min(MAX_COPIES, Math.max(1, n));
}

function remove(index) {
    items.value.splice(index, 1);
}

async function loadFromQuery() {
    const ids = String(route.query.ids || '')
        .split(',')
        .map((x) => Number(x))
        .filter((x) => Number.isInteger(x) && x > 0);
    if (!ids.length) return;
    loading.value = true;
    try {
        for (const id of [...new Set(ids)]) {
            let product = catalog.byId.get(id);
            if (!product && sync.online) {
                try {
                    ({ data: product } = await api.get(`/products/${id}`));
                } catch {
                    product = null;
                }
            }
            if (product && !items.value.some((i) => i.product.id === id)) items.value.push({ product, qty: 1 });
        }
    } finally {
        loading.value = false;
    }
}

async function print() {
    if (!totalLabels.value) return;
    printing.value = true;
    try {
        const list = items.value.map((i) => ({ product: i.product, qty: Math.floor(Number(i.qty) || 0) }));
        await printComponent(LabelSheet, { items: list, layout: layout.value, showPrice: showPrice.value }, 'labels');
    } catch (e) {
        ui.error(t('common.somethingWrong'));
    } finally {
        printing.value = false;
    }
}

onMounted(loadFromQuery);
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader :title="t('inventory.labels.title')" :subtitle="t('inventory.labels.subtitle')" :back="{ name: 'inventory' }">
            <template #actions>
                <button type="button" class="btn btn-primary" :disabled="!totalLabels || printing" @click="print">
                    <Icon name="printer" :size="18" /> {{ t('inventory.labels.print') }}
                </button>
            </template>
        </PageHeader>

        <div class="grid gap-4 lg:grid-cols-5">
            <!-- Picker + list -->
            <div class="space-y-4 lg:col-span-2">
                <section class="card space-y-4 p-4">
                    <ProductPicker :placeholder="t('inventory.labels.addProducts')" @pick="add" />

                    <div v-if="loading" class="space-y-2">
                        <div v-for="n in 3" :key="n" class="h-14 animate-pulse rounded-lg bg-slate-100"></div>
                    </div>
                    <ul v-else-if="items.length" class="divide-y divide-slate-100">
                        <li v-for="(item, i) in items" :key="item.product.id" class="flex items-center gap-3 py-2">
                            <ProductThumb :src="item.product.thumb" size="sm" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-slate-800">{{ item.product.title }}</p>
                                <p class="num truncate text-xs text-slate-500">
                                    {{ money(item.product.price) }} · {{ item.product.barcode || item.product.sku }}
                                </p>
                                <p v-if="!item.product.barcode" class="text-xs text-amber-700">{{ t('inventory.labels.noCodeWarning') }}</p>
                            </div>
                            <div class="flex items-center">
                                <button type="button" class="btn-icon h-9 w-9" :aria-label="t('inventory.labels.decrease')" @click="step(item, -1)"><Icon name="minus" :size="16" /></button>
                                <input
                                    v-model="item.qty"
                                    type="number"
                                    min="1"
                                    :max="MAX_COPIES"
                                    inputmode="numeric"
                                    class="input num h-9 min-h-9 w-14 px-1 text-center"
                                    :aria-label="t('inventory.labels.copies')"
                                    @blur="clampQty(item)"
                                />
                                <button type="button" class="btn-icon h-9 w-9" :aria-label="t('inventory.labels.increase')" @click="step(item, 1)"><Icon name="plus" :size="16" /></button>
                            </div>
                            <button type="button" class="btn-icon -mr-2 text-slate-400" :aria-label="t('inventory.remove')" @click="remove(i)">
                                <Icon name="x" :size="18" />
                            </button>
                        </li>
                    </ul>
                    <EmptyState v-else icon="barcode" :title="t('inventory.labels.empty')" :body="t('inventory.labels.emptyBody')" />
                </section>

                <section class="card space-y-3 p-4">
                    <h2 class="text-sm font-semibold text-slate-700">{{ t('inventory.labels.layout') }}</h2>
                    <label
                        v-for="opt in ['sheet', 'single']"
                        :key="opt"
                        class="flex min-h-14 cursor-pointer items-center gap-3 rounded-lg border p-3"
                        :class="layout === opt ? 'border-brand-600 bg-brand-50' : 'border-slate-200'"
                    >
                        <input v-model="layout" type="radio" name="label-layout" :value="opt" class="h-5 w-5 accent-brand-700" />
                        <span>
                            <span class="block text-sm font-medium text-slate-800">{{ t(`inventory.labels.${opt}`) }}</span>
                            <span class="block text-xs text-slate-500">{{ t(`inventory.labels.${opt}Help`) }}</span>
                        </span>
                    </label>
                    <label class="flex min-h-11 cursor-pointer items-center gap-3">
                        <input v-model="showPrice" type="checkbox" class="h-5 w-5 rounded accent-brand-700" />
                        <span class="text-sm text-slate-700">{{ t('inventory.labels.showPrice') }}</span>
                    </label>
                </section>
            </div>

            <!-- Preview -->
            <section class="card p-4 lg:col-span-3">
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-sm font-semibold text-slate-700">{{ t('inventory.labels.preview') }}</h2>
                    <span class="num text-sm text-slate-500">{{ t('inventory.labels.totalLabels', totalLabels) }}</span>
                </div>
                <div v-if="totalLabels" class="max-h-[70vh] overflow-auto rounded-lg bg-slate-100 p-3">
                    <LabelSheet :items="items" :layout="layout" :show-price="showPrice" :limit="PREVIEW_LIMIT" preview />
                </div>
                <p v-if="totalLabels > PREVIEW_LIMIT" class="mt-2 text-xs text-slate-500">
                    {{ t('inventory.labels.previewMore', { shown: PREVIEW_LIMIT, total: totalLabels }) }}
                </p>
                <p v-if="!totalLabels" class="py-10 text-center text-sm text-slate-400">{{ t('inventory.labels.emptyBody') }}</p>
                <button type="button" class="btn btn-primary mt-4 w-full sm:hidden" :disabled="!totalLabels || printing" @click="print">
                    <Icon name="printer" :size="18" /> {{ t('inventory.labels.print') }}
                </button>
            </section>
        </div>
    </div>
</template>
