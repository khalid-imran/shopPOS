<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Line } from 'vue-chartjs';
import { Chart as ChartJS, CategoryScale, LinearScale, PointElement, LineElement, Filler, Tooltip } from 'chart.js';
import ChartCard from './ChartCard.vue';
import { money, moneyShort } from '@/utils/format';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Filler, Tooltip);

/** Net sales per hour / day / month for the selected period. */
const props = defineProps({
    trend: { type: Array, default: () => [] }, // [{ label, value }]
    granularity: { type: String, default: 'day' }, // hour | day | month
    isToday: Boolean,
    loading: Boolean,
});

const { t, locale } = useI18n();
const TEAL = '#0d9488';
const INK = '#64748b';
const FONT = { family: 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Bengali", sans-serif', size: 11 };

const loc = computed(() => (locale.value === 'bn' ? 'bn-BD' : 'en-GB'));

function dhakaHour() {
    return Number(new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Dhaka', hour: 'numeric', hourCycle: 'h23' }).format(new Date()));
}

/** For single-day views, trim the empty night hours so the day's shape is readable. */
const points = computed(() => {
    const list = props.trend || [];
    if (props.granularity !== 'hour' || list.length !== 24) return list;
    const nonZero = list.map((p, i) => (p.value !== 0 ? i : -1)).filter((i) => i >= 0);
    const first = nonZero.length ? nonZero[0] : 8;
    const last = nonZero.length ? nonZero[nonZero.length - 1] : 21;
    const start = Math.min(first, 8);
    const end = props.isToday ? Math.max(Math.min(dhakaHour(), 23), last) : Math.max(last, 21);
    return list.slice(start, Math.max(end, start) + 1);
});

function shortLabel(label) {
    if (props.granularity === 'hour') {
        const h = Number(String(label).slice(0, 2));
        return new Intl.DateTimeFormat(locale.value === 'bn' ? 'bn-BD' : 'en-US', { hour: 'numeric', hour12: true, timeZone: 'UTC' }).format(Date.UTC(2020, 0, 1, h));
    }
    if (props.granularity === 'month') {
        return new Intl.DateTimeFormat(loc.value, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(`${label}-01T00:00:00Z`));
    }
    return new Intl.DateTimeFormat(loc.value, { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(`${label}T00:00:00Z`));
}

function longLabel(label) {
    if (props.granularity === 'hour') {
        const h = Number(String(label).slice(0, 2));
        const f = (x) => new Intl.DateTimeFormat(locale.value === 'bn' ? 'bn-BD' : 'en-US', { hour: 'numeric', hour12: true, timeZone: 'UTC' }).format(Date.UTC(2020, 0, 1, x));
        return `${f(h)} – ${f((h + 1) % 24)}`;
    }
    if (props.granularity === 'month') {
        return new Intl.DateTimeFormat(loc.value, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${label}-01T00:00:00Z`));
    }
    return new Intl.DateTimeFormat(loc.value, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${label}T00:00:00Z`));
}

const peak = computed(() => {
    let best = null;
    for (const p of points.value) if (p.value > 0 && (!best || p.value > best.value)) best = p;
    return best ? { label: longLabel(best.label), amount: money(best.value) } : null;
});

const chartData = computed(() => ({
    labels: points.value.map((p) => shortLabel(p.label)),
    datasets: [
        {
            data: points.value.map((p) => p.value),
            borderColor: TEAL,
            borderWidth: 2,
            tension: 0.35,
            cubicInterpolationMode: 'monotone',
            fill: true,
            backgroundColor: (ctx) => {
                const { chart } = ctx;
                const area = chart.chartArea;
                if (!area) return 'rgba(13,148,136,0.12)';
                const g = chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                g.addColorStop(0, 'rgba(13,148,136,0.28)');
                g.addColorStop(1, 'rgba(13,148,136,0)');
                return g;
            },
            pointRadius: points.value.length <= 16 ? 3 : 0,
            pointHoverRadius: 5,
            pointHitRadius: 12,
            pointBackgroundColor: TEAL,
            pointBorderColor: '#fff',
            pointBorderWidth: 1.5,
        },
    ],
}));

const options = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 400 },
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#0f172a',
            padding: 10,
            displayColors: false,
            titleFont: { ...FONT, weight: '600' },
            bodyFont: { ...FONT, size: 13, weight: '600' },
            callbacks: {
                title: (items) => (items.length ? longLabel(points.value[items[0].dataIndex]?.label) : ''),
                label: (item) => money(item.parsed.y),
            },
        },
    },
    scales: {
        x: {
            grid: { display: false },
            border: { color: '#e2e8f0' },
            ticks: { color: INK, font: FONT, maxRotation: 0, autoSkip: true, autoSkipPadding: 12 },
        },
        y: {
            beginAtZero: true,
            grace: '5%',
            grid: { color: '#f1f5f9' },
            border: { display: false },
            ticks: { color: INK, font: FONT, maxTicksLimit: 5, padding: 6, callback: (v) => moneyShort(v) },
        },
    },
}));

const empty = computed(() => !points.value.some((p) => p.value !== 0));
const subtitle = computed(() => {
    const base = t(`dashboard.charts.${{ hour: 'trendHour', day: 'trendDay', month: 'trendMonth' }[props.granularity] || 'trendDay'}`);
    return peak.value ? `${base} · ${t('dashboard.charts.peak', peak.value)}` : base;
});
</script>

<template>
    <ChartCard
        :title="t('dashboard.charts.trend')"
        :subtitle="subtitle"
        :loading="loading"
        :empty="empty"
        :empty-text="t('dashboard.charts.noSales')"
        :empty-hint="t('dashboard.charts.noSalesHint')"
        height="h-64 sm:h-72"
    >
        <div class="relative h-64 w-full sm:h-72">
            <Line :data="chartData" :options="options" :aria-label="t('dashboard.charts.trend')" role="img" />
        </div>
    </ChartCard>
</template>
