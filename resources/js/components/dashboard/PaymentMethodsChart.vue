<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Doughnut } from 'vue-chartjs';
import { Chart as ChartJS, ArcElement, Tooltip } from 'chart.js';
import ChartCard from './ChartCard.vue';
import { money, moneyShort, number } from '@/utils/format';

ChartJS.register(ArcElement, Tooltip);

/** Donut of money collected per payment method, with a labelled legend (amount + share). */
const props = defineProps({
    methods: { type: Array, default: () => [] }, // [{ method, amount }]
    loading: Boolean,
});

const { t } = useI18n();
const FONT = { family: 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Bengali", sans-serif', size: 11 };

// Colour follows the method (never its rank); order chosen so neighbouring slices stay distinguishable.
const ORDER = ['cash', 'card', 'bkash', 'rocket', 'nagad'];
const COLORS = { cash: '#0d9488', card: '#2a78d6', bkash: '#e87ba4', rocket: '#4a3aa7', nagad: '#eb6834' };

const rank = (m) => (ORDER.includes(m) ? ORDER.indexOf(m) : ORDER.length);
const rows = computed(() => [...(props.methods || [])].filter((m) => m.amount !== 0).sort((a, b) => rank(a.method) - rank(b.method)));
const positive = computed(() => rows.value.filter((r) => r.amount > 0));
const total = computed(() => positive.value.reduce((s, r) => s + r.amount, 0));
const share = (v) => (total.value > 0 && v > 0 ? `${number((v * 100) / total.value, 1)}%` : '—');
const color = (m) => COLORS[m] || '#94a3b8';

const chartData = computed(() => ({
    labels: positive.value.map((r) => t(`common.methods.${r.method}`)),
    datasets: [
        {
            data: positive.value.map((r) => r.amount),
            backgroundColor: positive.value.map((r) => color(r.method)),
            borderColor: '#ffffff',
            borderWidth: 2,
            hoverOffset: 6,
        },
    ],
}));

const options = {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '68%',
    animation: { duration: 400 },
    layout: { padding: 6 },
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#0f172a',
            padding: 10,
            titleFont: { ...FONT, weight: '600' },
            bodyFont: { ...FONT, size: 12 },
            callbacks: {
                label: (item) => ` ${money(item.parsed)} · ${share(item.parsed)}`,
            },
        },
    },
};
</script>

<template>
    <ChartCard
        :title="t('dashboard.charts.payments')"
        :loading="loading"
        :empty="!positive.length"
        :empty-text="t('dashboard.charts.noSales')"
        :empty-hint="t('dashboard.charts.noSalesHint')"
        height="h-64 sm:h-72"
    >
        <div class="flex flex-col items-center gap-4 sm:flex-row lg:flex-col">
            <div class="relative h-44 w-44 shrink-0">
                <Doughnut :data="chartData" :options="options" :aria-label="t('dashboard.charts.payments')" role="img" />
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span class="text-xs text-slate-500">{{ t('dashboard.charts.collected') }}</span>
                    <span class="num text-lg font-semibold text-slate-900">{{ moneyShort(total) }}</span>
                </div>
            </div>
            <ul class="w-full min-w-0 flex-1 divide-y divide-slate-100 text-sm">
                <li v-for="r in rows" :key="r.method" class="flex items-center gap-2 py-2">
                    <span class="h-3 w-3 shrink-0 rounded-sm" :style="{ background: color(r.method) }"></span>
                    <span class="min-w-0 flex-1 truncate text-slate-700">{{ t(`common.methods.${r.method}`) }}</span>
                    <span class="num font-medium text-slate-900">{{ money(r.amount) }}</span>
                    <span class="num w-12 text-right text-xs text-slate-500">{{ share(r.amount) }}</span>
                </li>
            </ul>
        </div>
    </ChartCard>
</template>
