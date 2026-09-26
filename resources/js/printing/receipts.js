import { i18n } from '@/i18n';
import { settle } from '@/utils/print';
import { printJob } from '@/utils/printing';
import { EscPos, isPrintableAscii } from './escpos';
import { DOTS, canvasToBitmap, imageBitmap, qrBitmap } from './bitmap';
import { printerSettings, sendToPrinter } from './bluetooth';

/**
 * Builds receipts for the Bluetooth printer in one of two ways:
 *  - text:  native ESC/POS text (fast, crisp) + raster QR / logo. English + ASCII only.
 *  - image: the on-screen receipt (InvoiceReceipt / ReturnSlip) rendered to a bitmap —
 *           handles Bangla and the ৳ sign, which most printers' code pages lack.
 * "auto" picks text when everything on the slip is plain ASCII and the UI is English.
 */

const COLUMNS = { '58mm': 32, '80mm': 48 };
const en = (key, params) => i18n.global.t(key, params ?? {}, { locale: 'en' });

const amount = (paisa) => new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format((paisa || 0) / 100);
const qtyText = (q, unit) => `${Number(q).toLocaleString('en-US', { maximumFractionDigits: 3 })}${unit && unit !== 'pcs' ? ' ' + unit : ''}`;
const when = (iso) => new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Dhaka', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
}).format(new Date(iso));

function pickMode(texts) {
    if (printerSettings.mode !== 'auto') return printerSettings.mode;
    if (i18n.global.locale.value !== 'en') return 'image';
    return texts.every((t) => isPrintableAscii(t)) ? 'text' : 'image';
}

function header(p, shop, settings) {
    p.align('center');
    if (shop.name) p.bold(true).size(1, 2).wrapped(shop.name, p.columns).size(1, 1).bold(false);
    if (settings.show_address && shop.address) p.wrapped(shop.address);
    if (settings.show_phone && shop.phone) p.line(`${en('pos.receipt.phone')}: ${shop.phone}`);
}

async function logo(p, shop, settings, dots) {
    if (!settings.show_logo || !shop.logo_url) return;
    try {
        p.align('left').raster(await imageBitmap(shop.logo_url, dots)).line('');
    } catch {
        /* logo not cached / failed to load: skip it */
    }
}

function finish(p) {
    p.feed(3);
    if (printerSettings.cut) p.cut();
    return p.encode();
}

async function invoiceText(sale, shop, settings, width) {
    const dots = DOTS[width];
    const p = new EscPos({ columns: COLUMNS[width] }).init();
    await logo(p, shop, settings, dots);
    header(p, shop, settings);
    if (settings.header_text) p.wrapped(settings.header_text);
    p.align('left').rule();

    const number = sale.invoice_no || sale.temp_invoice_no;
    p.pair(en('pos.receipt.invoice'), number);
    p.pair(en('common.date'), when(sale.sold_at));
    if (!sale.invoice_no) {
        const device = (sale.device_id || '').replace(/-/g, '').slice(0, 4).toUpperCase();
        p.wrapped(en('pos.receipt.provisional', { device }));
    }
    if (sale.customer_name || sale.customer_mobile) {
        p.pair(en('pos.receipt.customer'), [sale.customer_name, sale.customer_mobile].filter(Boolean).join(' - '));
    }
    p.rule();

    for (const item of sale.items || []) {
        p.pair(item.title_snapshot || item.title, amount(item.line_total));
        p.line(`  ${qtyText(item.qty, item.unit)} x ${amount(item.unit_price)}`);
        if (item.discount > 0) p.line(`  ${en('common.discount')} -${amount(item.discount)}`);
    }
    p.rule();

    p.pair(en('common.subtotal'), amount(sale.subtotal));
    if (sale.discount > 0) p.pair(en('common.discount'), `-${amount(sale.discount)}`);
    if (settings.show_tax && sale.tax > 0) p.pair(en('common.tax'), amount(sale.tax));
    p.bold(true).size(1, 2).pair(en('pos.receipt.grandTotal'), `Tk ${amount(sale.total)}`).size(1, 1).bold(false);
    p.rule();

    const payments = (sale.payments || []).filter((x) => x.amount > 0);
    for (const pay of payments) {
        p.pair(en(`common.methods.${pay.method}`) + (pay.txn_ref ? ` (${pay.txn_ref})` : ''), amount(pay.amount));
    }
    if (sale.tendered > 0) {
        const nonCash = payments.filter((x) => x.method !== 'cash').reduce((s, x) => s + x.amount, 0);
        p.pair(en('pos.receipt.paid'), amount(sale.tendered + nonCash));
    }
    if (sale.change > 0) p.bold(true).pair(en('pos.receipt.change'), amount(sale.change)).bold(false);

    if (settings.show_qr && number) {
        p.line('').raster(qrBitmap(number, dots, width === '58mm' ? 5 : 6));
    }
    p.align('center');
    if (settings.footer_text) p.wrapped(settings.footer_text);
    p.line(en('pos.receipt.thanks'));
    return finish(p);
}

async function returnText(ret, shop, settings, width) {
    const p = new EscPos({ columns: COLUMNS[width] }).init();
    header(p, shop, settings);
    p.bold(true).line(en('returns.slipTitle')).bold(false);
    p.align('left').rule();
    p.pair(en('returns.returnNo'), ret.return_no || ret.temp_return_no);
    p.pair(en('returns.originalInvoice'), ret.sale?.invoice_no || '');
    p.pair(en('common.date'), when(ret.returned_at));
    if (!ret.return_no) p.wrapped(en('returns.provisional'));
    p.rule();
    for (const item of ret.items || []) {
        p.pair(item.title, amount(item.amount));
        p.wrapped(`  ${qtyText(item.qty, item.unit)} - ${en(`returns.reasons.${item.reason}`)} - ${item.resellable ? en('returns.resellable') : en('returns.notResellable')}`);
    }
    p.rule();
    p.bold(true).pair(ret.refund_method === 'exchange' ? en('returns.creditApplied') : en('returns.refunded'), `Tk ${amount(ret.refund_total)}`).bold(false);
    for (const pay of ret.payments || []) p.pair(en(`common.methods.${pay.method}`), amount(pay.amount));
    if (ret.exchange_sale) p.pair(en('returns.exchangeInvoice'), ret.exchange_sale.invoice_no);
    if (settings.footer_text) p.align('center').wrapped(settings.footer_text);
    return finish(p);
}

/** Render what PrintHost shows in #print-root to a printer-width bitmap. */
async function renderPrintRoot(width) {
    await settle();
    const root = document.getElementById('print-root');
    const el = root.firstElementChild;
    if (!el) throw new Error('nothing_to_print');
    root.style.cssText = 'display:block;position:fixed;left:-10000px;top:0;background:#fff';
    try {
        const { default: html2canvas } = await import('html2canvas-pro');
        const dots = DOTS[width];
        const margin = 12; // dots each side — many heads can't reach the very edge
        const canvas = await html2canvas(el, { scale: (dots - margin * 2) / el.offsetWidth, backgroundColor: '#ffffff', logging: false, useCORS: true });
        return canvasToBitmap(canvas, dots, { threshold: 170 });
    } finally {
        root.removeAttribute('style');
    }
}

async function imageBytes(width) {
    const bitmap = await renderPrintRoot(width);
    const p = new EscPos({ columns: COLUMNS[width] }).init().raster(bitmap);
    return finish(p);
}

export async function printInvoiceBluetooth(sale, shop, settings) {
    const width = printerSettings.width;
    const texts = [shop.name, shop.address, settings.header_text, settings.footer_text, sale.customer_name, ...(sale.items || []).map((i) => i.title_snapshot || i.title)];
    let bytes;
    if (pickMode(texts) === 'text') {
        bytes = await invoiceText(sale, shop, settings, width);
    } else {
        printJob.current = { type: 'invoice', sale, paper: width };
        bytes = await imageBytes(width);
    }
    await sendToPrinter(bytes);
}

export async function printReturnBluetooth(ret, shop, settings) {
    const width = printerSettings.width;
    const texts = [shop.name, shop.address, settings.footer_text, ...(ret.items || []).map((i) => i.title)];
    let bytes;
    if (pickMode(texts) === 'text') {
        bytes = await returnText(ret, shop, settings, width);
    } else {
        printJob.current = { type: 'return', ret, paper: width };
        bytes = await imageBytes(width);
    }
    await sendToPrinter(bytes);
}

/** Alignment / width check page for Settings → Printer. */
export async function printerTestBytes(shopName) {
    const width = printerSettings.width;
    const cols = COLUMNS[width];
    const p = new EscPos({ columns: cols }).init().align('center');
    p.bold(true).size(2, 2).line('TEST').size(1, 1).bold(false);
    p.line(shopName || 'ShopKeeper POS');
    p.line(`${width} - ${cols} columns - ${DOTS[width]} dots`);
    p.align('left').line('1234567890'.repeat(Math.ceil(cols / 10)).slice(0, cols));
    p.rule('=');
    p.pair('Left', 'Right');
    p.bold(true).line('Bold text').bold(false);
    p.size(1, 2).line('Tall text').size(1, 1);
    p.raster(qrBitmap('ShopKeeper POS', DOTS[width], 5));
    p.align('center').line(new Date().toLocaleString('en-GB', { timeZone: 'Asia/Dhaka' }));
    return finish(p);
}
