import { todayDhaka } from '@/utils/format';

/** Date-range presets understood by the API (?range=). */
export const RANGES = ['today', 'yesterday', 'last_7_days', 'this_month', 'last_month', 'this_year'];

export const PAYMENT_FILTERS = ['cash', 'card', 'mobile', 'bkash', 'nagad', 'rocket'];
export const STATUSES = ['completed', 'partially_returned', 'returned'];
const MOBILE_BANKING = ['bkash', 'nagad', 'rocket'];

function shift(ymd, days) {
    const d = new Date(`${ymd}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
}

/** Same rules as App\Support\DateRange, in Dhaka dates (YYYY-MM-DD). */
export function resolveRange({ range, from, to }) {
    const today = todayDhaka();
    switch (range) {
        case 'today':
            return [today, today];
        case 'yesterday': {
            const y = shift(today, -1);
            return [y, y];
        }
        case 'last_7_days':
            return [shift(today, -6), today];
        case 'this_month':
            return [`${today.slice(0, 8)}01`, today];
        case 'last_month': {
            const prevEnd = shift(`${today.slice(0, 8)}01`, -1);
            return [`${prevEnd.slice(0, 8)}01`, prevEnd];
        }
        case 'this_year':
            return [`${today.slice(0, 4)}-01-01`, today];
    }
    if (!from && !to) return [null, null];
    return [from || '2000-01-01', to || today];
}

export function dhakaDate(value) {
    if (!value) return '';
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(new Date(value));
}

/** Offline returns are cached in the same IndexedDB store under "return:<uuid>". */
export function isInvoiceRecord(rec) {
    return rec && !String(rec.key || '').startsWith('return:') && !!rec.sold_at;
}

export function isUnsynced(sale) {
    return !!sale && !sale.id && !sale.invoice_no;
}

export function saleNumber(sale) {
    return sale?.invoice_no || sale?.temp_invoice_no || '—';
}

export function saleLink(sale) {
    return sale.id ? `/sales/${sale.id}` : `/sales/local-${sale.key || sale.client_uuid}`;
}

export function paymentMethods(sale) {
    const list = (sale.payments || []).filter((p) => (p.amount ?? 0) > 0).map((p) => p.method);
    return [...new Set(list)];
}

export function newestFirst(a, b) {
    return String(b.sold_at || '').localeCompare(String(a.sold_at || ''));
}

/** Client-side version of the /api/sales filters, used for device-cached invoices. */
export function filterLocal(list, { q, payment_method: method, status, range, from, to }) {
    const needle = String(q || '').trim().toLowerCase();
    const [start, end] = resolveRange({ range, from, to });
    return list.filter((s) => {
        if (needle) {
            const hay = [s.invoice_no, s.temp_invoice_no, s.customer_mobile, s.customer_name].filter(Boolean).join(' ').toLowerCase();
            if (!hay.includes(needle)) return false;
        }
        if (method) {
            const wanted = method === 'mobile' ? MOBILE_BANKING : [method];
            if (!(s.payments || []).some((p) => wanted.includes(p.method))) return false;
        }
        if (status && (s.status || 'completed') !== status) return false;
        if (start) {
            const d = dhakaDate(s.sold_at);
            if (d < start || d > end) return false;
        }
        return true;
    });
}

/** Laravel-paginator-shaped meta for a client-side list. */
export function paginateLocal(list, page, perPage = 25) {
    const total = list.length;
    const lastPage = Math.max(1, Math.ceil(total / perPage));
    const current = Math.min(Math.max(1, page), lastPage);
    const start = (current - 1) * perPage;
    const data = list.slice(start, start + perPage);
    return {
        data,
        meta: { current_page: current, last_page: lastPage, total, from: total ? start + 1 : 0, to: start + data.length },
    };
}

/** Keeps only non-empty query values (so the URL stays clean). */
export function cleanQuery(obj) {
    return Object.fromEntries(
        Object.entries(obj).filter(([k, v]) => v !== '' && v !== null && v !== undefined && !(k === 'page' && Number(v) <= 1)),
    );
}

export function useDebounce(fn, ms = 300) {
    let timer = null;
    const run = (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), ms);
    };
    run.cancel = () => clearTimeout(timer);
    return run;
}
