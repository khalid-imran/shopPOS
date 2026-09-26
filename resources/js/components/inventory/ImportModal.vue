<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { errorMessage } from '@/api';
import Modal from '@/components/Modal.vue';
import Icon from '@/components/Icon.vue';
import { useUi } from '@/stores/ui';

/** CSV import with a template download and a result summary. */
const emit = defineEmits(['close', 'imported']);

const { t } = useI18n();
const ui = useUi();

const file = ref(null);
const fileInput = ref(null);
const uploading = ref(false);
const result = ref(null);

function onFile(e) {
    file.value = e.target.files?.[0] || null;
}

async function upload() {
    if (!file.value) return;
    uploading.value = true;
    try {
        const form = new FormData();
        form.append('file', file.value);
        const { data } = await api.post('/products/import', form, { timeout: 120000 });
        result.value = data;
        if (data.created || data.updated) emit('imported', data);
    } catch (e) {
        ui.error(errorMessage(e));
    } finally {
        uploading.value = false;
    }
}

function reset() {
    result.value = null;
    file.value = null;
    if (fileInput.value) fileInput.value.value = '';
}
</script>

<template>
    <Modal :title="t('inventory.importTitle')" @close="emit('close')">
        <template v-if="!result">
            <p class="text-sm text-slate-600">{{ t('inventory.importHelp') }}</p>
            <a href="/api/products/import-template" download class="btn btn-secondary btn-sm mt-3">
                <Icon name="download" :size="16" />
                {{ t('inventory.downloadTemplate') }}
            </a>

            <label class="mt-5 flex min-h-28 cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 p-4 text-center hover:border-brand-600 hover:bg-brand-50">
                <Icon name="upload" :size="28" class="text-slate-400" />
                <span class="text-sm font-medium text-slate-700">{{ file ? file.name : t('inventory.chooseFile') }}</span>
                <input ref="fileInput" type="file" accept=".csv,text/csv" class="sr-only" @change="onFile" />
            </label>
        </template>

        <template v-else>
            <div class="flex items-center gap-3 rounded-xl bg-emerald-50 p-4 text-emerald-800">
                <Icon name="check" :size="24" />
                <p class="font-medium">{{ t('inventory.importResult', { created: result.created, updated: result.updated }) }}</p>
            </div>
            <div v-if="result.errors?.length" class="mt-4">
                <h3 class="mb-2 text-sm font-semibold text-slate-700">{{ t('inventory.importErrors') }} ({{ result.errors.length }})</h3>
                <ul class="max-h-60 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200 text-sm">
                    <li v-for="(err, i) in result.errors" :key="i" class="flex gap-3 px-3 py-2">
                        <span class="num shrink-0 font-medium text-slate-500">{{ t('inventory.line', { n: err.line }) }}</span>
                        <span class="text-red-700">{{ err.message }}</span>
                    </li>
                </ul>
            </div>
        </template>

        <template #footer>
            <template v-if="!result">
                <button type="button" class="btn btn-secondary" @click="emit('close')">{{ t('common.cancel') }}</button>
                <button type="button" class="btn btn-primary" :disabled="!file || uploading" @click="upload">
                    <Icon name="upload" :size="18" />
                    {{ uploading ? t('inventory.importing') : t('inventory.importNow') }}
                </button>
            </template>
            <template v-else>
                <button type="button" class="btn btn-secondary" @click="reset">{{ t('inventory.importAgain') }}</button>
                <button type="button" class="btn btn-primary" @click="emit('close')">{{ t('common.done') }}</button>
            </template>
        </template>
    </Modal>
</template>
