<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, inject } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Money setup hub (owner, 8 Dec 2026): Payment methods and Approval limits under one header, as sliding page tabs
 * copied from CollectCloseTabs. A tab shows only for a person who may open that page (the permissions its routes
 * check); each page keeps its own address, forms and server calls.
 */
defineProps<{ current: 'methods' | 'limits' }>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const tabs = computed(() =>
    [
        {
            key: 'methods' as const,
            label: 'Payment methods',
            href: '/payment-methods',
            permission: 'payment_methods.manage.organisation',
        },
        {
            key: 'limits' as const,
            label: 'Approval limits',
            href: '/billing-approval-limits',
            permission: 'billing.approval_limits.manage.organisation',
        },
    ].filter((tab) => permissions.value.includes(tab.permission)),
);
// The Settings top already shows the title and the tabs.
const top = inject('settings-top', null);
</script>

<template>
    <nav
        v-if="!top && tabs.length > 1"
        aria-label="Money setup"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        data-testid="money-setup-tabs"
    >
        <SlidingPill remember="money-setup" />
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            prefetch
            :aria-current="tab.key === current ? 'page' : undefined"
            class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
            :class="
                tab.key === current
                    ? 'bg-card text-foreground shadow-card'
                    : 'text-muted-foreground hover:text-foreground'
            "
            >{{ tab.label }}</Link
        >
    </nav>
</template>
