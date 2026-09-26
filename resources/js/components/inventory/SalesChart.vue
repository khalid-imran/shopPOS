<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { date as fmtDate, qty as fmtQty } from '@/utils/format';

/** 30-day daily units sold: a small inline SVG bar chart with hover read-out. */
const props = defineProps({
    series: { type: Array, required: true }, // [{ date, qty }]
    unit: { type: String, default: 'pcs' },
});
const { t } = useI18n();

const W = 300;
const H = 80;
const active = ref(null);

const max = computed(() => Math.max(0, ...props.series.map((d) => Number(d.qty) || 0)));
const slot = computed(() => W / Math.max(1, props.series.length));

const bars = computed(() => {
    const s = slot.value;
    const bw = Math.max(1, s - 2); // 2-unit gap between bars
    return props.series.map((d, i) => {
        const v = Number(d.qty) || 0;
        const h = max.value > 0 ? Math.max(v > 0 ? 2 : 0, (v / max.value) * (H - 4)) : 0;
        const x = i * s + 1;
        const y = H - h;
        const r = Math.min(2, bw / 2, h);
        const path = h > 0 ? `M${x},${H} V${y + r} Q${x},${y} ${x + r},${y} H${x + bw - r} Q${x + bw},${y} ${x + bw},${y + r} V${H} Z` : '';
        return { i, x: i * s, path, value: v, date: d.date };
    });
});

const current = computed(() => (active.value === null ? null : props.series[active.value]));
</script>

<template>
    <div>
        <div class="mb-1 flex h-5 items-center justify-between text-xs text-slate-500">
            <span v-if="current" class="num font-medium text-slate-700">{{ fmtDate(current.date) }}: {{ fmtQty(current.qty, unit) }}</span>
            <span v-else class="num">{{ t('inventory.detail.chartMax', { qty: fmtQty(max, unit) }) }}</span>
        </div>
        <svg
            :viewBox="`0 0 ${W} ${H}`"
            class="block h-auto w-full"
            role="img"
            :aria-label="t('inventory.detail.sales30')"
            @mouseleave="active = null"
        >
            <line :x1="0" :x2="W" :y1="H - 0.5" :y2="H - 0.5" stroke="#e2e8f0" stroke-width="1" />
            <g v-for="b in bars" :key="b.i">
                <path v-if="b.path" :d="b.path" :class="active === b.i ? 'fill-brand-800' : 'fill-brand-600'" />
                <rect
                    :x="b.x"
                    y="0"
                    :width="slot"
                    :height="H"
                    fill="transparent"
                    @mouseenter="active = b.i"
                    @touchstart.passive="active = b.i"
                >
                    <title>{{ fmtDate(b.date) }}: {{ fmtQty(b.value, unit) }}</title>
                </rect>
            </g>
        </svg>
        <div v-if="series.length" class="mt-1 flex justify-between text-xs text-slate-400">
            <span>{{ fmtDate(series[0].date) }}</span>
            <span>{{ fmtDate(series[series.length - 1].date) }}</span>
        </div>
        <table class="sr-only">
            <caption>{{ t('inventory.detail.chartTableLabel') }}</caption>
            <tbody>
                <tr v-for="d in series" :key="d.date">
                    <th scope="row">{{ fmtDate(d.date) }}</th>
                    <td>{{ fmtQty(d.qty, unit) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
