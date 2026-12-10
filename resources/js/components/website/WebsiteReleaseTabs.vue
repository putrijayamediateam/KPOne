<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

// Page review (owner, 8 Dec 2026): Releases and Output plans are one pair of page tabs, apart from the content hub.
// Both routes check website.releases.prepare.organisation, so a viewer of one may open the other.
defineProps<{ current: 'releases' | 'plans' }>();

const tabs = [
    { key: 'releases', label: 'Releases', href: '/website/releases' },
    {
        key: 'plans',
        label: 'Output plans',
        href: '/website/releases/output-plans',
    },
] as const;
</script>

<template>
    <nav
        aria-label="Website releases"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        data-test="website-release-tabs"
    >
        <SlidingPill remember="website-releases" />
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
