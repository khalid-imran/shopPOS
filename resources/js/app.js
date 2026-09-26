import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import { i18n } from './i18n';
import { setUnauthenticatedHandler } from './api';
import { registerServiceWorker } from './pwa';
import { useAuth } from './stores/auth';
import { useCatalog } from './stores/catalog';
import { useSync } from './stores/sync';
import { cacheRecentInvoices } from './services/invoices';

const app = createApp(App);
const pinia = createPinia();
app.use(pinia).use(i18n);

const auth = useAuth();
const catalog = useCatalog();
const sync = useSync();

setUnauthenticatedHandler(() => {
    if (!auth.isLoggedIn) return;
    auth.clear();
    router.replace({ name: 'login', query: { expired: 1 } });
});

registerServiceWorker();

(async () => {
    await Promise.all([auth.init(), sync.load(), catalog.load()]);
    app.use(router);
    app.mount('#app');

    if (auth.isLoggedIn) {
        sync.start();
        catalog.refresh().catch(() => {});
        catalog.startAutoRefresh();
        cacheRecentInvoices();
    }
})();
