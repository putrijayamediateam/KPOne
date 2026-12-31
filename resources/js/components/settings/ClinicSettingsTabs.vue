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
 * Page review (owner, 9 Dec 2026): the Clinic settings hub, copied from StaffAccessTabs. One sliding pill group links
 * the clinic settings pages. A tab shows only for a person who may open that page (the same permissions and active
 * branch the routes and ClinicManagementNavigation check); each page keeps its own address, data and server calls.
 */
type TabKey =
    | 'business'
    | 'registration'
    | 'consultation'
    | 'phrases'
    | 'options'
    | 'triage'
    | 'suggestions'
    | 'mc'
    | 'dispensary'
    | 'display';

// Rebuild page 12 (owner, 22 Dec 2026): pages rebuilt like the prototype show the tabs as an underline row, with the
// prototype's names; pages not rebuilt yet keep the sliding pill.
const props = withDefaults(
    defineProps<{ current: TabKey; variant?: 'pill' | 'underline' }>(),
    { variant: 'pill' },
);
const underline = computed(() => props.variant === 'underline');

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const branch = computed(
    () =>
        (page.props.branchContext as { active?: unknown } | null)?.active !=
        null,
);
const has = (name: string) => permissions.value.includes(name);

const tabs = computed(() => {
    const settings = has('catalogue.settings.manage.organisation');

    return [
        {
            key: 'business' as const,
            label: 'Business details',
            href: '/business-details',
            show: settings && branch.value,
        },
        {
            key: 'registration' as const,
            label: underline.value ? 'Registration settings' : 'Registration',
            href: '/registration-settings',
            show: settings && branch.value,
        },
        {
            key: 'consultation' as const,
            label: underline.value ? 'Consultation settings' : 'Consultation',
            href: '/consultation-settings',
            show: settings && branch.value,
        },
        {
            key: 'phrases' as const,
            label: 'Prescribing phrases',
            href: '/consultation-settings/phrases',
            show: settings && branch.value,
        },
        // Owner, 21 Dec 2026 (card A): Prescribing options moved here from Product & service.
        {
            key: 'options' as const,
            label: 'Prescribing options',
            href: '/inventory-services-settings/medicine-details',
            show: settings,
        },
        {
            key: 'triage' as const,
            label: 'Triage guideline',
            href: '/triage-guideline',
            show: has('triage.guideline.manage.organisation'),
        },
        {
            key: 'suggestions' as const,
            label: 'Clinical suggestions review',
            href: '/consultation-settings/review',
            show: has('clinical_suggestions.approve.organisation'),
        },
        {
            key: 'mc' as const,
            label: 'MC templates',
            href: '/medical-certificate-templates',
            show: settings,
        },
        // Clinic operation build (owner, 18-20 Dec 2026): Dispensary settings and the waiting-room display moved here from
        // the Consultation menu, behind their own permissions.
        {
            key: 'dispensary' as const,
            label: 'Dispensary settings',
            href: '/dispensary-settings',
            show: has('dispensary.settings.manage.branch') && branch.value,
        },
        {
            key: 'display' as const,
            label: 'Display settings',
            href: '/queue-display-settings',
            show:
                (has('queue_display.manage.organisation') ||
                    has('queue_display.manage.branch')) &&
                branch.value,
        },
    ].filter((tab) => tab.show);
});

// Owner pick A (23 Dec 2026): ten underline tabs wrapped to two rows, so the underline row groups them by work into six
// tabs; the five doctor pages sit under Consultation as a small pill row. Each page keeps its own address and permission.
const GROUP_LABEL: Record<TabKey, string> = {
    business: 'Business details',
    registration: 'Registration',
    consultation: 'Consultation',
    phrases: 'Consultation',
    options: 'Consultation',
    triage: 'Consultation',
    suggestions: 'Consultation',
    mc: 'Documents',
    dispensary: 'Dispensary',
    display: 'TV display',
};
const SUB_LABEL: Partial<Record<TabKey, string>> = {
    consultation: 'Diagnosis list',
};
const groups = computed(() => {
    const list: Array<{
        label: string;
        href: string;
        members: typeof tabs.value;
    }> = [];

    for (const tab of tabs.value) {
        const label = GROUP_LABEL[tab.key];
        const group = list.find((item) => item.label === label);

        if (group) {
            group.members.push(tab);
        } else {
            list.push({ label, href: tab.href, members: [tab] });
        }
    }

    return list;
});
const currentGroup = computed(() =>
    groups.value.find((group) =>
        group.members.some((tab) => tab.key === props.current),
    ),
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
    <template v-if="!top && underline && tabs.length > 1">
        <nav
            aria-label="Clinic settings"
            class="flex flex-wrap gap-x-[22px] border-b border-black/10 dark:border-white/10"
            data-testid="clinic-settings-tabs"
        >
            <Link
                v-for="group in groups"
                :key="group.label"
                :href="group.href"
                prefetch
                :aria-current="group === currentGroup ? 'page' : undefined"
                class="-mb-px border-b-2 px-0.5 pt-1.5 pb-[9px] text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="
                    group === currentGroup
                        ? 'border-[#006ae0] text-[#1d1d1f] dark:text-foreground'
                        : 'border-transparent text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400 dark:hover:text-foreground'
                "
                >{{ group.label }}</Link
            >
        </nav>
        <nav
            v-if="currentGroup && currentGroup.members.length > 1"
            :aria-label="`${currentGroup.label} pages`"
            class="relative mt-3.5 flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
            data-testid="clinic-settings-subtabs"
        >
            <SlidingPill remember="clinic-settings-sub" />
            <Link
                v-for="tab in currentGroup.members"
                :key="tab.key"
                :href="tab.href"
                prefetch
                :aria-current="tab.key === current ? 'page' : undefined"
                class="relative inline-flex min-h-11 shrink-0 items-center rounded-full px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                :class="
                    tab.key === current
                        ? 'bg-card text-foreground shadow-card'
                        : 'text-muted-foreground hover:text-foreground'
                "
                >{{ SUB_LABEL[tab.key] ?? tab.label }}</Link
            >
        </nav>
    </template>
    <nav
        v-else-if="!top && tabs.length > 1"
        ref="nav"
        aria-label="Clinic settings"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        :class="
            moreRight &&
            '[mask-image:linear-gradient(to_right,#000_calc(100%-4rem),transparent)]'
        "
        data-testid="clinic-settings-tabs"
    >
        <SlidingPill remember="clinic-settings" />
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
