<script setup lang="ts">
import HrHubTabs from '@/components/hr/HrHubTabs.vue';

/** The title, main button and tabs of the Conduct and the Notices pages. */
withDefaults(
    defineProps<{
        title: string;
        current: string;
        hub?: 'conduct' | 'notices';
    }>(),
    { hub: 'conduct' },
);
</script>

<template>
    <header class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1
                    class="text-[26px] leading-tight font-bold tracking-[-0.02em]"
                >
                    {{ title }}
                </h1>
                <p class="text-[13px] text-muted-foreground"><slot /></p>
            </div>
            <slot name="actions" />
        </div>
        <HrHubTabs :hub="hub" :current="current" />
    </header>
</template>
