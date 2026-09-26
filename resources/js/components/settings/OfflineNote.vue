<script setup>
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';

const { t } = useI18n();
</script>

<template>
    <div class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900" role="status">
        <Icon name="wifi-off" :size="18" class="mt-0.5" />
        <span>{{ t('common.offlineReadOnly') }}</span>
    </div>
</template>
