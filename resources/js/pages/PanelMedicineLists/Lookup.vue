<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import PanelMedicineLookupCard from '@/components/panel/PanelMedicineLookupCard.vue';
import type { MedicineLookup } from '@/types/panel-medicines';

/** PNL-MED-2 (owner, 15 Dec 2026): look one of our medicines up across every Panel's list in force today. */
defineProps<MedicineLookup>();
</script>

<template>
    <Head title="Panel medicine lookup" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel claims
            </h1>
        </header>
        <PanelHubTabs hub="claims" current="lookup" />
        <PanelMedicineLookupCard :lookup="$props" url="/panel-medicines" />
    </main>
</template>
