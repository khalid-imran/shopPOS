<script setup>
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage, fieldErrors } from '@/api';
import Icon from '@/components/Icon.vue';
import { useCatalog } from '@/stores/catalog';
import { useUi } from '@/stores/ui';

/** Category / brand select with an inline "+ Add new". */
const props = defineProps({
    modelValue: { type: [Number, String, null], default: null },
    type: { type: String, required: true }, // categories | brands
    label: { type: String, required: true },
    placeholder: { type: String, default: '' },
    error: { type: String, default: '' },
    disabled: Boolean,
});
const emit = defineEmits(['update:modelValue']);

const { t } = useI18n();
const catalog = useCatalog();
const ui = useUi();

const adding = ref(false);
const name = ref('');
const saving = ref(false);
const addError = ref('');
const nameInput = ref(null);
const selectId = `tax-${props.type}-${Math.random().toString(36).slice(2, 7)}`;

const options = computed(() => (props.type === 'categories' ? catalog.categories : catalog.brands));

const value = computed({
    get: () => (props.modelValue === null || props.modelValue === undefined ? '' : String(props.modelValue)),
    set: (v) => emit('update:modelValue', v === '' ? null : Number(v)),
});

async function startAdd() {
    adding.value = true;
    addError.value = '';
    await nextTick();
    nameInput.value?.focus();
}

async function save() {
    const clean = name.value.trim();
    if (!clean) return;
    saving.value = true;
    addError.value = '';
    try {
        const { data } = await api.post(`/${props.type}`, { name: clean });
        const list = [...options.value.filter((o) => o.id !== data.id), { id: data.id, name: data.name }].sort((a, b) => a.name.localeCompare(b.name));
        catalog.setTaxonomy(props.type, list);
        emit('update:modelValue', data.id);
        ui.success(t('inventory.form.taxonomyAdded', { name: data.name }));
        name.value = '';
        adding.value = false;
    } catch (e) {
        addError.value = fieldErrors(e).name || errorMessage(e);
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div>
        <div class="mb-1 flex items-center justify-between gap-2">
            <label :for="selectId" class="text-sm font-medium text-slate-700">{{ label }}</label>
            <button v-if="!adding && !disabled" type="button" class="-my-2 min-h-9 px-1 text-sm font-medium text-brand-700 hover:underline" @click="startAdd">
                {{ t('inventory.form.addNew') }}
            </button>
        </div>
        <div v-if="adding" class="flex gap-2">
            <input
                ref="nameInput"
                v-model="name"
                type="text"
                maxlength="100"
                class="input"
                :class="{ 'input-error': addError }"
                :placeholder="t('inventory.form.newName')"
                @keydown.enter.prevent="save"
                @keydown.esc.prevent="adding = false"
            />
            <button type="button" class="btn btn-primary px-3" :disabled="saving || !name.trim()" :aria-label="t('common.add')" @click="save">
                <Icon name="check" :size="18" />
            </button>
            <button type="button" class="btn btn-secondary px-3" :aria-label="t('common.cancel')" @click="adding = false">
                <Icon name="x" :size="18" />
            </button>
        </div>
        <select v-else :id="selectId" v-model="value" class="input" :class="{ 'input-error': error }" :disabled="disabled">
            <option value="">{{ placeholder || t('common.none') }}</option>
            <option v-for="o in options" :key="o.id" :value="String(o.id)">{{ o.name }}</option>
        </select>
        <p v-if="addError || error" class="field-error">{{ addError || error }}</p>
    </div>
</template>
