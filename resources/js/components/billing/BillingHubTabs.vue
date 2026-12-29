<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Billing and Panel build (owner, 22 Dec 2026, card A, from the prototype): the Billing menu's pages as one pill bar,
 * Billing desk, Panel responsibility, Bills to collect and End of day (cash closing and the card terminal check). A pill
 * shows only for a person who may open that page (the same checks as the routes and BillingWorkAccess).
 */
type TabKey = 'desk' | 'panel' | 'bills' | 'eod';

defineProps<{ current: TabKey }>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const has = (...names: string[]) =>
    names.some((name) => permissions.value.includes(name));

const tabs = computed(() => {
    const summary = has('billing.summary.branch', 'billing.view.branch');
    const cash = has(
        'payments.reconcile.branch',
        'payments.cash_closing.view.branch',
    );

    return [
        {
            key: 'desk' as const,
            label: 'Billing desk',
            href: '/financial-work',
            show: summary && has('finance.work.view.branch'),
        },
        {
            key: 'panel' as const,
            label: 'Panel responsibility',
            href: '/panel-responsibility',
            show: summary && has('panel.work.view.branch'),
        },
        {
            key: 'bills' as const,
            label: 'Bills to collect',
            href: '/pay-later-collections',
            show: has('outstanding.view.branch'),
        },
        {
            key: 'eod' as const,
            label: 'Daily closing',
            href: cash ? '/cash-closings' : '/payment-reconciliations',
            show: cash || has('payments.reconcile.branch'),
        },
    ].filter((tab) => tab.show);
});
</script>

<template>
    <nav
        v-if="tabs.length > 1"
        aria-label="Billing"
        class="relative flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-1"
        data-testid="billing-hub-tabs"
    >
        <SlidingPill remember="billing-hub" />
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            prefetch
            :aria-current="tab.key === current ? 'page' : undefined"
            class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[14.5px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
            :class="
                tab.key === current
                    ? 'bg-card text-foreground shadow-card'
                    : 'text-muted-foreground hover:text-foreground'
            "
            >{{ tab.label }}</Link
        >
    </nav>
</template>
