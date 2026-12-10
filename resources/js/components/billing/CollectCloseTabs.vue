<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Clean Look (demo Billing "Collect and close"): one sliding pill group that links the four collect-and-close
 * pages. A tab shows only for a person who may open that page (the same permissions the routes check); each page
 * keeps its own forms, data and server calls.
 */
type TabKey = 'bills' | 'cash' | 'month' | 'terminal';

// Owner, 8 Dec 2026: no count and no bold on the chosen pill, so the bar has the same width on all four pages and
// the pill slides between the same places.
defineProps<{
    current: TabKey;
    label?: string;
}>();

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
            label: 'Card Terminal Reconciliation',
            href: '/payment-reconciliations',
            show: has('payments.reconcile.branch'),
        },
    ].filter((tab) => tab.show),
);

// One row that scrolls sideways on a phone; the right edge fades while more tabs are hidden there.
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
    // On a phone the bar scrolls: centre the chosen pill before the sliding pill measures it, so it is in view and
    // slides in from where it was on the page before.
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
    <!-- Owner, 8 Dec 2026 (page 39, "Instant pills"): the four pages read as one page. The tabs are one sliding pill
         group, and each loads on hover (Inertia prefetch), so a click switches at once; every page keeps its own
         address, forms and permissions. -->
    <nav
        v-if="tabs.length > 1"
        ref="nav"
        :aria-label="label ?? 'Collect and close'"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        :class="
            moreRight &&
            '[mask-image:linear-gradient(to_right,#000_calc(100%-4rem),transparent)]'
        "
        data-testid="collect-close-tabs"
    >
        <SlidingPill remember="collect-close" />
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
