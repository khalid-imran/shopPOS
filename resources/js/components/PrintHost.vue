<script setup>
import InvoiceReceipt from './InvoiceReceipt.vue';
import ReturnSlip from './ReturnSlip.vue';
import { printJob, setPaperResolver } from '@/utils/printing';
import { useAuth } from '@/stores/auth';

const auth = useAuth();
setPaperResolver(() => auth.invoiceSettings?.paper_size || '80mm');
</script>

<template>
    <Teleport to="#print-root">
        <template v-if="printJob.current && auth.shop && auth.invoiceSettings">
            <InvoiceReceipt
                v-if="printJob.current.type === 'invoice'"
                :sale="printJob.current.sale"
                :shop="auth.shop"
                :settings="auth.invoiceSettings"
                :paper="printJob.current.paper"
            />
            <ReturnSlip
                v-else-if="printJob.current.type === 'return'"
                :ret="printJob.current.ret"
                :shop="auth.shop"
                :settings="auth.invoiceSettings"
                :paper="printJob.current.paper"
            />
            <component :is="printJob.current.component" v-else-if="printJob.current.type === 'component'" v-bind="printJob.current.props" />
        </template>
    </Teleport>
</template>
