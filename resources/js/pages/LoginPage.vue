<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { errorMessage, fieldErrors, isNetworkError } from '@/api';
import { setLocale } from '@/i18n';
import { useAuth } from '@/stores/auth';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { cacheRecentInvoices } from '@/services/invoices';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuth();
const catalog = useCatalog();
const sync = useSync();

const form = reactive({ login: '', password: '', remember: true });
const errors = ref({});
const error = ref(route.query.expired ? t('auth.sessionEnded') : '');
const busy = ref(false);

async function submit() {
    errors.value = {};
    error.value = '';
    if (!navigator.onLine) {
        error.value = t('auth.offline');
        return;
    }
    busy.value = true;
    try {
        await auth.login({ ...form });
        sync.start();
        catalog.refresh({ full: true }).catch(() => {});
        catalog.startAutoRefresh();
        cacheRecentInvoices();
        router.replace(typeof route.query.redirect === 'string' ? route.query.redirect : '/');
    } catch (e) {
        if (isNetworkError(e)) error.value = t('auth.offline');
        else if (e.response?.status === 429) error.value = errorMessage(e);
        else {
            errors.value = fieldErrors(e);
            if (!Object.keys(errors.value).length) error.value = errorMessage(e, t('common.somethingWrong'));
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="flex min-h-dvh flex-col items-center justify-center bg-gradient-to-b from-brand-50 to-slate-100 px-4 py-10">
        <div class="w-full max-w-sm">
            <div class="mb-6 text-center">
                <img src="/icons/icon-192.png" alt="" class="mx-auto mb-3 h-16 w-16 rounded-2xl shadow-sm" />
                <h1 class="text-xl font-bold text-slate-900">{{ t('common.appName') }}</h1>
                <p class="text-sm text-slate-500">{{ t('auth.title') }}</p>
            </div>

            <form class="card space-y-4 p-6" novalidate @submit.prevent="submit">
                <div v-if="error" class="rounded-lg bg-red-50 px-3 py-2.5 text-sm text-red-700" role="alert">{{ error }}</div>

                <div>
                    <label class="label" for="login">{{ t('auth.login') }}</label>
                    <input
                        id="login"
                        v-model.trim="form.login"
                        class="input"
                        :class="{ 'input-error': errors.login }"
                        :placeholder="t('auth.loginPlaceholder')"
                        autocomplete="username"
                        inputmode="email"
                        autocapitalize="off"
                        required
                        autofocus
                    />
                    <p v-if="errors.login" class="field-error">{{ errors.login }}</p>
                </div>

                <div>
                    <label class="label" for="password">{{ t('auth.password') }}</label>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        class="input"
                        :class="{ 'input-error': errors.password }"
                        autocomplete="current-password"
                        required
                    />
                    <p v-if="errors.password" class="field-error">{{ errors.password }}</p>
                </div>

                <label class="flex min-h-11 items-center gap-3 text-sm text-slate-700">
                    <input v-model="form.remember" type="checkbox" class="h-5 w-5 rounded border-slate-300 accent-brand-700" />
                    {{ t('auth.remember') }}
                </label>

                <button class="btn btn-primary w-full" :disabled="busy || !form.login || !form.password">
                    {{ busy ? t('auth.signingIn') : t('auth.submit') }}
                </button>
            </form>

            <p class="mt-4 text-center text-xs leading-relaxed text-slate-500">{{ t('auth.forgot') }}</p>
            <p class="mt-2 text-center text-sm text-slate-600">
                {{ t('auth.noAccount') }} <a href="/#demo" class="font-medium text-teal-700 hover:underline">{{ t('auth.tryDemo') }}</a>
            </p>

            <div class="mt-4 flex justify-center gap-2 text-sm">
                <button class="rounded-md px-3 py-1.5" :class="locale === 'en' ? 'bg-white font-semibold shadow-sm' : 'text-slate-500'" @click="setLocale('en')">English</button>
                <button class="rounded-md px-3 py-1.5" :class="locale === 'bn' ? 'bg-white font-semibold shadow-sm' : 'text-slate-500'" @click="setLocale('bn')">বাংলা</button>
            </div>
        </div>
    </div>
</template>
