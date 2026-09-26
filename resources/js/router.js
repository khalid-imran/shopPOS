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

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior: (to, from, saved) => saved || { top: 0 },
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
