<script setup>
import { onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import Icon from '../Icon.vue';
import { useUi } from '@/stores/ui';
import { connect, printerSettings as ps, printerState as state, usesBluetooth } from '@/printing/bluetooth';
import { printerErrorMessage } from '@/printing/errors';

/** Bluetooth printer indicator for the POS; tapping it (a user gesture) reconnects. */
const { t } = useI18n();
const ui = useUi();

async function tap() {
    try {
        await connect();
    } catch (e) {
        const message = printerErrorMessage(e);
        if (message) ui.error(message);
    }
}

// Connect in the background as soon as the POS opens, so the first receipt prints instantly.
onMounted(() => {
    if (usesBluetooth() && !state.connected) connect().catch(() => {});
});
</script>

<template>
    <button
        v-if="usesBluetooth()"
        type="button"
        class="inline-flex min-h-8 items-center gap-1.5 rounded-md px-2 text-xs"
        :class="state.connected ? 'text-emerald-700' : 'text-amber-700'"
        :title="state.connected ? t('printer.connected') : t('printer.tapToConnect')"
        @click="tap"
    >
        <Icon name="printer" :size="14" />
        <span class="max-w-28 truncate">{{ ps.device?.name }}</span>
        <span class="h-2 w-2 rounded-full" :class="state.connecting ? 'animate-pulse bg-amber-400' : state.connected ? 'bg-emerald-500' : 'bg-slate-400'"></span>
    </button>
</template>
