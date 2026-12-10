<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * HR page hubs (owner, 8 Dec 2026): pages that belong together read as one page under sliding pill tabs, copied from
 * components/billing/CollectCloseTabs.vue. A tab shows only for a person who may open that page (the same
 * permissions the routes check); each page keeps its own address, forms, data and server calls.
 */
type Hub = 'time' | 'pay' | 'conduct' | 'people' | 'notices';
type Tab = { key: string; label: string; href: string; any: string[] };

const props = defineProps<{
    hub: Hub;
    current: string;
}>();

const HUBS: Record<Hub, { label: string; tabs: Tab[] }> = {
    time: {
        label: 'Time',
        tabs: [
            {
                key: 'roster',
                label: 'Roster',
                href: '/hr/roster',
                any: [
                    'hr.roster.view.own',
                    'hr.roster.manage.organisation',
                    'hr.roster.approve.organisation',
                ],
            },
            {
                key: 'open-shifts',
                label: 'Open shifts',
                href: '/hr/open-shifts',
                any: [
                    'hr.open_shifts.request.own',
                    'hr.open_shifts.manage.organisation',
                    'hr.locum_availability.propose.own',
                ],
            },
            {
                key: 'leave',
                label: 'Leave',
                href: '/hr/leave',
                any: [
                    'hr.leave.request.own',
                    'hr.leave.approve.organisation',
                    'hr.leave.manage.organisation',
                ],
            },
            {
                key: 'attendance',
                label: 'Attendance',
                href: '/hr/attendance',
                any: [
                    'hr.attendance.clock.own',
                    'hr.attendance.review.organisation',
                ],
            },
        ],
    },
    pay: {
        label: 'Pay',
        tabs: [
            {
                key: 'payroll',
                label: 'Payroll',
                href: '/hr/payroll',
                any: [
                    'hr.payroll.prepare.organisation',
                    'hr.payroll.export.organisation',
                ],
            },
            {
                key: 'locum-pay',
                label: 'Locum pay',
                href: '/hr/locum-pay',
                any: [
                    'hr.locum_pay.view.own',
                    'hr.locum_pay.manage.organisation',
                    'hr.locum_pay.finance.organisation',
                ],
            },
            {
                key: 'labour-cost',
                label: 'Labour cost',
                href: '/hr/labour-cost',
                any: ['hr.labour_cost.view.organisation'],
            },
            {
                key: 'claims',
                label: 'Staff claims',
                href: '/hr/claims',
                any: [
                    'hr.claims.submit.own',
                    'hr.claims.approve.organisation',
                    'hr.claims.pay.organisation',
                    'hr.claims.manage.organisation',
                ],
            },
        ],
    },
    // People and Notices (owner hubs, 9 Dec 2026): detail pages (Staff file, Letter) and /clinician-credentials/me are
    // not tabs.
    people: {
        label: 'People',
        tabs: [
            {
                key: 'records',
                label: 'Staff files',
                href: '/hr/records',
                any: ['hr.records.view.own', 'hr.records.view.organisation'],
            },
            {
                key: 'credentials',
                label: 'Credentials',
                href: '/hr/credentials',
                any: [
                    'hr.credentials.view.own',
                    'hr.credentials.manage.organisation',
                ],
            },
            {
                key: 'clinician-credentials',
                label: 'Clinician credentials',
                href: '/clinician-credentials',
                any: ['clinician_credentials.manage.organisation'],
            },
            {
                key: 'applications',
                label: 'Job applications',
                href: '/hr/applications',
                any: ['hr.applications.manage.organisation'],
            },
        ],
    },
    notices: {
        label: 'Notices',
        tabs: [
            {
                key: 'memos',
                label: 'Memos',
                href: '/hr/memos',
                any: ['hr.memos.read.own', 'hr.memos.publish.organisation'],
            },
            {
                key: 'sops',
                label: 'SOPs',
                href: '/hr/sops',
                any: ['hr.sops.acknowledge.own', 'hr.sops.manage.organisation'],
            },
            {
                key: 'letters',
                label: 'Letters',
                href: '/hr/letters',
                any: ['hr.records.view.own', 'hr.letters.issue.organisation'],
            },
            {
                key: 'messages',
                label: 'Messages',
                href: '/hr/messages',
                any: [
                    'hr.messages.receive.own',
                    'hr.messages.manage.organisation',
                ],
            },
        ],
    },
    conduct: {
        label: 'Conduct',
        tabs: [
            {
                key: 'incidents',
                label: 'Incidents',
                href: '/hr/incidents',
                any: [
                    'hr.incidents.report.own',
                    'hr.incidents.manage.organisation',
                ],
            },
            {
                key: 'discipline',
                label: 'Discipline',
                href: '/hr/discipline',
                any: ['hr.discipline.manage.organisation'],
            },
            {
                key: 'appraisals',
                label: 'Appraisals',
                href: '/hr/appraisals',
                any: [
                    'hr.appraisal.view.own',
                    'hr.appraisal.manage.organisation',
                ],
            },
        ],
    },
};

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const tabs = computed(() =>
    HUBS[props.hub].tabs.filter((tab) =>
        tab.any.some((name) => permissions.value.includes(name)),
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
// The page title sits just before these tabs; its width changes per page ("Payroll", "Locum pay"), so the tabs would
// jump sideways on every switch (owner, 9 Dec 2026). Reserve the widest title of the hub so the tabs stay put.
const holdTitleWidth = () => {
    const title =
        nav.value?.parentElement?.querySelector<HTMLElement>(':scope > h1');

    if (!title || !title.parentElement) {
        return;
    }

    const probe = title.cloneNode() as HTMLElement;
    probe.style.cssText =
        'position:absolute;visibility:hidden;white-space:nowrap;min-width:0;width:auto';
    title.parentElement.appendChild(probe);
    const widest = Math.max(
        ...HUBS[props.hub].tabs.map((tab) => {
            probe.textContent = tab.label;

            return probe.offsetWidth;
        }),
    );
    probe.remove();
    title.style.minWidth = `${Math.ceil(widest)}px`;
};
let resizeObserver: ResizeObserver | undefined;
onMounted(() => {
    holdTitleWidth();
    window.addEventListener('resize', holdTitleWidth, { passive: true });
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
    window.removeEventListener('resize', holdTitleWidth);
    nav.value?.removeEventListener?.('scroll', updateFade);
    resizeObserver?.disconnect();
});
</script>

<template>
    <nav
        v-if="tabs.length > 1"
        ref="nav"
        :aria-label="HUBS[hub].label"
        class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
        :class="
            moreRight &&
            '[mask-image:linear-gradient(to_right,#000_calc(100%-4rem),transparent)]'
        "
        data-testid="hr-hub-tabs"
    >
        <SlidingPill :remember="`hr-hub-${hub}`" />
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
