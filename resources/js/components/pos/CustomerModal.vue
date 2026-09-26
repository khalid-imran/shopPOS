<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Modal from '../Modal.vue';
import { useCart } from '@/stores/cart';

const emit = defineEmits(['close']);
const { t } = useI18n();
const cart = useCart();
const name = ref(cart.state.customer_name);
const mobile = ref(cart.state.customer_mobile);

function save() {
    cart.setCustomer(name.value.trim(), mobile.value.replace(/[^\d+]/g, ''));
    emit('close');
}
</script>

<template>
    <Modal size="sm" :title="t('pos.customer')" @close="emit('close')">
        <div class="space-y-3">
            <div>
                <label class="label" for="cust-mobile">{{ t('pos.customerMobile') }}</label>
                <input id="cust-mobile" v-model="mobile" class="input" type="tel" inputmode="tel" placeholder="01XXXXXXXXX" autofocus />
            </div>
            <div>
                <label class="label" for="cust-name">{{ t('pos.customerName') }}</label>
                <input id="cust-name" v-model="name" class="input" @keydown.enter="save" />
            </div>
            <p class="text-xs text-slate-500">{{ t('pos.customerHint') }}</p>
        </div>
        <template #footer>
            <button class="btn btn-secondary" @click="emit('close')">{{ t('common.cancel') }}</button>
            <button class="btn btn-primary" @click="save">{{ t('common.save') }}</button>
        </template>
    </Modal>
</template>
