<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { otherInventoryHubs } from '@/lib/inventory-hubs';
import type { InventoryHub } from '@/lib/inventory-hubs';

// The other inventory hubs this person may open, as quiet pills on the header line; each opens that hub's first tab.
const props = defineProps<{ current: InventoryHub }>();

const page = usePage();
const links = computed(() =>
    otherInventoryHubs(
        props.current,
        (page.props.auth as { permissions?: string[] })?.permissions ?? [],
    ),
);
</script>

<template>
    <nav
        v-if="links.length > 0"
        aria-label="Other inventory areas"
        class="flex flex-wrap gap-2"
        data-testid="inventory-hub-links"
    >
        <Link
            v-for="link in links"
            :key="link.hub"
            :href="link.href"
            prefetch
            class="inline-flex min-h-11 items-center rounded-full bg-muted px-4 text-[13.5px] font-medium text-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
            >{{ link.label }}</Link
        >
    </nav>
</template>
