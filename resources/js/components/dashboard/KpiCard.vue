<script setup>
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import { pct } from '@/utils/format';

/**
 * One headline number. `change` is a % (null = nothing to compare with,
 * undefined = no comparison shown). Renders as a link when `to` is given.
 */
const props = defineProps({
    label: { type: String, required: true },
    value: { type: String, default: '' },
    sub: { type: String, default: '' },
    change: { type: Number, default: undefined },
    changeLabel: { type: String, default: '' },
    icon: { type: String, default: 'chart' },
    tone: { type: String, default: 'brand' }, // brand | amber | red | slate
    to: { type: [String, Object], default: null },
    hero: Boolean,
    loading: Boolean,
});

const { t } = useI18n();

const iconTone = computed(
    () =>
        ({
            brand: 'bg-brand-50 text-brand-700',
            amber: 'bg-amber-50 text-amber-700',
            red: 'bg-red-50 text-red-600',
            slate: 'bg-slate-100 text-slate-500',
        })[props.tone] || 'bg-brand-50 text-brand-700',
);

const hasChange = computed(() => props.change !== undefined);
const direction = computed(() => {
    if (props.change === null || props.change === undefined) return 'none';
    return props.change > 0 ? 'up' : props.change < 0 ? 'down' : 'flat';
});
</script>

<template>
    <component
        :is="to ? RouterLink : 'div'"
        :to="to || undefined"
        class="card group relative flex min-h-[7.5rem] flex-col p-4 transition"
        :class="[to ? 'hover:border-brand-500/60 hover:shadow-md focus-visible:ring-2 focus-visible:ring-brand-600/40 focus-visible:outline-none active:bg-slate-50' : '', hero ? 'sm:p-5' : '']"
    >
        <template v-if="loading">
            <div class="h-4 w-24 animate-pulse rounded bg-slate-200"></div>
            <div class="mt-3 h-7 w-32 animate-pulse rounded bg-slate-200" :class="hero ? 'sm:h-9 sm:w-44' : ''"></div>
            <div class="mt-auto h-3.5 w-20 animate-pulse rounded bg-slate-100"></div>
        </template>
        <template v-else>
            <div class="flex items-start gap-2">
                <span class="min-w-0 flex-1 text-sm leading-snug font-medium text-slate-600">{{ label }}</span>
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg" :class="iconTone">
                    <Icon :name="icon" :size="18" />
                </span>
            </div>

            <div class="num mt-1 font-semibold tracking-tight break-words text-slate-900" :class="hero ? 'text-2xl sm:text-4xl' : 'text-xl sm:text-2xl'">
                {{ value }}
            </div>

            <div class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 pt-2 text-xs text-slate-500" :class="{ 'pr-4': to }">
                <span v-if="sub" class="num">{{ sub }}</span>
                <template v-if="hasChange">
                    <span
                        v-if="direction !== 'none'"
                        class="num inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 font-semibold"
                        :class="{
                            'bg-emerald-50 text-emerald-700': direction === 'up',
                            'bg-red-50 text-red-700': direction === 'down',
                            'bg-slate-100 text-slate-600': direction === 'flat',
                        }"
                    >
                        <span aria-hidden="true">{{ direction === 'up' ? '▲' : direction === 'down' ? '▼' : '•' }}</span>
                        {{ pct(change) }}
                    </span>
                    <span v-if="direction !== 'none'">{{ changeLabel }}</span>
                    <span v-else class="text-slate-400">{{ t('dashboard.kpi.noComparison') }}</span>
                </template>
            </div>

            <Icon
                v-if="to"
                name="chevron-right"
                :size="16"
                class="absolute right-2 bottom-3 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-brand-600"
            />
        </template>
    </component>
</template>
