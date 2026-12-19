<script setup lang="ts">
import BillingWorkspace from '@/components/billing/BillingWorkspace.vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import type RegistrationBoardPage from '@/pages/Registration/Index.vue';
import type { BillingPage } from '@/types/billing';
defineProps<{
    billing: BillingPage;
    /** The Registration board behind the pop-up (deferred). */
    board?: InstanceType<typeof RegistrationBoardPage>['$props'] | null;
}>();
</script>
<template>
    <BoardDialogFrame :board="board" close-href="/registration?tab=billing">
        <BillingWorkspace :billing="billing" />
    </BoardDialogFrame>
</template>
