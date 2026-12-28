<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Page review 8 Dec 2026 (owner: "Two hubs"): one sliding pill group per Panel hub, copied from CollectCloseTabs.
 * A tab shows only for a person who may open that page (the same permissions the routes check); each page keeps
 * its own address, forms, data and server calls.
 */
// current: claims · follow-up · invoices · payments · reverse · lookup (claims hub); panels · prices · medicines (setup hub).
const props = defineProps<{
    hub: 'claims' | 'setup';
    current: string;
}>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const has = (...names: string[]) =>
    names.some((name) => permissions.value.includes(name));

const hubs = {
    claims: {
        label: 'Panel claims',
        tabs: () => [
            {
                key: 'claims',
                label: 'Claims',
                href: '/panel-claims',
                show: has('panel.claims.manage.branch'),
            },
            {
                key: 'follow-up',
                label: 'Follow-up',
                href: '/panel-claims/follow-up',
                show: has('panel.claims.manage.branch'),
            },
            {
                key: 'invoices',
                label: 'Panel invoices',
                href: '/panel-invoices',
                show: has('panel.invoices.export.branch'),
            },
            {
                key: 'payments',
                label: 'Panel payments',
                href: '/panel-remittances',
                show: has('panel.remittances.record.branch'),
            },
            {
                key: 'reverse',
                label: 'Reverse a payment',
                href: '/panel-payment-corrections',
                show: has('panel.claim_payments.reverse.branch'),
            },
            {
                key: 'lookup',
                label: 'Medicine lookup',
                href: '/panel-medicines',
                show: has('panel.work.view.branch'),
            },
        ],
    },
    setup: {
        label: 'Panel setup',
        tabs: () => [
            {
                key: 'panels',
                label: 'Panels',
                href: '/checkout-settings',
                show: has('panels.manage.organisation'),
            },
            {
                key: 'prices',
                label: 'Price changes',
                href: '/panel-price-changes',
                show: has(
                    'panel.prices.propose.organisation',
                    'panel.prices.approve.organisation',
                ),
            },
            {
                key: 'medicines',
                label: 'Medicine lists',
                href: '/panel-medicine-lists',
                show: has(
                    'panel.prices.propose.organisation',
                    'panel.prices.approve.organisation',
                ),
            },
        ],
    },
} as const;

// Billing and Panel page 9 (owner, 28 Dec 2026, from the prototype): one pill bar for the whole Panel menu. Panel setup is
// its last pill; its three pages are an underlined row below.
const setupTabs = computed(() => hubs.setup.tabs().filter((tab) => tab.show));
const pill = computed(() => (props.hub === 'setup' ? 'setup' : props.current));
const tabs = computed(() =>
    [
        ...hubs.claims.tabs(),
        {
            key: 'setup',
            label: 'Panel setup',
            href: setupTabs.value[0]?.href ?? '/checkout-settings',
            show: setupTabs.value.length > 0,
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
    <nav
        v-if="tabs.length > 1"
        ref="nav"
        aria-label="Panel"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        :class="
            moreRight &&
            '[mask-image:linear-gradient(to_right,#000_calc(100%-4rem),transparent)]'
        "
        :data-testid="`panel-${hub}-tabs`"
    >
        <SlidingPill :remember="`panel-${hub}`" />
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            prefetch
            :aria-current="tab.key === pill ? 'page' : undefined"
            class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
            :class="
                tab.key === pill
                    ? 'bg-card text-foreground shadow-card'
                    : 'text-muted-foreground hover:text-foreground'
            "
            >{{ tab.label }}</Link
        >
    </nav>
    <nav
        v-if="hub === 'setup' && setupTabs.length > 1"
        :aria-label="hubs.setup.label"
        class="flex max-w-full gap-[22px] overflow-x-auto border-b"
    >
        <Link
            v-for="tab in setupTabs"
            :key="tab.key"
            :href="tab.href"
            prefetch
            :aria-current="tab.key === current ? 'page' : undefined"
            class="-mb-px inline-flex min-h-11 shrink-0 items-center border-b-2 text-[14.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
            :class="
                tab.key === current
                    ? 'border-primary font-semibold text-primary'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            >{{ tab.label }}</Link
        >
    </nav>
</template>
