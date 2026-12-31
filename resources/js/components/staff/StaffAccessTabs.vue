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
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Page review (owner, 8 Dec 2026): the Staff & access hub. One sliding pill group links Staff, Branches, User access
 * and Audit logs, copied from CollectCloseTabs. A tab shows only for a person who may open that page (the same
 * permissions the routes check); each page keeps its own address, data and server calls.
 */
type TabKey = 'staff' | 'branches' | 'access' | 'audit';

defineProps<{ current: TabKey }>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const has = (...names: string[]) =>
    names.some((name) => permissions.value.includes(name));

const tabs = computed(() =>
    [
        {
            key: 'staff' as const,
            label: 'Staff',
            href: '/staff',
            show: has(
                'staff.view.own',
                'staff.view.branch',
                'staff.view.organisation',
            ),
        },
        {
            key: 'branches' as const,
            label: 'Branches',
            href: '/branches',
            show: has('branches.view.branch', 'branches.view.organisation'),
        },
        {
            key: 'access' as const,
            label: 'User access',
            href: '/access-control',
            show: has('access.view.organisation'),
        },
        {
            key: 'audit' as const,
            label: 'Audit logs',
            href: '/audit-logs',
            show: has('audit.view.organisation'),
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
    <nav
        v-if="!top && tabs.length > 1"
        ref="nav"
        aria-label="Staff and access"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        :class="
            moreRight &&
            '[mask-image:linear-gradient(to_right,#000_calc(100%-4rem),transparent)]'
        "
        data-testid="staff-access-tabs"
    >
        <SlidingPill remember="staff-access" />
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
