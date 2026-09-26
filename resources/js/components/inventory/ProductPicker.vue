<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api from '@/api';
import Icon from '@/components/Icon.vue';
import CameraScanner from '@/components/CameraScanner.vue';
import ProductThumb from './ProductThumb.vue';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { money, qty as fmtQty } from '@/utils/format';
import { beepError, beepOk } from '@/utils/feedback';

/**
 * Search-or-scan box that picks products from the local catalogue (works
 * offline). A hardware scanner types the code + Enter; the camera button
 * uses CameraScanner. Emits `pick(product)` with a catalogue-shaped product.
 */
defineProps({
    placeholder: { type: String, default: '' },
    autofocus: Boolean,
});
const emit = defineEmits(['pick']);

const { t } = useI18n();
const catalog = useCatalog();
const sync = useSync();
const ui = useUi();

const term = ref('');
const open = ref(false);
const highlighted = ref(0);
const scanning = ref(false);
const looking = ref(false);
const input = ref(null);

const results = computed(() => (term.value.trim() ? catalog.search(term.value, { activeOnly: false, limit: 8 }) : []));

function pick(product) {
    emit('pick', product);
    beepOk();
    term.value = '';
    open.value = false;
    highlighted.value = 0;
    input.value?.focus();
}

async function resolveCode(code) {
    const clean = String(code).trim();
    if (!clean) return;
    const local = catalog.findByCode(clean);
    if (local) return pick(local);
    if (sync.online) {
        looking.value = true;
        try {
            const { data } = await api.get('/products/lookup', { params: { code: clean } });
            return pick(data);
        } catch {
            /* not found — fall through */
        } finally {
            looking.value = false;
        }
    }
    beepError();
    ui.error(t('inventory.notFoundCode', { code: clean }));
}

function onEnter() {
    const q = term.value.trim();
    if (!q) return;
    const exact = catalog.findByCode(q);
    if (exact) return pick(exact);
    if (results.value.length && open.value) return pick(results.value[Math.min(highlighted.value, results.value.length - 1)]);
    resolveCode(q);
}

function move(delta) {
    if (!results.value.length) return;
    open.value = true;
    highlighted.value = (highlighted.value + delta + results.value.length) % results.value.length;
}

function onBlur() {
    setTimeout(() => (open.value = false), 150);
}
</script>

<template>
    <div class="relative">
        <div class="flex gap-2">
            <div class="relative flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400"><Icon name="search" :size="18" /></span>
                <input
                    ref="input"
                    v-model="term"
                    type="search"
                    class="input pl-10"
                    :placeholder="placeholder || t('inventory.addProductsToList')"
                    :autofocus="autofocus"
                    autocomplete="off"
                    enterkeyhint="search"
                    @input="open = true; highlighted = 0"
                    @focus="open = true"
                    @blur="onBlur"
                    @keydown.enter.prevent="onEnter"
                    @keydown.down.prevent="move(1)"
                    @keydown.up.prevent="move(-1)"
                    @keydown.esc="open = false"
                />
                <span v-if="looking" class="absolute inset-y-0 right-3 flex items-center text-xs text-slate-400">…</span>
            </div>
            <button type="button" class="btn btn-secondary px-3" :aria-label="t('common.scanBarcode')" @click="scanning = true">
                <Icon name="camera" />
            </button>
        </div>

        <ul
            v-if="open && results.length"
            class="absolute inset-x-0 top-full z-30 mt-1 max-h-80 overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg"
            role="listbox"
        >
            <li v-for="(p, i) in results" :key="p.id">
                <button
                    type="button"
                    class="flex min-h-12 w-full items-center gap-3 px-3 py-2 text-left hover:bg-slate-50"
                    :class="{ 'bg-brand-50': i === highlighted }"
                    @mousedown.prevent="pick(p)"
                >
                    <ProductThumb :src="p.thumb" size="sm" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium text-slate-800">{{ p.title }}</span>
                        <span class="block truncate text-xs text-slate-500">{{ p.sku }}<template v-if="p.barcode"> · {{ p.barcode }}</template></span>
                    </span>
                    <span class="num text-right text-xs text-slate-500">
                        <span class="block font-medium text-slate-700">{{ money(p.price) }}</span>
                        {{ fmtQty(p.stock_qty, p.unit) }}
                    </span>
                </button>
            </li>
        </ul>

        <CameraScanner v-if="scanning" @detected="resolveCode" @close="scanning = false" />
    </div>
</template>
