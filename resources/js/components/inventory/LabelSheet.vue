<script setup>
import { computed, onBeforeUnmount, watch } from 'vue';
import Barcode from '@/components/Barcode.vue';
import { money } from '@/utils/format';

/**
 * Barcode labels, 50 × 30 mm each. Rendered on screen as a preview and inside
 * #print-root (via printComponent) for printing.
 *   layout 'sheet'  → A4 sticker sheet grid (.labels-sheet / .label-cell)
 *   layout 'single' → one label per page for a label printer (50 × 30 mm @page)
 */
const props = defineProps({
    items: { type: Array, required: true }, // [{ product, qty }]
    layout: { type: String, default: 'sheet' },
    showPrice: { type: Boolean, default: true },
    limit: { type: Number, default: 0 }, // 0 = all (preview uses a limit)
    preview: Boolean,
});

const labels = computed(() => {
    const out = [];
    for (const item of props.items) {
        const count = Math.max(0, Math.floor(Number(item.qty) || 0));
        const code = item.product.barcode || item.product.sku || '';
        for (let i = 0; i < count; i++) {
            out.push({ key: `${item.product.id}-${i}`, product: item.product, code });
            if (props.limit && out.length >= props.limit) return out;
        }
    }
    return out;
});

// The label-printer layout needs its own page size. printNow() rewrites
// #print-page-style, so ours is appended after it to take precedence.
let styleEl = null;
function removeStyle() {
    styleEl?.remove();
    styleEl = null;
}
function applyPageStyle() {
    if (props.preview || props.layout !== 'single') return removeStyle();
    if (!document.getElementById('print-page-style')) {
        const base = document.createElement('style');
        base.id = 'print-page-style';
        document.head.appendChild(base);
    }
    if (!styleEl) {
        styleEl = document.createElement('style');
        styleEl.id = 'label-page-style';
        styleEl.textContent = '@page { size: 50mm 30mm; margin: 0; }';
    }
    document.head.appendChild(styleEl);
}
watch(() => [props.layout, props.preview], applyPageStyle, { immediate: true });
onBeforeUnmount(removeStyle);
</script>

<template>
    <div :class="preview || layout === 'sheet' ? 'labels-sheet' : 'sk-labels-single'">
        <div v-for="label in labels" :key="label.key" class="label-cell sk-label">
            <div class="sk-label-title">{{ label.product.title }}</div>
            <div v-if="showPrice" class="sk-label-price">{{ money(label.product.price) }}</div>
            <div class="sk-label-code">
                <Barcode v-if="label.code" :value="label.code" :height="44" :width="1.6" :font-size="13" />
            </div>
        </div>
    </div>
</template>

<style>
.sk-label {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    justify-content: space-between;
    background: #fff;
    line-height: 1.15;
}
.sk-label-title {
    font-size: 8pt;
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.sk-label-price {
    font-size: 10pt;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.sk-label-code {
    flex: 1;
    min-height: 0;
    display: flex;
    align-items: flex-end;
    justify-content: center;
}
.sk-label-code svg {
    width: 100%;
    height: 100%;
    max-height: 17mm;
}
.sk-labels-single .label-cell {
    border: none;
    break-after: page;
    page-break-after: always;
}
.sk-labels-single .label-cell:last-child {
    break-after: auto;
    page-break-after: auto;
}
</style>
