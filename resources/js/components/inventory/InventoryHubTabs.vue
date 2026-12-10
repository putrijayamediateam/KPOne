<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

import { inventoryHubLabel, inventoryHubTabs } from '@/lib/inventory-hubs';
import type { InventoryHub } from '@/lib/inventory-hubs';

/**
 * Owner, 8 Dec 2026 (inventory page review): one header and one sliding pill group per inventory hub, copied from
 * CollectCloseTabs. The hubs and each tab's permissions live in lib/inventory-hubs; every page keeps its own address,
 * data and server calls.
 */
const props = defineProps<{
    hub: InventoryHub;
    current: string;
}>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const tabs = computed(() => inventoryHubTabs(props.hub, permissions.value));

// One row that scrolls sideways when it is wider than the page; the right edge fades while more tabs are hidden there.
// The nav keeps its own `relative`: Vue rewrites its class list when the fade changes, which drops the pill's kp-sliding anchor.
const nav = ref<HTMLElement | null>(null);
const moreRight = ref(false);
const updateFade = () => {
    const element = nav.value;

    moreRight.value =
        element !== null &&
        element.scrollWidth > element.clientWidth + 1 &&
        element.scrollLeft + element.clientWidth < element.scrollWidth - 1;
};
let resizeObserver: ResizeObserver | undefined;
onMounted(() => {
    // Centre the chosen pill before the sliding pill measures it, so it is in view and slides from its old place.
    const chosen = nav.value?.querySelector<HTMLElement>(
        '[aria-current="page"]',
    );

    if (nav.value && chosen) {
        nav.value.scrollLeft =
            chosen.offsetLeft -
            (nav.value.clientWidth - chosen.offsetWidth) / 2;
    }

    void nextTick(updateFade);
    nav.value?.addEventListener?.('scroll', updateFade, { passive: true });

    if (typeof ResizeObserver !== 'undefined' && nav.value) {
        resizeObserver = new ResizeObserver(updateFade);
        resizeObserver.observe(nav.value);
    }
});
onBeforeUnmount(() => {
    nav.value?.removeEventListener?.('scroll', updateFade);
    resizeObserver?.disconnect();
});
</script>

<template>
    <nav
        v-if="tabs.length > 1"
        ref="nav"
        :aria-label="inventoryHubLabel(hub)"
        class="relative flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto overflow-y-hidden rounded-full bg-muted p-[3px]"
        :class="
            moreRight &&
            '[mask-image:linear-gradient(to_right,#000_calc(100%-4rem),transparent)]'
        "
        :data-testid="`inventory-hub-${hub}`"
    >
        <SlidingPill :remember="`inventory-${hub}`" />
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
