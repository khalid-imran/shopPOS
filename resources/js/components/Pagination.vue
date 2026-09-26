<script setup>
import { useI18n } from 'vue-i18n';
import Icon from './Icon.vue';

/** Works with a Laravel paginator payload (current_page, last_page, from, to, total). */
defineProps({ meta: { type: Object, required: true } });
const emit = defineEmits(['page']);
const { t } = useI18n();
</script>

<template>
    <div v-if="meta.total > 0" class="flex items-center justify-between gap-3 px-1 py-3 text-sm text-slate-500">
        <span class="num">{{ t('common.showing', { from: meta.from, to: meta.to, total: meta.total }) }}</span>
        <div v-if="meta.last_page > 1" class="flex items-center gap-1">
            <button class="btn-icon" :disabled="meta.current_page <= 1" :aria-label="t('common.previous')" @click="emit('page', meta.current_page - 1)">
                <Icon name="chevron-left" />
            </button>
            <span class="num px-2">{{ t('common.page', { page: meta.current_page, last: meta.last_page }) }}</span>
            <button class="btn-icon" :disabled="meta.current_page >= meta.last_page" :aria-label="t('common.next')" @click="emit('page', meta.current_page + 1)">
                <Icon name="chevron-right" />
            </button>
        </div>
    </div>
</template>
