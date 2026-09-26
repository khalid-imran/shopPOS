<script setup>
import { useI18n } from 'vue-i18n';

/** "Partially returned" (amber) / "Returned" (slate). Completed shows nothing unless `showCompleted`. */
defineProps({ status: { type: String, default: 'completed' }, showCompleted: Boolean });
const { t } = useI18n();
</script>

<template>
    <span v-if="status === 'partially_returned'" class="badge badge-amber">{{ t('sales.statuses.partially_returned') }}</span>
    <span v-else-if="status === 'returned'" class="badge badge-slate">{{ t('sales.statuses.returned') }}</span>
    <span v-else-if="showCompleted" class="badge badge-green">{{ t('sales.statuses.completed') }}</span>
</template>
