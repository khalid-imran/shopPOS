export function uuid() {
    if (crypto.randomUUID) return crypto.randomUUID();
    return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
        (Number(c) ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (Number(c) / 4)))).toString(16),
    );
}

function storageGet(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function storageSet(key, value) {
    try {
        localStorage.setItem(key, value);
    } catch {
        /* private mode */
    }
}

/** Stable per-device id, printed on offline receipts so they can be traced. */
export function deviceId() {
    let id = storageGet('sk_device_id');
    if (!id) {
        id = uuid();
        storageSet('sk_device_id', id);
    }
    return id;
}

export function deviceCode() {
    return deviceId().replace(/-/g, '').slice(0, 4).toUpperCase();
}

/** Temporary invoice number for an offline sale, e.g. OFF-3FA2-0007. */
export function nextTempInvoiceNo() {
    const n = Number(storageGet('sk_offline_seq') || 0) + 1;
    storageSet('sk_offline_seq', String(n));
    return `OFF-${deviceCode()}-${String(n).padStart(4, '0')}`;
}

export function nextTempReturnNo() {
    const n = Number(storageGet('sk_offline_rseq') || 0) + 1;
    storageSet('sk_offline_rseq', String(n));
    return `OFFR-${deviceCode()}-${String(n).padStart(4, '0')}`;
}

export const storage = {
    get(key, fallback = null) {
        const raw = storageGet(key);
        if (raw === null) return fallback;
        try {
            return JSON.parse(raw);
        } catch {
            return fallback;
        }
    },
    set(key, value) {
        storageSet(key, JSON.stringify(value));
    },
    remove(key) {
        try {
            localStorage.removeItem(key);
        } catch {
            /* ignore */
        }
    },
};

export function isIos() {
    return /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

export function isStandalone() {
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}
