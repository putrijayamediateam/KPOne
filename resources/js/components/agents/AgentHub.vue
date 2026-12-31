<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    computed,
    inject,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
} from 'vue';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Page review (owner, 8 Dec 2026), AI agents hub, option C: the five AI agent pages read as one page under one
 * title, with one sliding pill group (copied from CollectCloseTabs). A tab shows only for a person who may open that
 * page (the same permissions the routes check); each page keeps its own address, data and server calls. No counts on
 * the pills, so the bar keeps the same width on every page.
 */
type TabKey = 'agents' | 'office' | 'summary' | 'inbox' | 'apps';

defineProps<{ current: TabKey }>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const has = (name: string) => permissions.value.includes(name);
const hasBranch = computed(() => Boolean(page.props.branchContext?.active));

const tabs = computed(() =>
    [
        {
            key: 'agents' as const,
            label: 'All agents',
            href: '/agents',
            show: has('ai_agents.view.organisation'),
        },
        {
            key: 'office' as const,
            label: 'Agent office',
            href: '/agents/office',
            show: has('ai_agents.view.organisation'),
        },
        {
            key: 'summary' as const,
            label: 'Daily summary',
            href: '/agents/daily-summary',
            show: has('ai_daily_summary.view.branch'),
        },
        {
            key: 'inbox' as const,
            label: 'Approval inbox',
            href: '/agents/inbox',
            show: has('ai_proposals.view.branch') && hasBranch.value,
        },
        {
            key: 'apps' as const,
            label: 'Connected apps',
            href: '/agents/connected-apps',
            show: has('ai_connector.use.organisation'),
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
    // Centre the chosen pill before the sliding pill measures it, so it is in view on a phone.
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
// The Settings top already shows the title and the tabs.
const top = inject('settings-top', null);
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4" :class="top && 'hidden'">
        <PageHeader
            title="AI agents"
            description="AI agents suggest; people decide. They never change clinic data."
        >
            <template v-if="$slots.actions" #actions>
                <slot name="actions" />
            </template>
        </PageHeader>
        <nav
            v-if="!top && tabs.length > 1"
            ref="nav"
            aria-label="AI agents"
            class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
            :class="
                moreRight &&
                '[mask-image:linear-gradient(to_right,#000_calc(100%-4rem),transparent)]'
            "
            data-testid="agent-hub-tabs"
        >
            <SlidingPill remember="agents-hub" />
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
    </div>
</template>
