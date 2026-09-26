<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { money, dateTime, number } from '@/utils/format';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import Icon from '@/components/Icon.vue';
import DateRangeFilter from '@/components/sales/DateRangeFilter.vue';
import SummaryStrip from '@/components/sales/SummaryStrip.vue';
import ListSkeleton from '@/components/sales/ListSkeleton.vue';
import RefundMethodBadge from '@/components/sales/RefundMethodBadge.vue';
import { RANGES, cleanQuery, useDebounce } from '@/components/sales/helpers';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const sync = useSync();
const ui = useUi();

const str = (v) => (typeof v === 'string' ? v : '');
const filters = computed(() => ({
    q: str(route.query.q),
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

const loading = ref(true);
const offline = ref(false);
const result = ref(null);
let requestId = 0;

async function load() {
    const id = ++requestId;
    if (!sync.online) {
        offline.value = true;
        loading.value = false;
        return;
    }
    loading.value = true;
    try {
        const { data } = await api.get('/returns', { params: { ...cleanQuery(filters.value), page: page.value } });
        if (id !== requestId) return;
        offline.value = false;
        result.value = {
            data: data.data,
            meta: { current_page: data.current_page, last_page: data.last_page, from: data.from, to: data.to, total: data.total },
            summary: data.summary,
        };
    } catch (e) {
        if (id !== requestId) return;
        if (isNetworkError(e)) offline.value = true;
        else ui.error(errorMessage(e));
    } finally {
        if (id === requestId) loading.value = false;
    }
}

watch(
    () => route.query,
    () => {
        if (route.name !== 'returns') return;
        if (search.value.trim() !== filters.value.q) search.value = filters.value.q;
        load();
    },
    { immediate: true },
);
watch(() => sync.online, () => load());

const rows = computed(() => result.value?.data || []);
const summaryItems = computed(() => {
    const s = result.value?.summary || { count: 0, total: 0 };
    return [
        { label: t('sales.returnsList.count'), value: number(s.count) },
        { label: t('sales.returnsList.totalRefunded'), value: money(s.total), tone: s.total ? 'text-red-600' : 'text-slate-900' },
    ];
});
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader :title="t('sales.returnsList.title')" :subtitle="t('sales.returnsList.subtitle')">
            <template #actions>
                <RouterLink to="/returns/new" class="btn btn-primary"><Icon name="plus" :size="18" />{{ t('sales.returnsList.new') }}</RouterLink>
            </template>
        </PageHeader>

        <div v-if="offline" class="card">
            <EmptyState icon="wifi-off" :title="t('common.noConnection')" :body="t('common.needsConnection')">
                <button type="button" class="btn btn-secondary" @click="load"><Icon name="refresh" :size="16" />{{ t('common.retry') }}</button>
            </EmptyState>
        </div>

        <template v-else>
            <div class="card space-y-3 p-4">
                <div class="relative">
                    <Icon name="search" :size="18" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="search"
                        type="search"
                        inputmode="search"
                        class="input pr-11 pl-10"
                        :placeholder="t('sales.returnsList.searchPlaceholder')"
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
                <DateRangeFilter :range="filters.range" :from="filters.from" :to="filters.to" @change="setQuery($event)" />
            </div>

            <SummaryStrip class="mt-4" :items="summaryItems" :loading="loading && !result" />

            <section class="card mt-4 overflow-hidden">
                <ListSkeleton v-if="loading && !result" />
                <EmptyState
                    v-else-if="!rows.length"
                    icon="undo"
                    :title="hasFilters ? t('sales.returnsList.empty') : t('sales.returnsList.emptyAll')"
                    :body="hasFilters ? t('sales.emptyBody') : t('sales.returnsList.emptyAllBody')"
                >
                    <button v-if="hasFilters" type="button" class="btn btn-secondary" @click="clearFilters">{{ t('sales.filters.clear') }}</button>
                </EmptyState>
                <div v-else class="transition-opacity" :class="{ 'opacity-60': loading }">
                    <!-- Phones -->
                    <ul class="divide-y divide-slate-100 md:hidden">
                        <li v-for="r in rows" :key="r.id" class="relative">
                            <RouterLink :to="`/returns/${r.id}`" class="flex min-h-16 items-start gap-3 px-4 py-3 active:bg-slate-50">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="num font-semibold text-slate-900">{{ r.return_no }}</span>
                                        <RefundMethodBadge :method="r.refund_method" />
                                    </div>
                                    <div class="num mt-0.5 truncate text-sm text-slate-500">
                                        {{ dateTime(r.returned_at) }} · {{ r.sale?.customer_name || r.sale?.customer_mobile || t('sales.walkIn') }}
                                    </div>
                                    <div class="mt-1 text-xs text-slate-500">
                                        <span class="num">{{ t('sales.returnsList.ofInvoice', { no: r.sale?.invoice_no || '—' }) }}</span>
                                        · {{ t('sales.itemsCount', { n: r.items_count }, r.items_count) }}
                                    </div>
                                </div>
                                <div class="num shrink-0 font-semibold text-red-600">−{{ money(r.refund_total) }}</div>
                            </RouterLink>
                        </li>
                    </ul>
                    <!-- Tablet / desktop -->
                    <div class="hidden overflow-x-auto md:block">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>{{ t('sales.returnsList.returnNo') }}</th>
                                    <th>{{ t('sales.returnsList.invoice') }}</th>
                                    <th>{{ t('sales.columns.customer') }}</th>
                                    <th class="text-right">{{ t('sales.columns.items') }}</th>
                                    <th>{{ t('sales.returnsList.refundMethod') }}</th>
                                    <th class="text-right">{{ t('common.amount') }}</th>
                                    <th>{{ t('sales.columns.time') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in rows" :key="r.id" class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap">
                                        <RouterLink :to="`/returns/${r.id}`" class="num font-semibold text-brand-700 hover:underline">{{ r.return_no }}</RouterLink>
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <RouterLink v-if="r.sale_id" :to="`/sales/${r.sale_id}`" class="num text-slate-700 hover:text-brand-700 hover:underline">
                                            {{ r.sale?.invoice_no || `#${r.sale_id}` }}
                                        </RouterLink>
                                    </td>
                                    <td class="max-w-56">
                                        <div class="truncate">{{ r.sale?.customer_name || (r.sale?.customer_mobile ? '' : t('sales.walkIn')) }}</div>
                                        <div v-if="r.sale?.customer_mobile" class="num truncate text-xs text-slate-500">{{ r.sale.customer_mobile }}</div>
                                    </td>
                                    <td class="num text-right">{{ r.items_count }}</td>
                                    <td><RefundMethodBadge :method="r.refund_method" /></td>
                                    <td class="num text-right font-semibold whitespace-nowrap text-red-600">−{{ money(r.refund_total) }}</td>
                                    <td class="num whitespace-nowrap text-slate-600">{{ dateTime(r.returned_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
            <Pagination v-if="result?.meta" :meta="result.meta" @page="setQuery({ page: $event })" />
        </template>
    </div>
</template>
