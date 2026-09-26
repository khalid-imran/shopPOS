<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
    title: { type: String, default: '' },
    size: { type: String, default: 'md' }, // sm | md | lg | xl
    persistent: Boolean,
});
const emit = defineEmits(['close']);

const widths = { sm: 'sm:max-w-sm', md: 'sm:max-w-lg', lg: 'sm:max-w-2xl', xl: 'sm:max-w-4xl' };

function onKey(e) {
    if (e.key === 'Escape' && !props.persistent) emit('close');
}
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/50 sm:items-center sm:p-4" @mousedown.self="!persistent && emit('close')">
            <div
                class="flex max-h-[92dvh] w-full flex-col rounded-t-2xl bg-white shadow-xl sm:rounded-2xl"
                :class="widths[size]"
                role="dialog"
                aria-modal="true"
            >
                <div v-if="title || $slots.header" class="flex items-center gap-3 border-b border-slate-100 px-5 py-3">
                    <slot name="header">
                        <h2 class="flex-1 text-base font-semibold">{{ title }}</h2>
                    </slot>
                    <button v-if="!persistent" class="btn-icon -mr-2" aria-label="Close" @click="emit('close')"><Icon name="x" /></button>
                </div>
                <div class="flex-1 overflow-y-auto px-5 py-4">
                    <slot />
                </div>
                <div v-if="$slots.footer" class="pb-safe-4 flex flex-wrap justify-end gap-2 border-t border-slate-100 px-5 pt-4">
                    <slot name="footer" />
                </div>
            </div>
        </div>
    </Teleport>
</template>
