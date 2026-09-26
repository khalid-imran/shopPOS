import api, { isNetworkError } from '@/api';
import { calculate } from '@/utils/calc';
import { deviceId, nextTempInvoiceNo, uuid } from '@/utils/device';
import { saveInvoice } from './invoices';
import { useCart } from '@/stores/cart';
import { useCatalog } from '@/stores/catalog';
import { useSync } from '@/stores/sync';

/**
 * Complete the current cart as a sale.
 *  - Online: POST /api/sales (one server transaction: invoice, payments, stock).
 *  - Offline, or the request fails for lack of connection: the sale is saved on
 *    the device with a temporary number and queued; the SAME client_uuid is
 *    reused so a request that actually reached the server is never duplicated.
 *
 * @param {{payments: Array<{method, amount, txn_ref?}>, tendered: number}} payment
 * @returns {Promise<{sale: object, offline: boolean, ret?: object}>}
 */
export async function checkout(payment) {
    const cart = useCart();
    const catalog = useCatalog();
    const sync = useSync();

    const state = cart.state;
    const payload = {
        client_uuid: uuid(),
        device_id: deviceId(),
        sold_at: new Date().toISOString(),
        customer_name: state.customer_name || null,
        customer_mobile: state.customer_mobile || null,
        discount_type: state.discount_value > 0 ? state.discount_type : null,
        discount_value: state.discount_value > 0 ? state.discount_value : 0,
        items: cart.payloadItems(),
        payments: payment.payments,
        tendered: payment.tendered,
    };

    const lines = cart.lines.map((l) => ({ ...l }));
    let result;

    if (state.exchange) {
        // Exchange = return + new sale in one server transaction (online only).
        const { data } = await api.post('/returns', {
            ...state.exchange.return_payload,
            refund_method: 'exchange',
            exchange_sale: payload,
        });
        const sale = data.exchange_sale;
        await saveInvoice(sale);
        result = { sale, offline: false, ret: data };
    } else if (navigator.onLine) {
        try {
            const { data } = await api.post('/sales', payload, { timeout: 10000 });
            await saveInvoice(data);
            result = { sale: data, offline: false };
        } catch (e) {
            if (!isNetworkError(e)) throw e;
            result = await saveOffline(payload, lines, sync);
        }
    } else {
        result = await saveOffline(payload, lines, sync);
    }

    // Keep the local stock figures right straight away (the catalogue refresh confirms later).
    for (const line of lines) {
        await catalog.applyStockDelta(line.product_id, -Number(line.qty));
    }
    if (result.ret) {
        for (const item of result.ret.items || []) {
            if (item.resellable && item.product_id) await catalog.applyStockDelta(item.product_id, Number(item.qty));
        }
    }

    cart.clear();
    if (!result.offline) catalog.refresh().catch(() => {});
    return result;
}

async function saveOffline(payload, lines, sync) {
    const offlinePayload = { ...payload, offline: true, temp_invoice_no: nextTempInvoiceNo() };
    await sync.enqueue('sale', offlinePayload);
    const sale = localSale(offlinePayload, lines);
    await saveInvoice(sale);
    return { sale, offline: true };
}

/** Build a receipt-ready sale object on the device, mirroring the server's shape. */
export function localSale(payload, lines) {
    const calc = calculate(payload.items, payload.discount_type, payload.discount_value);
    const cashApplied = payload.payments.filter((p) => p.method === 'cash').reduce((s, p) => s + p.amount, 0);
    const tendered = Math.max(payload.tendered || 0, cashApplied);

    return {
        id: null,
        offline: true,
        synced: false,
        client_uuid: payload.client_uuid,
        invoice_no: null,
        temp_invoice_no: payload.temp_invoice_no,
        device_id: payload.device_id,
        customer_name: payload.customer_name,
        customer_mobile: payload.customer_mobile,
        subtotal: calc.subtotal,
        discount_type: payload.discount_type,
        discount_value: payload.discount_value,
        discount: calc.discount,
        tax: calc.tax,
        total: calc.total,
        tendered,
        change: tendered - cashApplied,
        refunded_total: 0,
        status: 'completed',
        sold_at: payload.sold_at,
        payments: payload.payments.filter((p) => p.amount > 0),
        items: lines.map((l, i) => ({
            key: l.key,
            product_id: l.product_id,
            title_snapshot: l.title,
            unit: l.unit,
            qty: Number(l.qty),
            unit_price: l.unit_price,
            discount: calc.lines[i].discount,
            line_total: calc.lines[i].line_total,
            cart_discount_share: calc.lines[i].cart_discount_share,
            tax_rate: l.tax_rate,
            tax: calc.lines[i].tax,
            net_total: calc.lines[i].net_total,
            returned_qty: 0,
            refunded_amount: 0,
            returnable_qty: Number(l.qty),
        })),
        returns: [],
    };
}
