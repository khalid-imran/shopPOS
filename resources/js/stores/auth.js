import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import api, { ensureCsrf, isNetworkError } from '@/api';
import db from '@/db';
import { setLocale } from '@/i18n';
import { storage } from '@/utils/device';

/**
 * The signed-in owner, their shop and invoice settings. A copy is kept in
 * localStorage so the app can start (and keep selling) with no connection.
 */
export const useAuth = defineStore('auth', () => {
    const cached = storage.get('sk_session');
    const user = ref(cached?.user ?? null);
    const shop = ref(cached?.shop ?? null);
    const invoiceSettings = ref(cached?.invoice_settings ?? null);
    const ready = ref(false);

    const isLoggedIn = computed(() => !!user.value);

    function persist() {
        storage.set('sk_session', { user: user.value, shop: shop.value, invoice_settings: invoiceSettings.value });
    }

    async function apply(data) {
        const previousShop = await db.meta('shop_id');
        if (previousShop && previousShop !== data.shop.id) {
            // A different shop signed in on this device: drop the other shop's cached data
            // (queued sales are kept — they are tagged with their shop and sync when it signs in again).
            await Promise.all(['products', 'invoices', 'held_carts'].map((s) => db.clear(s)));
            await db.meta('catalog_synced_at', null);
            await db.meta('dashboard_cache', null);
        }
        await db.meta('shop_id', data.shop.id);

        user.value = data.user;
        shop.value = data.shop;
        invoiceSettings.value = data.invoice_settings;
        if (data.user?.locale) setLocale(data.user.locale);
        persist();
    }

    /** Called once at startup. Works offline using the cached session. */
    async function init() {
        try {
            const { data } = await api.get('/me', { skipAuthRedirect: true });
            await apply(data);
        } catch (e) {
            if (!isNetworkError(e) && [401, 403, 419].includes(e.response?.status)) {
                clear();
            }
            // Network error: keep the cached session so the POS works offline.
        } finally {
            ready.value = true;
        }
    }

    async function login(credentials) {
        await ensureCsrf(true);
        const { data } = await api.post('/login', credentials, { skipAuthRedirect: true });
        await ensureCsrf(true); // session was regenerated
        await apply(data);
    }

    async function logout() {
        try {
            await api.post('/logout', {}, { skipAuthRedirect: true });
        } catch {
            /* offline: still clear locally */
        }
        clear();
    }

    function clear() {
        user.value = null;
        shop.value = null;
        invoiceSettings.value = null;
        storage.remove('sk_session');
    }

    function setShop(data) {
        shop.value = { ...shop.value, ...data };
        persist();
    }

    function setInvoiceSettings(data) {
        invoiceSettings.value = { ...invoiceSettings.value, ...data };
        persist();
    }

    function setUser(data) {
        user.value = { ...user.value, ...data };
        persist();
    }

    return { user, shop, invoiceSettings, ready, isLoggedIn, init, login, logout, clear, setShop, setInvoiceSettings, setUser };
});
