<script setup>
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RANGES } from './helpers';

/** Range chips (All time / Today / … / Custom) plus from–to inputs for a custom range. */
const props = defineProps({
    range: { type: String, default: '' },
    from: { type: String, default: '' },
    to: { type: String, default: '' },
});
const emit = defineEmits(['change']);
const { t } = useI18n();

const customOpen = ref(!props.range && !!(props.from || props.to));
watch(
    () => [props.range, props.from, props.to],
    () => {
        if (props.range) customOpen.value = false;
        else if (props.from || props.to) customOpen.value = true;
    },
);

const active = computed(() => (customOpen.value ? 'custom' : props.range || ''));

function pick(range) {
    customOpen.value = false;
    emit('change', { range, from: '', to: '' });
}

function openCustom() {
    customOpen.value = true;
    if (props.range) emit('change', { range: '', from: '', to: '' });
}

function setDate(field, value) {
    emit('change', { range: '', from: props.from, to: props.to, [field]: value });
}
</script>

<template>
    <div>
        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" :aria-label="t('common.date')">
            <button type="button" class="chip" :class="{ 'chip-active': active === '' }" @click="pick('')">{{ t('sales.filters.allTime') }}</button>
            <button v-for="r in RANGES" :key="r" type="button" class="chip" :class="{ 'chip-active': active === r }" @click="pick(r)">
                {{ t(`common.ranges.${r}`) }}
            </button>
            <button type="button" class="chip" :class="{ 'chip-active': active === 'custom' }" @click="openCustom">{{ t('common.ranges.custom') }}</button>
        </div>
        <div v-if="customOpen" class="mt-3 grid grid-cols-2 gap-3 sm:max-w-md">
            <label class="block">
                <span class="label">{{ t('common.from') }}</span>
                <input type="date" class="input" :value="from" :max="to || undefined" @change="setDate('from', $event.target.value)" />
            </label>
            <label class="block">
                <span class="label">{{ t('common.to') }}</span>
                <input type="date" class="input" :value="to" :min="from || undefined" @change="setDate('to', $event.target.value)" />
            </label>
        </div>
    </div>
</template>
