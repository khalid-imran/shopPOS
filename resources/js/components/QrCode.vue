<script setup>
import { ref, watchEffect } from 'vue';
import QRCode from 'qrcode';

const props = defineProps({ value: { type: String, required: true }, size: { type: Number, default: 96 } });
const src = ref('');

watchEffect(async () => {
    try {
        src.value = await QRCode.toDataURL(props.value, { margin: 0, width: props.size * 2, errorCorrectionLevel: 'M' });
    } catch {
        src.value = '';
    }
});
</script>

<template>
    <img v-if="src" :src="src" :width="size" :height="size" alt="QR" style="image-rendering: pixelated" />
</template>
