import api from '@/api';
import db from '@/db';

/**
 * Invoices cached on this device (IndexedDB "invoices" store).
 * Each record is the server sale shape (see SaleController::present) plus:
 *   key:     client_uuid (primary key)
 *   synced:  true once the server has it (then id / invoice_no are real)
 *   offline: true for a sale made offline that has not synced yet
 *            (id = null, invoice_no = null, temp_invoice_no = 'OFF-XXXX-0001')
 */
export async function saveInvoice(sale) {
    const record = { ...JSON.parse(JSON.stringify(sale)), key: sale.client_uuid, synced: !!sale.id };
    await db.put('invoices', record);
    return record;
}

export async function localInvoice(key) {
    return db.get('invoices', key);
}

/** Unsynced offline invoices, newest first. */
export async function offlineInvoices() {
    const all = await db.all('invoices');
    return all.filter((i) => i.offline && !i.synced).sort((a, b) => b.sold_at.localeCompare(a.sold_at));
}

/** Find a cached invoice by scanned/typed code: invoice no, temp no, client uuid, or customer mobile. */
export async function findLocal(code) {
    const c = String(code).trim();
    if (!c) return null;
    return (await db.getByIndex('invoices', 'invoice_no', c))
        || (await db.getByIndex('invoices', 'temp_invoice_no', c))
        || (await db.get('invoices', c))
        || null;
}

export async function findLocalByMobile(mobile) {
    const list = await db.allByIndex('invoices', 'customer_mobile', String(mobile).trim());
    return list.sort((a, b) => b.sold_at.localeCompare(a.sold_at));
}

/** Pull the latest ~300 invoices so reprints and returns keep working offline. */
export async function cacheRecentInvoices() {
    if (!navigator.onLine) return;
    try {
        const { data } = await api.get('/sales/recent');
        const records = data.map((s) => ({ ...s, key: s.client_uuid, synced: true }));
        await db.bulkPut('invoices', records);
        await pruneInvoices();
    } catch {
        /* best effort */
    }
}

async function pruneInvoices(keep = 600) {
    const all = await db.all('invoices');
    if (all.length <= keep) return;
    const removable = all.filter((i) => i.synced).sort((a, b) => a.sold_at.localeCompare(b.sold_at)).slice(0, all.length - keep);
    await db.bulkDelete('invoices', removable.map((i) => i.key));
}
