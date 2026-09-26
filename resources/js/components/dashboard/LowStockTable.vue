<script setup>
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import StockBadge from '@/components/StockBadge.vue';
import { date, qty } from '@/utils/format';

/** Products at or below their alert level (server: up to 15, lowest stock first). */
defineProps({
    items: { type: Array, default: () => [] },
    count: { type: Number, default: 0 },
    loading: Boolean,
});

const { t } = useI18n();
</script>

<template>
    <section class="card min-w-0 overflow-hidden">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 pt-4 pb-3 sm:px-5">
            <div class="min-w-0 flex-1">
                <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900">
                    {{ t('dashboard.lowStock.title') }}
                    <span v-if="!loading && count" class="badge badge-amber num">{{ count }}</span>
                </h2>
                <p class="text-xs text-slate-500">{{ t('dashboard.lowStock.subtitle') }}</p>
            </div>
            <RouterLink :to="{ path: '/inventory', query: { stock: 'low' } }" class="btn btn-ghost btn-sm -mr-2 min-h-11 text-brand-700">
                {{ t('dashboard.lowStock.viewAll') }}
                <Icon name="chevron-right" :size="16" />
            </RouterLink>
        </div>

        <div v-if="loading" class="space-y-2 px-4 pb-4 sm:px-5">
            <div v-for="i in 4" :key="i" class="h-10 animate-pulse rounded-lg bg-slate-100"></div>
        </div>

        <div v-else-if="!items.length" class="flex items-center gap-3 border-t border-slate-100 px-4 py-6 sm:px-5">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><Icon name="check" /></span>
            <div>
                <p class="text-sm font-medium text-slate-700">{{ t('dashboard.lowStock.empty') }}</p>
                <p class="text-xs text-slate-500">{{ t('dashboard.lowStock.emptyHint') }}</p>
            </div>
        </div>

        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('dashboard.lowStock.product') }}</th>
                        <th class="text-right">{{ t('dashboard.lowStock.stock') }}</th>
                        <th class="hidden text-right sm:table-cell">{{ t('dashboard.lowStock.threshold') }}</th>
                        <th class="hidden text-right md:table-cell">{{ t('dashboard.lowStock.lastSold') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in items" :key="p.id" class="hover:bg-slate-50">
                        <td class="max-w-0 w-full">
                            <RouterLink :to="`/inventory/${p.id}`" class="block truncate py-1 font-medium text-slate-800 hover:text-brand-700 hover:underline">
                                {{ p.title }}
                            </RouterLink>
                            <span class="block text-xs text-slate-500 md:hidden">
                                {{ t('dashboard.lowStock.lastSold') }}: {{ p.last_sold_at ? date(p.last_sold_at) : t('dashboard.lowStock.never') }}
                            </span>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <StockBadge :stock="Number(p.stock_qty)" :threshold="Number(p.low_stock_threshold)" :unit="p.unit" />
                        </td>
                        <td class="num hidden text-right whitespace-nowrap text-slate-600 sm:table-cell">{{ qty(p.low_stock_threshold, p.unit) }}</td>
                        <td class="num hidden text-right whitespace-nowrap text-slate-600 md:table-cell">
                            {{ p.last_sold_at ? date(p.last_sold_at) : t('dashboard.lowStock.never') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
