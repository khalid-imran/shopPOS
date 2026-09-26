<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import Modal from '@/components/Modal.vue';
import CameraScanner from '@/components/CameraScanner.vue';
import SyncBadge from '@/components/SyncBadge.vue';
import CartLine from '@/components/pos/CartLine.vue';
import QtyPad from '@/components/pos/QtyPad.vue';
import PaymentModal from '@/components/pos/PaymentModal.vue';
import CustomerModal from '@/components/pos/CustomerModal.vue';
import DiscountModal from '@/components/pos/DiscountModal.vue';
import HeldCartsModal from '@/components/pos/HeldCartsModal.vue';
import PrinterStatus from '@/components/pos/PrinterStatus.vue';
import { errorMessage } from '@/api';
import { useAuth } from '@/stores/auth';
import { useCart } from '@/stores/cart';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { checkout } from '@/services/checkout';
import { printInvoice, printReturn, whatsappLink } from '@/utils/printing';
import { allowsDecimal, money, qty as fmtQty } from '@/utils/format';
import { hasOffer, offerLabel, offerPrice } from '@/utils/discount';
import { beepError, beepOk, chime } from '@/utils/feedback';
import { createScanDetector, listenForScans } from '@/utils/scanner';
import { storage } from '@/utils/device';

const { t } = useI18n();
const router = useRouter();
const auth = useAuth();
const cart = useCart();
const catalog = useCatalog();
const sync = useSync();
const ui = useUi();

const search = ref('');
const searchInput = ref(null);
const categoryId = ref(null);
const cartOpen = ref(false); // phone: cart sheet
const flashId = ref(null);

const qtyTarget = ref(null); // { product } for adding a weighed item, or { line } for editing
const payOpen = ref(false);
const customerOpen = ref(false);
const discountOpen = ref(false);
const heldOpen = ref(false);
const cameraOpen = ref(false);
const notFound = ref(null);
const busy = ref(false);
const lastSale = ref(null);
const lastReturn = ref(null);
const autoPrint = ref(storage.get('sk_auto_print', true));
watch(autoPrint, (v) => storage.set('sk_auto_print', v));

const detector = createScanDetector();
const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

const results = computed(() => catalog.search(search.value, { categoryId: categoryId.value, limit: search.value || categoryId.value ? 120 : 60 }));
const calcByKey = computed(() => {
    const map = {};
    cart.lines.forEach((l, i) => (map[l.key] = cart.totals.lines[i]));
    return map;
});
const anyModal = computed(() => payOpen.value || customerOpen.value || discountOpen.value || heldOpen.value || cameraOpen.value || !!qtyTarget.value || !!notFound.value);
const exchange = computed(() => cart.state.exchange);

function focusSearch() {
    if (finePointer && !anyModal.value) nextTick(() => searchInput.value?.focus());
}

function flash(id) {
    flashId.value = id;
    setTimeout(() => flashId.value === id && (flashId.value = null), 600);
}

function addProduct(product) {
    if (product.status !== 'active') {
        beepError();
        ui.error(`${product.title} — ${t('common.inactive')}`);
        return;
    }
    if (allowsDecimal(product.unit)) {
        qtyTarget.value = { product };
        return;
    }
    cart.add(product, 1);
    beepOk();
    flash(product.id);
    lastSale.value = null;
}

function applyQty(value) {
    const target = qtyTarget.value;
    qtyTarget.value = null;
    if (target.product) {
        cart.add(target.product, value);
        beepOk();
        flash(target.product.id);
        lastSale.value = null;
    } else if (target.line) {
        cart.setQty(target.line.key, value);
    }
    focusSearch();
}

function looksLikeInvoice(code) {
    const prefix = auth.invoiceSettings?.prefix;
    if (/^OFF-[A-Z0-9]{4}-\d+$/i.test(code)) return true;
    return !!prefix && code.toUpperCase().startsWith(prefix.toUpperCase()) && /\d{3,}$/.test(code);
}

async function handleCode(raw, fromScanner) {
    const code = String(raw).trim();
    if (!code) return;

    const product = catalog.findByCode(code);
    if (product) {
        addProduct(product);
        search.value = '';
        detector.reset();
        return;
    }
    if (!fromScanner) {
        // Typed by hand: Enter picks the only match; otherwise let the owner tap a card.
        if (results.value.length === 1) {
            addProduct(results.value[0]);
            search.value = '';
        }
        return;
    }

    beepError();
    search.value = '';
    detector.reset();
    if (looksLikeInvoice(code)) {
        const ok = await ui.confirm({ title: t('pos.returnBtn'), message: t('pos.openReturn', { code }) });
        if (ok) router.push({ name: 'return-new', query: { code } });
        return;
    }
    notFound.value = code;
}

function onSearchKeydown(e) {
    detector.key(e);
    if (e.key === 'Enter') {
        e.preventDefault();
        handleCode(search.value, detector.wasScan(search.value.length) || /^\d{8,14}$/.test(search.value.trim()));
    } else if (e.key === 'Escape') {
        search.value = '';
    }
}

function onCameraDetected(code) {
    handleCode(code, true);
}

function openPay() {
    if (cart.isEmpty) return;
    payOpen.value = true;
}

async function complete(payment) {
    busy.value = true;
    try {
        const result = await checkout(payment);
        payOpen.value = false;
        cartOpen.value = false;
        lastSale.value = result.sale;
        lastReturn.value = result.ret ?? null;
        chime();
        ui.toast(result.offline ? t('pos.savedOffline') : t('pos.saleCompleted'), result.offline ? 'info' : 'success');
        if (autoPrint.value) await printInvoice(result.sale);
    } catch (e) {
        beepError();
        ui.error(errorMessage(e, t('common.somethingWrong')));
    } finally {
        busy.value = false;
        focusSearch();
    }
}

async function clearCart() {
    if (cart.isEmpty && !exchange.value) return;
    if (await ui.confirm({ title: exchange.value ? t('pos.cancelExchange') : t('pos.clearCart'), message: t('pos.clearConfirm'), danger: true })) {
        cart.clear();
    }
}

async function hold() {
    await cart.hold(cart.state.customer_name || '');
    ui.info(t('pos.cartHeld'));
    focusSearch();
}

function onGlobalKey(e) {
    if (anyModal.value) return;
    if (e.key === 'F2') {
        e.preventDefault();
        searchInput.value?.focus();
    } else if (e.key === 'F9' || (e.key === 'Enter' && e.ctrlKey)) {
        e.preventDefault();
        openPay();
    }
}

let stopScanListener = () => {};
onMounted(async () => {
    await catalog.load();
    cart.loadHeld();
    stopScanListener = listenForScans((code) => {
        if (!anyModal.value) handleCode(code, true);
    });
    window.addEventListener('keydown', onGlobalKey);
    focusSearch();
});
onBeforeUnmount(() => {
    stopScanListener();
    window.removeEventListener('keydown', onGlobalKey);
});
watch(anyModal, (open) => !open && focusSearch());
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col lg:flex-row">
        <!-- ============ Products ============ -->
        <section class="flex min-h-0 min-w-0 flex-1 flex-col">
            <div class="flex items-center gap-2 border-b border-slate-200 bg-white px-2 py-2 sm:px-3">
                <button class="btn-icon lg:hidden" :aria-label="t('nav.more')" @click="ui.drawer = true"><Icon name="menu" /></button>
                <div class="relative min-w-0 flex-1">
                    <Icon name="search" :size="18" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-slate-400" />
                    <input
                        ref="searchInput"
                        v-model="search"
                        type="search"
                        class="input h-12 pl-10 text-base"
                        :placeholder="t('pos.searchPlaceholder')"
                        autocomplete="off"
                        autocorrect="off"
                        spellcheck="false"
                        enterkeyhint="search"
                        @keydown="onSearchKeydown"
                    />
                </div>
                <button class="btn btn-secondary h-12 px-3" :title="t('pos.scanWithCamera')" @click="cameraOpen = true">
                    <Icon name="camera" /><span class="hidden sm:inline">{{ t('common.scan') }}</span>
                </button>
                <button class="btn btn-secondary relative h-12 px-3" :title="t('pos.held')" @click="heldOpen = true">
                    <Icon name="pause" />
                    <span v-if="cart.held.length" class="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-amber-500 px-1 text-[11px] font-bold text-white">{{ cart.held.length }}</span>
                </button>
                <RouterLink :to="{ name: 'return-new' }" class="btn btn-secondary h-12 px-3" :title="t('pos.returnBtn')">
                    <Icon name="undo" /><span class="hidden xl:inline">{{ t('pos.returnBtn') }}</span>
                </RouterLink>
                <SyncBadge compact class="hidden sm:block" />
            </div>

            <div class="flex gap-2 overflow-x-auto border-b border-slate-200 bg-white px-2 py-2 sm:px-3">
                <button class="chip" :class="{ 'chip-active': categoryId === null }" @click="categoryId = null">{{ t('pos.allCategories') }}</button>
                <button v-for="c in catalog.categories" :key="c.id" class="chip" :class="{ 'chip-active': categoryId === c.id }" @click="categoryId = categoryId === c.id ? null : c.id">
                    {{ c.name }}
                </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto p-2 pb-24 sm:p-3 lg:pb-3">
                <div v-if="!catalog.products.length" class="py-16 text-center text-sm text-slate-500">
                    <Icon name="box" :size="36" class="mx-auto mb-3 text-slate-300" />
                    {{ t('pos.noCatalog') }}
                    <div class="mt-3"><RouterLink to="/inventory/new" class="btn btn-primary btn-sm">{{ t('pos.addProduct') }}</RouterLink></div>
                </div>
                <p v-else-if="!results.length" class="py-16 text-center text-sm text-slate-500">{{ t('pos.noProducts') }}</p>
                <div v-else class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
                    <button
                        v-for="p in results"
                        :key="p.id"
                        class="group flex flex-col overflow-hidden rounded-xl border bg-white text-left shadow-sm transition active:scale-[0.98]"
                        :class="flashId === p.id ? 'border-brand-600 ring-2 ring-brand-600/40' : 'border-slate-200 hover:border-brand-500'"
                        @click="addProduct(p)"
                    >
                        <div class="relative aspect-[4/3] w-full bg-slate-100">
                            <img v-if="p.thumb" :src="p.thumb" :alt="p.title" loading="lazy" class="h-full w-full object-cover" />
                            <div v-else class="flex h-full w-full items-center justify-center text-2xl font-bold text-slate-300">{{ p.title.slice(0, 2).toUpperCase() }}</div>
                            <span
                                class="absolute top-1.5 right-1.5 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                :class="p.stock_qty <= 0 ? 'bg-red-600 text-white' : p.stock_qty <= p.low_stock_threshold ? 'bg-amber-400 text-amber-950' : 'bg-white/90 text-slate-700'"
                            >
                                {{ fmtQty(p.stock_qty, p.unit) }}
                            </span>
                            <span v-if="hasOffer(p)" class="absolute top-1.5 left-1.5 rounded-full bg-rose-600 px-2 py-0.5 text-[11px] font-bold text-white">
                                {{ offerLabel(p) }}
                            </span>
                        </div>
                        <div class="flex flex-1 flex-col p-2">
                            <span class="line-clamp-2 text-sm leading-snug font-medium text-slate-800">{{ p.title }}</span>
                            <span class="num mt-auto flex flex-wrap items-baseline gap-x-1.5 pt-1 text-sm font-bold" :class="hasOffer(p) ? 'text-rose-700' : 'text-brand-800'">
                                <span>{{ money(offerPrice(p)) }}<span v-if="p.unit !== 'pcs'" class="text-xs font-normal text-slate-500"> /{{ t(`common.units.${p.unit}`) }}</span></span>
                                <s v-if="hasOffer(p)" class="text-xs font-normal text-slate-400">{{ money(p.price) }}</s>
                            </span>
                        </div>
                    </button>
                </div>
            </div>
        </section>

        <!-- ============ Cart ============ -->
        <aside
            class="flex-col border-slate-200 bg-white lg:flex lg:w-[380px] lg:border-l xl:w-[420px]"
            :class="cartOpen ? 'fixed inset-0 z-40 flex' : 'hidden'"
        >
            <div class="flex items-center gap-1 border-b border-slate-200 px-3 py-2">
                <button class="btn-icon lg:hidden" @click="cartOpen = false"><Icon name="chevron-down" /></button>
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ t('pos.cart') }}</div>
                    <div class="text-xs text-slate-500">{{ t('pos.items', cart.lines.length) }}</div>
                </div>
                <button class="btn btn-ghost btn-sm" :class="{ 'text-brand-700': cart.state.customer_mobile || cart.state.customer_name }" @click="customerOpen = true">
                    <Icon name="user" :size="18" />
                    <span class="max-w-24 truncate">{{ cart.state.customer_name || cart.state.customer_mobile || t('pos.customer') }}</span>
                </button>
                <button class="btn-icon" :title="t('pos.hold')" :disabled="cart.isEmpty || !!exchange" @click="hold"><Icon name="pause" /></button>
                <button class="btn-icon text-red-600" :title="t('pos.clearCart')" :disabled="cart.isEmpty && !exchange" @click="clearCart"><Icon name="trash" /></button>
            </div>

            <div v-if="exchange" class="flex items-center gap-2 border-b border-sky-100 bg-sky-50 px-3 py-2 text-sm text-sky-900">
                <Icon name="swap" :size="18" />
                <span class="min-w-0 flex-1 truncate">{{ t('pos.exchangeFrom', { invoice: exchange.invoice_no }) }}</span>
                <span class="num font-semibold">{{ money(exchange.credit) }}</span>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <div v-if="cart.isEmpty && lastSale" class="m-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <div class="flex items-center gap-2 text-sm font-semibold text-emerald-800">
                        <Icon name="check" :size="18" />
                        {{ lastSale.offline ? t('pos.savedOffline') : t('pos.saleCompleted') }}
                    </div>
                    <div class="num mt-2 flex items-baseline justify-between">
                        <span class="font-mono text-sm">{{ lastSale.invoice_no || lastSale.temp_invoice_no }}</span>
                        <span class="text-lg font-bold">{{ money(lastSale.total) }}</span>
                    </div>
                    <div v-if="lastSale.change > 0" class="num mt-1 flex justify-between text-sm text-emerald-800">
                        <span>{{ t('pos.change') }}</span><span class="font-semibold">{{ money(lastSale.change) }}</span>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button class="btn btn-secondary btn-sm" @click="printInvoice(lastSale)"><Icon name="printer" :size="16" /> {{ t('common.reprint') }}</button>
                        <button v-if="lastReturn" class="btn btn-secondary btn-sm" @click="printReturn(lastReturn)"><Icon name="undo" :size="16" /> {{ t('returns.printSlip') }}</button>
                        <a class="btn btn-secondary btn-sm" :href="whatsappLink(lastSale, auth.shop)" target="_blank" rel="noopener"><Icon name="whatsapp" :size="16" /> WhatsApp</a>
                        <RouterLink v-if="lastSale.id" class="btn btn-ghost btn-sm" :to="`/sales/${lastSale.id}`">{{ t('returns.viewInvoice') }} <Icon name="chevron-right" :size="16" /></RouterLink>
                    </div>
                </div>

                <div v-if="cart.isEmpty" class="px-6 py-12 text-center">
                    <Icon name="scan" :size="40" class="mx-auto mb-3 text-slate-300" />
                    <div class="font-medium text-slate-600">{{ t('pos.emptyCart') }}</div>
                    <p class="mt-1 text-sm text-slate-400">{{ t('pos.emptyCartHint') }}</p>
                </div>

                <ul v-else>
                    <CartLine v-for="line in cart.lines" :key="line.key" :line="line" :calc="calcByKey[line.key] || {}" @edit-qty="qtyTarget = { line }" />
                </ul>
            </div>

            <div class="pb-safe-3 border-t border-slate-200 bg-slate-50 px-3 pt-2">
                <dl class="num space-y-1 text-sm">
                    <div class="flex justify-between text-slate-600">
                        <dt>{{ t('common.subtotal') }}</dt><dd>{{ money(cart.totals.subtotal) }}</dd>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                        <dt>
                            <button class="inline-flex min-h-8 items-center gap-1 rounded-md px-1 text-brand-700 underline decoration-dotted underline-offset-4" :disabled="cart.isEmpty" @click="discountOpen = true">
                                <Icon name="tag" :size="14" /> {{ t('pos.cartDiscount') }}
                                <span v-if="cart.state.discount_value > 0 && cart.state.discount_type === 'percent'">({{ cart.state.discount_value }}%)</span>
                            </button>
                        </dt>
                        <dd :class="cart.totals.discount ? 'text-emerald-700' : ''">−{{ money(cart.totals.discount) }}</dd>
                    </div>
                    <div v-if="cart.totals.tax > 0" class="flex justify-between text-slate-600">
                        <dt>{{ t('pos.tax') }}</dt><dd>{{ money(cart.totals.tax) }}</dd>
                    </div>
                    <div class="flex justify-between pt-1 text-lg font-bold text-slate-900">
                        <dt>{{ t('common.total') }}</dt><dd>{{ money(cart.totals.total) }}</dd>
                    </div>
                    <template v-if="exchange">
                        <div class="flex justify-between text-sky-800">
                            <dt>{{ t('pos.exchangeCredit') }}</dt><dd>−{{ money(exchange.credit) }}</dd>
                        </div>
                        <div class="flex justify-between font-semibold" :class="cart.amountDue < 0 ? 'text-emerald-700' : ''">
                            <dt>{{ cart.amountDue < 0 ? t('pos.customerGets') : t('pos.customerPays') }}</dt><dd>{{ money(Math.abs(cart.amountDue)) }}</dd>
                        </div>
                    </template>
                </dl>
                <button class="btn btn-primary btn-lg mt-3 w-full text-lg" :disabled="cart.isEmpty || busy" @click="openPay">
                    <Icon name="wallet" />
                    {{ t('pos.pay') }} · {{ money(Math.max(0, cart.amountDue)) }}
                </button>
                <div class="mt-2 flex flex-wrap items-center justify-center gap-x-3 text-xs text-slate-500">
                    <label class="flex min-h-8 items-center gap-2">
                        <input v-model="autoPrint" type="checkbox" class="accent-brand-700" /> {{ t('pos.autoPrint') }}
                    </label>
                    <PrinterStatus />
                </div>
            </div>
        </aside>

        <!-- Phone: sticky cart bar -->
        <div v-if="!cartOpen" class="pb-safe-2 fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white px-2 pt-2 lg:hidden">
            <div class="flex gap-2">
                <button class="flex min-h-14 flex-1 items-center gap-3 rounded-xl bg-slate-100 px-4 text-left" @click="cartOpen = true">
                    <span class="relative">
                        <Icon name="cart" :size="24" />
                        <span v-if="cart.lines.length" class="absolute -top-2 -right-2 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-700 px-1 text-[11px] font-bold text-white">{{ cart.lines.length }}</span>
                    </span>
                    <span class="num text-lg font-bold">{{ money(cart.totals.total) }}</span>
                </button>
                <button class="btn btn-primary min-h-14 px-6 text-base" :disabled="cart.isEmpty" @click="openPay">{{ t('pos.pay') }}</button>
            </div>
        </div>

        <!-- ============ Modals ============ -->
        <QtyPad
            v-if="qtyTarget"
            :unit="qtyTarget.product?.unit || qtyTarget.line?.unit"
            :title="qtyTarget.product?.title || qtyTarget.line?.title"
            :initial="qtyTarget.line?.qty || ''"
            :unit-price="qtyTarget.product ? offerPrice(qtyTarget.product) : qtyTarget.line?.unit_price"
            @apply="applyQty"
            @close="qtyTarget = null"
        />
        <PaymentModal
            v-if="payOpen"
            :due="cart.amountDue"
            :total="cart.totals.total"
            :credit="cart.exchangeCredit"
            :busy="busy"
            @complete="complete"
            @close="payOpen = false"
        />
        <CustomerModal v-if="customerOpen" @close="customerOpen = false" />
        <DiscountModal v-if="discountOpen" @close="discountOpen = false" />
        <HeldCartsModal v-if="heldOpen" @close="heldOpen = false" />
        <CameraScanner v-if="cameraOpen" continuous @detected="onCameraDetected" @close="cameraOpen = false" />

        <Modal v-if="notFound" size="sm" :title="t('pos.notFound')" @close="notFound = null">
            <p class="text-sm text-slate-600">{{ t('pos.notFoundCode', { code: notFound }) }}</p>
            <template #footer>
                <button class="btn btn-secondary" @click="notFound = null">{{ t('common.close') }}</button>
                <RouterLink v-if="sync.online" class="btn btn-primary" :to="{ name: 'product-new', query: { barcode: notFound } }">
                    <Icon name="plus" :size="18" /> {{ t('pos.addProduct') }}
                </RouterLink>
            </template>
        </Modal>
    </div>
</template>
