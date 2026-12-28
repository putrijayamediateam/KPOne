<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { useScrollStrip } from '@/composables/useScrollStrip';
import { withInsightsChoice } from '@/lib/insights-filters';

/**
 * Insights tabs (owner, 28 Dec 2026, Reports idea 1): Overview and Sales targets are tabs here, not side-panel rows. A tab
 * shows only for a person who may open that page (the permission its route checks); the server still decides. The filters
 * chosen on one section go along to the next.
 */
const VIEW = 'insights.view.organisation';
const SALES = 'insights.sales.view.organisation';
const TABS = [
    { label: 'Today', href: '/insights/today', permission: VIEW },
    {
        label: 'Overview',
        href: '/insights/overview',
        permission: 'insights.overview.view.organisation',
    },
    {
        label: 'Sales targets',
        href: '/sales-targets',
        permission: 'sales_targets.manage.organisation',
    },
    {
        label: 'Sales',
        href: '/insights/sales',
        permission: SALES,
        filters: true,
    },
    {
        label: 'In-clinic',
        href: '/insights/in-clinic',
        permission: VIEW,
        filters: true,
    },
    {
        label: 'Payments',
        href: '/insights/payments',
        permission: SALES,
        filters: true,
    },
    {
        label: 'Inventory',
        href: '/insights/inventory',
        permission: VIEW,
        filters: true,
    },
    {
        label: 'Patients',
        href: '/insights/patients',
        permission: VIEW,
        filters: true,
    },
];

const page = usePage();
const userId = computed(() => page.props.auth.user?.id ?? 0);
const tabs = computed(() =>
    TABS.filter((tab) =>
        page.props.auth.permissions.includes(tab.permission),
    ).map((tab) => ({
        ...tab,
        current: tab.href === page.url.split('?')[0],
        to: tab.filters ? withInsightsChoice(userId.value, tab.href) : tab.href,
    })),
);

// On a phone the tabs scroll sideways: the current one is brought into view and the hidden edge fades.
const strip = ref<HTMLElement | null>(null);
const { measure, fadeStyle } = useScrollStrip(strip, '[aria-current="page"]');
</script>

<template>
    <nav
        ref="strip"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        :style="fadeStyle"
        aria-label="Insights reports"
        @scroll.passive="measure"
    >
        <SlidingPill remember="insights" />
        <Link
            v-for="tab in tabs"
            :key="tab.href"
            :href="tab.to"
            prefetch
            :aria-current="tab.current ? 'page' : undefined"
            class="inline-flex shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11 lg:min-h-9"
            :class="
                tab.current
                    ? 'bg-card text-foreground shadow-card'
                    : 'text-muted-foreground hover:text-foreground'
            "
            >{{ tab.label }}</Link
        >
    </nav>
</template>
