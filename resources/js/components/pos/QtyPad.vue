<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Modal from '../Modal.vue';
import { allowsDecimal, money } from '@/utils/format';

/** Big numeric keypad for quantities (decimals for kg / litre) — easy on a tablet. */
const props = defineProps({
    title: { type: String, default: '' },
    unit: { type: String, default: 'pcs' },
    initial: { type: [Number, String], default: '' },
    unitPrice: { type: Number, default: null },
});
const emit = defineEmits(['apply', 'close']);
const { t } = useI18n();

const decimal = computed(() => allowsDecimal(props.unit));
const value = ref(props.initial ? String(props.initial) : '');
// Capture the keyboard while open so typed digits never land in the POS search box.
onMounted(() => {
    document.activeElement?.blur?.();
    window.addEventListener('keydown', onKey, true);
});
onBeforeUnmount(() => window.removeEventListener('keydown', onKey, true));
const numeric = computed(() => Number(value.value || 0));
const keys = computed(() => ['1', '2', '3', '4', '5', '6', '7', '8', '9', decimal.value ? '.' : '00', '0', '⌫']);

let fresh = !!props.initial; // first key replaces the pre-filled value

function press(k) {
    if (fresh) {
        fresh = false;
        if (k !== '⌫') value.value = '';
    }
    if (k === '⌫') value.value = value.value.slice(0, -1);
    else if (k === '.' && value.value.includes('.')) return;
    else if (value.value.includes('.') && value.value.split('.')[1].length >= 3) return;
    else value.value = (value.value === '0' && k !== '.' ? '' : value.value) + k;
}

function onKey(e) {
    let handled = true;
    if (/^[0-9]$/.test(e.key)) press(e.key);
    else if (e.key === '.' && decimal.value) press('.');
    else if (e.key === 'Backspace') press('⌫');
    else if (e.key === 'Enter') apply();
    else handled = false;
    if (handled) {
        e.preventDefault();
        e.stopPropagation();
    }
}

function apply() {
    if (numeric.value > 0) emit('apply', decimal.value ? Math.round(numeric.value * 1000) / 1000 : Math.round(numeric.value));
}
</script>

<template>
    <Modal size="sm" :title="title || (decimal ? t('pos.weighQty') : t('pos.enterQty'))" @close="emit('close')">
        <div>
            <div class="mb-3 flex items-baseline justify-between rounded-xl bg-slate-100 px-4 py-3">
                <span class="num text-3xl font-semibold">{{ value || '0' }}</span>
                <span class="text-slate-500">{{ t(`common.units.${unit}`) }}</span>
            </div>
            <p v-if="unitPrice !== null && numeric > 0" class="num -mt-1 mb-3 text-right text-sm text-slate-500">
                = {{ money(Math.round(numeric * unitPrice)) }}
            </p>
            <div class="grid grid-cols-3 gap-2">
                <button v-for="k in keys" :key="k" type="button" class="h-14 rounded-xl bg-white text-xl font-semibold shadow-sm ring-1 ring-slate-200 active:bg-slate-100" @click="press(k)">
                    {{ k }}
                </button>
            </div>
            <div v-if="decimal" class="mt-2 grid grid-cols-4 gap-2">
                <button v-for="q in ['0.25', '0.5', '1', '2']" :key="q" type="button" class="chip justify-center" @click="value = q">{{ q }}</button>
            </div>
        </div>
        <template #footer>
            <button class="btn btn-secondary" @click="emit('close')">{{ t('common.cancel') }}</button>
            <button class="btn btn-primary min-w-28" :disabled="numeric <= 0" @click="apply">{{ t('pos.apply') }}</button>
        </template>
    </Modal>
</template>
