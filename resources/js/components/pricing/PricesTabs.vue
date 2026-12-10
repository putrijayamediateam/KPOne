<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Prices hub (owner, 9 Dec 2026): Pricing and Price list check under one header, as sliding page tabs copied
 * from MoneySetupTabs. Both routes need the same permission, so both tabs always show; Price history stays a
 * sub-page with its own back button. Each page keeps its own address, forms and server calls.
 */
defineProps<{ current: 'pricing' | 'check' }>();

const tabs = [
    { key: 'pricing' as const, label: 'Pricing', href: '/pricing' },
    {
        key: 'check' as const,
        label: 'Price check',
        href: '/pricing/price-check',
    },
];
</script>

<template>
    <nav
        aria-label="Prices"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        data-testid="prices-tabs"
    >
        <SlidingPill remember="prices" />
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
