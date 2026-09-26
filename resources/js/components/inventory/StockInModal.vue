<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, fieldErrors } from '@/api';
import Modal from '@/components/Modal.vue';
import Icon from '@/components/Icon.vue';
import ProductPicker from './ProductPicker.vue';
import ProductThumb from './ProductThumb.vue';
import { useCatalog } from '@/stores/catalog';
import { useUi } from '@/stores/ui';
import { allowsDecimal, qty as fmtQty, toPaisa, toTaka } from '@/utils/format';

/** Receive goods: several products at once, qty received + optional new cost price. */
const props = defineProps({
    initial: { type: Array, default: () => [] }, // products to start with
});
const emit = defineEmits(['close', 'saved']);

const { t } = useI18n();
const catalog = useCatalog();
const ui = useUi();

const rows = ref(props.initial.map(toRow));
const note = ref('');
const saving = ref(false);
const errors = ref({});

function toRow(p) {
    return { product: p, qty: '', cost: '' };
}

function add(product) {
    const existing = rows.value.find((r) => r.product.id === product.id);
    if (existing) {
        existing.qty = String((Number(existing.qty) || 0) + 1);
        return;
    }
    rows.value.unshift(toRow(product));
}

function removeRow(i) {
    rows.value.splice(i, 1);
    errors.value = {};
}

function rowError(i, row) {
    const server = errors.value[`items.${i}.qty`] || errors.value[`items.${i}.cost_price`] || errors.value[`items.${i}.product_id`];
    if (server) return server;
    if (row.qty !== '' && !allowsDecimal(row.product.unit) && !Number.isInteger(Number(row.qty))) return t('inventory.wholeUnits');
    return '';
}

const canSave = computed(() => rows.value.length > 0 && rows.value.every((r) => Number(r.qty) > 0) && !saving.value);

async function save() {
    errors.value = {};
    if (!rows.value.length) return ui.error(t('inventory.stockInEmpty'));
    if (rows.value.some((r) => !(Number(r.qty) > 0))) return ui.error(t('inventory.qtyRequired'));

    saving.value = true;
    try {
        const items = rows.value.map((r) => ({
            product_id: r.product.id,
            qty: Number(r.qty),
            ...(r.cost !== '' ? { cost_price: toPaisa(r.cost) } : {}),
        }));
        const { data } = await api.post('/stock/restock', { items, note: note.value.trim() || null });

        // Keep the POS cache in step with the new stock figures.
        for (const m of data.movements || []) {
            const cached = catalog.byId.get(m.product_id);
            if (!cached) continue;
            const item = items.find((i) => i.product_id === m.product_id);
            await catalog.upsert({ ...cached, stock_qty: m.stock_after, ...(item?.cost_price !== undefined ? { cost_price: item.cost_price } : {}) });
        }

        ui.success(t('inventory.stockInDone', items.length));
        emit('saved', data.movements || []);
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
    <Modal :title="t('inventory.stockInTitle')" size="lg" @close="emit('close')">
        <p class="mb-3 text-sm text-slate-500">{{ t('inventory.stockInHint') }}</p>
        <ProductPicker autofocus @pick="add" />

        <ul v-if="rows.length" class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
            <li v-for="(row, i) in rows" :key="row.product.id" class="p-3">
                <div class="flex items-start gap-3">
                    <ProductThumb :src="row.product.thumb" size="sm" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-800">{{ row.product.title }}</p>
                        <p class="num text-xs text-slate-500">{{ t('inventory.currentStock', { qty: fmtQty(row.product.stock_qty, row.product.unit) }) }}</p>
                    </div>
                    <button type="button" class="btn-icon -mr-2 -mt-2 text-slate-400" :aria-label="t('inventory.remove')" @click="removeRow(i)">
                        <Icon name="trash" :size="18" />
                    </button>
                </div>
                <div class="mt-2 grid grid-cols-2 gap-2">
                    <label class="block">
                        <span class="mb-1 block text-xs text-slate-500">{{ t('inventory.qtyReceived') }} ({{ t(`common.units.${row.product.unit}`) }})</span>
                        <input
                            v-model="row.qty"
                            type="number"
                            min="0"
                            :step="allowsDecimal(row.product.unit) ? 0.001 : 1"
                            :inputmode="allowsDecimal(row.product.unit) ? 'decimal' : 'numeric'"
                            class="input num"
                            :class="{ 'input-error': rowError(i, row) }"
                        />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-xs text-slate-500">{{ t('inventory.newCost') }}</span>
                        <input
                            v-model="row.cost"
                            type="number"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            class="input num"
                            :placeholder="toTaka(row.product.cost_price) || '0'"
                        />
                    </label>
                </div>
                <p v-if="rowError(i, row)" class="field-error">{{ rowError(i, row) }}</p>
            </li>
        </ul>

        <label class="mt-4 block">
            <span class="label">{{ t('common.note') }} <span class="font-normal text-slate-400">({{ t('common.optional') }})</span></span>
            <input v-model="note" type="text" maxlength="255" class="input" :placeholder="t('inventory.supplierNote')" />
        </label>

        <template #footer>
            <button type="button" class="btn btn-secondary" @click="emit('close')">{{ t('common.cancel') }}</button>
            <button type="button" class="btn btn-primary" :disabled="!canSave" @click="save">
                <Icon name="download" :size="18" />
                {{ saving ? t('common.saving') : t('inventory.stockInSave') }}
            </button>
        </template>
    </Modal>
</template>
