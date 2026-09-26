<script setup>
import { onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import Modal from '../Modal.vue';
import Icon from '../Icon.vue';
import { useCart } from '@/stores/cart';
import { money, time } from '@/utils/format';

const emit = defineEmits(['close']);
const { t } = useI18n();
const cart = useCart();

onMounted(() => cart.loadHeld());

async function resume(id) {
    await cart.resume(id);
    emit('close');
}
</script>

<template>
    <Modal :title="t('pos.held')" @close="emit('close')">
        <p v-if="!cart.held.length" class="py-8 text-center text-sm text-slate-500">{{ t('pos.heldEmpty') }}</p>
        <ul v-else class="divide-y divide-slate-100">
            <li v-for="h in cart.held" :key="h.id" class="flex items-center gap-3 py-3">
                <div class="min-w-0 flex-1">
                    <div class="truncate font-medium">{{ h.label || t('pos.items', h.cart.lines.length) }}</div>
                    <div class="num text-xs text-slate-500">{{ t('pos.heldAt', { time: time(h.held_at) }) }} · {{ t('pos.items', h.cart.lines.length) }}</div>
                </div>
                <div class="num font-semibold">{{ money(h.total) }}</div>
                <button class="btn-icon text-red-600" :aria-label="t('pos.discard')" @click="cart.discardHeld(h.id)"><Icon name="trash" :size="18" /></button>
                <button class="btn btn-primary btn-sm" @click="resume(h.id)"><Icon name="play" :size="14" /> {{ t('pos.resume') }}</button>
            </li>
        </ul>
    </Modal>
</template>
