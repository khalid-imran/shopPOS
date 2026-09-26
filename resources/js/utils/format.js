import { i18n } from '@/i18n';

const DECIMAL_UNITS = ['kg', 'litre'];

function numberLocale() {
    return i18n.global.locale.value === 'bn' ? 'bn-BD' : 'en-IN';
}

/** Bangladeshi grouping (1,82,400); decimals only when there are paisa. */
export function money(paisa, { symbol = true, decimals = null } = {}) {
    const value = Number(paisa || 0) / 100;
    const hasFraction = Math.round(Math.abs(Number(paisa || 0))) % 100 !== 0;
    const digits = decimals ?? (hasFraction ? 2 : 0);
    const text = new Intl.NumberFormat(numberLocale(), { minimumFractionDigits: digits, maximumFractionDigits: digits }).format(value);
    return symbol ? `৳ ${text}` : text;
}

/** Compact for chart axes: ৳ 1.8L, ৳ 12K */
export function moneyShort(paisa) {
    const v = Number(paisa || 0) / 100;
    const abs = Math.abs(v);
    if (abs >= 10000000) return `৳${(v / 10000000).toFixed(1)}Cr`;
    if (abs >= 100000) return `৳${(v / 100000).toFixed(1)}L`;
    if (abs >= 1000) return `৳${(v / 1000).toFixed(1)}K`;
    return `৳${Math.round(v)}`;
}

export function number(value, maxDecimals = 3) {
    return new Intl.NumberFormat(numberLocale(), { maximumFractionDigits: maxDecimals }).format(Number(value || 0));
}

export function qty(value, unit) {
    const n = number(value, DECIMAL_UNITS.includes(unit) || unit === 'g' ? 3 : 2);
    return unit && unit !== 'pcs' ? `${n} ${unit}` : n;
}

export function allowsDecimal(unit) {
    return DECIMAL_UNITS.includes(unit);
}

/** Taka string typed by the user -> integer paisa. */
export function toPaisa(taka) {
    if (taka === '' || taka === null || taka === undefined) return 0;
    const n = Number(String(taka).replace(/,/g, ''));
    return Number.isFinite(n) ? Math.round(n * 100) : 0;
}

export function toTaka(paisa) {
    if (paisa === null || paisa === undefined || paisa === '') return '';
    const v = Number(paisa) / 100;
    return Number.isInteger(v) ? String(v) : v.toFixed(2);
}

export function dateTime(value) {
    if (!value) return '';
    return new Intl.DateTimeFormat(numberLocale(), {
        timeZone: 'Asia/Dhaka', day: '2-digit', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit',
    }).format(new Date(value));
}

export function date(value) {
    if (!value) return '';
    const d = typeof value === 'string' && value.length === 10 ? new Date(`${value}T00:00:00+06:00`) : new Date(value);
    return new Intl.DateTimeFormat(numberLocale(), { timeZone: 'Asia/Dhaka', day: '2-digit', month: 'short', year: 'numeric' }).format(d);
}

export function time(value) {
    if (!value) return '';
    return new Intl.DateTimeFormat(numberLocale(), { timeZone: 'Asia/Dhaka', hour: '2-digit', minute: '2-digit' }).format(new Date(value));
}

export function pct(value) {
    if (value === null || value === undefined) return '—';
    return `${value > 0 ? '+' : ''}${number(value, 1)}%`;
}

/** Today's date in Dhaka as YYYY-MM-DD. */
export function todayDhaka() {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(new Date());
}
