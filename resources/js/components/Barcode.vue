<script setup>
import { onMounted, ref, watch } from 'vue';
import JsBarcode from 'jsbarcode';

const props = defineProps({
    value: { type: String, required: true },
    height: { type: Number, default: 40 },
    width: { type: Number, default: 1.6 },
    fontSize: { type: Number, default: 12 },
    displayValue: { type: Boolean, default: true },
});
const svg = ref(null);

function formatFor(value) {
    if (/^\d{13}$/.test(value)) return 'EAN13';
    if (/^\d{12}$/.test(value)) return 'UPC';
    if (/^\d{8}$/.test(value)) return 'EAN8';
    return 'CODE128';
}

function render() {
    if (!svg.value || !props.value) return;
    const opts = { height: props.height, width: props.width, fontSize: props.fontSize, displayValue: props.displayValue, margin: 0 };
    try {
        JsBarcode(svg.value, props.value, { ...opts, format: formatFor(props.value) });
    } catch {
        JsBarcode(svg.value, props.value, { ...opts, format: 'CODE128' });
    }
}

onMounted(render);
watch(() => [props.value, props.height, props.width], render);
</script>

<template>
    <svg ref="svg" class="max-w-full"></svg>
</template>
