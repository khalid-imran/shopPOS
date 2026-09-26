<script setup>
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { Bar } from 'vue-chartjs';
import { Chart as ChartJS, CategoryScale, LinearScale, BarElement, Tooltip } from 'chart.js';
import ChartCard from './ChartCard.vue';
import SegmentToggle from './SegmentToggle.vue';
import { money, moneyShort, number } from '@/utils/format';
import { storage } from '@/utils/device';

ChartJS.register(CategoryScale, LinearScale, BarElement, Tooltip);

/** Top 10 products as horizontal bars, by quantity sold or by revenue. Tap a bar → product. */
const props = defineProps({
    top: { type: Object, default: () => ({ by_qty: [], by_revenue: [] }) },
    loading: Boolean,
});

const { t } = useI18n();
const router = useRouter();
const TEAL = '#0d9488';
const TEAL_DARK = '#0f766e';
const INK = '#64748b';
const FONT = { family: 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Bengali", sans-serif', size: 11 };

const mode = ref(storage.get('sk_dash_top_mode', 'revenue') === 'qty' ? 'qty' : 'revenue');
watch(mode, (m) => storage.set('sk_dash_top_mode', m));

const rows = computed(() => (mode.value === 'qty' ? props.top?.by_qty : props.top?.by_revenue) || []);
const height = computed(() => Math.max(180, rows.value.length * 34 + 36));

function truncate(s, n = 22) {
    const str = String(s || '');
    return str.length > n ? `${str.slice(0, n - 1)}…` : str;
}

const chartData = computed(() => ({
    labels: rows.value.map((r) => truncate(r.title)),
    datasets: [
        {
            data: rows.value.map((r) => (mode.value === 'qty' ? r.qty : r.revenue)),
            backgroundColor: TEAL,
            hoverBackgroundColor: TEAL_DARK,
            borderRadius: 4,
            borderSkipped: 'start',
            barThickness: 18,
            maxBarThickness: 22,
        },
    ],
}));

const options = computed(() => ({
    indexAxis: 'y',
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 400 },
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#0f172a',
            padding: 10,
            displayColors: false,
            titleFont: { ...FONT, weight: '600' },
            bodyFont: { ...FONT, size: 12 },
            callbacks: {
                title: (items) => rows.value[items[0]?.dataIndex]?.title ?? '',
                label: (item) => {
                    const r = rows.value[item.dataIndex];
                    return r ? [t('dashboard.charts.sold', { qty: number(r.qty) }), money(r.revenue)] : '';
                },
            },
        },
    },
    scales: {
        x: {
            beginAtZero: true,
            grid: { color: '#f1f5f9' },
            border: { display: false },
            ticks: {
                color: INK,
                font: FONT,
                maxTicksLimit: 5,
                precision: 0,
                callback: (v) => (mode.value === 'qty' ? number(v) : moneyShort(v)),
            },
        },
        y: {
            grid: { display: false },
            border: { color: '#e2e8f0' },
            ticks: { color: '#334155', font: { ...FONT, size: 12 }, autoSkip: false },
        },
    },
    onHover: (e, els) => {
        if (e.native?.target) e.native.target.style.cursor = els.length ? 'pointer' : 'default';
    },
    onClick: (e, els) => {
        const r = els.length ? rows.value[els[0].index] : null;
        if (r?.product_id) router.push(`/inventory/${r.product_id}`);
    },
}));
</script>

<template>
    <ChartCard
        :title="t('dashboard.charts.topProducts')"
        :loading="loading"
        :empty="!rows.length"
        :empty-text="t('dashboard.charts.noSales')"
        :empty-hint="t('dashboard.charts.noSalesHint')"
        height="h-72"
    >
        <template #actions>
            <SegmentToggle
                v-model="mode"
                :label="t('dashboard.charts.topProducts')"
                :options="[
                    { value: 'revenue', label: t('dashboard.charts.byRevenue') },
                    { value: 'qty', label: t('dashboard.charts.byQty') },
                ]"
            />
        </template>
        <div class="relative w-full" :style="{ height: `${height}px` }">
            <Bar :data="chartData" :options="options" :aria-label="t('dashboard.charts.topProducts')" role="img" />
        </div>
    </ChartCard>
</template>
