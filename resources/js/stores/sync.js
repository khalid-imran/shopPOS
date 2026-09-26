import { defineStore } from 'pinia';
import { computed, ref, toRaw } from 'vue';
import api, { errorMessage, isNetworkError } from '@/api';
import db from '@/db';
import { useAuth } from './auth';

/**
 * Offline queue ("outbox") for sales and returns. Each item carries a
 * client-generated UUID, so re-sending after a flaky connection never creates
 * duplicates — the server returns the already-saved record instead.
 */
export const useSync = defineStore('sync', () => {
    const online = ref(navigator.onLine);
    const items = ref([]);
    const syncing = ref(false);
    const lastSyncAt = ref(null);
    let interval = null;

    const shopItems = computed(() => {
        const shopId = useAuth().shop?.id;
        return items.value.filter((i) => i.shop_id === shopId);
    });
    const pending = computed(() => shopItems.value.filter((i) => i.status !== 'failed'));
    const failed = computed(() => shopItems.value.filter((i) => i.status === 'failed'));
    const pendingSales = computed(() => pending.value.filter((i) => i.type === 'sale').length);

    async function load() {
        items.value = (await db.all('outbox')).sort((a, b) => a.created_at.localeCompare(b.created_at));
    }

    async function enqueue(type, payload) {
        const item = {
            client_uuid: payload.client_uuid,
            type,
            shop_id: useAuth().shop?.id,
            payload: JSON.parse(JSON.stringify(payload)),
            created_at: new Date().toISOString(),
            status: 'pending',
            error: null,
            attempts: 0,
        };
        await db.put('outbox', item);
        items.value = [...items.value.filter((i) => i.client_uuid !== item.client_uuid), item];
        registerBackgroundSync();
        return item;
    }

    async function update(item, patch) {
        // Plain clone: IndexedDB cannot store Vue reactive proxies.
        const next = JSON.parse(JSON.stringify({ ...toRaw(item), ...patch }));
        await db.put('outbox', next);
        items.value = items.value.map((i) => (i.client_uuid === item.client_uuid ? next : i));
    }

    async function remove(clientUuid) {
        await db.delete('outbox', clientUuid);
        items.value = items.value.filter((i) => i.client_uuid !== clientUuid);
    }

    /** Send queued items in order. Stops at the first connection problem. */
    async function flush({ includeFailed = false } = {}) {
        if (syncing.value || !navigator.onLine || !useAuth().isLoggedIn) return;
        syncing.value = true;
        try {
            const queue = shopItems.value.filter((i) => includeFailed || i.status !== 'failed');
            for (const item of queue) {
                try {
                    const url = item.type === 'sale' ? '/sales' : '/returns';
                    const { data } = await api.post(url, item.payload, { timeout: 15000 });
                    await onSynced(item, data);
                    await remove(item.client_uuid);
                } catch (e) {
                    if (isNetworkError(e) || !e.response || e.response.status >= 500 || e.response.status === 419) {
                        await update(item, { attempts: item.attempts + 1, error: errorMessage(e) });
                        break; // try again later
                    }
                    if (e.response.status === 401 || e.response.status === 403) break;
                    // Validation problem: keep it, flag it for the owner, move on.
                    await update(item, { status: 'failed', attempts: item.attempts + 1, error: errorMessage(e) });
                }
            }
            lastSyncAt.value = new Date().toISOString();
        } finally {
            syncing.value = false;
        }
    }

    /** Replace the local offline invoice with the server's copy (final invoice number). */
    async function onSynced(item, data) {
        if (item.type === 'sale') {
            await db.put('invoices', { ...data, key: item.client_uuid, synced: true });
        } else {
            const key = `return:${item.client_uuid}`;
            const local = await db.get('invoices', key);
            if (local) await db.delete('invoices', key);
            if (data.sale?.id) {
                // Refresh the cached original invoice so returnable quantities are right.
                try {
                    const { data: sale } = await api.get(`/sales/${data.sale.id}`);
                    await db.put('invoices', { ...sale, key: sale.client_uuid, synced: true });
                } catch {
                    /* not critical */
                }
            }
        }
    }

    async function retry(item) {
        await update(item, { status: 'pending', error: null });
        return flush();
    }

    function registerBackgroundSync() {
        navigator.serviceWorker?.ready
            .then((reg) => reg.sync?.register('sync-outbox'))
            .catch(() => {});
    }

    function start() {
        window.addEventListener('online', () => {
            online.value = true;
            flush();
        });
        window.addEventListener('offline', () => {
            online.value = false;
        });
        navigator.serviceWorker?.addEventListener('message', (e) => {
            if (e.data?.type === 'SYNC_OUTBOX') flush();
        });
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') flush();
        });
        clearInterval(interval);
        interval = setInterval(() => {
            if (pending.value.length) flush();
        }, 30000);
        flush();
    }

    return { online, items, pending, failed, pendingSales, syncing, lastSyncAt, load, enqueue, flush, retry, remove, start };
});
