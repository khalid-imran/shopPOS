<script setup>
import { useI18n } from 'vue-i18n';
import Icon from './Icon.vue';
import { useSync } from '@/stores/sync';

defineProps({ compact: Boolean });
const { t } = useI18n();
const sync = useSync();
</script>

<template>
    <div v-if="!sync.online || sync.pending.length || sync.failed.length" :class="compact ? '' : 'w-full'">
        <button
            class="flex items-center gap-2 rounded-lg text-xs font-medium"
            :class="[
                compact ? 'min-h-9 px-2.5' : 'min-h-10 w-full px-3',
                sync.failed.length ? 'bg-red-50 text-red-700' : !sync.online ? 'bg-slate-800 text-white' : 'bg-amber-50 text-amber-800',
            ]"
            :disabled="!sync.online || sync.syncing"
            @click="sync.flush({ includeFailed: true })"
        >
            <Icon :name="sync.online ? (sync.syncing ? 'refresh' : 'clock') : 'wifi-off'" :size="16" :class="sync.syncing ? 'animate-spin' : ''" />
            <span v-if="sync.syncing">{{ t('common.syncing') }}</span>
            <span v-else-if="sync.failed.length">{{ t('common.syncFailed', { n: sync.failed.length }, sync.failed.length) }}</span>
            <span v-else-if="sync.pending.length">{{ t('common.waitingToSync', { n: sync.pending.length }, sync.pending.length) }}</span>
            <span v-else>{{ t('common.offlineShort') }}</span>
        </button>
    </div>
</template>
