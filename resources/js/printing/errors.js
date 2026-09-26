import { i18n } from '@/i18n';

/** Friendly message for a Web Bluetooth / printer error, or null when the user just cancelled the chooser. */
export function printerErrorMessage(e) {
    const t = i18n.global.t;
    if (e?.name === 'NotFoundError' && /cancel/i.test(e.message || '')) return null; // closed the chooser
    const code = e?.message;
    if (code === 'not_paired' || code === 'no_writable_characteristic') return t(`printer.errors.${code}`);
    return t('printer.errors.generic');
}
