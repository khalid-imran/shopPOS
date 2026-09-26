<script setup>
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { Bar } from 'vue-chartjs';
import { Chart as ChartJS, CategoryScale, LinearScale, BarElement, Tooltip } from 'chart.js';
import ChartCard from './ChartCard.vue';
import SegmentToggle from './SegmentToggle.vue';
import { money, moneyShort, number } from '@/utils/format';
import { storage } from '@/utils/device';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip);

/** Revenue share by category or brand: sorted horizontal bars with the % written at each bar end. */
const props = defineProps({
    byCategory: { type: Array, default: () => [] },
    byBrand: { type: Array, default: () => [] },
    loading: Boolean,
});

const MAX_BARS = 8;
const { t } = useI18n();
const TEAL = '#0d9488';
const OTHER = '#94a3b8';
const INK = '#64748b';
const FONT = { family: 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Bengali", sans-serif', size: 11 };

const mode = ref(storage.get('sk_dash_share_mode', 'category') === 'brand' ? 'brand' : 'category');
watch(mode, (m) => storage.set('sk_dash_share_mode', m));

const rows = computed(() => {
    const source = (mode.value === 'brand' ? props.byBrand : props.byCategory) || [];
    const list = source
        .filter((r) => r.revenue > 0)
        .map((r) => ({
            name: r.id ? r.name || '—' : t(mode.value === 'brand' ? 'dashboard.charts.noBrand' : 'dashboard.charts.uncategorised'),
            revenue: r.revenue,
            other: false,
        }))
        .sort((a, b) => b.revenue - a.revenue);
    if (list.length <= MAX_BARS) return list;
    const head = list.slice(0, MAX_BARS - 1);
    const rest = list.slice(MAX_BARS - 1).reduce((s, r) => s + r.revenue, 0);
    return [...head, { name: t('dashboard.charts.other'), revenue: rest, other: true }];
});

const total = computed(() => rows.value.reduce((s, r) => s + r.revenue, 0));
const share = (v) => (total.value > 0 ? (v * 100) / total.value : 0);
const pctText = (v) => `${number(share(v), share(v) < 10 ? 1 : 0)}%`;
const height = computed(() => Math.max(160, rows.value.length * 36 + 36));

function truncate(s, n = 20) {
    const str = String(s || '');
    return str.length > n ? `${str.slice(0, n - 1)}…` : str;
}

/** Direct labels: write the share % just past the end of each bar. */
const valueLabels = {
    id: 'shareValueLabels',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        const meta = chart.getDatasetMeta(0);
        ctx.save();
        ctx.font = `600 11px ${FONT.family}`;
        ctx.fillStyle = '#334155';
        ctx.textBaseline = 'middle';
        meta.data.forEach((bar, i) => {
            const r = rows.value[i];
            if (r) ctx.fillText(pctText(r.revenue), bar.x + 6, bar.y);
        });
        ctx.restore();
    },
};

const chartData = computed(() => ({
    labels: rows.value.map((r) => truncate(r.name)),
    datasets: [
        {
            data: rows.value.map((r) => r.revenue),
            backgroundColor: rows.value.map((r) => (r.other ? OTHER : TEAL)),
            hoverBackgroundColor: rows.value.map((r) => (r.other ? '#64748b' : '#0f766e')),
            borderRadius: 4,
            borderSkipped: 'start',
            barThickness: 18,
        },
    ],
}));

const options = computed(() => ({
    indexAxis: 'y',
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 400 },
    layout: { padding: { right: 8 } },
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#0f172a',
            padding: 10,
            displayColors: false,
            titleFont: { ...FONT, weight: '600' },
            bodyFont: { ...FONT, size: 12 },
            callbacks: {
                title: (items) => rows.value[items[0]?.dataIndex]?.name ?? '',
                label: (item) => {
                    const r = rows.value[item.dataIndex];
                    return r ? [money(r.revenue), t('dashboard.charts.share', { pct: pctText(r.revenue) })] : '';
                },
            },
        },
    },
    scales: {
        x: {
            beginAtZero: true,
            grace: '22%',
            grid: { color: '#f1f5f9' },
            border: { display: false },
            ticks: { color: INK, font: FONT, maxTicksLimit: 4, callback: (v) => moneyShort(v) },
        },
        y: {
            grid: { display: false },
            border: { color: '#e2e8f0' },
            ticks: { color: '#334155', font: { ...FONT, size: 12 }, autoSkip: false },
        },
    },
}));
</script>

<template>
    <ChartCard
        :title="t('dashboard.charts.salesBy')"
        :loading="loading"
        :empty="!rows.length"
        :empty-text="t('dashboard.charts.noSales')"
        :empty-hint="t('dashboard.charts.noSalesHint')"
        height="h-72"
    >
        <template #actions>
            <SegmentToggle
                v-model="mode"
                :label="t('dashboard.charts.salesBy')"
                :options="[
                    { value: 'category', label: t('dashboard.charts.byCategory') },
                    { value: 'brand', label: t('dashboard.charts.byBrand') },
                ]"
            />
        </template>
        <div class="relative w-full" :style="{ height: `${height}px` }">
            <Bar :data="chartData" :options="options" :plugins="[valueLabels]" :aria-label="t('dashboard.charts.salesBy')" role="img" />
        </div>
    </ChartCard>
</template>
