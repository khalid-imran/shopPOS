<script setup>
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import ToggleRow from './ToggleRow.vue';
import { useAuth } from '@/stores/auth';
import { useUi } from '@/stores/ui';
import { connect, forgetPrinter, pairPrinter, printerSettings as ps, printerState as state, sendToPrinter } from '@/printing/bluetooth';
import { printerErrorMessage } from '@/printing/errors';
import { printInvoice } from '@/utils/printing';

const { t } = useI18n();
const auth = useAuth();
const ui = useUi();

const secure = window.isSecureContext;
const available = computed(() => state.supported && secure);
const busy = computed(() => state.connecting || state.printing);

function report(e) {
    const message = printerErrorMessage(e);
    if (message) ui.error(message);
}

async function pair() {
    try {
        const device = await pairPrinter();
        ui.success(t('printer.paired', { name: device.name }));
    } catch (e) {
        report(e);
    }
}

async function reconnect() {
    try {
        await connect();
    } catch (e) {
        report(e);
    }
}

async function forget() {
    if (await ui.confirm({ title: t('printer.forget'), message: t('printer.forgetConfirm'), danger: true })) {
        await forgetPrinter();
    }
}

async function testPage() {
    try {
        const { printerTestBytes } = await import('@/printing/receipts');
        await sendToPrinter(await printerTestBytes(auth.shop?.name));
        ui.success(t('printer.testSent'));
    } catch (e) {
        report(e);
    }
}

function sampleReceipt() {
    const now = new Date().toISOString();
    printInvoice({
        invoice_no: `${auth.invoiceSettings?.prefix || ''}000001`,
        sold_at: now,
        device_id: '',
        customer_name: 'Karim',
        customer_mobile: '01700000000',
        subtotal: 50500,
        discount: 500,
        tax: 0,
        total: 50000,
        tendered: 50000,
        change: 0,
        payments: [{ method: 'cash', amount: 50000 }],
        items: [
            { id: 1, title_snapshot: 'Lux Soap 100g', unit: 'pcs', qty: 2, unit_price: 6000, discount: 0, line_total: 12000 },
            { id: 2, title_snapshot: 'Miniket Rice', unit: 'kg', qty: 2.5, unit_price: 7800, discount: 0, line_total: 19500 },
            { id: 3, title_snapshot: 'Sunsilk Shampoo 180ml', unit: 'pcs', qty: 1, unit_price: 29000, discount: 10000, line_total: 19000 },
        ],
    });
}

// Pick up a printer paired earlier on this device without asking again.
onMounted(() => {
    if (available.value && ps.device && !state.connected) connect().catch(() => {});
});
</script>

<template>
    <section class="card max-w-3xl p-4 sm:p-5">
        <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><Icon name="printer" :size="18" class="text-brand-700" />{{ t('printer.title') }}</h2>
        <p class="mb-4 text-sm text-slate-500">{{ t('printer.hint') }}</p>

        <div class="mb-5">
            <span class="label">{{ t('printer.method') }}</span>
            <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" :aria-label="t('printer.method')">
                <button
                    type="button"
                    role="radio"
                    :aria-checked="ps.method === 'browser'"
                    class="rounded-xl border-2 p-4 text-left transition"
                    :class="ps.method === 'browser' ? 'border-brand-600 bg-brand-50' : 'border-slate-200 bg-white hover:border-slate-300'"
                    @click="ps.method = 'browser'"
                >
                    <div class="font-medium text-slate-900">{{ t('printer.methods.browser') }}</div>
                    <div class="mt-0.5 text-xs text-slate-500">{{ t('printer.methods.browserHint') }}</div>
                </button>
                <button
                    type="button"
                    role="radio"
                    :aria-checked="ps.method === 'bluetooth'"
                    :disabled="!available"
                    class="rounded-xl border-2 p-4 text-left transition disabled:opacity-50"
                    :class="ps.method === 'bluetooth' ? 'border-brand-600 bg-brand-50' : 'border-slate-200 bg-white hover:border-slate-300'"
                    @click="ps.device ? (ps.method = 'bluetooth') : pair()"
                >
                    <div class="font-medium text-slate-900">{{ t('printer.methods.bluetooth') }}</div>
                    <div class="mt-0.5 text-xs text-slate-500">{{ t('printer.methods.bluetoothHint') }}</div>
                </button>
            </div>
            <p v-if="!state.supported" class="mt-3 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-800">{{ t('printer.unsupported') }}</p>
            <p v-else-if="!secure" class="mt-3 rounded-lg bg-amber-50 px-3 py-2.5 text-sm text-amber-800">{{ t('printer.insecure') }}</p>
        </div>

        <template v-if="available">
            <!-- Paired printer -->
            <div class="mb-5 flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-4">
                <div class="flex h-11 w-11 items-center justify-center rounded-full" :class="state.connected ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'">
                    <Icon name="printer" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs text-slate-500">{{ t('printer.printer') }}</div>
                    <div class="truncate font-medium">{{ ps.device?.name || t('printer.none') }}</div>
                    <div v-if="ps.device" class="flex items-center gap-1.5 text-xs" :class="state.connected ? 'text-emerald-700' : 'text-slate-500'">
                        <span class="h-2 w-2 rounded-full" :class="state.connected ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                        {{ state.connecting ? t('printer.connecting') : state.connected ? t('printer.connected') : t('printer.disconnected') }}
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button v-if="ps.device && !state.connected" type="button" class="btn btn-secondary btn-sm" :disabled="busy" @click="reconnect">{{ t('printer.connect') }}</button>
                    <button type="button" class="btn btn-sm" :class="ps.device ? 'btn-secondary' : 'btn-primary'" :disabled="busy" @click="pair">
                        <Icon name="plus" :size="16" /> {{ ps.device ? t('printer.change') : t('printer.pair') }}
                    </button>
                    <button v-if="ps.device" type="button" class="btn btn-ghost btn-sm text-red-600" :disabled="busy" @click="forget">{{ t('printer.forget') }}</button>
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <span class="label">{{ t('printer.width') }}</span>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            v-for="w in ['58mm', '80mm']"
                            :key="w"
                            type="button"
                            class="min-h-11 rounded-lg border px-3 text-sm font-medium"
                            :class="ps.width === w ? 'border-brand-700 bg-brand-50 text-brand-900' : 'border-slate-300 text-slate-700'"
                            @click="ps.width = w"
                        >
                            {{ t(`printer.widths.${w}`) }}
                        </button>
                    </div>
                </div>
                <div>
                    <label class="label" for="print-mode">{{ t('printer.mode') }}</label>
                    <select id="print-mode" v-model="ps.mode" class="input">
                        <option v-for="m in ['auto', 'text', 'image']" :key="m" :value="m">{{ t(`printer.modes.${m}`) }}</option>
                    </select>
                    <p class="mt-1 text-xs text-slate-500">{{ t(`printer.modes.${ps.mode}Hint`) }}</p>
                </div>
            </div>

            <div class="mt-3">
                <ToggleRow v-model="ps.cut" :label="t('printer.cut')" />
            </div>

            <details class="mt-3 rounded-lg border border-slate-200 px-4 py-2">
                <summary class="min-h-10 cursor-pointer py-2 text-sm font-medium text-slate-700">{{ t('printer.advanced') }}</summary>
                <div class="grid gap-4 pb-3 sm:grid-cols-2">
                    <div>
                        <label class="label" for="chunk">{{ t('printer.chunkSize') }}</label>
                        <select id="chunk" v-model.number="ps.chunkSize" class="input">
                            <option v-for="n in [20, 50, 100, 180, 244, 512]" :key="n" :value="n">{{ n }}</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-500">{{ t('printer.chunkHint') }}</p>
                    </div>
                    <div>
                        <label class="label" for="svc">{{ t('printer.customService') }}</label>
                        <input id="svc" v-model.trim="ps.customService" class="input font-mono text-xs" placeholder="0000xxxx-0000-1000-8000-00805f9b34fb" autocomplete="off" />
                        <p class="mt-1 text-xs text-slate-500">{{ t('printer.customServiceHint') }}</p>
                    </div>
                </div>
            </details>

            <div class="mt-5 flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary" :disabled="!ps.device || busy" @click="testPage">
                    <Icon name="printer" :size="18" /> {{ t('printer.testPage') }}
                </button>
                <button type="button" class="btn btn-secondary" :disabled="busy" @click="sampleReceipt">
                    <Icon name="receipt" :size="18" /> {{ t('printer.sampleReceipt') }}
                </button>
            </div>

            <p class="mt-5 rounded-lg bg-slate-50 px-3 py-2.5 text-xs leading-relaxed text-slate-600">
                <Icon name="info" :size="14" class="mr-1 inline" />{{ t('printer.help') }}
            </p>
        </template>
    </section>
</template>
