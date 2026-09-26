<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, isNetworkError } from '@/api';
import Icon from '@/components/Icon.vue';
import { setLocale } from '@/i18n';
import { useAuth } from '@/stores/auth';
import { useUi } from '@/stores/ui';

const { t, locale } = useI18n();
const auth = useAuth();
const ui = useUi();

const LANGS = [
    { code: 'en', label: 'English', note: 'enNote', sample: 'Hello! Today’s sales' },
    { code: 'bn', label: 'বাংলা', note: 'bnNote', sample: 'স্বাগতম! আজকের বিক্রি' },
];

const saving = ref(null);

/** Applies immediately on this device, then saves to the account (so other devices follow). */
async function choose(code) {
    if (saving.value) return;
    const previous = auth.user?.locale;
    setLocale(code);
    if (previous === code) return;

    saving.value = code;
    try {
        const { data } = await api.put('/settings/account', {
            name: auth.user?.name,
            mobile: auth.user?.mobile || null,
            email: auth.user?.email || null,
            locale: code,
        });
        auth.setUser(data);
        ui.success(t('settings.language.saved'));
    } catch (e) {
        if (isNetworkError(e)) ui.info(t('settings.language.savedLocal'));
        else ui.error(errorMessage(e, t('common.somethingWrong')));
    } finally {
        saving.value = null;
    }
}
</script>

<template>
    <section class="card max-w-2xl p-4 sm:p-5">
        <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><Icon name="globe" :size="18" class="text-brand-700" />{{ t('settings.language.title') }}</h2>
        <p class="mb-4 text-sm text-slate-500">{{ t('settings.language.hint') }}</p>
        <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" :aria-label="t('settings.language.title')">
            <button
                v-for="l in LANGS"
                :key="l.code"
                type="button"
                role="radio"
                :aria-checked="locale === l.code"
                :lang="l.code"
                class="flex min-h-20 items-center gap-3 rounded-xl border-2 p-4 text-left transition"
                :class="locale === l.code ? 'border-brand-600 bg-brand-50' : 'border-slate-200 bg-white hover:border-slate-300'"
                @click="choose(l.code)"
            >
                <span
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-base font-bold"
                    :class="locale === l.code ? 'bg-brand-700 text-white' : 'bg-slate-100 text-slate-600'"
                >
                    {{ l.code === 'en' ? 'En' : 'বা' }}
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-base font-semibold text-slate-900">{{ l.label }}</span>
                    <span class="block truncate text-xs text-slate-500">{{ t(`settings.language.${l.note}`) }} · {{ l.sample }}</span>
                </span>
                <Icon v-if="saving === l.code" name="refresh" :size="20" class="animate-spin text-brand-700" />
                <Icon v-else-if="locale === l.code" name="check" :size="22" class="text-brand-700" />
            </button>
        </div>
    </section>
</template>
