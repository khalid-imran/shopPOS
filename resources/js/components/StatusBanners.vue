<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Icon from './Icon.vue';
import Modal from './Modal.vue';
import { pwa, applyUpdate, promptInstall, dismissInstall } from '@/pwa';
import { useSync } from '@/stores/sync';
import { useAuth } from '@/stores/auth';

const { t } = useI18n();
const sync = useSync();
const auth = useAuth();
const iosHelp = ref(false);

const showInstall = computed(() => !pwa.installed && !pwa.dismissedInstall && (pwa.canInstall || pwa.ios));

async function install() {
    if (pwa.canInstall) await promptInstall();
    else iosHelp.value = true;
}
</script>

<template>
    <div>
        <div v-if="auth.shop?.is_demo" class="flex flex-wrap items-center gap-x-3 gap-y-1 bg-violet-700 px-4 py-2 text-sm text-white">
            <Icon name="info" :size="18" />
            <span class="min-w-0 flex-1">{{ t('common.demoBanner') }}</span>
            <a href="/#contact" class="rounded-md bg-white/15 px-3 py-1.5 font-medium hover:bg-white/25">{{ t('common.demoCta') }}</a>
        </div>

        <div v-if="pwa.updateAvailable" class="flex items-center gap-3 bg-brand-800 px-4 py-2 text-sm text-white">
            <Icon name="refresh" :size="18" />
            <span class="flex-1">{{ t('common.newVersion') }}</span>
            <button class="rounded-md bg-white/15 px-3 py-1.5 font-medium hover:bg-white/25" @click="applyUpdate">{{ t('common.refresh') }}</button>
        </div>

        <div v-if="!sync.online" class="flex items-center gap-2 bg-slate-800 px-4 py-2 text-sm text-white">
            <Icon name="wifi-off" :size="18" />
            <span>{{ t('common.noConnection') }}</span>
        </div>

        <div v-if="showInstall" class="flex items-center gap-3 border-b border-brand-100 bg-brand-50 px-4 py-2 text-sm text-brand-900">
            <img src="/icons/icon-192.png" alt="" class="h-8 w-8 rounded-lg" />
            <span class="min-w-0 flex-1">{{ t('common.installBody') }}</span>
            <button class="btn btn-primary btn-sm" @click="install">{{ t('common.installApp') }}</button>
            <button class="btn-icon h-9 w-9" :aria-label="t('common.notNow')" @click="dismissInstall"><Icon name="x" :size="18" /></button>
        </div>

        <Modal v-if="iosHelp" :title="t('common.installTitle')" @close="iosHelp = false">
            <p class="text-sm text-slate-600">{{ t('common.installIosBody') }}</p>
            <template #footer>
                <button class="btn btn-primary" @click="iosHelp = false">{{ t('common.done') }}</button>
            </template>
        </Modal>
    </div>
</template>
