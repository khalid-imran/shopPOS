<script setup>
import Icon from './Icon.vue';
import { useUi } from '@/stores/ui';

const ui = useUi();
const styles = {
    success: 'bg-emerald-700 text-white',
    error: 'bg-red-600 text-white',
    info: 'bg-slate-800 text-white',
};
const icons = { success: 'check', error: 'alert', info: 'info' };
</script>

<template>
    <Teleport to="body">
        <div class="pointer-events-none fixed inset-x-0 top-3 z-[60] flex flex-col items-center gap-2 px-3">
            <TransitionGroup enter-from-class="opacity-0 -translate-y-2" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
                <div
                    v-for="toast in ui.toasts"
                    :key="toast.id"
                    class="pointer-events-auto flex max-w-md items-center gap-2 rounded-lg px-4 py-3 text-sm font-medium shadow-lg"
                    :class="styles[toast.type]"
                    role="status"
                    @click="ui.dismiss(toast.id)"
                >
                    <Icon :name="icons[toast.type]" :size="18" />
                    {{ toast.message }}
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>
