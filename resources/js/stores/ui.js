import { defineStore } from 'pinia';
import { ref } from 'vue';

let nextId = 1;

export const useUi = defineStore('ui', () => {
    const toasts = ref([]);
    const confirmState = ref(null);
    const drawer = ref(false);

    function toast(message, type = 'success', timeout = 3000) {
        const id = nextId++;
        toasts.value.push({ id, message, type });
        if (timeout) setTimeout(() => dismiss(id), timeout);
        return id;
    }

    function dismiss(id) {
        toasts.value = toasts.value.filter((t) => t.id !== id);
    }

    /** Promise-based confirm dialog: `if (await ui.confirm({ title, message })) …` */
    function confirm({ title, message = '', confirmText = null, danger = false }) {
        return new Promise((resolve) => {
            confirmState.value = { title, message, confirmText, danger, resolve };
        });
    }

    function resolveConfirm(value) {
        confirmState.value?.resolve(value);
        confirmState.value = null;
    }

    return {
        toasts,
        confirmState,
        drawer,
        toast,
        success: (m) => toast(m, 'success'),
        error: (m) => toast(m, 'error', 5000),
        info: (m) => toast(m, 'info'),
        dismiss,
        confirm,
        resolveConfirm,
    };
});
