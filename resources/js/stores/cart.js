import { defineStore } from 'pinia';
import { computed, ref, watch } from 'vue';
import db from '@/db';
import { calculate } from '@/utils/calc';
import { storage, uuid } from '@/utils/device';
import { hasOffer, offerLineDiscount } from '@/utils/discount';

function emptyState() {
    return {
        lines: [],
        discount_type: 'fixed',
        discount_value: 0, // paisa when fixed, percent when percent
        customer_name: '',
        customer_mobile: '',
        exchange: null, // { return_payload, credit, invoice_no } when this cart is an exchange
    };
}

/** The POS cart. Survives a page reload (localStorage) and can be parked (IndexedDB). */
export const useCart = defineStore('cart', () => {
    const saved = storage.get('sk_cart');
    const state = ref(saved?.lines ? saved : emptyState());
    const held = ref([]);

    watch(state, (v) => storage.set('sk_cart', v), { deep: true });

    const lines = computed(() => state.value.lines);
    const totals = computed(() => calculate(
        state.value.lines.map((l) => ({
            qty: l.qty,
            unit_price: l.unit_price,
            discount_type: l.discount_value > 0 ? l.discount_type : null,
            discount_value: l.discount_value,
            tax_rate: l.tax_rate,
        })),
        state.value.discount_value > 0 ? state.value.discount_type : null,
        state.value.discount_value,
    ));
    const itemCount = computed(() => state.value.lines.reduce((s, l) => s + (l.unit === 'kg' || l.unit === 'litre' ? 1 : Number(l.qty)), 0));
    const isEmpty = computed(() => state.value.lines.length === 0);
    const exchangeCredit = computed(() => state.value.exchange?.credit ?? 0);
    /** What the customer still has to pay after any exchange credit (negative = we owe them). */
    const amountDue = computed(() => totals.value.total - exchangeCredit.value);

    function add(product, qty = 1) {
        // Scanning the same product again adds to its line — unless the owner hand-edited that line's discount.
        const existing = state.value.lines.find((l) => l.product_id === product.id && !l.discount_manual);
        if (existing) {
            existing.qty = Math.round((Number(existing.qty) + qty) * 1000) / 1000;
            applyOffer(existing);
            moveToTop(existing);
            return existing;
        }
        const line = {
            key: uuid(),
            product_id: product.id,
            title: product.title,
            unit: product.unit,
            unit_price: product.price,
            tax_rate: Number(product.tax_rate || 0),
            stock_qty: Number(product.stock_qty),
            thumb: product.thumb ?? null,
            qty,
            discount_type: 'fixed',
            discount_value: 0,
            // The product's standing offer (from Inventory), applied as this line's discount.
            offer: hasOffer(product) ? { type: product.discount_type, value: Number(product.discount_value) } : null,
            discount_manual: false,
        };
        applyOffer(line);
        state.value.lines.unshift(line);
        return line;
    }

    /** Keep an automatic offer in step with the quantity (a ৳ offer is per unit). */
    function applyOffer(line) {
        if (!line.offer || line.discount_manual) return;
        Object.assign(line, offerLineDiscount(line.offer, line.qty));
    }

    function moveToTop(line) {
        const i = state.value.lines.indexOf(line);
        if (i > 0) {
            state.value.lines.splice(i, 1);
            state.value.lines.unshift(line);
        }
    }

    function setQty(key, qty) {
        const line = state.value.lines.find((l) => l.key === key);
        if (!line) return;
        const q = Math.round(Number(qty) * 1000) / 1000;
        if (!(q > 0)) remove(key);
        else {
            line.qty = q;
            applyOffer(line);
        }
    }

    function remove(key) {
        state.value.lines = state.value.lines.filter((l) => l.key !== key);
    }

    function setLineDiscount(key, type, value) {
        const line = state.value.lines.find((l) => l.key === key);
        if (line) {
            line.discount_type = type;
            line.discount_value = Number(value) || 0;
            line.discount_manual = true; // the owner's choice now wins over the product offer
        }
    }

    function setDiscount(type, value) {
        state.value.discount_type = type;
        state.value.discount_value = Number(value) || 0;
    }

    function setCustomer(name, mobile) {
        state.value.customer_name = name;
        state.value.customer_mobile = mobile;
    }

    function startExchange(exchange) {
        clear();
        state.value.exchange = exchange;
        state.value.customer_name = exchange.customer_name || '';
        state.value.customer_mobile = exchange.customer_mobile || '';
    }

    function clear() {
        state.value = emptyState();
    }

    /** Snapshot for the sale payload. */
    function payloadItems() {
        return state.value.lines.map((l) => ({
            product_id: l.product_id,
            qty: l.qty,
            unit_price: l.unit_price,
            tax_rate: l.tax_rate,
            discount_type: l.discount_value > 0 ? l.discount_type : null,
            discount_value: l.discount_value,
        }));
    }

    async function loadHeld() {
        held.value = (await db.all('held_carts')).sort((a, b) => b.held_at.localeCompare(a.held_at));
    }

    async function hold(label = '') {
        if (isEmpty.value || state.value.exchange) return;
        const entry = { id: uuid(), label, held_at: new Date().toISOString(), total: totals.value.total, cart: JSON.parse(JSON.stringify(state.value)) };
        await db.put('held_carts', entry);
        clear();
        await loadHeld();
    }

    async function resume(id) {
        const entry = await db.get('held_carts', id);
        if (!entry) return;
        if (!isEmpty.value) await hold();
        state.value = entry.cart;
        await db.delete('held_carts', id);
        await loadHeld();
    }

    async function discardHeld(id) {
        await db.delete('held_carts', id);
        await loadHeld();
    }

    return {
        state, lines, totals, itemCount, isEmpty, held, exchangeCredit, amountDue,
        add, setQty, remove, setLineDiscount, setDiscount, setCustomer, startExchange, clear, payloadItems,
        loadHeld, hold, resume, discardHeld,
    };
});
