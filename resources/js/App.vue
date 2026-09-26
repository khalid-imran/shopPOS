<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppShell from '@/components/AppShell.vue';
import Toasts from '@/components/Toasts.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PrintHost from '@/components/PrintHost.vue';

const route = useRoute();
const guest = computed(() => route.meta.guest);
</script>

<template>
    <RouterView v-if="guest" />
    <AppShell v-else>
        <RouterView v-slot="{ Component }">
            <component :is="Component" />
        </RouterView>
    </AppShell>
    <Toasts />
    <ConfirmDialog />
    <PrintHost v-if="!guest" />
</template>
