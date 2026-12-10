<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

// Owner request 2026-11-29: Medicine and Service are two tabs of one Catalogue. Each tab is still its own page (its own
// props, permission and server calls), so the old addresses keep working and a person only sees the tab they may use.
defineProps<{ current: 'medicine' | 'service' }>();

const page = usePage();
const navigation = computed(
    () =>
        (page.props.workspace?.navigation ?? {}) as {
            medicineCatalogue?: boolean;
            clinicalServiceCatalogue?: boolean;
        },
);
const tabs = computed(() =>
    [
        {
            key: 'medicine' as const,
            label: 'Medicine',
            href: '/medicines',
            allowed: navigation.value.medicineCatalogue === true,
        },
        {
            key: 'service' as const,
            label: 'Service',
            href: '/clinical-services',
            allowed: navigation.value.clinicalServiceCatalogue === true,
        },
    ].filter((tab) => tab.allowed),
);
</script>

<template>
    <nav
        v-if="tabs.length > 1"
        aria-label="Catalogue"
        class="inline-flex max-w-full items-center gap-0.5 self-start rounded-full bg-muted p-[3px]"
        data-testid="catalogue-tabs"
    >
        <SlidingPill />
        <template v-for="tab in tabs" :key="tab.key">
            <span
                v-if="tab.key === current"
                aria-current="page"
                class="flex min-h-11 items-center rounded-full bg-card px-4 text-[13px] font-semibold text-foreground shadow-card lg:min-h-8"
                >{{ tab.label }}</span
            >
            <Link
                v-else
                :href="tab.href"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-foreground hover:bg-card/60 lg:min-h-8"
                >{{ tab.label }}</Link
            >
        </template>
    </nav>
</template>
