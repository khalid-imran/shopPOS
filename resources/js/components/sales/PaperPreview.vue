<script setup>
import { onBeforeUnmount, ref } from 'vue';
import Icon from '@/components/Icon.vue';

/** A collapsible "paper" frame for on-screen receipt / slip previews. Open by default on desktop. */
defineProps({ title: { type: String, required: true } });

const mq = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(min-width: 1024px)') : null;
const open = ref(mq ? mq.matches : true);
const onChange = (e) => {
    if (e.matches) open.value = true;
};
mq?.addEventListener?.('change', onChange);
onBeforeUnmount(() => mq?.removeEventListener?.('change', onChange));
</script>

<template>
    <section class="card overflow-hidden">
        <button type="button" class="flex min-h-12 w-full items-center gap-2 px-4 text-left text-sm font-semibold text-slate-700" :aria-expanded="open" @click="open = !open">
            <Icon name="receipt" :size="18" class="text-slate-400" />
            <span class="flex-1">{{ title }}</span>
            <Icon name="chevron-down" :size="18" class="text-slate-400 transition-transform" :class="{ 'rotate-180': open }" />
        </button>
        <div v-show="open" class="overflow-x-auto border-t border-slate-100 bg-slate-100 p-4">
            <div class="mx-auto w-fit max-w-full rounded-sm bg-white p-3 shadow-md ring-1 ring-slate-200">
                <slot />
            </div>
        </div>
    </section>
</template>
