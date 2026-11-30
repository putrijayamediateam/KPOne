<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';

// Clean Look Stage 3: the report list that sits beside every report page. It is built in the browser from the
// permissions the page already receives (auth.permissions); each link is an existing route and the server still
// decides who may open it. A row of links on a narrow screen, a card beside the page from 1536 px.
const page = usePage();
const links = computed(() => {
    const granted: string[] =
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [];

    return [
        [
            'Daily summary',
            '/reports/daily-summary',
            'reports.daily_summary.view.branch',
        ],
        [
            'Receipt Detail Report',
            '/reports/transactions',
            'reports.transactions.view.branch',
        ],
        [
            'Invoice Detail Report',
            '/reports/billing-detail',
            'reports.patient_billing.view.branch',
        ],
        [
            'Panel summary',
            '/reports/panel-summary',
            'reports.panel_summary.view.branch',
        ],
        [
            'Stock movement summary',
            '/reports/stock-movement',
            'reports.stock_movement.view.branch',
        ],
        ['Panel invoices', '/panel-invoices', 'panel.invoices.export.branch'],
        [
            'Stock value and cost',
            '/inventory/stock-value',
            'inventory.valuation.view.organisation',
        ],
    ]
        .filter(([, , permission]) => granted.includes(permission))
        .map(([label, href]) => ({ label, href }));
});
const here = computed(() => page.url.split('?')[0]);
// On a narrow screen the row of links scrolls sideways: bring the current report into view so it is never hidden.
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
        v-if="links.length > 1"
        ref="strip"
        aria-label="Reports"
        class="-mx-4 flex gap-2 overflow-x-auto [mask-image:linear-gradient(to_right,black_calc(100%-2.5rem),transparent)] px-4 pb-1 2xl:mx-0 2xl:w-60 2xl:flex-none 2xl:flex-col 2xl:gap-0.5 2xl:overflow-visible 2xl:rounded-[14px] 2xl:bg-card 2xl:[mask-image:none] 2xl:p-3 2xl:shadow-card"
    >
        <Link
            v-for="link in links"
            :key="link.href"
            :href="link.href"
            :aria-current="link.href === here ? 'page' : undefined"
            class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-sm whitespace-nowrap text-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9 2xl:rounded-xl"
            :class="
                link.href === here ? 'bg-muted font-semibold' : 'font-medium'
            "
            >{{ link.label }}</Link
        >
    </nav>
</template>
