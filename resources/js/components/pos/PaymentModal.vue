<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Modal from '../Modal.vue';
import Icon from '../Icon.vue';
import { money, toPaisa, toTaka } from '@/utils/format';

/**
 * Take payment for `due` paisa. Emits `complete` with the amounts applied to the
 * bill per method (only cash may be over-tendered; the difference is change).
 */
const props = defineProps({
    due: { type: Number, required: true },
    total: { type: Number, required: true },
    credit: { type: Number, default: 0 },
    busy: Boolean,
});
const emit = defineEmits(['complete', 'close']);
const { t } = useI18n();

const METHODS = ['cash', 'card', 'bkash', 'nagad', 'rocket'];
const mode = ref('cash');
const received = ref('');
const txnRef = ref('');
const splits = ref([
    { method: 'cash', amount: '', txn_ref: '' },
    { method: 'bkash', amount: '', txn_ref: '' },
]);
const cashInput = ref(null);

const noPaymentNeeded = computed(() => props.due <= 0);
const receivedPaisa = computed(() => toPaisa(received.value));
const change = computed(() => Math.max(0, receivedPaisa.value - props.due));

const quickAmounts = computed(() => {
    const due = props.due;
    const set = new Set([due]);
    for (const step of [1000, 5000, 10000, 50000, 100000]) {
        const up = Math.ceil(due / step) * step;
        if (up > due) set.add(up);
    }
    return [...set].sort((a, b) => a - b).slice(0, 5);
});

const splitNonCash = computed(() => splits.value.filter((s) => s.method !== 'cash').reduce((s, p) => s + toPaisa(p.amount), 0));
const splitCash = computed(() => splits.value.filter((s) => s.method === 'cash').reduce((s, p) => s + toPaisa(p.amount), 0));
const splitRemaining = computed(() => props.due - splitNonCash.value - splitCash.value);
const splitChange = computed(() => Math.max(0, splitCash.value - Math.max(0, props.due - splitNonCash.value)));

const valid = computed(() => {
    if (noPaymentNeeded.value) return true;
    if (mode.value === 'cash') return receivedPaisa.value >= props.due;
    if (mode.value === 'split') return splitNonCash.value <= props.due && splitRemaining.value <= 0;
    return true;
});

function fillRemaining(row) {
    const others = splits.value.filter((s) => s !== row).reduce((s, p) => s + toPaisa(p.amount), 0);
    row.amount = toTaka(Math.max(0, props.due - others));
}

function submit() {
    if (!valid.value || props.busy) return;
    if (noPaymentNeeded.value) return emit('complete', { payments: [], tendered: 0 });

    if (mode.value === 'cash') {
        return emit('complete', { payments: [{ method: 'cash', amount: props.due }], tendered: receivedPaisa.value });
    }
    if (mode.value === 'split') {
        const payments = splits.value
            .filter((s) => s.method !== 'cash' && toPaisa(s.amount) > 0)
            .map((s) => ({ method: s.method, amount: toPaisa(s.amount), txn_ref: s.txn_ref || null }));
        const cashApplied = props.due - splitNonCash.value;
        if (cashApplied > 0) payments.push({ method: 'cash', amount: cashApplied });
        return emit('complete', { payments, tendered: splitCash.value });
    }
    emit('complete', { payments: [{ method: mode.value, amount: props.due, txn_ref: txnRef.value || null }], tendered: 0 });
}

onMounted(async () => {
    await nextTick();
    cashInput.value?.focus();
});
</script>

<template>
    <Modal :title="t('pos.payTitle')" size="md" :persistent="busy" @close="emit('close')">
        <div class="mb-4 rounded-xl bg-brand-50 px-4 py-3">
            <div v-if="credit > 0" class="num mb-1 flex justify-between text-sm text-brand-900">
                <span>{{ t('common.total') }} {{ money(total) }} − {{ t('pos.exchangeCredit') }} {{ money(credit) }}</span>
            </div>
            <div class="flex items-baseline justify-between">
                <span class="text-sm font-medium text-brand-900">{{ due < 0 ? t('pos.customerGets') : t('pos.amountDue') }}</span>
                <span class="num text-3xl font-bold text-brand-900">{{ money(Math.abs(due)) }}</span>
            </div>
        </div>

        <template v-if="!noPaymentNeeded">
            <div class="-mx-1 mb-4 flex gap-2 overflow-x-auto px-1 pb-1">
                <button v-for="m in [...METHODS, 'split']" :key="m" class="chip min-h-11 px-4" :class="{ 'chip-active': mode === m }" @click="mode = m">
                    {{ m === 'split' ? t('pos.split') : t(`common.methods.${m}`) }}
                </button>
            </div>

            <!-- Cash -->
            <div v-if="mode === 'cash'" class="space-y-3">
                <label class="label" for="cash-received">{{ t('pos.cashReceived') }}</label>
                <input
                    id="cash-received"
                    ref="cashInput"
                    v-model="received"
                    type="number"
                    inputmode="decimal"
                    min="0"
                    step="0.01"
                    class="input num h-14 text-2xl font-semibold"
                    :placeholder="toTaka(due)"
                    @keydown.enter.prevent="submit"
                />
                <div class="flex flex-wrap gap-2">
                    <button v-for="a in quickAmounts" :key="a" class="chip num min-h-11" @click="received = toTaka(a)">
                        {{ a === due ? t('pos.exact') : money(a) }}
                    </button>
                </div>
                <div class="flex items-baseline justify-between rounded-xl border border-slate-200 px-4 py-3">
                    <span class="text-sm text-slate-600">{{ t('pos.change') }}</span>
                    <span class="num text-2xl font-bold" :class="change > 0 ? 'text-emerald-700' : 'text-slate-400'">{{ money(change) }}</span>
                </div>
            </div>

            <!-- Card / mobile banking -->
            <div v-else-if="mode !== 'split'" class="space-y-2">
                <label class="label" for="txn">{{ t('pos.txnRef') }} <span class="font-normal text-slate-400">({{ t('common.optional') }})</span></label>
                <input id="txn" v-model.trim="txnRef" class="input" autocomplete="off" autocapitalize="characters" @keydown.enter.prevent="submit" />
                <p v-if="mode !== 'card'" class="text-xs text-slate-500">{{ t('pos.txnRefHint') }}</p>
            </div>

            <!-- Split -->
            <div v-else class="space-y-2">
                <div v-for="(row, i) in splits" :key="i" class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 p-2">
                    <select v-model="row.method" class="input min-h-10 w-32">
                        <option v-for="m in METHODS" :key="m" :value="m">{{ t(`common.methods.${m}`) }}</option>
                    </select>
                    <input v-model="row.amount" type="number" inputmode="decimal" min="0" step="0.01" class="input num min-h-10 w-28" placeholder="0" @focus="!row.amount && fillRemaining(row)" />
                    <input v-if="row.method !== 'cash'" v-model.trim="row.txn_ref" class="input min-h-10 min-w-0 flex-1" :placeholder="t('pos.txnRef')" />
                    <button v-if="splits.length > 2" class="btn-icon h-10 w-10" @click="splits.splice(i, 1)"><Icon name="x" :size="18" /></button>
                </div>
                <button class="btn btn-ghost btn-sm" @click="splits.push({ method: 'card', amount: '', txn_ref: '' })">
                    <Icon name="plus" :size="16" /> {{ t('pos.addPayment') }}
                </button>
                <div class="num flex justify-between rounded-xl bg-slate-50 px-4 py-2.5 text-sm">
                    <span>{{ splitRemaining > 0 ? t('pos.remaining') : t('pos.change') }}</span>
                    <span class="font-semibold" :class="splitRemaining > 0 ? 'text-red-600' : 'text-emerald-700'">{{ money(splitRemaining > 0 ? splitRemaining : splitChange) }}</span>
                </div>
                <p v-if="splitNonCash > due" class="text-xs text-red-600">{{ t('pos.overpaid') }}</p>
            </div>
        </template>

        <template #footer>
            <button class="btn btn-secondary" :disabled="busy" @click="emit('close')">{{ t('common.cancel') }}</button>
            <button class="btn btn-primary btn-lg min-w-44 flex-1 sm:flex-none" :disabled="!valid || busy" @click="submit">
                <Icon name="check" />
                {{ busy ? t('pos.completing') : credit > 0 ? t('pos.completeExchange') : t('pos.completeSale') }}
            </button>
        </template>
    </Modal>
</template>
