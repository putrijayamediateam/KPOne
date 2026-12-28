<script setup lang="ts">
import HrHubTabs from '@/components/hr/HrHubTabs.vue';

/**
 * The top of HR Policies (owner, 28 Dec 2026): every HR rule, rate and template under one title. Each section is still
 * its own page's settings tab, with the same address, permission and server calls; only the heading and tabs change.
 */
defineProps<{ section: string }>();
</script>

<template>
    <header class="flex flex-col gap-1 px-4 pt-4 md:px-5" data-test="policies">
        <h1
            class="text-[26px] leading-tight font-semibold tracking-[-0.02em] lg:text-[30px]"
        >
            HR Policies
        </h1>
        <p class="text-[13px] text-muted-foreground">
            All HR rules, rates and templates in one place. The daily pages keep
            only daily work.
        </p>
        <HrHubTabs hub="policies" :current="section" />
    </header>
</template>
