<script setup>
import { useI18n } from 'vue-i18n';
import Modal from './Modal.vue';
import { useUi } from '@/stores/ui';

const { t } = useI18n();
const ui = useUi();
</script>

<template>
    <Modal v-if="ui.confirmState" size="sm" :title="ui.confirmState.title" @close="ui.resolveConfirm(false)">
        <p v-if="ui.confirmState.message" class="text-sm text-slate-600">{{ ui.confirmState.message }}</p>
        <template #footer>
            <button class="btn btn-secondary" @click="ui.resolveConfirm(false)">{{ t('common.cancel') }}</button>
            <button class="btn" :class="ui.confirmState.danger ? 'btn-danger' : 'btn-primary'" autofocus @click="ui.resolveConfirm(true)">
                {{ ui.confirmState.confirmText || t('common.confirm') }}
            </button>
        </template>
    </Modal>
</template>
