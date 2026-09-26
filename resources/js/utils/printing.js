import { markRaw, reactive } from 'vue';
import { printNow, downloadPdf } from './print';
import { money, dateTime } from './format';
import { usesBluetooth } from '@/printing/bluetooth';
import { i18n } from '@/i18n';
import { useAuth } from '@/stores/auth';
import { useUi } from '@/stores/ui';

/**
 * What PrintHost (mounted once in App.vue, teleported into #print-root) renders.
 *   { type: 'invoice', sale }             → InvoiceReceipt
 *   { type: 'return', ret }               → ReturnSlip
 *   { type: 'component', component, props } → anything else (e.g. barcode label sheet)
 */
export const printJob = reactive({ current: null });

export async function printInvoice(sale, { paper = null } = {}) {
    if (usesBluetooth() && (await viaBluetooth((m, auth) => m.printInvoiceBluetooth(sale, auth.shop, auth.invoiceSettings)))) return;
    printJob.current = { type: 'invoice', sale, paper };
    await printNow(paper || currentPaper());
}

export async function printReturn(ret) {
    if (usesBluetooth() && (await viaBluetooth((m, auth) => m.printReturnBluetooth(ret, auth.shop, auth.invoiceSettings)))) return;
    printJob.current = { type: 'return', ret };
    await printNow(currentPaper());
}

/**
 * Direct ESC/POS printing to the paired Bluetooth printer. If the printer can't be
 * reached, say so and fall back to the browser print dialog so the sale still gets a receipt.
 */
async function viaBluetooth(run) {
    try {
        const receipts = await import('@/printing/receipts');
        await run(receipts, useAuth());
        return true;
    } catch (e) {
        console.warn('Bluetooth print failed', e);
        useUi().error(i18n.global.t('printer.failedFallback'));
        return false;
    }
}

export async function printComponent(component, props, paper = 'labels') {
    printJob.current = { type: 'component', component: markRaw(component), props };
    await printNow(paper);
}

export async function invoicePdf(sale) {
    printJob.current = { type: 'invoice', sale, paper: 'A4' };
    await downloadPdf(`${sale.invoice_no || sale.temp_invoice_no}.pdf`, 'A4');
}

let paperResolver = () => '80mm';
export function setPaperResolver(fn) {
    paperResolver = fn;
}
function currentPaper() {
    return paperResolver();
}

/** Plain-text invoice summary for WhatsApp / SMS sharing. */
export function invoiceText(sale, shop) {
    const lines = [
        shop?.name,
        `Invoice ${sale.invoice_no || sale.temp_invoice_no} · ${dateTime(sale.sold_at)}`,
        '',
        ...(sale.items || []).map((i) => `${i.title_snapshot || i.title} × ${Number(i.qty)} = ${money(i.line_total)}`),
        '',
        sale.discount > 0 ? `Discount: -${money(sale.discount)}` : null,
        `Total: ${money(sale.total)}`,
        shop?.phone ? `Call: ${shop.phone}` : null,
    ];
    return lines.filter((l) => l !== null && l !== undefined).join('\n');
}

export function whatsappLink(sale, shop) {
    const mobile = (sale.customer_mobile || '').replace(/\D/g, '');
    const number = mobile ? (mobile.startsWith('880') ? mobile : `88${mobile}`) : '';
    return `https://wa.me/${number}?text=${encodeURIComponent(invoiceText(sale, shop))}`;
}

export function smsLink(sale, shop) {
    const mobile = (sale.customer_mobile || '').replace(/[^\d+]/g, '');
    return `sms:${mobile}?body=${encodeURIComponent(invoiceText(sale, shop))}`;
}
