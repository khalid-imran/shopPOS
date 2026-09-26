import { reactive } from 'vue';
import { isIos, isStandalone, storage } from '@/utils/device';

/** Service worker registration, "new version" prompt and the install prompt. */
export const pwa = reactive({
    updateAvailable: false,
    canInstall: false,
    installed: isStandalone(),
    ios: isIos(),
    dismissedInstall: storage.get('sk_install_dismissed', false),
});

let waitingWorker = null;
let deferredPrompt = null;

export function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) return;

    window.addEventListener('load', async () => {
        try {
            const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });

            const track = (worker) => {
                worker.addEventListener('statechange', () => {
                    if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                        waitingWorker = worker;
                        pwa.updateAvailable = true;
                    }
                });
            };
            if (reg.waiting && navigator.serviceWorker.controller) {
                waitingWorker = reg.waiting;
                pwa.updateAvailable = true;
            }
            reg.addEventListener('updatefound', () => reg.installing && track(reg.installing));

            // Check for a new deploy every 30 minutes and when the app comes back to the foreground.
            setInterval(() => reg.update().catch(() => {}), 30 * 60 * 1000);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') reg.update().catch(() => {});
            });
        } catch (e) {
            console.warn('Service worker registration failed', e);
        }
    });

    let reloading = false;
    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (reloading || !waitingWorker) return;
        reloading = true;
        window.location.reload();
    });

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e;
        pwa.canInstall = true;
    });
    window.addEventListener('appinstalled', () => {
        pwa.installed = true;
        pwa.canInstall = false;
        deferredPrompt = null;
    });
}

export function applyUpdate() {
    if (waitingWorker) waitingWorker.postMessage({ type: 'SKIP_WAITING' });
    else window.location.reload();
}

export async function promptInstall() {
    if (!deferredPrompt) return false;
    deferredPrompt.prompt();
    const { outcome } = await deferredPrompt.userChoice;
    deferredPrompt = null;
    pwa.canInstall = false;
    return outcome === 'accepted';
}

export function dismissInstall() {
    pwa.dismissedInstall = true;
    storage.set('sk_install_dismissed', true);
}
