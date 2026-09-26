<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, fieldErrors } from '@/api';
import Icon from '@/components/Icon.vue';
import OfflineNote from './OfflineNote.vue';
import { useAuth } from '@/stores/auth';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';

const { t, locale } = useI18n();
const auth = useAuth();
const sync = useSync();
const ui = useUi();

/* ---------- Profile ---------- */

function fromUser(u) {
    return { name: u?.name ?? '', mobile: u?.mobile ?? '', email: u?.email ?? '' };
}

const form = reactive(fromUser(auth.user));
const original = ref(JSON.stringify(fromUser(auth.user)));
const errors = ref({});
const saving = ref(false);
const dirty = computed(() => JSON.stringify({ ...form }) !== original.value);
const canSave = computed(() => form.name.trim() && (form.mobile.trim() || form.email.trim()));

watch(
    () => auth.user,
    (u) => {
        if (!dirty.value) {
            Object.assign(form, fromUser(u));
            original.value = JSON.stringify(fromUser(u));
        }
    },
);

async function saveProfile() {
    errors.value = {};
    saving.value = true;
    try {
        const { data } = await api.put('/settings/account', {
            name: form.name.trim(),
            mobile: form.mobile.trim() || null,
            email: form.email.trim() || null,
            locale: ['en', 'bn'].includes(locale.value) ? locale.value : auth.user?.locale || null,
        });
        auth.setUser(data);
        Object.assign(form, fromUser(data));
        original.value = JSON.stringify(fromUser(data));
        ui.success(t('settings.account.saved'));
    } catch (e) {
        errors.value = fieldErrors(e);
        if (!Object.keys(errors.value).length) ui.error(errorMessage(e, t('common.somethingWrong')));
    } finally {
        saving.value = false;
    }
}

/* ---------- Password ---------- */

const pw = reactive({ current_password: '', password: '', password_confirmation: '' });
const pwErrors = ref({});
const pwSaving = ref(false);
const showPw = ref(false);
const mismatch = computed(() => pw.password_confirmation.length > 0 && pw.password !== pw.password_confirmation);
const canChange = computed(() => pw.current_password && pw.password.length >= 8 && pw.password === pw.password_confirmation);

async function changePassword() {
    pwErrors.value = {};
    if (pw.password !== pw.password_confirmation) {
        pwErrors.value = { password_confirmation: t('settings.account.mismatch') };
        return;
    }
    pwSaving.value = true;
    try {
        await api.put('/settings/password', { ...pw });
        Object.assign(pw, { current_password: '', password: '', password_confirmation: '' });
        showPw.value = false;
        ui.success(t('settings.account.passwordSaved'));
    } catch (e) {
        pwErrors.value = fieldErrors(e);
        if (!Object.keys(pwErrors.value).length) ui.error(errorMessage(e, t('common.somethingWrong')));
    } finally {
        pwSaving.value = false;
    }
}
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
        <OfflineNote v-if="!sync.online" class="lg:col-span-2" />

        <!-- Profile -->
        <form class="card p-4 sm:p-5" novalidate @submit.prevent="saveProfile">
            <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-slate-900"><Icon name="user" :size="18" class="text-brand-700" />{{ t('settings.account.profile') }}</h2>
            <fieldset :disabled="!sync.online || saving" class="space-y-4">
                <div>
                    <label class="label" for="acc-name">{{ t('settings.account.name') }} *</label>
                    <input id="acc-name" v-model="form.name" class="input" :class="{ 'input-error': errors.name }" maxlength="120" autocomplete="name" />
                    <p v-if="errors.name" class="field-error">{{ errors.name }}</p>
                </div>
                <div>
                    <label class="label" for="acc-mobile">{{ t('settings.account.mobile') }}</label>
                    <input id="acc-mobile" v-model="form.mobile" type="tel" inputmode="tel" class="input" :class="{ 'input-error': errors.mobile }" maxlength="20" autocomplete="tel" />
                    <p v-if="errors.mobile" class="field-error">{{ errors.mobile }}</p>
                </div>
                <div>
                    <label class="label" for="acc-email">{{ t('settings.account.email') }}</label>
                    <input id="acc-email" v-model="form.email" type="email" inputmode="email" class="input" :class="{ 'input-error': errors.email }" maxlength="255" autocomplete="email" />
                    <p v-if="errors.email" class="field-error">{{ errors.email }}</p>
                </div>
                <p class="text-xs text-slate-500">{{ t('settings.account.contactHint') }}</p>
            </fieldset>
            <div class="mt-5 flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-4">
                <span v-if="dirty" class="mr-auto text-xs font-medium text-amber-700">{{ t('settings.unsaved') }}</span>
                <button type="submit" class="btn btn-primary min-w-28" :disabled="!sync.online || saving || !canSave">
                    {{ saving ? t('common.saving') : t('common.save') }}
                </button>
            </div>
        </form>

        <!-- Password -->
        <form class="card p-4 sm:p-5" novalidate @submit.prevent="changePassword">
            <h2 class="mb-4 flex items-center gap-2 text-base font-semibold text-slate-900"><Icon name="lock" :size="18" class="text-brand-700" />{{ t('settings.account.password') }}</h2>
            <!-- Hidden username helps password managers pair the new password with the account. -->
            <input type="text" class="hidden" autocomplete="username" :value="auth.user?.mobile || auth.user?.email || ''" readonly tabindex="-1" aria-hidden="true" />
            <fieldset :disabled="!sync.online || pwSaving" class="space-y-4">
                <div>
                    <label class="label" for="pw-current">{{ t('settings.account.current') }}</label>
                    <div class="relative">
                        <input
                            id="pw-current"
                            v-model="pw.current_password"
                            :type="showPw ? 'text' : 'password'"
                            class="input pr-12"
                            :class="{ 'input-error': pwErrors.current_password }"
                            autocomplete="current-password"
                        />
                        <button
                            type="button"
                            class="btn-icon absolute inset-y-0 right-0 my-auto"
                            :aria-label="showPw ? t('settings.account.hide') : t('settings.account.show')"
                            :aria-pressed="showPw"
                            @click="showPw = !showPw"
                        >
                            <Icon :name="showPw ? 'x' : 'eye'" :size="18" />
                        </button>
                    </div>
                    <p v-if="pwErrors.current_password" class="field-error">{{ pwErrors.current_password }}</p>
                </div>
                <div>
                    <label class="label" for="pw-new">{{ t('settings.account.new') }}</label>
                    <input
                        id="pw-new"
                        v-model="pw.password"
                        :type="showPw ? 'text' : 'password'"
                        class="input"
                        :class="{ 'input-error': pwErrors.password }"
                        minlength="8"
                        autocomplete="new-password"
                    />
                    <p v-if="pwErrors.password" class="field-error">{{ pwErrors.password }}</p>
                    <p v-else class="mt-1 text-xs text-slate-500">{{ t('settings.account.newHint') }}</p>
                </div>
                <div>
                    <label class="label" for="pw-confirm">{{ t('settings.account.confirm') }}</label>
                    <input
                        id="pw-confirm"
                        v-model="pw.password_confirmation"
                        :type="showPw ? 'text' : 'password'"
                        class="input"
                        :class="{ 'input-error': pwErrors.password_confirmation || mismatch }"
                        autocomplete="new-password"
                    />
                    <p v-if="pwErrors.password_confirmation || mismatch" class="field-error">{{ pwErrors.password_confirmation || t('settings.account.mismatch') }}</p>
                </div>
            </fieldset>
            <div class="mt-5 flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center">
                <p class="flex flex-1 items-start gap-1.5 text-xs text-slate-500"><Icon name="info" :size="16" class="mt-px" />{{ t('settings.account.forgot') }}</p>
                <button type="submit" class="btn btn-primary" :disabled="!sync.online || pwSaving || !canChange">
                    {{ pwSaving ? t('common.saving') : t('settings.account.update') }}
                </button>
            </div>
        </form>
    </div>
</template>
