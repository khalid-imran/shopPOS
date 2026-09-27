import { createRouter, createWebHistory } from 'vue-router';
import { useAuth } from '@/stores/auth';

const routes = [
    { path: '/login', name: 'login', component: () => import('@/pages/LoginPage.vue'), meta: { guest: true } },

    { path: '/', name: 'dashboard', component: () => import('@/pages/DashboardPage.vue') },
    { path: '/pos', name: 'pos', component: () => import('@/pages/PosPage.vue'), meta: { fullscreen: true } },

    { path: '/inventory', name: 'inventory', component: () => import('@/pages/InventoryPage.vue') },
    { path: '/inventory/new', name: 'product-new', component: () => import('@/pages/ProductFormPage.vue'), meta: { online: true } },
    { path: '/inventory/labels', name: 'labels', component: () => import('@/pages/LabelsPage.vue') },
    { path: '/inventory/issues', name: 'stock-issues', component: () => import('@/pages/StockIssuesPage.vue') },
    { path: '/inventory/:id(\\d+)', name: 'product', component: () => import('@/pages/ProductDetailPage.vue'), props: true },
    { path: '/inventory/:id(\\d+)/edit', name: 'product-edit', component: () => import('@/pages/ProductFormPage.vue'), props: true, meta: { online: true } },

    { path: '/sales', name: 'sales', component: () => import('@/pages/SalesPage.vue') },
    { path: '/sales/:id', name: 'sale', component: () => import('@/pages/SaleDetailPage.vue'), props: true },

    { path: '/returns', name: 'returns', component: () => import('@/pages/ReturnsPage.vue') },
    { path: '/returns/new', name: 'return-new', component: () => import('@/pages/ReturnPage.vue') },
    { path: '/returns/:id(\\d+)', name: 'return', component: () => import('@/pages/ReturnDetailPage.vue'), props: true },

    { path: '/settings', name: 'settings', component: () => import('@/pages/SettingsPage.vue') },

    { path: '/:pathMatch(.*)*', redirect: '/' },
];

// The shop portal lives under /shop (the landing page is /, the operator panel /admin).
export const BASE = '/shop';

const router = createRouter({
    history: createWebHistory(BASE),
    routes,
    scrollBehavior: (to, from, saved) => saved || { top: 0 },
});

/**
 * After a new deploy the hashed page chunks are renamed. A tab opened before the
 * deploy still asks for the old file names, the lazy import 404s and the link
 * silently does nothing. Reload once onto the page the user asked for, which
 * picks up the new build.
 */
const CHUNK_ERROR = /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module|Unable to preload CSS/i;
const RELOAD_KEY = 'sk_chunk_reload';

function reloadOnce(path) {
    try {
        if (sessionStorage.getItem(RELOAD_KEY) === path) return false; // already tried: don't loop
        sessionStorage.setItem(RELOAD_KEY, path);
    } catch {
        /* storage unavailable: still reload */
    }
    window.location.assign(router.resolve(path).href); // includes the /shop base
    return true;
}

router.onError((error, to) => {
    if (CHUNK_ERROR.test(error?.message || '')) reloadOnce(to?.fullPath || router.currentRoute.value.fullPath);
});

router.afterEach(() => {
    try {
        sessionStorage.removeItem(RELOAD_KEY);
    } catch {
        /* ignore */
    }
});

router.beforeEach((to) => {
    const auth = useAuth();
    if (!to.meta.guest && !auth.isLoggedIn) {
        return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} };
    }
    if (to.meta.guest && auth.isLoggedIn) {
        return { name: 'dashboard' };
    }
});

export default router;
