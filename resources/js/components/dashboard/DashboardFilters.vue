<script setup>
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import { todayDhaka } from '@/utils/format';

/**
 * The single filter bar for the whole dashboard. Emits a fresh filters object
 * ({ range, from, to, category_id, brand_id, payment_method }) on every change.
 */
const props = defineProps({
    modelValue: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    brands: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue']);

const { t } = useI18n();

const RANGES = ['today', 'yesterday', 'last_7_days', 'this_month', 'last_month', 'this_year', 'custom'];
const METHODS = ['cash', 'card', 'mobile', 'bkash', 'nagad', 'rocket'];

const today = todayDhaka();
const from = ref(props.modelValue.from || '');
const to = ref(props.modelValue.to || '');
const showMore = ref(false);

watch(
    () => props.modelValue,
    (v) => {
        if (v.range === 'custom') {
            from.value = v.from || from.value;
            to.value = v.to || to.value;
        }
    },
);

const activeCount = computed(() => ['category_id', 'brand_id', 'payment_method'].filter((k) => props.modelValue[k]).length);

function update(patch) {
    emit('update:modelValue', { ...props.modelValue, ...patch });
}

function daysAgo(n) {
    const d = new Date(`${today}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() - n);
    return d.toISOString().slice(0, 10);
}

function pickRange(range) {
    if (range === 'custom') {
        if (!from.value) from.value = daysAgo(6);
        if (!to.value) to.value = today;
        update({ range, from: from.value, to: to.value });
    } else {
        update({ range, from: null, to: null });
    }
}

function applyCustom() {
    if (!from.value || !to.value) return;
    let [a, b] = [from.value, to.value];
    if (b < a) [a, b] = [b, a];
    from.value = a;
    to.value = b;
    update({ range: 'custom', from: a, to: b });
}

function onSelect(key, e) {
    const raw = e.target.value;
    update({ [key]: raw === '' ? null : key === 'payment_method' ? raw : Number(raw) });
}

function clearDimensions() {
    update({ category_id: null, brand_id: null, payment_method: null });
}
</script>

<template>
    <div class="card p-3 sm:p-4">
        <div class="flex items-center gap-2">
            <div class="-mx-1 flex min-w-0 flex-1 gap-2 overflow-x-auto px-1 py-0.5 [scrollbar-width:none]" role="radiogroup" :aria-label="t('dashboard.filters.range')">
                <button
                    v-for="r in RANGES"
                    :key="r"
                    type="button"
                    role="radio"
                    :aria-checked="modelValue.range === r"
                    class="chip min-h-11 sm:min-h-9"
                    :class="{ 'chip-active': modelValue.range === r }"
                    @click="pickRange(r)"
                >
                    {{ t(`common.ranges.${r}`) }}
                </button>
            </div>
            <button
                type="button"
                class="btn btn-secondary relative shrink-0 px-3 sm:hidden"
                :aria-expanded="showMore"
                :aria-label="t('dashboard.filters.more')"
                @click="showMore = !showMore"
            >
                <Icon name="filter" :size="18" />
                <span v-if="activeCount" class="num absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-700 px-1 text-[11px] text-white">
                    {{ activeCount }}
                </span>
            </button>
        </div>

        <div v-if="modelValue.range === 'custom'" class="mt-3 grid grid-cols-2 gap-3 sm:flex sm:items-end">
            <label class="block min-w-0 sm:w-44">
                <span class="label">{{ t('common.from') }}</span>
                <input v-model="from" type="date" class="input" :max="today" @change="applyCustom" />
            </label>
            <label class="block min-w-0 sm:w-44">
                <span class="label">{{ t('common.to') }}</span>
                <input v-model="to" type="date" class="input" :max="today" @change="applyCustom" />
            </label>
        </div>

        <div class="mt-3 gap-3 sm:grid sm:grid-cols-3 lg:grid-cols-[repeat(3,minmax(0,14rem))_auto]" :class="showMore ? 'grid grid-cols-1' : 'hidden'">
            <label class="block min-w-0">
                <span class="label">{{ t('dashboard.filters.category') }}</span>
                <select class="input" :value="modelValue.category_id ?? ''" @change="onSelect('category_id', $event)">
                    <option value="">{{ t('dashboard.filters.allCategories') }}</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </label>
            <label class="block min-w-0">
                <span class="label">{{ t('dashboard.filters.brand') }}</span>
                <select class="input" :value="modelValue.brand_id ?? ''" @change="onSelect('brand_id', $event)">
                    <option value="">{{ t('dashboard.filters.allBrands') }}</option>
                    <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <label class="block min-w-0">
                <span class="label">{{ t('dashboard.filters.payment') }}</span>
                <select class="input" :value="modelValue.payment_method ?? ''" @change="onSelect('payment_method', $event)">
                    <option value="">{{ t('dashboard.filters.allMethods') }}</option>
                    <option v-for="m in METHODS" :key="m" :value="m">{{ t(`common.methods.${m}`) }}</option>
                </select>
            </label>
            <div v-if="activeCount" class="flex items-end sm:col-span-3 lg:col-span-1">
                <button type="button" class="btn btn-ghost w-full text-brand-700 sm:w-auto" @click="clearDimensions">
                    <Icon name="x" :size="16" />
                    {{ t('dashboard.filters.clear') }}
                </button>
            </div>
        </div>
    </div>
</template>
