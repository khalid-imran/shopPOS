<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Modal from '../Modal.vue';
import { useCart } from '@/stores/cart';
import { discountAmount } from '@/utils/calc';
import { money, toPaisa, toTaka } from '@/utils/format';

const emit = defineEmits(['close']);
const { t } = useI18n();
const cart = useCart();

const type = ref(cart.state.discount_type || 'fixed');
const input = ref(cart.state.discount_value ? (type.value === 'fixed' ? toTaka(cart.state.discount_value) : String(cart.state.discount_value)) : '');
const value = computed(() => (type.value === 'fixed' ? toPaisa(input.value) : Math.min(100, Number(input.value || 0))));
const preview = computed(() => discountAmount(cart.totals.subtotal, type.value, value.value));

function apply() {
    cart.setDiscount(type.value, value.value);
    emit('close');
}
</script>

<template>
    <Modal size="sm" :title="t('pos.cartDiscount')" @close="emit('close')">
        <div class="space-y-3">
            <div class="grid grid-cols-2 overflow-hidden rounded-lg border border-slate-300">
                <button v-for="k in ['fixed', 'percent']" :key="k" class="min-h-11 text-sm font-medium" :class="type === k ? 'bg-brand-700 text-white' : 'bg-white text-slate-600'" @click="type = k">
                    {{ k === 'fixed' ? '৳ ' + t('common.amount') : '% ' + t('common.discount') }}
                </button>
            </div>
            <input v-model="input" type="number" min="0" step="0.01" inputmode="decimal" class="input num h-14 text-2xl" placeholder="0" autofocus @keydown.enter="apply" />
            <div class="flex flex-wrap gap-2">
                <button v-for="p in [5, 10, 15, 20]" :key="p" class="chip" @click="type = 'percent'; input = String(p)">{{ p }}%</button>
            </div>
            <div class="num flex justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm">
                <span>{{ t('common.discount') }}</span>
                <span class="font-semibold text-emerald-700">−{{ money(preview) }}</span>
            </div>
        </div>
        <template #footer>
            <button class="btn btn-secondary" @click="cart.setDiscount(type, 0); emit('close')">{{ t('common.clear') }}</button>
            <button class="btn btn-primary" @click="apply">{{ t('pos.apply') }}</button>
        </template>
    </Modal>
</template>
