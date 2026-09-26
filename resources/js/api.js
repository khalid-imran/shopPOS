import axios from 'axios';
import { i18n } from '@/i18n';

/**
 * Axios instance for the Laravel API. Auth is Sanctum's cookie session
 * (same-origin), so there are no tokens to store on the device.
 */
const api = axios.create({
    baseURL: '/api',
    withCredentials: true,
    withXSRFToken: true,
    timeout: 20000,
    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
});

let csrfReady = null;
export function ensureCsrf(force = false) {
    if (!csrfReady || force) {
        csrfReady = axios.get('/sanctum/csrf-cookie', { withCredentials: true }).catch((e) => {
            csrfReady = null;
            throw e;
        });
    }
    return csrfReady;
}

let onUnauthenticated = () => {};
export function setUnauthenticatedHandler(fn) {
    onUnauthenticated = fn;
}

api.interceptors.request.use(async (config) => {
    if (config.method && config.method !== 'get') {
        await ensureCsrf();
    }
    return config;
});

api.interceptors.response.use(
    (res) => res,
    async (error) => {
        const status = error.response?.status;
        const config = error.config || {};
        if (status === 419 && !config._retried) {
            config._retried = true;
            await ensureCsrf(true);
            return api(config);
        }
        if ((status === 401 || (status === 403 && error.response?.data?.code === 'shop_inactive')) && !config.skipAuthRedirect) {
            onUnauthenticated(error.response?.data?.message);
        }
        return Promise.reject(error);
    },
);

/** True when the request failed because we could not reach the server (offline, DNS, timeout). */
export function isNetworkError(error) {
    return !error?.response && (error?.code === 'ERR_NETWORK' || error?.code === 'ECONNABORTED' || error?.message === 'Network Error' || !navigator.onLine);
}

/** First validation message, or a generic one. */
export function errorMessage(error, fallback = null) {
    const t = i18n.global.t;
    fallback = fallback ?? t('common.somethingWrong');
    if (isNetworkError(error)) return t('common.noConnection');
    const data = error?.response?.data;
    if (data?.errors) {
        const first = Object.values(data.errors)[0];
        if (Array.isArray(first) && first.length) return first[0];
    }
    return data?.message || fallback;
}

export function fieldErrors(error) {
    const errors = error?.response?.data?.errors || {};
    return Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
}

export default api;
