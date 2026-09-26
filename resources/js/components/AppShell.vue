<script setup>
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import Icon from './Icon.vue';
import StatusBanners from './StatusBanners.vue';
import SyncBadge from './SyncBadge.vue';
import { useAuth } from '@/stores/auth';
import { useSync } from '@/stores/sync';
import { useUi } from '@/stores/ui';
import { useCatalog } from '@/stores/catalog';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuth();
const sync = useSync();
const ui = useUi();
const catalog = useCatalog();

const drawer = computed({ get: () => ui.drawer, set: (v) => (ui.drawer = v) });
const fullscreen = computed(() => !!route.meta.fullscreen);

const nav = computed(() => [
    { to: '/', name: 'dashboard', icon: 'home', label: t('nav.dashboard') },
    { to: '/pos', name: 'pos', icon: 'cart', label: t('nav.pos') },
    { to: '/inventory', name: 'inventory', icon: 'box', label: t('nav.inventory') },
    { to: '/sales', name: 'sales', icon: 'receipt', label: t('nav.sales') },
    { to: '/returns', name: 'returns', icon: 'undo', label: t('nav.returns') },
    { to: '/settings', name: 'settings', icon: 'cog', label: t('nav.settings') },
]);
const bottomNav = computed(() => nav.value.slice(0, 4));

function isActive(item) {
    if (item.to === '/') return route.path === '/';
    return route.path.startsWith(item.to);
}

watch(() => route.fullPath, () => (drawer.value = false));

async function logout() {
    const pending = sync.pending.length;
    const ok = await ui.confirm({
        title: t('nav.logoutConfirm'),
        message: pending ? t('nav.logoutPending', { n: pending }) : '',
        confirmText: t('nav.logout'),
        danger: true,
    });
    if (!ok) return;
    catalog.stopAutoRefresh();
    await auth.logout();
    router.replace({ name: 'login' });
}
</script>

<template>
    <div class="flex min-h-dvh">
        <!-- Sidebar (desktop / landscape tablet) -->
        <aside
            class="fixed inset-y-0 left-0 z-40 hidden flex-col border-r border-slate-200 bg-white lg:flex"
            :class="fullscreen ? 'w-18' : 'w-60'"
        >
            <div class="flex h-16 items-center gap-3 border-b border-slate-100 px-4">
                <img v-if="auth.shop?.logo_url" :src="auth.shop.logo_url" alt="" class="h-9 w-9 shrink-0 rounded-lg object-cover" />
                <img v-else src="/icons/icon-192.png" alt="" class="h-9 w-9 shrink-0 rounded-lg" />
                <div v-if="!fullscreen" class="min-w-0">
                    <div class="truncate text-sm font-semibold">{{ auth.shop?.name }}</div>
                    <div class="truncate text-xs text-slate-500">{{ auth.user?.name }}</div>
                </div>
            </div>
            <nav class="flex-1 space-y-1 overflow-y-auto p-3">
                <RouterLink
                    v-for="item in nav"
                    :key="item.name"
                    :to="item.to"
                    :title="item.label"
                    class="flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm font-medium transition"
                    :class="[isActive(item) ? 'bg-brand-50 text-brand-800' : 'text-slate-600 hover:bg-slate-50', fullscreen ? 'justify-center' : '']"
                >
                    <Icon :name="item.icon" />
                    <span v-if="!fullscreen">{{ item.label }}</span>
                </RouterLink>
            </nav>
            <div class="space-y-1 border-t border-slate-100 p-3">
                <SyncBadge v-if="!fullscreen" class="mb-2" />
                <button
                    class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-sm font-medium text-slate-600 hover:bg-slate-50"
                    :class="fullscreen ? 'justify-center' : ''"
                    :title="t('nav.logout')"
                    @click="logout"
                >
                    <Icon name="logout" />
                    <span v-if="!fullscreen">{{ t('nav.logout') }}</span>
                </button>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col" :class="fullscreen ? 'h-dvh lg:pl-18' : 'lg:pl-60'">
            <!-- Mobile top bar -->
            <header v-if="!fullscreen" class="sticky top-0 z-30 flex h-14 items-center gap-2 border-b border-slate-200 bg-white/95 px-2 backdrop-blur lg:hidden">
                <button class="btn-icon" :aria-label="t('nav.more')" @click="drawer = true"><Icon name="menu" /></button>
                <div class="min-w-0 flex-1 truncate font-semibold">{{ auth.shop?.name }}</div>
                <SyncBadge compact />
            </header>

            <StatusBanners />

            <main :class="fullscreen ? 'flex min-h-0 flex-1 flex-col' : 'flex-1 pb-20 lg:pb-0'">
                <slot />
            </main>

            <!-- Bottom nav (phones) -->
            <nav v-if="!fullscreen" class="pb-safe fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t border-slate-200 bg-white lg:hidden">
                <RouterLink
                    v-for="item in bottomNav"
                    :key="item.name"
                    :to="item.to"
                    class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-[11px] font-medium"
                    :class="isActive(item) ? 'text-brand-700' : 'text-slate-500'"
                >
                    <Icon :name="item.icon" :size="22" />
                    {{ item.label }}
                </RouterLink>
                <button class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-[11px] font-medium text-slate-500" @click="drawer = true">
                    <Icon name="more" :size="22" />
                    {{ t('nav.more') }}
                </button>
            </nav>
        </div>

        <!-- Drawer (phones, and the POS on any screen) -->
        <Teleport to="body">
            <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
                <div v-if="drawer" class="fixed inset-0 z-50 bg-slate-900/40" @click="drawer = false"></div>
            </Transition>
            <Transition enter-from-class="-translate-x-full" leave-to-class="-translate-x-full" enter-active-class="transition" leave-active-class="transition">
                <aside v-if="drawer" class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] flex-col bg-white shadow-xl">
                    <div class="flex h-16 items-center gap-3 border-b border-slate-100 px-4">
                        <img :src="auth.shop?.logo_url || '/icons/icon-192.png'" alt="" class="h-9 w-9 rounded-lg object-cover" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold">{{ auth.shop?.name }}</div>
                            <div class="truncate text-xs text-slate-500">{{ auth.user?.name }}</div>
                        </div>
                        <button class="btn-icon" @click="drawer = false"><Icon name="x" /></button>
                    </div>
                    <nav class="flex-1 space-y-1 overflow-y-auto p-3">
                        <RouterLink
                            v-for="item in nav"
                            :key="item.name"
                            :to="item.to"
                            class="flex min-h-12 items-center gap-3 rounded-lg px-3 text-sm font-medium"
                            :class="isActive(item) ? 'bg-brand-50 text-brand-800' : 'text-slate-700 hover:bg-slate-50'"
                        >
                            <Icon :name="item.icon" /> {{ item.label }}
                        </RouterLink>
                        <RouterLink to="/inventory/issues" class="flex min-h-12 items-center gap-3 rounded-lg px-3 text-sm font-medium text-slate-700 hover:bg-slate-50">
                            <Icon name="alert" /> {{ t('nav.stockIssues') }}
                        </RouterLink>
                    </nav>
                    <div class="pb-safe-3 space-y-2 border-t border-slate-100 px-3 pt-3">
                        <SyncBadge />
                        <button class="flex min-h-12 w-full items-center gap-3 rounded-lg px-3 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="logout">
                            <Icon name="logout" /> {{ t('nav.logout') }}
                        </button>
                    </div>
                </aside>
            </Transition>
        </Teleport>
    </div>
</template>
