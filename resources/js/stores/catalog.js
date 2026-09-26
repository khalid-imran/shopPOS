import { defineStore } from 'pinia';
import { computed, ref, shallowRef, triggerRef } from 'vue';
import api from '@/api';
import db from '@/db';

const REFRESH_MS = 15 * 60 * 1000;

/**
 * The product catalogue cached in IndexedDB. The POS looks products up here
 * (scan-to-cart never waits for the network) and Inventory reads it offline.
 */
export const useCatalog = defineStore('catalog', () => {
    const products = shallowRef([]);
    const categories = ref([]);
    const brands = ref([]);
    const loaded = ref(false);
    const syncedAt = ref(null);
    const refreshing = ref(false);
    let timer = null;

    const byId = computed(() => new Map(products.value.map((p) => [p.id, p])));
    const byCode = computed(() => {
        const map = new Map();
        for (const p of products.value) {
            if (p.barcode) map.set(String(p.barcode).toLowerCase(), p);
            if (p.sku) map.set(String(p.sku).toLowerCase(), p);
        }
        return map;
    });
    const activeProducts = computed(() => products.value.filter((p) => p.status === 'active'));

    async function load() {
        if (loaded.value) return;
        const [items, meta] = await Promise.all([db.all('products'), db.meta('catalog_meta')]);
        products.value = items.sort((a, b) => a.title.localeCompare(b.title));
        categories.value = meta?.categories ?? [];
        brands.value = meta?.brands ?? [];
        syncedAt.value = (await db.meta('catalog_synced_at')) ?? null;
        loaded.value = true;
    }

    /** Pull changes since the last sync (or everything the first time). */
    async function refresh({ full = false } = {}) {
        if (refreshing.value || !navigator.onLine) return;
        refreshing.value = true;
        try {
            await load();
            const since = full ? null : syncedAt.value;
            const { data } = await api.get('/pos/catalog', { params: since ? { since } : {} });

            if (data.full) {
                await db.clear('products');
                await db.bulkPut('products', data.products);
                products.value = [...data.products].sort((a, b) => a.title.localeCompare(b.title));
            } else if (data.products.length) {
                const removed = data.products.filter((p) => p.deleted).map((p) => p.id);
                const changed = data.products.filter((p) => !p.deleted);
                await db.bulkDelete('products', removed);
                await db.bulkPut('products', changed);
                const map = new Map(products.value.map((p) => [p.id, p]));
                removed.forEach((id) => map.delete(id));
                changed.forEach((p) => map.set(p.id, p));
                products.value = [...map.values()].sort((a, b) => a.title.localeCompare(b.title));
            }

            categories.value = data.categories;
            brands.value = data.brands;
            syncedAt.value = data.server_time;
            await db.meta('catalog_meta', { categories: data.categories, brands: data.brands });
            await db.meta('catalog_synced_at', data.server_time);
        } finally {
            refreshing.value = false;
        }
    }

    function startAutoRefresh() {
        clearInterval(timer);
        timer = setInterval(() => refresh().catch(() => {}), REFRESH_MS);
    }

    function stopAutoRefresh() {
        clearInterval(timer);
    }

    function findByCode(code) {
        return byCode.value.get(String(code).trim().toLowerCase()) ?? null;
    }

    function search(term, { categoryId = null, activeOnly = true, limit = 60 } = {}) {
        const q = term.trim().toLowerCase();
        const list = activeOnly ? activeProducts.value : products.value;
        const out = [];
        for (const p of list) {
            if (categoryId && p.category_id !== categoryId) continue;
            if (q && !(p.title.toLowerCase().includes(q) || p.sku?.toLowerCase().startsWith(q) || p.barcode === term.trim())) continue;
            out.push(p);
            if (out.length >= limit) break;
        }
        return out;
    }

    /** Keep the local stock figure right after a sale / return made on this device. */
    async function applyStockDelta(productId, delta) {
        const p = byId.value.get(productId);
        if (!p) return;
        p.stock_qty = Math.round((Number(p.stock_qty) + delta) * 1000) / 1000;
        triggerRef(products);
        await db.put('products', { ...p });
    }

    /** Insert / replace one product locally (after an Inventory edit). */
    async function upsert(product) {
        const compact = {
            id: product.id,
            title: product.title,
            sku: product.sku,
            barcode: product.barcode,
            category_id: product.category_id,
            brand_id: product.brand_id,
            unit: product.unit,
            price: product.price,
            cost_price: product.cost_price,
            discount_type: product.discount_type ?? null,
            discount_value: product.discount_value ?? 0,
            discounted_price: product.discounted_price ?? product.price,
            stock_qty: product.stock_qty,
            low_stock_threshold: product.low_stock_threshold,
            tax_rate: product.effective_tax_rate ?? product.tax_rate ?? 0,
            status: product.status,
            sold_qty: product.sold_qty ?? 0,
            thumb: product.thumb ?? null,
            updated_at: product.updated_at,
        };
        await db.put('products', compact);
        const map = new Map(products.value.map((p) => [p.id, p]));
        map.set(compact.id, compact);
        products.value = [...map.values()].sort((a, b) => a.title.localeCompare(b.title));
    }

    async function remove(id) {
        await db.delete('products', id);
        products.value = products.value.filter((p) => p.id !== id);
    }

    function setTaxonomy(type, list) {
        if (type === 'categories') categories.value = list;
        else brands.value = list;
        db.meta('catalog_meta', JSON.parse(JSON.stringify({ categories: categories.value, brands: brands.value })));
    }

    return {
        products, categories, brands, loaded, syncedAt, refreshing, byId, activeProducts,
        load, refresh, startAutoRefresh, stopAutoRefresh, findByCode, search, applyStockDelta, upsert, remove, setTaxonomy,
    };
});
