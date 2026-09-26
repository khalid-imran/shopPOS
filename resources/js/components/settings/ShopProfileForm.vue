<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, fieldErrors } from '@/api';
import Icon from '@/components/Icon.vue';
import OfflineNote from './OfflineNote.vue';
import { useAuth } from '@/stores/auth';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { compressImage } from '@/utils/image';

const { t } = useI18n();
const auth = useAuth();
const sync = useSync();
const ui = useUi();

function fromShop(shop) {
    return {
        name: shop?.name ?? '',
        address: shop?.address ?? '',
        phone: shop?.phone ?? '',
        email: shop?.email ?? '',
        tax_rate: Number(shop?.tax_rate ?? 0), // number inputs v-model to numbers
    };
}

const form = reactive(fromShop(auth.shop));
const original = ref(JSON.stringify(fromShop(auth.shop)));
const errors = ref({});
const saving = ref(false);
const dirty = computed(() => JSON.stringify({ ...form }) !== original.value);

// Pick up a fresher shop from the server (/me) unless the owner is mid-edit.
watch(
    () => auth.shop,
    (shop) => {
        if (!dirty.value) {
            Object.assign(form, fromShop(shop));
            original.value = JSON.stringify(fromShop(shop));
        }
    },
);

async function save() {
    errors.value = {};
    saving.value = true;
    try {
        const payload = {
            name: form.name.trim(),
            address: form.address.trim() || null,
            phone: form.phone.trim() || null,
            email: form.email.trim() || null,
            tax_rate: form.tax_rate === '' ? 0 : Number(form.tax_rate),
        };
        const { data } = await api.put('/settings/shop', payload);
        auth.setShop(data);
        Object.assign(form, fromShop(data));
        original.value = JSON.stringify(fromShop(data));
        ui.success(t('settings.shop.saved'));
    } catch (e) {
        errors.value = fieldErrors(e);
        if (!Object.keys(errors.value).length) ui.error(errorMessage(e, t('common.somethingWrong')));
    } finally {
        saving.value = false;
    }
}

/* ---------- Logo ---------- */

const uploading = ref(false);
const removing = ref(false);
const localPreview = ref(null);
const logoError = ref('');
const fileInput = ref(null);
const cameraInput = ref(null);
const logoUrl = computed(() => localPreview.value || auth.shop?.logo_url || null);

function clearPreview() {
    if (localPreview.value) URL.revokeObjectURL(localPreview.value);
    localPreview.value = null;
}
onBeforeUnmount(clearPreview);

async function onFile(e) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    logoError.value = '';
    uploading.value = true;
    try {
        const compressed = await compressImage(file, { maxSize: 512 });
        clearPreview();
        localPreview.value = URL.createObjectURL(compressed);
        const fd = new FormData();
        fd.append('logo', compressed);
        const { data } = await api.post('/settings/shop/logo', fd);
        auth.setShop({ logo_url: data.logo_url });
        ui.success(t('settings.shop.logoSaved'));
    } catch (err) {
        logoError.value = fieldErrors(err).logo || errorMessage(err, t('common.somethingWrong'));
    } finally {
        clearPreview();
        uploading.value = false;
    }
}

async function removeLogo() {
    const ok = await ui.confirm({ title: t('settings.shop.removeConfirm'), confirmText: t('settings.shop.remove'), danger: true });
    if (!ok) return;
    removing.value = true;
    logoError.value = '';
    try {
        await api.delete('/settings/shop/logo');
        auth.setShop({ logo_url: null });
        ui.success(t('settings.shop.logoRemoved'));
    } catch (err) {
        logoError.value = errorMessage(err, t('common.somethingWrong'));
    } finally {
        removing.value = false;
    }
}
</script>

<template>
    <div class="space-y-4">
        <OfflineNote v-if="!sync.online" />

        <!-- Logo -->
        <section class="card p-4 sm:p-5">
            <h2 class="text-base font-semibold text-slate-900">{{ t('settings.shop.logo') }}</h2>
            <p class="mb-4 text-sm text-slate-500">{{ t('settings.shop.logoHint') }}</p>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                <div class="relative flex h-28 w-28 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
                    <img v-if="logoUrl" :src="logoUrl" alt="" class="h-full w-full object-contain" />
                    <div v-else class="flex flex-col items-center gap-1 text-slate-400">
                        <Icon name="store" :size="32" />
                        <span class="text-[11px]">{{ t('settings.shop.noLogo') }}</span>
                    </div>
                    <div v-if="uploading" class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-white/80 text-xs font-medium text-slate-700">
                        <Icon name="refresh" class="animate-spin" />
                        {{ t('settings.shop.uploading') }}
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-secondary" :disabled="!sync.online || uploading || removing" @click="fileInput?.click()">
                        <Icon name="upload" :size="18" />{{ t('settings.shop.upload') }}
                    </button>
                    <button type="button" class="btn btn-secondary" :disabled="!sync.online || uploading || removing" @click="cameraInput?.click()">
                        <Icon name="camera" :size="18" />{{ t('settings.shop.takePhoto') }}
                    </button>
                    <button
                        v-if="auth.shop?.logo_url"
                        type="button"
                        class="btn btn-ghost text-red-600 hover:bg-red-50"
                        :disabled="!sync.online || uploading || removing"
                        @click="removeLogo"
                    >
                        <Icon name="trash" :size="18" />{{ t('settings.shop.remove') }}
                    </button>
                    <input ref="fileInput" type="file" accept="image/*" class="hidden" @change="onFile" />
                    <input ref="cameraInput" type="file" accept="image/*" capture="environment" class="hidden" @change="onFile" />
                </div>
            </div>
            <p v-if="logoError" class="field-error">{{ logoError }}</p>
        </section>

        <!-- Details -->
        <form class="card p-4 sm:p-5" novalidate @submit.prevent="save">
            <h2 class="mb-4 text-base font-semibold text-slate-900">{{ t('settings.shop.details') }}</h2>
            <fieldset :disabled="!sync.online || saving" class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="shop-name">{{ t('settings.shop.name') }} *</label>
                    <input id="shop-name" v-model="form.name" class="input" :class="{ 'input-error': errors.name }" maxlength="120" required autocomplete="organization" />
                    <p v-if="errors.name" class="field-error">{{ errors.name }}</p>
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="shop-address">{{ t('settings.shop.address') }}</label>
                    <textarea id="shop-address" v-model="form.address" rows="2" class="input" :class="{ 'input-error': errors.address }" maxlength="255" autocomplete="street-address"></textarea>
                    <p v-if="errors.address" class="field-error">{{ errors.address }}</p>
                </div>
                <div>
                    <label class="label" for="shop-phone">{{ t('settings.shop.phone') }}</label>
                    <input id="shop-phone" v-model="form.phone" type="tel" inputmode="tel" class="input" :class="{ 'input-error': errors.phone }" maxlength="32" autocomplete="tel" />
                    <p v-if="errors.phone" class="field-error">{{ errors.phone }}</p>
                </div>
                <div>
                    <label class="label" for="shop-email">{{ t('settings.shop.email') }}</label>
                    <input id="shop-email" v-model="form.email" type="email" inputmode="email" class="input" :class="{ 'input-error': errors.email }" maxlength="255" autocomplete="email" />
                    <p v-if="errors.email" class="field-error">{{ errors.email }}</p>
                </div>
                <div>
                    <label class="label" for="shop-tax">{{ t('settings.shop.taxRate') }}</label>
                    <div class="relative">
                        <input
                            id="shop-tax"
                            v-model="form.tax_rate"
                            type="number"
                            inputmode="decimal"
                            min="0"
                            max="100"
                            step="0.01"
                            class="input pr-9"
                            :class="{ 'input-error': errors.tax_rate }"
                        />
                        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-500">%</span>
                    </div>
                    <p v-if="errors.tax_rate" class="field-error">{{ errors.tax_rate }}</p>
                    <p v-else class="mt-1 text-xs text-slate-500">{{ t('settings.shop.taxHint') }}</p>
                </div>
            </fieldset>
            <div class="mt-5 flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-4">
                <span v-if="dirty" class="mr-auto text-xs font-medium text-amber-700">{{ t('settings.unsaved') }}</span>
                <button type="submit" class="btn btn-primary min-w-28" :disabled="!sync.online || saving || !form.name.trim()">
                    {{ saving ? t('common.saving') : t('common.save') }}
                </button>
            </div>
        </form>
    </div>
</template>
