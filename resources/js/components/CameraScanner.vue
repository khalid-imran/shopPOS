<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Modal from './Modal.vue';

/** Camera barcode / QR reader for shops without a hardware scanner. */
const props = defineProps({ title: { type: String, default: '' }, continuous: Boolean });
const emit = defineEmits(['detected', 'close']);
const { t } = useI18n();

const error = ref('');
const elementId = `cam-${Math.random().toString(36).slice(2)}`;
let scanner = null;
let lastCode = '';
let lastAt = 0;

onMounted(async () => {
    try {
        const { Html5Qrcode, Html5QrcodeSupportedFormats: F } = await import('html5-qrcode');
        scanner = new Html5Qrcode(elementId, {
            formatsToSupport: [F.EAN_13, F.EAN_8, F.UPC_A, F.UPC_E, F.CODE_128, F.CODE_39, F.QR_CODE, F.ITF],
            verbose: false,
        });
        await scanner.start(
            { facingMode: 'environment' },
            { fps: 12, qrbox: (w, h) => ({ width: Math.min(w * 0.85, 360), height: Math.min(h * 0.55, 220) }), aspectRatio: 1.333 },
            (text) => {
                const now = Date.now();
                if (text === lastCode && now - lastAt < 1500) return; // same code still in view
                lastCode = text;
                lastAt = now;
                emit('detected', text);
                if (!props.continuous) stop().then(() => emit('close'));
            },
            () => {},
        );
    } catch (e) {
        error.value = t('common.cameraError');
    }
});

async function stop() {
    try {
        if (scanner?.isScanning) await scanner.stop();
        scanner?.clear();
    } catch {
        /* ignore */
    }
}

onBeforeUnmount(stop);
</script>

<template>
    <Modal :title="title || t('common.scanBarcode')" @close="emit('close')">
        <div :id="elementId" class="overflow-hidden rounded-lg bg-black"></div>
        <p v-if="error" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
        <p v-else class="mt-3 text-center text-sm text-slate-500">{{ t('common.cameraHint') }}</p>
    </Modal>
</template>
