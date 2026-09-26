<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, fieldErrors } from '@/api';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import CameraScanner from '@/components/CameraScanner.vue';
import TaxonomySelect from '@/components/inventory/TaxonomySelect.vue';
import { useAuth } from '@/stores/auth';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { allowsDecimal, money, number, toPaisa, toTaka } from '@/utils/format';
import { discountAmount } from '@/utils/calc';
import { compressImage } from '@/utils/image';

const props = defineProps({ id: { type: [String, Number], default: null } });

const MAX_PHOTOS = 4;
const UNITS = ['pcs', 'kg', 'g', 'litre', 'pack', 'dozen'];

const route = useRoute();
const router = useRouter();
const { t } = useI18n();
const auth = useAuth();
const catalog = useCatalog();
const sync = useSync();
const ui = useUi();

const isEdit = computed(() => !!props.id);
const offline = computed(() => !sync.online);

const form = reactive({
    title: '',
    sku: '',
    barcode: '',
    category_id: null,
    brand_id: null,
    unit: 'pcs',
    price: '',
    cost_price: '',
    discount_type: '', // '' = none, 'fixed' = taka off per unit, 'percent'
    discount_value: '',
    stock_qty: '',
    low_stock_threshold: '',
    tax_rate: '',
    description: '',
    status: 'active',
});
const errors = ref({});
const product = ref(null);
const loading = ref(false);
const loadError = ref('');
const notFound = ref(false);
const saving = ref(false);
const deleting = ref(false);
const generating = ref(null);
const scanning = ref(false);

const decimal = computed(() => allowsDecimal(form.unit));
const shopTax = computed(() => Number(auth.shop?.tax_rate ?? 0));

const margin = computed(() => {
    const price = toPaisa(form.price);
    const cost = toPaisa(form.cost_price);
    if (!price || form.cost_price === '' || form.cost_price === null) return null;
    const amount = price - cost;
    return { amount, pct: `${number((amount / price) * 100, 1)}%`, negative: amount < 0 };
});

/** Discount value in API units: paisa for fixed, percent for percent. */
const discountApiValue = computed(() => {
    if (!form.discount_type || form.discount_value === '' || form.discount_value === null) return 0;
    return form.discount_type === 'fixed' ? toPaisa(form.discount_value) : Number(form.discount_value);
});

const offer = computed(() => {
    const price = toPaisa(form.price);
    if (!form.discount_type || !price || !(discountApiValue.value > 0)) return null;
    if (form.discount_type === 'percent' && discountApiValue.value > 100) return { invalid: t('inventory.form.discountPercentMax') };
    if (form.discount_type === 'fixed' && discountApiValue.value > price) return { invalid: t('inventory.form.discountTooBig') };
    const off = discountAmount(price, form.discount_type, discountApiValue.value);
    const sale = price - off;
    const cost = form.cost_price === '' || form.cost_price === null ? null : toPaisa(form.cost_price);
    return { sale, off, price, belowCost: cost !== null && sale < cost };
});

function chooseDiscount(type) {
    form.discount_type = type;
    if (!type) form.discount_value = '';
}

// ---------- Load ----------
async function loadTaxonomies() {
    if (offline.value) return;
    try {
        const [cats, brands] = await Promise.all([api.get('/categories'), api.get('/brands')]);
        catalog.setTaxonomy('categories', cats.data.map(({ id, name }) => ({ id, name })));
        catalog.setTaxonomy('brands', brands.data.map(({ id, name }) => ({ id, name })));
    } catch {
        /* the cached lists are fine */
    }
}

function fill(p) {
    product.value = p;
    Object.assign(form, {
        title: p.title ?? '',
        sku: p.sku ?? '',
        barcode: p.barcode ?? '',
        category_id: p.category_id ?? null,
        brand_id: p.brand_id ?? null,
        unit: p.unit ?? 'pcs',
        price: toTaka(p.price),
        cost_price: toTaka(p.cost_price),
        discount_type: p.discount_type || '',
        discount_value: !p.discount_type ? '' : p.discount_type === 'fixed' ? toTaka(p.discount_value) : String(Number(p.discount_value)),
        stock_qty: '',
        low_stock_threshold: p.low_stock_threshold ? String(Number(p.low_stock_threshold)) : '',
        tax_rate: p.tax_rate === null || p.tax_rate === undefined ? '' : String(Number(p.tax_rate)),
        description: p.description ?? '',
        status: p.status ?? 'active',
    });
    images.value = p.images ?? [];
}

async function load() {
    if (!isEdit.value || offline.value) return;
    loading.value = true;
    loadError.value = '';
    notFound.value = false;
    try {
        const { data } = await api.get(`/products/${props.id}`);
        fill(data);
    } catch (e) {
        if (e.response?.status === 404) notFound.value = true;
        else loadError.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

function resetForCreate() {
    product.value = null;
    Object.assign(form, {
        title: '', sku: '', barcode: String(route.query.barcode ?? ''), category_id: null, brand_id: null, unit: 'pcs',
        price: '', cost_price: '', discount_type: '', discount_value: '', stock_qty: '', low_stock_threshold: '', tax_rate: '', description: '', status: 'active',
    });
    clearNewPhotos();
    images.value = [];
    errors.value = {};
}

// ---------- Codes ----------
async function generate(field) {
    generating.value = field;
    try {
        const { data } = await api.get('/products/codes');
        form[field] = data[field];
        errors.value = { ...errors.value, [field]: undefined };
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        generating.value = null;
    }
}

function onBarcodeScanned(code) {
    form.barcode = String(code).trim();
}

// ---------- Photos ----------
const images = ref([]); // saved (edit): [{ id, url, sort_order }]
const newPhotos = ref([]); // pending (create): [{ key, file, url }]
const processingPhotos = ref(false);
const cameraInput = ref(null);
const uploadInput = ref(null);

const photos = computed(() =>
    isEdit.value ? images.value.map((i) => ({ key: `s${i.id}`, id: i.id, url: i.url })) : newPhotos.value.map((p) => ({ key: p.key, url: p.url })),
);
const photoSlotsLeft = computed(() => MAX_PHOTOS - photos.value.length);

function clearNewPhotos() {
    newPhotos.value.forEach((p) => URL.revokeObjectURL(p.url));
    newPhotos.value = [];
}

async function syncThumb() {
    if (product.value) {
        product.value = { ...product.value, images: images.value, thumb: images.value[0]?.url ?? null };
        await catalog.upsert(product.value);
    }
}

async function onFiles(e) {
    const files = [...(e.target.files || [])];
    e.target.value = '';
    if (!files.length) return;
    if (files.length > photoSlotsLeft.value) ui.error(t('inventory.form.maxPhotos'));
    const chosen = files.slice(0, Math.max(0, photoSlotsLeft.value));
    if (!chosen.length) return;

    processingPhotos.value = true;
    try {
        const compressed = await Promise.all(chosen.map((f) => compressImage(f).catch(() => f)));
        if (isEdit.value) {
            const fd = new FormData();
            compressed.forEach((f) => fd.append('images[]', f, f.name));
            const { data } = await api.post(`/products/${props.id}/images`, fd, { timeout: 60000 });
            images.value = data;
            await syncThumb();
            ui.success(t('inventory.form.photoAdded'));
        } else {
            newPhotos.value = [
                ...newPhotos.value,
                ...compressed.map((file) => ({ key: `n${Math.random().toString(36).slice(2)}`, file, url: URL.createObjectURL(file) })),
            ];
        }
    } catch (err) {
        ui.error(errorMessage(err));
    } finally {
        processingPhotos.value = false;
    }
}

async function removePhoto(index) {
    if (isEdit.value) {
        const img = images.value[index];
        if (!(await ui.confirm({ title: t('inventory.form.removePhoto'), danger: true, confirmText: t('common.delete') }))) return;
        processingPhotos.value = true;
        try {
            const { data } = await api.delete(`/products/${props.id}/images/${img.id}`);
            images.value = data;
            await syncThumb();
            ui.success(t('inventory.form.photoRemoved'));
        } catch (err) {
            ui.error(errorMessage(err));
        } finally {
            processingPhotos.value = false;
        }
    } else {
        const [removed] = newPhotos.value.splice(index, 1);
        if (removed) URL.revokeObjectURL(removed.url);
    }
}

async function makeFirst(index) {
    if (index === 0) return;
    if (isEdit.value) {
        const list = [...images.value];
        const [img] = list.splice(index, 1);
        list.unshift(img);
        processingPhotos.value = true;
        try {
            const { data } = await api.put(`/products/${props.id}/images/order`, { ids: list.map((i) => i.id) });
            images.value = data;
            await syncThumb();
        } catch (err) {
            ui.error(errorMessage(err));
        } finally {
            processingPhotos.value = false;
        }
    } else {
        const list = [...newPhotos.value];
        const [p] = list.splice(index, 1);
        list.unshift(p);
        newPhotos.value = list;
    }
}

const photoError = computed(() => Object.entries(errors.value).find(([k, v]) => k.startsWith('images') && v)?.[1] || '');

// ---------- Save / delete ----------
function payload() {
    return {
        title: String(form.title).trim(),
        sku: String(form.sku ?? '').trim() || null,
        barcode: String(form.barcode ?? '').trim() || null,
        category_id: form.category_id || null,
        brand_id: form.brand_id || null,
        unit: form.unit,
        price: toPaisa(form.price),
        cost_price: form.cost_price === '' || form.cost_price === null ? null : toPaisa(form.cost_price),
        discount_type: form.discount_type && discountApiValue.value > 0 ? form.discount_type : null,
        discount_value: form.discount_type ? discountApiValue.value : 0,
        low_stock_threshold: form.low_stock_threshold === '' || form.low_stock_threshold === null ? null : Number(form.low_stock_threshold),
        tax_rate: form.tax_rate === '' || form.tax_rate === null ? null : Number(form.tax_rate),
        description: String(form.description ?? '').trim() || null,
        status: form.status,
    };
}

function validate() {
    const e = {};
    if (!String(form.title).trim()) e.title = t('inventory.form.titleRequired');
    if (form.price === '' || form.price === null || Number.isNaN(Number(form.price))) e.price = t('inventory.form.priceRequired');
    if (offer.value?.invalid) e.discount_value = offer.value.invalid;
    errors.value = e;
    return !Object.keys(e).length;
}

async function submit() {
    if (offline.value || saving.value) return;
    if (!validate()) return focusFirstError();
    saving.value = true;
    try {
        let data;
        if (isEdit.value) {
            ({ data } = await api.put(`/products/${props.id}`, payload()));
        } else {
            const fd = new FormData();
            const body = payload();
            if (form.stock_qty !== '' && form.stock_qty !== null) body.stock_qty = Number(form.stock_qty);
            for (const [k, v] of Object.entries(body)) {
                if (v !== null && v !== undefined && v !== '') fd.append(k, v);
            }
            newPhotos.value.forEach((p) => fd.append('images[]', p.file, p.file.name));
            ({ data } = await api.post('/products', fd, { timeout: 60000 }));
        }
        await catalog.upsert(data);
        ui.success(isEdit.value ? t('inventory.form.updated') : t('inventory.form.created'));
        clearNewPhotos();
        router.replace({ name: 'product', params: { id: data.id } });
    } catch (e) {
        errors.value = fieldErrors(e);
        ui.error(errorMessage(e));
        focusFirstError();
    } finally {
        saving.value = false;
    }
}

function focusFirstError() {
    requestAnimationFrame(() => {
        const el = document.querySelector('.input-error');
        el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el?.focus?.({ preventScroll: true });
    });
}

async function destroy() {
    if (!product.value) return;
    const ok = await ui.confirm({
        title: t('inventory.form.deleteTitle'),
        message: t('inventory.form.deleteBody', { title: product.value.title }),
        confirmText: t('common.delete'),
        danger: true,
    });
    if (!ok) return;
    deleting.value = true;
    try {
        await api.delete(`/products/${props.id}`);
        await catalog.remove(Number(props.id));
        ui.success(t('inventory.form.deleted'));
        router.replace({ name: 'inventory' });
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        deleting.value = false;
    }
}

function init() {
    if (isEdit.value) load();
    else resetForCreate();
}

watch(() => props.id, init);
watch(
    () => route.query.barcode,
    (code) => {
        if (!isEdit.value && code) form.barcode = String(code);
    },
);
watch(offline, (v) => {
    if (!v && isEdit.value && !product.value) load();
    if (!v) loadTaxonomies();
});

onMounted(() => {
    init();
    loadTaxonomies();
});
onBeforeUnmount(clearNewPhotos);
</script>

<template>
    <div class="mx-auto max-w-5xl p-4 sm:p-6">
        <PageHeader
            :title="isEdit ? t('inventory.editProduct') : t('inventory.newProduct')"
            :subtitle="isEdit && product ? product.title : ''"
            :back="isEdit ? { name: 'product', params: { id } } : { name: 'inventory' }"
        />

        <!-- Offline and nothing loaded -->
        <div v-if="offline && (!isEdit || !product)" class="card">
            <EmptyState icon="wifi-off" :title="t('common.noConnection')" :body="t('inventory.form.offlineForm')">
                <RouterLink :to="isEdit ? { name: 'product', params: { id } } : { name: 'inventory' }" class="btn btn-secondary">{{ t('common.back') }}</RouterLink>
            </EmptyState>
        </div>

        <div v-else-if="loading" class="card animate-pulse space-y-4 p-6">
            <div class="h-4 w-1/3 rounded bg-slate-100"></div>
            <div class="h-11 rounded bg-slate-100"></div>
            <div class="h-11 rounded bg-slate-100"></div>
            <div class="h-11 w-2/3 rounded bg-slate-100"></div>
        </div>

        <div v-else-if="notFound" class="card">
            <EmptyState icon="box" :title="t('inventory.detail.notFound')" :body="t('inventory.detail.notFoundBody')">
                <RouterLink :to="{ name: 'inventory' }" class="btn btn-secondary">{{ t('common.back') }}</RouterLink>
            </EmptyState>
        </div>

        <div v-else-if="loadError" class="card">
            <EmptyState icon="alert" :title="t('inventory.form.loadFailed')" :body="loadError">
                <button type="button" class="btn btn-secondary" @click="load"><Icon name="refresh" :size="18" /> {{ t('common.retry') }}</button>
            </EmptyState>
        </div>

        <form v-else novalidate @submit.prevent="submit">
            <div v-if="offline" class="mb-4 flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                <Icon name="wifi-off" :size="20" />
                {{ t('common.offlineReadOnly') }}
            </div>

            <fieldset :disabled="offline" class="grid gap-4 lg:grid-cols-3">
                <div class="space-y-4 lg:col-span-2">
                    <!-- Basics -->
                    <section class="card space-y-4 p-4 sm:p-5">
                        <h2 class="font-semibold text-slate-800">{{ t('inventory.form.basics') }}</h2>
                        <div>
                            <label for="pf-title" class="label">{{ t('inventory.form.title') }} *</label>
                            <input
                                id="pf-title"
                                v-model="form.title"
                                type="text"
                                maxlength="255"
                                class="input"
                                :class="{ 'input-error': errors.title }"
                                :placeholder="t('inventory.form.titlePlaceholder')"
                                :autofocus="!isEdit"
                            />
                            <p v-if="errors.title" class="field-error">{{ errors.title }}</p>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <TaxonomySelect v-model="form.category_id" type="categories" :label="t('inventory.form.category')" :error="errors.category_id" :disabled="offline" />
                            <TaxonomySelect v-model="form.brand_id" type="brands" :label="t('inventory.form.brand')" :error="errors.brand_id" :disabled="offline" />
                        </div>
                        <div>
                            <label for="pf-unit" class="label">{{ t('inventory.form.unit') }} *</label>
                            <select id="pf-unit" v-model="form.unit" class="input" :class="{ 'input-error': errors.unit }">
                                <option v-for="u in UNITS" :key="u" :value="u">{{ t(`common.units.${u}`) }}</option>
                            </select>
                            <p v-if="errors.unit" class="field-error">{{ errors.unit }}</p>
                        </div>
                    </section>

                    <!-- Pricing -->
                    <section class="card space-y-4 p-4 sm:p-5">
                        <h2 class="font-semibold text-slate-800">{{ t('inventory.form.pricing') }}</h2>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="pf-price" class="label">{{ t('inventory.form.price') }} *</label>
                                <input
                                    id="pf-price"
                                    v-model="form.price"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    inputmode="decimal"
                                    class="input num text-base font-semibold"
                                    :class="{ 'input-error': errors.price }"
                                    placeholder="0"
                                />
                                <p v-if="errors.price" class="field-error">{{ errors.price }}</p>
                            </div>
                            <div>
                                <label for="pf-cost" class="label">{{ t('inventory.form.cost') }}</label>
                                <input
                                    id="pf-cost"
                                    v-model="form.cost_price"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    inputmode="decimal"
                                    class="input num"
                                    :class="{ 'input-error': errors.cost_price }"
                                    placeholder="0"
                                />
                                <p v-if="errors.cost_price" class="field-error">{{ errors.cost_price }}</p>
                                <p v-else-if="margin" class="mt-1 text-xs" :class="margin.negative ? 'text-red-600' : 'text-emerald-700'">
                                    {{ t('inventory.form.margin', { amount: money(margin.amount), pct: margin.pct }) }}
                                </p>
                            </div>
                        </div>
                        <div class="sm:w-1/2 sm:pr-2">
                            <label for="pf-tax" class="label">{{ t('inventory.form.tax') }}</label>
                            <input
                                id="pf-tax"
                                v-model="form.tax_rate"
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                inputmode="decimal"
                                class="input num"
                                :class="{ 'input-error': errors.tax_rate }"
                                :placeholder="t('inventory.form.taxDefault', { rate: number(shopTax, 2) })"
                            />
                            <p v-if="errors.tax_rate" class="field-error">{{ errors.tax_rate }}</p>
                            <p v-else class="mt-1 text-xs text-slate-500">{{ t('inventory.form.taxHelp') }}</p>
                        </div>

                        <!-- Discount / offer: applied automatically at the POS -->
                        <div class="rounded-xl border border-rose-100 bg-rose-50/40 p-3 sm:p-4">
                            <span class="label">{{ t('inventory.form.discount') }}</span>
                            <div class="grid grid-cols-3 gap-2" role="radiogroup" :aria-label="t('inventory.form.discount')">
                                <button
                                    v-for="opt in [{ v: '', k: 'discountNone' }, { v: 'fixed', k: 'discountFixed' }, { v: 'percent', k: 'discountPercent' }]"
                                    :key="opt.v"
                                    type="button"
                                    role="radio"
                                    :aria-checked="form.discount_type === opt.v"
                                    class="min-h-11 rounded-lg border px-2 text-sm font-medium transition"
                                    :class="form.discount_type === opt.v ? 'border-rose-500 bg-white text-rose-700 ring-1 ring-rose-500' : 'border-slate-300 bg-white text-slate-600 hover:border-slate-400'"
                                    @click="chooseDiscount(opt.v)"
                                >
                                    {{ t(`inventory.form.${opt.k}`) }}
                                </button>
                            </div>

                            <div v-if="form.discount_type" class="mt-3 grid items-start gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="pf-discount" class="sr-only">{{ t('inventory.form.discount') }}</label>
                                    <div class="relative">
                                        <span v-if="form.discount_type === 'fixed'" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-slate-500">৳</span>
                                        <input
                                            id="pf-discount"
                                            v-model="form.discount_value"
                                            type="number"
                                            min="0"
                                            :max="form.discount_type === 'percent' ? 100 : undefined"
                                            step="0.01"
                                            inputmode="decimal"
                                            class="input num text-base font-semibold"
                                            :class="[{ 'input-error': errors.discount_value || offer?.invalid }, form.discount_type === 'fixed' ? 'pl-7' : 'pr-8']"
                                            placeholder="0"
                                        />
                                        <span v-if="form.discount_type === 'percent'" class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-slate-500">%</span>
                                    </div>
                                    <p v-if="errors.discount_value || offer?.invalid" class="field-error">{{ errors.discount_value || offer.invalid }}</p>
                                    <p v-else class="mt-1 text-xs text-slate-500">
                                        {{ form.discount_type === 'fixed' ? t('inventory.form.discountFixedHelp', { unit: t(`common.units.${form.unit}`) }) : t('inventory.form.discountPercentHelp') }}
                                    </p>
                                </div>
                                <div v-if="offer && !offer.invalid" class="rounded-lg bg-white px-3 py-2 ring-1 ring-rose-100">
                                    <div class="text-xs text-slate-500">{{ t('inventory.form.salePrice') }}</div>
                                    <div class="num flex items-baseline gap-2">
                                        <span class="text-lg font-bold text-rose-700">{{ money(offer.sale) }}</span>
                                        <s class="text-sm text-slate-400">{{ money(offer.price) }}</s>
                                    </div>
                                    <div class="text-xs text-emerald-700">{{ t('inventory.form.customerSaves', { amount: money(offer.off) }) }}</div>
                                    <div v-if="offer.belowCost" class="mt-1 text-xs font-medium text-red-600">{{ t('inventory.form.belowCost') }}</div>
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-slate-500">{{ t('inventory.form.discountHelp') }}</p>
                        </div>
                    </section>

                    <!-- Stock -->
                    <section class="card space-y-4 p-4 sm:p-5">
                        <h2 class="font-semibold text-slate-800">{{ t('inventory.form.stock') }}</h2>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div v-if="!isEdit">
                                <label for="pf-stock" class="label">{{ t('inventory.form.openingStock') }} ({{ t(`common.units.${form.unit}`) }})</label>
                                <input
                                    id="pf-stock"
                                    v-model="form.stock_qty"
                                    type="number"
                                    min="0"
                                    :step="decimal ? 0.001 : 1"
                                    :inputmode="decimal ? 'decimal' : 'numeric'"
                                    class="input num"
                                    :class="{ 'input-error': errors.stock_qty }"
                                    placeholder="0"
                                />
                                <p v-if="errors.stock_qty" class="field-error">{{ errors.stock_qty }}</p>
                                <p v-else class="mt-1 text-xs text-slate-500">{{ t('inventory.form.openingHelp') }}</p>
                            </div>
                            <div>
                                <label for="pf-threshold" class="label">{{ t('inventory.form.threshold') }} ({{ t(`common.units.${form.unit}`) }})</label>
                                <input
                                    id="pf-threshold"
                                    v-model="form.low_stock_threshold"
                                    type="number"
                                    min="0"
                                    :step="decimal ? 0.001 : 1"
                                    :inputmode="decimal ? 'decimal' : 'numeric'"
                                    class="input num"
                                    :class="{ 'input-error': errors.low_stock_threshold }"
                                    placeholder="0"
                                />
                                <p v-if="errors.low_stock_threshold" class="field-error">{{ errors.low_stock_threshold }}</p>
                                <p v-else class="mt-1 text-xs text-slate-500">{{ t('inventory.form.thresholdHelp') }}</p>
                            </div>
                        </div>
                        <p v-if="isEdit" class="flex items-start gap-2 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
                            <Icon name="info" :size="18" class="mt-0.5 text-slate-400" />
                            {{ t('inventory.form.stockEditHelp') }}
                        </p>
                    </section>

                    <!-- Codes -->
                    <section class="card space-y-4 p-4 sm:p-5">
                        <h2 class="font-semibold text-slate-800">{{ t('inventory.form.codes') }}</h2>
                        <div>
                            <label for="pf-sku" class="label">{{ t('inventory.form.sku') }}</label>
                            <div class="flex gap-2">
                                <input
                                    id="pf-sku"
                                    v-model="form.sku"
                                    type="text"
                                    maxlength="64"
                                    class="input"
                                    :class="{ 'input-error': errors.sku }"
                                    :placeholder="t('inventory.form.skuPlaceholder')"
                                    autocomplete="off"
                                    @keydown.enter.prevent
                                />
                                <button type="button" class="btn btn-secondary shrink-0" :disabled="generating === 'sku'" @click="generate('sku')">
                                    <Icon name="refresh" :size="18" />
                                    <span class="hidden sm:inline">{{ t('inventory.form.generate') }}</span>
                                </button>
                            </div>
                            <p v-if="errors.sku" class="field-error">{{ errors.sku }}</p>
                        </div>
                        <div>
                            <label for="pf-barcode" class="label">{{ t('inventory.form.barcode') }}</label>
                            <div class="flex gap-2">
                                <input
                                    id="pf-barcode"
                                    v-model="form.barcode"
                                    type="text"
                                    maxlength="64"
                                    inputmode="numeric"
                                    class="input num"
                                    :class="{ 'input-error': errors.barcode }"
                                    :placeholder="t('inventory.form.barcodePlaceholder')"
                                    autocomplete="off"
                                    @keydown.enter.prevent
                                />
                                <button type="button" class="btn btn-secondary shrink-0 px-3" :aria-label="t('inventory.form.pickScan')" @click="scanning = true">
                                    <Icon name="camera" :size="18" />
                                </button>
                                <button type="button" class="btn btn-secondary shrink-0" :disabled="generating === 'barcode'" @click="generate('barcode')">
                                    <Icon name="barcode" :size="18" />
                                    <span class="hidden sm:inline">{{ t('inventory.form.generate') }}</span>
                                </button>
                            </div>
                            <p v-if="errors.barcode" class="field-error">{{ errors.barcode }}</p>
                        </div>
                    </section>
                </div>

                <div class="space-y-4">
                    <!-- Photos -->
                    <section class="card space-y-3 p-4 sm:p-5">
                        <h2 class="font-semibold text-slate-800">{{ t('inventory.form.photos') }}</h2>
                        <p class="text-xs text-slate-500">
                            {{ t('inventory.form.photosHelp') }}
                            <template v-if="isEdit"> {{ t('inventory.form.photoSavedNow') }}</template>
                        </p>
                        <div class="grid grid-cols-2 gap-2">
                            <div v-for="(photo, i) in photos" :key="photo.key" class="group relative aspect-square overflow-hidden rounded-lg border border-slate-200 bg-slate-100">
                                <img :src="photo.url" alt="" class="h-full w-full object-cover" />
                                <span v-if="i === 0" class="badge badge-blue absolute bottom-1.5 left-1.5">{{ t('inventory.form.thumbnail') }}</span>
                                <button
                                    type="button"
                                    class="absolute top-1 right-1 flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-slate-700 shadow"
                                    :aria-label="t('inventory.remove')"
                                    :disabled="processingPhotos"
                                    @click="removePhoto(i)"
                                >
                                    <Icon name="trash" :size="16" />
                                </button>
                                <button
                                    v-if="i > 0"
                                    type="button"
                                    class="absolute inset-x-1.5 bottom-1.5 min-h-8 rounded-md bg-white/90 px-2 text-xs font-medium text-slate-700 shadow"
                                    :disabled="processingPhotos"
                                    @click="makeFirst(i)"
                                >
                                    {{ t('inventory.form.makeFirst') }}
                                </button>
                            </div>
                            <div v-if="processingPhotos" class="flex aspect-square items-center justify-center rounded-lg border border-dashed border-slate-300 p-2 text-center text-xs text-slate-500">
                                {{ t('inventory.form.processing') }}
                            </div>
                        </div>
                        <div v-if="photoSlotsLeft > 0" class="grid grid-cols-2 gap-2">
                            <button type="button" class="btn btn-secondary" :disabled="processingPhotos" @click="cameraInput?.click()">
                                <Icon name="camera" :size="18" /> {{ t('inventory.form.takePhoto') }}
                            </button>
                            <button type="button" class="btn btn-secondary" :disabled="processingPhotos" @click="uploadInput?.click()">
                                <Icon name="upload" :size="18" /> {{ t('inventory.form.uploadPhoto') }}
                            </button>
                        </div>
                        <input ref="cameraInput" type="file" accept="image/*" capture="environment" class="hidden" @change="onFiles" />
                        <input ref="uploadInput" type="file" accept="image/*" multiple class="hidden" @change="onFiles" />
                        <p v-if="photoError" class="field-error">{{ photoError }}</p>
                    </section>

                    <!-- Status + description -->
                    <section class="card space-y-4 p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="font-semibold text-slate-800">{{ t('inventory.form.status') }}</p>
                                <p class="text-xs text-slate-500">{{ t('inventory.form.activeHelp') }}</p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="form.status === 'active'"
                                class="flex min-h-11 shrink-0 items-center gap-2"
                                @click="form.status = form.status === 'active' ? 'inactive' : 'active'"
                            >
                                <span class="text-sm" :class="form.status === 'active' ? 'text-emerald-700' : 'text-slate-500'">{{ t(`common.${form.status}`) }}</span>
                                <span class="relative h-7 w-12 rounded-full transition" :class="form.status === 'active' ? 'bg-brand-700' : 'bg-slate-300'">
                                    <span class="absolute top-0.5 h-6 w-6 rounded-full bg-white shadow transition-all" :class="form.status === 'active' ? 'left-5.5' : 'left-0.5'"></span>
                                </span>
                            </button>
                        </div>
                        <div>
                            <label for="pf-desc" class="label">{{ t('inventory.form.description') }} <span class="font-normal text-slate-400">({{ t('common.optional') }})</span></label>
                            <textarea id="pf-desc" v-model="form.description" rows="4" maxlength="5000" class="input" :class="{ 'input-error': errors.description }"></textarea>
                            <p v-if="errors.description" class="field-error">{{ errors.description }}</p>
                        </div>
                    </section>
                </div>
            </fieldset>

            <!-- Action bar -->
            <div class="sticky bottom-16 z-10 mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white/95 p-3 shadow-sm backdrop-blur lg:bottom-2">
                <button v-if="isEdit && product" type="button" class="btn btn-ghost text-red-600" :disabled="offline || deleting" @click="destroy">
                    <Icon name="trash" :size="18" />
                    <span class="hidden sm:inline">{{ t('common.delete') }}</span>
                </button>
                <div class="ml-auto flex gap-2">
                    <RouterLink :to="isEdit ? { name: 'product', params: { id } } : { name: 'inventory' }" class="btn btn-secondary">{{ t('common.cancel') }}</RouterLink>
                    <button type="submit" class="btn btn-primary min-w-28" :disabled="offline || saving || processingPhotos">
                        <Icon name="check" :size="18" />
                        {{ saving ? t('common.saving') : t('common.save') }}
                    </button>
                </div>
            </div>
        </form>

        <CameraScanner v-if="scanning" @detected="onBarcodeScanned" @close="scanning = false" />
    </div>
</template>
