<script setup>
import { useI18n } from 'vue-i18n';
import Icon from '@/components/Icon.vue';
import StockBadge from '@/components/StockBadge.vue';
import ProductThumb from './ProductThumb.vue';
import { money } from '@/utils/format';
import { hasOffer, offerLabel, offerPrice } from '@/utils/discount';

/** Photo card for the inventory grid view. */
defineProps({
    product: { type: Object, required: true },
    selected: Boolean,
    selectable: { type: Boolean, default: true },
});
const emit = defineEmits(['toggle']);
const { t } = useI18n();
</script>

<template>
    <div class="card relative flex flex-col overflow-hidden transition hover:shadow-md" :class="{ 'ring-2 ring-brand-600': selected }">
        <RouterLink :to="{ name: 'product', params: { id: product.id } }" class="flex flex-1 flex-col">
            <div class="aspect-square w-full bg-slate-100">
                <ProductThumb :src="product.thumb" :alt="product.title" size="fill" />
            </div>
            <div class="flex flex-1 flex-col gap-1 p-3">
                <p class="line-clamp-2 min-h-10 text-sm leading-5 font-medium text-slate-800">{{ product.title }}</p>
                <p class="truncate text-xs text-slate-400">{{ product.sku }}</p>
                <div class="mt-auto flex flex-wrap items-center justify-between gap-1 pt-1">
                    <span v-if="hasOffer(product)" class="num flex items-baseline gap-1.5">
                        <span class="font-semibold text-rose-700">{{ money(offerPrice(product)) }}</span>
                        <s class="text-xs text-slate-400">{{ money(product.price) }}</s>
                    </span>
                    <span v-else class="num font-semibold text-slate-900">{{ money(product.price) }}</span>
                    <StockBadge :stock="Number(product.stock_qty)" :threshold="Number(product.low_stock_threshold)" :unit="product.unit" />
                </div>
            </div>
        </RouterLink>
        <span v-if="product.status === 'inactive'" class="badge badge-slate absolute top-2 right-2">{{ t('common.inactive') }}</span>
        <span v-else-if="hasOffer(product)" class="absolute top-2 right-2 rounded-full bg-rose-600 px-2 py-0.5 text-xs font-bold text-white">{{ offerLabel(product) }}</span>
        <button
            v-if="selectable"
            type="button"
            class="absolute top-0 left-0 flex h-11 w-11 items-center justify-center"
            :aria-label="t('inventory.select')"
            :aria-pressed="selected"
            @click="emit('toggle', product.id)"
        >
            <span
                class="flex h-6 w-6 items-center justify-center rounded-md border-2 shadow-sm"
                :class="selected ? 'border-brand-700 bg-brand-700 text-white' : 'border-white bg-white/80 text-transparent'"
            >
                <Icon name="check" :size="16" />
            </span>
        </button>
    </div>
</template>
