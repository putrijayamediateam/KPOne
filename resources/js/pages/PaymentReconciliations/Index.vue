<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import BillingHubTabs from '@/components/billing/BillingHubTabs.vue';
import TerminalCheck from '@/components/billing/TerminalCheck.vue';
import type { TerminalData } from '@/components/billing/TerminalCheck.vue';
import { PageHeader } from '@/components/ui/page-header';

/**
 * Billing page 4 (owner, 24 Dec 2026): the card terminal check is part of End of day (the cash closing page). This page
 * keeps the same check on its own, for a link or bookmark to /payment-reconciliations.
 */
const props = defineProps<TerminalData>();
</script>

<template>
    <Head title="Card Terminal Reconciliation" />
    <main class="w-full space-y-4 px-4 py-6 md:px-6 lg:px-8">
        <PageHeader
            title="Billing"
            :description="`Daily closing · ${branch.name}`"
        />
        <BillingHubTabs current="eod" />
        <TerminalCheck
            :terminal="props"
            base-path="/payment-reconciliations"
            title-prefix="Card terminal · "
        />
    </main>
</template>
