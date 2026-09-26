<script setup>
import { ref, watch } from 'vue';
import Icon from '@/components/Icon.vue';

/** Product photo with a neutral placeholder (and fallback if the image fails to load). */
const props = defineProps({
    src: { type: String, default: null },
    alt: { type: String, default: '' },
    size: { type: String, default: 'md' }, // sm | md | fill
});

const failed = ref(false);
watch(() => props.src, () => (failed.value = false));

const sizes = { sm: 'h-10 w-10 rounded-md', md: 'h-14 w-14 rounded-lg', fill: 'h-full w-full' };
</script>

<template>
    <div class="flex shrink-0 items-center justify-center overflow-hidden bg-slate-100 text-slate-300" :class="sizes[size]">
        <img v-if="src && !failed" :src="src" :alt="alt" loading="lazy" class="h-full w-full object-cover" @error="failed = true" />
        <Icon v-else name="image" :size="size === 'sm' ? 18 : size === 'md' ? 24 : 36" />
    </div>
</template>
