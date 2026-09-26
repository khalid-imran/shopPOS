import { openDB } from 'idb';

/**
 * IndexedDB on the device:
 *  - products:   catalogue cache for the POS (scan lookups never hit the network)
 *  - outbox:     sales / returns made offline, waiting to sync (keyed by client_uuid)
 *  - invoices:   recent invoices (server + offline) so reprints and returns work offline
 *  - held_carts: parked carts
 *  - meta:       misc key/value (last catalogue sync, cached dashboard, shop id …)
 */
const dbPromise = openDB('shopkeeper', 1, {
    upgrade(db) {
        const products = db.createObjectStore('products', { keyPath: 'id' });
        products.createIndex('barcode', 'barcode');
        products.createIndex('sku', 'sku');

        const outbox = db.createObjectStore('outbox', { keyPath: 'client_uuid' });
        outbox.createIndex('created_at', 'created_at');

        const invoices = db.createObjectStore('invoices', { keyPath: 'key' });
        invoices.createIndex('invoice_no', 'invoice_no');
        invoices.createIndex('temp_invoice_no', 'temp_invoice_no');
        invoices.createIndex('customer_mobile', 'customer_mobile');
        invoices.createIndex('sold_at', 'sold_at');

        db.createObjectStore('held_carts', { keyPath: 'id' });
        db.createObjectStore('meta');
    },
});

export const db = {
    async all(store) {
        return (await dbPromise).getAll(store);
    },
    async get(store, key) {
        return (await dbPromise).get(store, key);
    },
    async put(store, value, key) {
        return (await dbPromise).put(store, value, key);
    },
    async delete(store, key) {
        return (await dbPromise).delete(store, key);
    },
    async clear(store) {
        return (await dbPromise).clear(store);
    },
    async count(store) {
        return (await dbPromise).count(store);
    },
    async getByIndex(store, index, value) {
        return (await dbPromise).getFromIndex(store, index, value);
    },
    async allByIndex(store, index, value) {
        return (await dbPromise).getAllFromIndex(store, index, value);
    },
    async bulkPut(store, values) {
        const tx = (await dbPromise).transaction(store, 'readwrite');
        await Promise.all([...values.map((v) => tx.store.put(v)), tx.done]);
    },
    async bulkDelete(store, keys) {
        const tx = (await dbPromise).transaction(store, 'readwrite');
        await Promise.all([...keys.map((k) => tx.store.delete(k)), tx.done]);
    },
    async meta(key, value) {
        const d = await dbPromise;
        if (value === undefined) return d.get('meta', key);
        return d.put('meta', value, key);
    },
    async wipe() {
        const d = await dbPromise;
        await Promise.all(['products', 'outbox', 'invoices', 'held_carts', 'meta'].map((s) => d.clear(s)));
    },
};

export default db;
