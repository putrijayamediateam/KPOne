<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * Owner, 18 Dec 2026 (3:39pm, from the prototype): Batch holds and Recalls share one Stock tab, "Holds & recalls"; this
 * switch moves between their two pages.
 */
defineProps<{ current: 'holds' | 'recalls' }>();

const items = [
    { key: 'holds', label: 'Batch holds', href: '/inventory/batch-holds' },
    { key: 'recalls', label: 'Recalls', href: '/inventory/recalls' },
] as const;
</script>

<template>
    <nav
        aria-label="Holds and recalls"
        class="flex flex-wrap gap-2"
        data-testid="holds-recalls-switch"
    >
        <Link
            v-for="item in items"
            :key="item.key"
            :href="item.href"
            :aria-current="item.key === current ? 'page' : undefined"
            class="inline-flex min-h-11 items-center rounded-full border px-3.5 text-[13px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
            :class="
                item.key === current
                    ? 'border-primary bg-primary/10 text-primary'
                    : 'border-border text-muted-foreground hover:text-foreground'
            "
            >{{ item.label }}</Link
        >
    </nav>
</template>
