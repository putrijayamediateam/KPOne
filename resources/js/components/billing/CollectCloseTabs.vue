<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Clean Look (demo Billing "Collect and close"): one underline tab strip that links the four collect-and-close
 * pages. A tab shows only for a person who may open that page (the same permissions the routes check); each page
 * keeps its own forms, data and server calls.
 */
type TabKey = 'bills' | 'cash' | 'month' | 'terminal';

defineProps<{ current: TabKey; label?: string }>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const has = (...names: string[]) =>
    names.some((name) => permissions.value.includes(name));

const tabs = computed(() =>
    [
        {
            key: 'bills' as const,
            label: 'Bills to collect',
            href: '/pay-later-collections',
            show: has('outstanding.view.branch'),
        },
        {
            key: 'cash' as const,
            label: 'Daily cash closing',
            href: '/cash-closings',
            show: has(
                'payments.reconcile.branch',
                'payments.cash_closing.view.branch',
            ),
        },
        {
            key: 'month' as const,
            label: 'Monthly cash closing',
            href: '/cash-closings/month',
            show: has(
                'payments.reconcile.branch',
                'payments.cash_closing.view.branch',
            ),
        },
        {
            key: 'terminal' as const,
            label: 'Terminal Reconciliation',
            href: '/payment-reconciliations',
            show: has('payments.reconcile.branch'),
        },
    ].filter((tab) => tab.show),
);
</script>

<template>
    <nav
        v-if="tabs.length > 1"
        :aria-label="label ?? 'Collect and close'"
        class="flex flex-wrap gap-x-5 overflow-x-auto border-b"
        data-testid="collect-close-tabs"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            :aria-current="tab.key === current ? 'page' : undefined"
            class="-mb-px inline-flex min-h-11 items-center border-b-2 px-0.5 text-[13.5px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-[38px]"
            :class="
                tab.key === current
                    ? 'border-accent-blue font-semibold text-foreground'
                    : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
            "
            >{{ tab.label }}</Link
        >
    </nav>
</template>
