<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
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
    | 'triage'
    | 'suggestions'
    | 'mc';

defineProps<{ current: TabKey }>();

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
            label: 'Registration',
            href: '/registration-settings',
            show: settings && branch.value,
        },
        {
            key: 'consultation' as const,
            label: 'Consultation',
            href: '/consultation-settings',
            show: settings && branch.value,
        },
        {
            key: 'phrases' as const,
            label: 'Prescribing phrases',
            href: '/consultation-settings/phrases',
            show: settings && branch.value,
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
    ].filter((tab) => tab.show);
});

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
</script>

<template>
    <nav
        v-if="tabs.length > 1"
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
