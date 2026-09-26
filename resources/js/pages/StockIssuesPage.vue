<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import ProductThumb from '@/components/inventory/ProductThumb.vue';
import AdjustModal from '@/components/inventory/AdjustModal.vue';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { qty as fmtQty } from '@/utils/format';

const { t } = useI18n();
const catalog = useCatalog();
const sync = useSync();

const serverList = ref(null);
const loading = ref(false);
const loadError = ref('');
const networkFailed = ref(false);
const adjusting = ref(null);

const online = computed(() => sync.online && !networkFailed.value);

const localList = computed(() =>
    catalog.products.filter((p) => Number(p.stock_qty) < 0).sort((a, b) => Number(a.stock_qty) - Number(b.stock_qty)),
);
const list = computed(() => (online.value ? serverList.value : localList.value));

async function load() {
    if (!sync.online) return;
    loading.value = true;
    loadError.value = '';
    try {
        const { data } = await api.get('/stock/issues');
        serverList.value = data;
        networkFailed.value = false;
    } catch (e) {
        if (isNetworkError(e)) networkFailed.value = true;
        else loadError.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

watch(
    () => sync.online,
    (v) => {
        if (v) {
            networkFailed.value = false;
            load();
        }
    },
);
onMounted(load);
</script>

<template>
    <div class="mx-auto max-w-4xl p-4 sm:p-6">
        <PageHeader :title="t('inventory.issues.title')" :subtitle="t('inventory.issues.subtitle')" :back="{ name: 'inventory' }">
            <template v-if="online" #actions>
                <button type="button" class="btn-icon" :aria-label="t('common.refresh')" :disabled="loading" @click="load"><Icon name="refresh" /></button>
            </template>
        </PageHeader>

        <div v-if="!online" class="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <Icon name="wifi-off" :size="20" class="mt-0.5" />
            <div>
                <p class="font-medium">{{ t('common.offlineReadOnly') }}</p>
                <p class="text-amber-800">{{ t('inventory.offlineList') }}</p>
            </div>
        </div>

        <div class="mb-4 flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
            <Icon name="info" :size="20" class="mt-0.5 shrink-0" />
            <div>
                <p class="font-semibold">{{ t('inventory.issues.explainTitle') }}</p>
                <p class="mt-1 text-sky-800">{{ t('inventory.issues.explain') }}</p>
            </div>
        </div>

        <div v-if="loadError && online" class="card">
            <EmptyState icon="alert" :title="t('inventory.issues.loadFailed')" :body="loadError">
                <button type="button" class="btn btn-secondary" @click="load"><Icon name="refresh" :size="18" /> {{ t('common.retry') }}</button>
            </EmptyState>
        </div>

        <div v-else-if="list === null || (loading && !list.length)" class="card divide-y divide-slate-100">
            <div v-for="n in 3" :key="n" class="flex animate-pulse items-center gap-3 p-4">
                <div class="h-10 w-10 rounded-md bg-slate-100"></div>
                <div class="h-4 flex-1 rounded bg-slate-100"></div>
            </div>
        </div>

        <div v-else-if="!list.length" class="card">
            <EmptyState icon="check" :title="t('inventory.issues.none')" :body="t('inventory.issues.noneBody')">
                <RouterLink :to="{ name: 'inventory' }" class="btn btn-secondary">{{ t('inventory.title') }}</RouterLink>
            </EmptyState>
        </div>

        <ul v-else class="card divide-y divide-slate-100">
            <li v-for="p in list" :key="p.id" class="flex flex-wrap items-center gap-3 p-3 sm:flex-nowrap sm:p-4">
                <RouterLink :to="{ name: 'product', params: { id: p.id } }" class="flex min-w-0 flex-1 items-center gap-3">
                    <ProductThumb :src="p.thumb" size="sm" />
                    <div class="min-w-0">
                        <p class="truncate font-medium text-slate-800">{{ p.title }}</p>
                        <p class="truncate text-xs text-slate-500">{{ p.sku }}</p>
                    </div>
                </RouterLink>
                <span class="badge badge-red num text-sm">{{ fmtQty(p.stock_qty, p.unit) }}</span>
                <button v-if="online" type="button" class="btn btn-primary btn-sm ml-auto sm:ml-0" @click="adjusting = p">
                    <Icon name="pencil" :size="16" /> {{ t('inventory.setCount') }}
                </button>
            </li>
        </ul>

        <AdjustModal v-if="adjusting" :product="adjusting" default-mode="set" default-reason="count_correction" @close="adjusting = null" @saved="load" />
    </div>
</template>
