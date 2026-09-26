<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';
import ShopProfileForm from '@/components/settings/ShopProfileForm.vue';
import InvoiceSettingsForm from '@/components/settings/InvoiceSettingsForm.vue';
import AccountForm from '@/components/settings/AccountForm.vue';
import LanguageSettings from '@/components/settings/LanguageSettings.vue';
import PrinterSettings from '@/components/settings/PrinterSettings.vue';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();

const TABS = [
    { key: 'shop', icon: 'store', component: ShopProfileForm },
    { key: 'invoice', icon: 'receipt', component: InvoiceSettingsForm },
    { key: 'printer', icon: 'printer', component: PrinterSettings },
    { key: 'account', icon: 'user', component: AccountForm },
    { key: 'language', icon: 'globe', component: LanguageSettings },
];

const active = computed(() => TABS.find((tab) => tab.key === route.query.tab) || TABS[0]);

function select(key) {
    if (key === active.value.key) return;
    router.replace({ query: { ...route.query, tab: key } });
}

function onKeydown(e, index) {
    const dir = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
    if (!dir) return;
    e.preventDefault();
    const next = TABS[(index + dir + TABS.length) % TABS.length];
    select(next.key);
    document.getElementById(`settings-tab-${next.key}`)?.focus();
}
</script>

<template>
    <div class="mx-auto max-w-7xl p-4 sm:p-6">
        <PageHeader :title="t('settings.title')" :subtitle="t('settings.subtitle')" />

        <div class="-mx-4 mb-4 overflow-x-auto border-b border-slate-200 px-4 [scrollbar-width:none] sm:mx-0 sm:px-0">
            <div class="flex min-w-max gap-1" role="tablist" :aria-label="t('settings.title')">
                <button
                    v-for="(tab, i) in TABS"
                    :id="`settings-tab-${tab.key}`"
                    :key="tab.key"
                    type="button"
                    role="tab"
                    :aria-selected="active.key === tab.key"
                    :aria-controls="`settings-panel-${tab.key}`"
                    :tabindex="active.key === tab.key ? 0 : -1"
                    class="-mb-px flex min-h-12 items-center gap-2 border-b-2 px-2.5 min-[400px]:px-3 text-sm font-medium whitespace-nowrap transition sm:px-4"
                    :class="active.key === tab.key ? 'border-brand-700 text-brand-800' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800'"
                    @click="select(tab.key)"
                    @keydown="onKeydown($event, i)"
                >
                    <Icon :name="tab.icon" :size="18" class="hidden min-[400px]:block" />
                    {{ t(`settings.tabs.${tab.key}`) }}
                </button>
            </div>
        </div>

        <div :id="`settings-panel-${active.key}`" role="tabpanel" :aria-labelledby="`settings-tab-${active.key}`">
            <KeepAlive>
                <component :is="active.component" :key="active.key" />
            </KeepAlive>
        </div>
    </div>
</template>
