<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import RecallsCard from '@/components/inventory/RecallsCard.vue';
import { PageHeader } from '@/components/ui/page-header';

// STK-25: recalls on their own address. Owner, 21 Dec 2026: the same card also shows on the Holds & recalls page.
defineProps<{
    recalls: InstanceType<typeof RecallsCard>['$props']['recalls'];
}>();
</script>

<template>
    <Head title="Recalls" />
    <main class="w-full space-y-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6">
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="recalls.branchName"
        />
        <InventoryHubTabs hub="control" current="recalls" />
        <RecallsCard :recalls="recalls" />
    </main>
</template>
