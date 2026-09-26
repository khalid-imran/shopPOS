<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, fieldErrors } from '@/api';
import Modal from '@/components/Modal.vue';
import { useCatalog } from '@/stores/catalog';
import { useUi } from '@/stores/ui';
import { allowsDecimal, qty as fmtQty } from '@/utils/format';

/** Stock adjustment: set a new count, or add / remove with a reason. */
const props = defineProps({
    product: { type: Object, required: true },
    defaultMode: { type: String, default: 'set' },
    defaultReason: { type: String, default: 'count_correction' },
});
const emit = defineEmits(['close', 'saved']);

const { t } = useI18n();
const catalog = useCatalog();
const ui = useUi();

const MODES = ['set', 'add', 'subtract'];
const REASONS = ['count_correction', 'damaged', 'expired', 'lost', 'other'];

const mode = ref(props.defaultMode);
const qty = ref('');
const reason = ref(props.defaultReason);
const note = ref('');
const saving = ref(false);
const errors = ref({});

const current = computed(() => Number(props.product.stock_qty) || 0);
const decimal = computed(() => allowsDecimal(props.product.unit));

const after = computed(() => {
    if (qty.value === '' || Number.isNaN(Number(qty.value))) return null;
    const n = Number(qty.value);
    const v = mode.value === 'set' ? n : mode.value === 'add' ? current.value + n : current.value - n;
    return Math.round(v * 1000) / 1000;
});

const qtyLabel = computed(() => ({ set: t('inventory.newCount'), add: t('inventory.qtyToAdd'), subtract: t('inventory.qtyToRemove') })[mode.value]);

const localError = computed(() => {
    if (qty.value === '') return '';
    if (!decimal.value && !Number.isInteger(Number(qty.value))) return t('inventory.wholeUnits');
    return '';
});

const canSave = computed(() => after.value !== null && after.value !== current.value && Number(qty.value) >= 0 && !localError.value && !saving.value);

function setMode(m) {
    mode.value = m;
    if (m === 'add' && ['damaged', 'expired', 'lost'].includes(reason.value)) reason.value = 'count_correction';
    if (m === 'subtract' && reason.value === 'count_correction') reason.value = 'damaged';
}

async function save() {
    errors.value = {};
    saving.value = true;
    try {
        const { data } = await api.post('/stock/adjust', {
            product_id: props.product.id,
            mode: mode.value,
            qty: Number(qty.value),
            reason: reason.value,
            note: note.value.trim() || null,
        });
        const cached = catalog.byId.get(props.product.id);
        if (cached) await catalog.upsert({ ...cached, stock_qty: data.stock_after });
        ui.success(t('inventory.adjusted'));
        emit('saved', data);
        emit('close');
    } catch (e) {
        errors.value = fieldErrors(e);
        ui.error(errorMessage(e));
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Modal :title="t('inventory.adjustTitle')" @close="emit('close')">
        <div class="mb-4 flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2">
            <p class="min-w-0 truncate text-sm font-medium text-slate-800">{{ product.title }}</p>
            <p class="num shrink-0 text-sm text-slate-600">
                {{ t('inventory.currentStockLabel') }}:
                <strong :class="current < 0 ? 'text-red-600' : 'text-slate-900'">{{ fmtQty(current, product.unit) }}</strong>
            </p>
        </div>

        <div class="grid grid-cols-3 gap-1 rounded-lg bg-slate-100 p-1" role="radiogroup">
            <button
                v-for="m in MODES"
                :key="m"
                type="button"
                role="radio"
                :aria-checked="mode === m"
                class="min-h-11 rounded-md px-2 text-sm font-medium transition"
                :class="mode === m ? 'bg-white text-brand-800 shadow-sm' : 'text-slate-600'"
                @click="setMode(m)"
            >
                {{ t(`inventory.modes.${m}`) }}
            </button>
        </div>

        <label class="mt-4 block">
            <span class="label">{{ qtyLabel }} ({{ t(`common.units.${product.unit}`) }})</span>
            <input
                v-model="qty"
                type="number"
                min="0"
                :step="decimal ? 0.001 : 1"
                :inputmode="decimal ? 'decimal' : 'numeric'"
                class="input num text-lg"
                :class="{ 'input-error': errors.qty || localError }"
                autofocus
                @keydown.enter.prevent="canSave && save()"
            />
            <p v-if="errors.qty || localError" class="field-error">{{ errors.qty || localError }}</p>
            <p v-else-if="after !== null" class="mt-1 text-sm text-slate-500">
                {{ t('inventory.adjustPreview', { from: fmtQty(current, product.unit), to: fmtQty(after, product.unit) }) }}
            </p>
        </label>

        <div class="mt-4">
            <span class="label">{{ t('inventory.reason') }}</span>
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="r in REASONS"
                    :key="r"
                    type="button"
                    class="chip"
                    :class="{ 'chip-active': reason === r }"
                    @click="reason = r"
                >
                    {{ t(`inventory.reasons.${r}`) }}
                </button>
            </div>
            <p v-if="errors.reason" class="field-error">{{ errors.reason }}</p>
        </div>

        <label class="mt-4 block">
            <span class="label">{{ t('common.note') }} <span class="font-normal text-slate-400">({{ t('common.optional') }})</span></span>
            <input v-model="note" type="text" maxlength="255" class="input" />
        </label>

        <template #footer>
            <button type="button" class="btn btn-secondary" @click="emit('close')">{{ t('common.cancel') }}</button>
            <button type="button" class="btn btn-primary" :disabled="!canSave" @click="save">
                {{ saving ? t('common.saving') : t('inventory.adjustSave') }}
            </button>
        </template>
    </Modal>
</template>
