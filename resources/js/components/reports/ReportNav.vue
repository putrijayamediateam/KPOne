<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { withReportPeriod } from '@/lib/insights-filters';

/**
 * Reports hub (owner, 8 Dec 2026, layout A): every report as a sliding page tab, copied from CollectCloseTabs. A tab
 * shows only for a person who may open that report (the permission its route checks); each report keeps its own
 * address, filters and server calls, and the server still decides who may open it.
 */
const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const tabs = computed(() =>
    [
        {
            label: 'Daily summary',
            href: '/reports/daily-summary',
            permission: 'reports.daily_summary.view.branch',
        },
        {
            label: 'Receipt detail',
            href: '/reports/transactions',
            permission: 'reports.transactions.view.branch',
        },
        {
            label: 'Invoice detail',
            href: '/reports/billing-detail',
            permission: 'reports.patient_billing.view.branch',
        },
        {
            label: 'Panel summary',
            href: '/reports/panel-summary',
            permission: 'reports.panel_summary.view.branch',
        },
        {
            label: 'Panel invoices',
            // Panel invoices shows these tabs only when opened from Reports (owner, 9 Dec 2026, page 111 choice B).
            href: '/panel-invoices?via=reports',
            permission: 'panel.invoices.export.branch',
        },
        {
            label: 'Stock movement',
            href: '/reports/stock-movement',
            permission: 'reports.stock_movement.view.branch',
        },
        {
            label: 'Stock value',
            // Stock value too (owner, 9 Dec 2026, page 47 choice B).
            href: '/inventory/stock-value?via=reports',
            permission: 'inventory.valuation.view.organisation',
        },
    ].filter((tab) => permissions.value.includes(tab.permission)),
);
const userId = computed(() => page.props.auth.user?.id ?? 0);
const here = computed(() => page.url.split('?')[0]);
// A tab is current when its path matches (its own ?via=reports is not part of the match).
const isCurrent = (href: string) => href.split('?')[0] === here.value;
// On a phone the tabs scroll sideways: bring the current report into view.
const strip = ref<HTMLElement | null>(null);
onMounted(() => {
    const row = strip.value;
    const current = row?.querySelector<HTMLElement>('[aria-current="page"]');

    if (row && current && row.scrollWidth > row.clientWidth) {
        row.scrollLeft =
            current.offsetLeft - (row.clientWidth - current.offsetWidth) / 2;
    }
});
</script>

<template>
    <nav
        v-if="tabs.length > 1"
        ref="strip"
        aria-label="Reports"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        data-testid="report-tabs"
    >
        <SlidingPill remember="reports" />
        <Link
            v-for="tab in tabs"
            :key="tab.href"
            :href="withReportPeriod(userId, tab.href)"
            prefetch
            :aria-current="isCurrent(tab.href) ? 'page' : undefined"
            class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
            :class="
                isCurrent(tab.href)
                    ? 'bg-card text-foreground shadow-card'
                    : 'text-muted-foreground hover:text-foreground'
            "
            >{{ tab.label }}</Link
        >
    </nav>
</template>
