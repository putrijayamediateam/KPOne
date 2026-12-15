<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import PurchasingActivityStrip from '@/components/inventory/PurchasingActivityStrip.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
    // STK-66: the chosen second-row pill when the page is one of `current`'s second-row tabs (Batch holds).
    sub?: string;
    // Menu 2 (owner, 15 Dec 2026): a solid blue count on a tab, e.g. stock requests waiting for this person.
    counts?: Record<string, number>;
}>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const allTabs = computed(() => inventoryHubTabs(props.hub, permissions.value));
// STK-66 (owner pick A, 15 Dec 2026): the main row shows the hub's main tabs, plus a More tab while it is open; the
// other More tabs are in the More menu, and a tab's second-row tabs show only on its own pages.
const tabs = computed(() =>
    allTabs.value.filter(
        (tab) => !tab.under && (!tab.more || tab.key === props.current),
    ),
);
const moreTabs = computed(() =>
    allTabs.value.filter((tab) => tab.more && tab.key !== props.current),
);
const subTabs = computed(() => {
    const parent = allTabs.value.find((tab) => tab.key === props.current);
    const children = allTabs.value.filter((tab) => tab.under === props.current);

    return parent && children.length > 0
        ? [{ ...parent, label: parent.subLabel ?? parent.label }, ...children]
        : [];
});
const subCurrent = computed(() => props.sub ?? props.current);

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
    <div
        v-if="tabs.length + moreTabs.length > 1"
        class="flex min-w-0 flex-col gap-2"
    >
        <div class="flex min-w-0 items-center gap-2">
            <nav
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
                    >{{ tab.label
                    }}<span
                        v-if="counts?.[tab.key]"
                        class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-medium text-primary-foreground tabular-nums"
                        :data-testid="`inventory-hub-count-${tab.key}`"
                        >{{ counts[tab.key]
                        }}<span class="sr-only"> waiting for you</span></span
                    ></Link
                >
            </nav>
            <DropdownMenu v-if="moreTabs.length > 0">
                <DropdownMenuTrigger
                    class="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-full bg-muted px-4 text-[13.5px] font-medium text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    data-testid="inventory-hub-more"
                >
                    More
                    <ChevronDown class="size-4" aria-hidden="true" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" class="min-w-48">
                    <DropdownMenuItem
                        v-for="tab in moreTabs"
                        :key="tab.key"
                        as-child
                    >
                        <Link :href="tab.href" prefetch>{{ tab.label }}</Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
        <nav
            v-if="subTabs.length > 0"
            :aria-label="`${tabs.find((tab) => tab.key === current)?.label ?? ''} pages`"
            class="relative flex w-fit max-w-full min-w-0 flex-wrap gap-0.5 rounded-full bg-muted p-[3px]"
            data-testid="inventory-hub-sub"
        >
            <SlidingPill :remember="`inventory-${hub}-${current}`" />
            <Link
                v-for="tab in subTabs"
                :key="tab.key"
                :href="tab.href"
                prefetch
                :aria-current="tab.key === subCurrent ? 'page' : undefined"
                class="inline-flex min-h-11 shrink-0 items-center rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                :class="
                    tab.key === subCurrent
                        ? 'bg-card text-foreground shadow-card'
                        : 'text-muted-foreground hover:text-foreground'
                "
                >{{ tab.label }}</Link
            >
        </nav>
        <!-- Menu 3 (owner pick C, 15 Dec 2026): the purchasing activity strip, on every Purchasing page. -->
        <PurchasingActivityStrip v-if="hub === 'purchasing'" />
    </div>
</template>
