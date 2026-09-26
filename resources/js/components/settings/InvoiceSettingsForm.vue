<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { I18nT, useI18n } from 'vue-i18n';
import api, { errorMessage, fieldErrors } from '@/api';
import Icon from '@/components/Icon.vue';
import InvoiceReceipt from '@/components/InvoiceReceipt.vue';
import OfflineNote from './OfflineNote.vue';
import ToggleRow from './ToggleRow.vue';
import { useAuth } from '@/stores/auth';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { printInvoice } from '@/utils/printing';

const { t } = useI18n();
const auth = useAuth();
const sync = useSync();
const ui = useUi();

const PAPERS = ['58mm', '80mm', 'A4'];
const TOGGLES = [
    { key: 'show_logo', label: 'showLogo' },
    { key: 'show_address', label: 'showAddress' },
    { key: 'show_phone', label: 'showPhone' },
    { key: 'show_tax', label: 'showTax' },
    { key: 'show_qr', label: 'showQr', hint: 'showQrHint' },
];

function fromSettings(s) {
    return {
        paper_size: PAPERS.includes(s?.paper_size) ? s.paper_size : '80mm',
        prefix: s?.prefix ?? '',
        next_number: Number(s?.next_number ?? 1) || 1,
        show_logo: s?.show_logo ?? true,
        show_address: s?.show_address ?? true,
        show_phone: s?.show_phone ?? true,
        show_tax: s?.show_tax ?? true,
        show_qr: s?.show_qr ?? true,
        header_text: s?.header_text ?? '',
        footer_text: s?.footer_text ?? '',
    };
}

const form = reactive(fromSettings(auth.invoiceSettings));
const original = ref(JSON.stringify(fromSettings(auth.invoiceSettings)));
const errors = ref({});
const saving = ref(false);
const printing = ref(false);
const dirty = computed(() => JSON.stringify({ ...form }) !== original.value);

watch(
    () => auth.invoiceSettings,
    (s) => {
        if (!dirty.value) {
            Object.assign(form, fromSettings(s));
            original.value = JSON.stringify(fromSettings(s));
        }
    },
);

const nextInvoiceNo = computed(() => `${form.prefix || ''}${String(Math.max(1, Math.floor(Number(form.next_number) || 1))).padStart(6, '0')}`);

/* ---------- Sample invoice for the preview / test print (money in paisa) ---------- */

const sampleSale = computed(() => {
    const rate = Number(auth.shop?.tax_rate) > 0 ? Number(auth.shop.tax_rate) : 5;
    const items = [
        { id: 1, title_snapshot: t('settings.invoice.sample.rice'), unit: 'pcs', qty: 2, unit_price: 42000, discount: 0, line_total: 84000 },
        { id: 2, title_snapshot: t('settings.invoice.sample.oil'), unit: 'litre', qty: 1, unit_price: 19000, discount: 1000, line_total: 18000 },
        { id: 3, title_snapshot: t('settings.invoice.sample.soap'), unit: 'pcs', qty: 3, unit_price: 6000, discount: 0, line_total: 18000 },
    ];
    const subtotal = items.reduce((s, i) => s + i.line_total, 0);
    const tax = Math.round((subtotal * rate) / 100);
    const total = subtotal + tax;
    const tendered = Math.ceil(total / 50000) * 50000;
    return {
        invoice_no: nextInvoiceNo.value,
        sold_at: new Date().toISOString(),
        customer_name: t('settings.invoice.sample.customer'),
        customer_mobile: '01711000000',
        subtotal,
        discount: 0,
        tax,
        total,
        tendered,
        change: tendered - total,
        payments: [{ method: 'cash', amount: total }],
        items,
    };
});

const previewShop = computed(() => ({ ...(auth.shop || {}), name: auth.shop?.name || t('common.appName') }));

function payload() {
    return {
        ...form,
        prefix: (form.prefix || '').trim(),
        next_number: Math.floor(Number(form.next_number) || 0),
        header_text: form.header_text?.trim() || null,
        footer_text: form.footer_text?.trim() || null,
    };
}

async function save({ silent = false } = {}) {
    errors.value = {};
    saving.value = true;
    try {
        const { data } = await api.put('/settings/invoice', payload());
        auth.setInvoiceSettings(data);
        Object.assign(form, fromSettings(data));
        original.value = JSON.stringify(fromSettings(data));
        if (!silent) ui.success(t('settings.invoice.saved'));
        return true;
    } catch (e) {
        errors.value = fieldErrors(e);
        ui.error(errorMessage(e, t('common.somethingWrong')));
        return false;
    } finally {
        saving.value = false;
    }
}

/** The printer uses the saved layout, so unsaved edits are saved first. */
async function printTest() {
    if (dirty.value) {
        const ok = await save({ silent: true });
        if (!ok) return;
        ui.success(t('settings.invoice.saved'));
    }
    printing.value = true;
    try {
        await printInvoice(sampleSale.value, { paper: form.paper_size });
    } finally {
        printing.value = false;
    }
}

const frameWidth = computed(() => ({ '58mm': 'max-w-[62mm]', '80mm': 'max-w-[84mm]', A4: 'max-w-full' })[form.paper_size]);
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-5 lg:items-start">
        <form class="space-y-4 lg:col-span-3" novalidate @submit.prevent="save()">
            <OfflineNote v-if="!sync.online" />

            <fieldset :disabled="!sync.online || saving" class="space-y-4">
                <!-- Paper -->
                <section class="card p-4 sm:p-5">
                    <h2 class="mb-3 text-base font-semibold text-slate-900">{{ t('settings.invoice.paperSize') }}</h2>
                    <div class="grid grid-cols-3 gap-2 sm:gap-3" role="radiogroup" :aria-label="t('settings.invoice.paperSize')">
                        <button
                            v-for="p in PAPERS"
                            :key="p"
                            type="button"
                            role="radio"
                            :aria-checked="form.paper_size === p"
                            class="flex min-h-20 flex-col items-center justify-center gap-1 rounded-xl border-2 px-2 py-3 text-center transition"
                            :class="form.paper_size === p ? 'border-brand-600 bg-brand-50 text-brand-900' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300'"
                            @click="form.paper_size = p"
                        >
                            <Icon :name="p === 'A4' ? 'printer' : 'receipt'" :size="22" />
                            <span class="text-sm leading-tight font-semibold">{{ t(`settings.invoice.papers.${p}`) }}</span>
                            <span class="hidden text-[11px] leading-tight text-slate-500 sm:block">{{ t(`settings.invoice.paperHints.${p}`) }}</span>
                        </button>
                    </div>
                    <p v-if="errors.paper_size" class="field-error">{{ errors.paper_size }}</p>
                </section>

                <!-- Numbering -->
                <section class="card p-4 sm:p-5">
                    <h2 class="mb-3 text-base font-semibold text-slate-900">{{ t('settings.invoice.numbering') }}</h2>
                    <div class="grid grid-cols-2 gap-3 sm:gap-4">
                        <div>
                            <label class="label" for="inv-prefix">{{ t('settings.invoice.prefix') }}</label>
                            <input
                                id="inv-prefix"
                                v-model="form.prefix"
                                class="input font-mono"
                                :class="{ 'input-error': errors.prefix }"
                                maxlength="16"
                                autocapitalize="characters"
                                autocomplete="off"
                                spellcheck="false"
                                placeholder="RS-"
                            />
                        </div>
                        <div>
                            <label class="label" for="inv-next">{{ t('settings.invoice.nextNumber') }}</label>
                            <input
                                id="inv-next"
                                v-model="form.next_number"
                                type="number"
                                inputmode="numeric"
                                min="1"
                                step="1"
                                class="input font-mono"
                                :class="{ 'input-error': errors.next_number }"
                            />
                        </div>
                    </div>
                    <p v-if="errors.prefix" class="field-error">{{ errors.prefix }}</p>
                    <p v-if="errors.next_number" class="field-error">{{ errors.next_number }}</p>
                    <p class="mt-2 text-xs text-slate-500">{{ t('settings.invoice.prefixHint') }}</p>
                    <div class="mt-3 flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2.5 text-sm text-slate-700">
                        <Icon name="receipt" :size="18" class="text-brand-700" />
                        <I18nT keypath="settings.invoice.example" tag="span" class="min-w-0 break-all" scope="global">
                            <template #no><strong class="font-mono text-slate-900">{{ nextInvoiceNo }}</strong></template>
                        </I18nT>
                    </div>
                </section>

                <!-- Show / hide -->
                <section class="card p-4 sm:p-5">
                    <h2 class="mb-1 text-base font-semibold text-slate-900">{{ t('settings.invoice.showOnInvoice') }}</h2>
                    <div class="divide-y divide-slate-100">
                        <ToggleRow
                            v-for="tg in TOGGLES"
                            :key="tg.key"
                            v-model="form[tg.key]"
                            :label="t(`settings.invoice.${tg.label}`)"
                            :hint="tg.hint ? t(`settings.invoice.${tg.hint}`) : ''"
                        />
                    </div>
                </section>

                <!-- Texts -->
                <section class="card space-y-4 p-4 sm:p-5">
                    <h2 class="text-base font-semibold text-slate-900">{{ t('settings.invoice.texts') }}</h2>
                    <div>
                        <label class="label" for="inv-header">{{ t('settings.invoice.headerText') }}</label>
                        <textarea id="inv-header" v-model="form.header_text" rows="2" maxlength="500" class="input" :class="{ 'input-error': errors.header_text }"></textarea>
                        <p v-if="errors.header_text" class="field-error">{{ errors.header_text }}</p>
                        <p v-else class="mt-1 text-xs text-slate-500">{{ t('settings.invoice.headerHint') }}</p>
                    </div>
                    <div>
                        <label class="label" for="inv-footer">{{ t('settings.invoice.footerText') }}</label>
                        <textarea id="inv-footer" v-model="form.footer_text" rows="2" maxlength="500" class="input" :class="{ 'input-error': errors.footer_text }"></textarea>
                        <p v-if="errors.footer_text" class="field-error">{{ errors.footer_text }}</p>
                        <p v-else class="mt-1 text-xs text-slate-500">{{ t('settings.invoice.footerHint') }}</p>
                    </div>
                </section>
            </fieldset>

            <div class="flex flex-wrap items-center justify-end gap-3">
                <span v-if="dirty" class="mr-auto text-xs font-medium text-amber-700">{{ t('settings.unsaved') }}</span>
                <button type="submit" class="btn btn-primary min-w-28" :disabled="!sync.online || saving || !dirty">
                    {{ saving ? t('common.saving') : t('common.save') }}
                </button>
            </div>
        </form>

        <!-- Live preview -->
        <aside class="lg:sticky lg:top-4 lg:col-span-2">
            <div class="card p-4 sm:p-5">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <div class="min-w-0 flex-1">
                        <h2 class="text-base font-semibold text-slate-900">{{ t('settings.invoice.preview') }}</h2>
                        <p class="text-xs text-slate-500">{{ t('settings.invoice.previewHint') }}</p>
                    </div>
                </div>
                <div class="max-h-[70vh] overflow-auto rounded-xl bg-slate-100 p-3 sm:p-4">
                    <div class="mx-auto bg-white p-3 shadow-md ring-1 ring-slate-200" :class="frameWidth">
                        <InvoiceReceipt :sale="sampleSale" :shop="previewShop" :settings="form" :paper="form.paper_size" class="mx-auto max-w-full" />
                    </div>
                </div>
                <button
                    type="button"
                    class="btn btn-secondary mt-3 w-full"
                    :disabled="saving || printing || (dirty && !sync.online)"
                    @click="printTest"
                >
                    <Icon name="printer" :size="18" />
                    {{ dirty ? t('settings.invoice.savePrintTest') : t('settings.invoice.printTest') }}
                </button>
            </div>
        </aside>
    </div>
</template>
