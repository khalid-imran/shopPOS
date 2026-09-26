<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Icon from '../Icon.vue';
import { useCart } from '@/stores/cart';
import { useCatalog } from '@/stores/catalog';
import { allowsDecimal, money, qty as fmtQty, toPaisa, toTaka } from '@/utils/format';

const props = defineProps({ line: { type: Object, required: true }, calc: { type: Object, required: true } });
const emit = defineEmits(['edit-qty']);
const { t } = useI18n();
const cart = useCart();
const catalog = useCatalog();

const open = ref(false);
const decimal = computed(() => allowsDecimal(props.line.unit));
const stock = computed(() => Number(catalog.byId.get(props.line.product_id)?.stock_qty ?? props.line.stock_qty));
const overStock = computed(() => Number(props.line.qty) > stock.value);
const discountInput = ref(props.line.discount_type === 'fixed' ? toTaka(props.line.discount_value) : String(props.line.discount_value || ''));

function step(delta) {
    cart.setQty(props.line.key, Number(props.line.qty) + delta);
}

function setDiscountType(type) {
    cart.setLineDiscount(props.line.key, type, type === 'fixed' ? toPaisa(discountInput.value) : Number(discountInput.value || 0));
}

function onDiscountInput() {
    const v = props.line.discount_type === 'fixed' ? toPaisa(discountInput.value) : Math.min(100, Number(discountInput.value || 0));
    cart.setLineDiscount(props.line.key, props.line.discount_type, v);
}
</script>

<template>
    <li class="border-b border-slate-100 last:border-0">
        <div class="flex items-start gap-2 px-3 py-2.5">
            <button class="min-w-0 flex-1 text-left" @click="open = !open">
                <div class="truncate text-sm font-medium text-slate-900">{{ line.title }}</div>
                <div class="num text-xs text-slate-500">
                    {{ money(line.unit_price) }} / {{ t(`common.units.${line.unit}`) }}
                    <span v-if="calc.discount > 0" class="text-emerald-700">
                        · <span v-if="line.offer && !line.discount_manual" class="rounded bg-emerald-100 px-1 py-px text-[10px] font-semibold tracking-wide uppercase">{{ t('pos.offer') }}</span>
                        −{{ money(calc.discount) }}
                    </span>
                </div>
                <div v-if="overStock" class="mt-0.5 flex items-center gap-1 text-xs font-medium text-amber-700">
                    <Icon name="alert" :size="13" />
                    {{ stock <= 0 ? t('pos.outOfStock') : t('pos.overStock', { n: fmtQty(stock, line.unit) }) }}
                </div>
            </button>

            <div class="flex items-center gap-1">
                <button v-if="!decimal" class="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-100 active:bg-slate-200" :aria-label="t('common.qty') + ' −'" @click="step(-1)">
                    <Icon name="minus" :size="16" />
                </button>
                <button class="num min-w-12 rounded-lg px-1.5 py-1.5 text-center text-sm font-semibold hover:bg-slate-100" @click="emit('edit-qty', line)">
                    {{ fmtQty(line.qty, decimal ? line.unit : 'pcs') }}
                </button>
                <button v-if="!decimal" class="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-100 active:bg-slate-200" :aria-label="t('common.qty') + ' +'" @click="step(1)">
                    <Icon name="plus" :size="16" />
                </button>
            </div>

            <div class="num w-20 text-right text-sm font-semibold">{{ money(calc.line_total) }}</div>
        </div>

        <div v-if="open" class="flex flex-wrap items-center gap-2 bg-slate-50 px-3 py-2.5">
            <span class="text-xs font-medium text-slate-600">{{ t('pos.lineDiscount') }}</span>
            <div class="flex overflow-hidden rounded-lg border border-slate-300 bg-white">
                <button v-for="type in ['fixed', 'percent']" :key="type" class="min-h-9 px-3 text-sm" :class="line.discount_type === type ? 'bg-brand-700 text-white' : 'text-slate-600'" @click="setDiscountType(type)">
                    {{ t(`pos.${type}`) }}
                </button>
            </div>
            <input v-model="discountInput" type="number" min="0" step="0.01" inputmode="decimal" class="input min-h-9 w-24" placeholder="0" @input="onDiscountInput" />
            <button class="btn btn-ghost btn-sm ml-auto text-red-600" @click="cart.remove(line.key)">
                <Icon name="trash" :size="16" /> {{ t('pos.removeLine') }}
            </button>
        </div>
    </li>
</template>
