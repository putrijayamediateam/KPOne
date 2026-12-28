<script setup lang="ts">
// HR-7a /hr/payroll: Pay profiles, Tables and Settings for payroll preparers and approvers (HR-PLAN 14.2 and 14.6, with
// Daniel's early look folded in). Nothing is calculated yet: payroll runs come with HR-7b. KPJaya ships no statutory
// number, makes no payment and files nothing.
import { Head } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import AccountantNote from '@/components/hr/payroll/AccountantNote.vue';
import ExportsTab from '@/components/hr/payroll/ExportsTab.vue';
import MtdScheduleSheet from '@/components/hr/payroll/MtdScheduleSheet.vue';
import ProfileSheet from '@/components/hr/payroll/ProfileSheet.vue';
import RunsTab from '@/components/hr/payroll/RunsTab.vue';
import TableSheet from '@/components/hr/payroll/TableSheet.vue';
import {
    day,
    on,
    profileWords,
    tableWords,
    tone,
} from '@/components/hr/payroll/types';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyFacts from '@/components/hr/policies/PolicyFacts.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import PolicyVersions from '@/components/hr/policies/PolicyVersions.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
import { usePayrollPage } from '@/composables/hr/usePayrollPage';
import type { PayrollPageProps } from '@/composables/hr/usePayrollPage';
import { HR_NOTE, HR_ROW } from '@/lib/hr-ui';

const props = defineProps<PayrollPageProps>();
const {
    errors,
    failure,
    tabs,
    selectTab,
    money,
    rateLine,
    busy,
    anyDialog,
    profileSheet,
    enterFor,
    tableSheet,
    mtdSheet,
    decision,
    askDecide,
    noun,
    decide,
    withdrawing,
    askWithdraw,
    withdraw,
    profileTarget,
    tableTarget,
    mtdTarget,
    groupForm,
    openGroup,
    saveGroup,
    schemeFlags,
    typeForm,
    openType,
    saveType,
    unusedSuggestions,
    lineTypes,
    saveLineTypes,
    rates,
    saveRates,
} = usePayrollPage(props);

// Pay group and pay item type panels (owner picked A, 9 Dec): the band repeats what is typed.
const groupChips = computed(() => [
    ...(groupForm.payDay.toString().trim()
        ? [`Paid on day ${groupForm.payDay.toString().trim()}`]
        : []),
    ...(groupForm.group ? [groupForm.isActive ? 'In use' : 'Not in use'] : []),
    'Each pay profile belongs to one pay group',
]);
const typeKindLabel = computed(
    () =>
        props.payroll.options.kinds.find(
            (k) => String(k.value) === typeForm.kind,
        )?.label ?? 'Pay item type',
);
const typeChips = computed(() => {
    const on = schemeFlags.filter((f) => typeForm.flags[f.key]);

    return [
        on.length
            ? `Counts for ${on.map((f) => f.label).join(' · ')}`
            : 'Not counted as wages',
        ...(typeForm.type
            ? [
                  typeForm.isActive ? 'In use' : 'Not in use',
                  'Saves a new version',
              ]
            : []),
    ];
});
const sheetPill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';

// Page 81 layout C (owner, 9 Dec 2026): a blue hero, people as compact rows with a filter, Settings in section tabs.
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_GLOW =
    'pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]';
const HERO_TILE =
    'relative flex min-w-36 flex-1 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:flex-none';

type PeopleFilter = 'all' | 'waiting' | 'missing';
type Person = NonNullable<typeof props.payroll.profiles>['people'][number];
const peopleFilter = ref<PeopleFilter>('all');
const isWaiting = (p: Person) => !!p.waiting;
const isMissing = (p: Person) => !p.current && !p.outside;
const people = computed(() => props.payroll.profiles?.people ?? []);
const peopleCounts = computed(() => ({
    waiting: people.value.filter(isWaiting).length,
    missing: people.value.filter(isMissing).length,
    confirmed: people.value.filter((p) => p.current && !p.outside).length,
}));
// Waiting profiles first, then the server's order.
const shownPeople = computed(() =>
    people.value
        .filter((p) =>
            peopleFilter.value === 'waiting'
                ? isWaiting(p)
                : peopleFilter.value === 'missing'
                  ? isMissing(p)
                  : true,
        )
        .sort((a, b) => Number(isWaiting(b)) - Number(isWaiting(a))),
);
const peopleFilters = computed(() => [
    { value: 'all' as const, label: 'All', count: null },
    {
        value: 'waiting' as const,
        label: 'Waiting',
        count: peopleCounts.value.waiting,
    },
    {
        value: 'missing' as const,
        label: 'No profile',
        count: peopleCounts.value.missing,
    },
]);
const initials = (name: string) => {
    const words = name.split(/\s+/).filter(Boolean);

    return (
        (words[0]?.[0] ?? '') +
        (words.length > 1 ? (words.at(-1)?.[0] ?? '') : '')
    ).toUpperCase();
};

type SettingsSection = 'groups' | 'types' | 'lines' | 'rates';
const settingsSections: { value: SettingsSection; label: string }[] = [
    { value: 'groups', label: 'Pay groups' },
    { value: 'types', label: 'Pay item types' },
    { value: 'lines', label: 'Run line types' },
    { value: 'rates', label: 'Rates' },
];
const entryName = (target: Parameters<typeof noun>[0]) => {
    const name = noun(target);

    return name.charAt(0).toUpperCase() + name.slice(1);
};
const decisionText = computed(() =>
    decision.action === 'reject'
        ? 'The rejection is kept with its reason; enter a new one to correct it.'
        : decision.target?.kind === 'table'
          ? 'Compare every band with the official table. A checked table never changes.'
          : decision.target?.kind === 'mtd'
            ? "Compare every band and relief with LHDN's published schedule. KPJaya works out MTD with it for that year, and it never changes."
            : 'It counts from that date and never changes; a later change is a new profile.',
);
const settingsSection = ref<SettingsSection>('groups');
// Tables and Settings are pages of HR Policies (owner, 28 Dec 2026).
const policySection = computed(() =>
    props.payroll.tab === 'tables'
        ? 'tables'
        : props.payroll.tab === 'settings'
          ? 'payroll'
          : null,
);
const linesOpen = ref(false);
const ratesOpen = ref(false);
const lineFacts = computed(() => {
    const saved = props.payroll.settings?.lineTypes;
    const name = (
        options: { value: string | number; label: string }[],
        id?: string | number | null,
    ) => options.find((o) => String(o.value) === String(id))?.label;
    const { allowanceTypes, deductionTypes, refundTypes } =
        props.payroll.options;

    return [
        {
            label: 'Overtime',
            value: name(allowanceTypes, saved?.overtime) ?? 'Not set',
        },
        {
            label: 'Unpaid leave',
            value: name(deductionTypes, saved?.unpaidLeave) ?? 'Not set',
        },
        {
            label: 'Staff claim refunds',
            value: name(refundTypes, saved?.claim) ?? 'Not set',
        },
    ];
});
</script>

<template>
    <Head :title="policySection ? 'HR Policies' : 'Payroll'" />
    <HrPolicies v-if="policySection" :section="policySection" />
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-payroll"
    >
        <PageHeader
            v-if="!policySection"
            eyebrow="Human Capital"
            title="Payroll"
        >
            <template #title-extra>
                <HrHubTabs hub="pay" current="payroll" />
            </template>
            <template v-if="tabs.length > 1" #actions>
                <nav
                    aria-label="Payroll sections"
                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                >
                    <SlidingPill remember="hr-payroll-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            payroll.tab === t.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-current="
                            payroll.tab === t.value ? 'page' : undefined
                        "
                        :data-test="`payroll-tab-${t.value}`"
                        @click="selectTab(t.value)"
                    >
                        {{ t.label }}
                    </button>
                </nav>
            </template>
        </PageHeader>
        <!-- Owner, 9 Dec 2026: the two notes fold away, as on the payroll run. -->
        <details
            v-if="!policySection"
            class="group -mt-2 rounded-[26px] bg-card text-sm shadow-card ring-1 ring-foreground/[0.04]"
            data-test="payroll-about"
        >
            <summary
                class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-[26px] px-4 font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
            >
                About payroll
                <ChevronDown
                    class="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                    aria-hidden="true"
                />
            </summary>
            <div class="flex flex-col gap-1 px-4 pb-4">
                <p class="text-[13px] text-muted-foreground">
                    Payroll runs, pay profiles, statutory tables and pay
                    settings. Each one is checked before it counts.
                    <span
                        class="ml-1 inline-flex rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground"
                        >KPJaya makes no payment and files nothing.</span
                    >
                </p>
                <AccountantNote />
            </div>
        </details>

        <div class="flex min-w-0 flex-col gap-4">
            <ErrorState v-if="failure && !anyDialog" :message="failure" />

            <RunsTab
                v-if="payroll.tab === 'runs' && payroll.runs"
                :runs="payroll.runs.runs"
                :months="payroll.runs.months"
                :groups="payroll.options.groups"
                :ready="payroll.setUp.groups && payroll.setUp.checkedTables"
                :prepare-refusal="payroll.runs.prepareRefusal"
            />

            <ExportsTab
                v-if="payroll.tab === 'exports' && payroll.exports"
                :runs="payroll.exports.runs"
            />

            <!-- Pay profiles -->
            <section
                v-if="payroll.tab === 'profiles' && payroll.profiles"
                aria-labelledby="profiles-title"
                class="flex flex-col gap-3"
                data-test="pay-profiles"
            >
                <div :class="HERO">
                    <span aria-hidden="true" :class="HERO_GLOW"></span>
                    <div class="relative min-w-0 flex-1">
                        <h2 id="profiles-title" class="text-[13px] opacity-85">
                            Pay profiles
                        </h2>
                        <p
                            class="mt-1 text-[28px] leading-tight font-bold tracking-[-0.03em] lg:text-[36px]"
                        >
                            {{ payroll.profiles.missingCount }}
                            without a confirmed profile
                        </p>
                        <p
                            class="mt-1 text-[13px] opacity-90"
                            data-test="managers-outside"
                        >
                            A second person confirms each profile before it
                            counts. In this first version, the Director's and
                            the HR Manager's own pay is kept outside KPJaya.
                        </p>
                    </div>
                    <div class="relative flex flex-wrap gap-2.5">
                        <div :class="HERO_TILE">
                            <span class="text-[12px] opacity-85"
                                >Waiting to confirm</span
                            ><span class="text-[22px] font-bold tabular-nums">{{
                                payroll.profiles.waitingCount
                            }}</span>
                        </div>
                        <div :class="HERO_TILE">
                            <span class="text-[12px] opacity-85">Confirmed</span
                            ><span class="text-[22px] font-bold tabular-nums">{{
                                peopleCounts.confirmed
                            }}</span>
                        </div>
                    </div>
                </div>
                <div
                    v-if="people.length"
                    class="relative inline-flex w-fit max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                    role="group"
                    aria-label="Show"
                    data-test="people-filter"
                >
                    <SlidingPill remember="hr-payroll-people" />
                    <button
                        v-for="f in peopleFilters"
                        :key="f.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            peopleFilter === f.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="peopleFilter === f.value"
                        @click="peopleFilter = f.value"
                    >
                        {{ f.label
                        }}<span
                            v-if="f.count !== null"
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ f.count }}</span
                        >
                    </button>
                </div>
                <EmptyState
                    v-if="!payroll.setUp.groups"
                    title="No pay group yet."
                    description="Add a pay group in Settings first; each pay profile belongs to one."
                />
                <EmptyState
                    v-else-if="!payroll.profiles.people.length"
                    title="No staff files yet."
                    description="Pay profiles are entered for staff who have a staff file."
                />
                <p
                    v-else-if="!shownPeople.length"
                    class="text-sm text-muted-foreground"
                >
                    Nobody here. Choose All to see everyone.
                </p>
                <div
                    v-if="shownPeople.length"
                    class="flex flex-col rounded-[26px] bg-card px-2 py-1 shadow-card ring-1 ring-foreground/[0.04]"
                >
                    <div
                        class="hidden gap-3 px-3 pt-3 pb-2 text-[12px] font-semibold text-muted-foreground lg:grid lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1.6fr)_8.5rem_11rem]"
                        aria-hidden="true"
                    >
                        <span>Person</span><span>Pay in force</span
                        ><span>Status</span><span></span>
                    </div>
                    <article
                        v-for="person in shownPeople"
                        :key="person.id"
                        class="flex flex-col gap-3 border-t border-foreground/[0.06] px-3 py-3 first-of-type:border-t-0"
                        :aria-labelledby="`person-${person.id}`"
                        data-test="pay-person"
                    >
                        <div
                            class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1.6fr)_8.5rem_11rem]"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    aria-hidden="true"
                                    class="flex size-9 flex-none items-center justify-center rounded-full bg-primary/10 text-[12px] font-semibold text-primary"
                                    >{{ initials(person.name) }}</span
                                >
                                <div class="min-w-0">
                                    <h3
                                        :id="`person-${person.id}`"
                                        class="text-[14px] font-semibold break-words"
                                    >
                                        {{ person.name }}
                                    </h3>
                                    <p
                                        v-if="!person.active"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Account inactive
                                    </p>
                                </div>
                            </div>
                            <div class="min-w-0 text-sm">
                                <p
                                    v-if="person.outside"
                                    class="text-muted-foreground"
                                    data-test="pay-outside"
                                >
                                    Pay kept outside KPJaya in this version.
                                </p>
                                <div
                                    v-else-if="person.current"
                                    class="flex flex-col gap-0.5"
                                    data-test="profile-current"
                                >
                                    <p class="font-semibold tabular-nums">
                                        {{ rateLine(person.current) }}
                                    </p>
                                    <p class="text-muted-foreground">
                                        {{ person.current.payGroup }} · from
                                        {{ day(person.current.effectiveFrom) }}
                                    </p>
                                    <p
                                        v-if="
                                            person.current.schemes.length ||
                                            person.current.items.length
                                        "
                                        class="text-muted-foreground tabular-nums"
                                    >
                                        <template
                                            v-for="(part, i) in [
                                                ...person.current.schemes,
                                                ...person.current.items.map(
                                                    (item) =>
                                                        `${item.name} ${money(item.amountSen)}`,
                                                ),
                                            ]"
                                            :key="i"
                                            ><template v-if="i > 0">
                                                · </template
                                            >{{ part }}</template
                                        >
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        Confirmed by
                                        {{ person.current.decidedBy }}
                                    </p>
                                </div>
                                <p
                                    v-else-if="!person.waiting"
                                    class="text-muted-foreground"
                                >
                                    No confirmed pay profile.
                                </p>
                                <p v-else class="text-muted-foreground">
                                    No pay profile in force yet.
                                </p>
                            </div>
                            <div>
                                <StatusBadge
                                    v-if="person.waiting"
                                    status="waiting"
                                    :label="profileWords.waiting"
                                    :tone="tone('waiting')"
                                />
                                <StatusBadge
                                    v-else-if="
                                        person.current && !person.outside
                                    "
                                    status="confirmed"
                                    :label="profileWords.confirmed"
                                    :tone="tone('confirmed')"
                                />
                                <span
                                    v-else-if="!person.outside"
                                    class="inline-flex rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground"
                                    >No profile</span
                                >
                            </div>
                            <div class="lg:justify-self-end lg:text-right">
                                <Button
                                    v-if="
                                        payroll.setUp.groups &&
                                        !person.outside &&
                                        !person.enterRefusal
                                    "
                                    variant="outline"
                                    size="sm"
                                    class="max-lg:min-h-11"
                                    data-test="profile-enter"
                                    @click="enterFor(person)"
                                    >{{
                                        person.current
                                            ? 'Change pay profile'
                                            : 'Enter pay profile'
                                    }}</Button
                                >
                                <p
                                    v-else-if="
                                        person.enterRefusal &&
                                        !person.waiting &&
                                        !person.outside
                                    "
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ person.enterRefusal }}
                                </p>
                            </div>
                        </div>

                        <div v-if="!person.outside && person.waiting">
                            <div
                                v-if="person.waiting"
                                class="flex flex-col gap-1 rounded-[18px] bg-warning-wash/60 p-3 lg:ml-12"
                                data-test="profile-waiting"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span class="text-sm font-medium">New</span>
                                    <StatusBadge
                                        status="waiting"
                                        :label="profileWords.waiting"
                                        :tone="tone('waiting')"
                                    />
                                </div>
                                <p class="text-sm tabular-nums">
                                    {{ rateLine(person.waiting) }}
                                    <template v-if="person.current"
                                        >(now
                                        {{
                                            money(person.current.rateSen)
                                        }})</template
                                    >
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ person.waiting.payGroup }} · from
                                    {{ day(person.waiting.effectiveFrom) }}
                                </p>
                                <p
                                    v-if="person.waiting.schemes.length"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ person.waiting.schemes.join(' · ') }}
                                </p>
                                <ul
                                    v-if="person.waiting.items.length"
                                    class="text-sm tabular-nums"
                                >
                                    <li
                                        v-for="(item, i) in person.waiting
                                            .items"
                                        :key="i"
                                    >
                                        {{ item.name }} ·
                                        {{ money(item.amountSen) }}
                                    </li>
                                </ul>
                                <p class="text-xs text-muted-foreground">
                                    Entered by {{ person.waiting.enteredBy }} on
                                    {{ on(person.waiting.enteredAt) }}
                                </p>
                                <div
                                    class="mt-1 flex flex-wrap items-center gap-2"
                                >
                                    <template v-if="person.waiting.canDecide">
                                        <Button
                                            variant="outline"
                                            class="max-lg:min-h-11"
                                            data-test="profile-confirm"
                                            @click="
                                                askDecide(
                                                    profileTarget(
                                                        person,
                                                        person.waiting,
                                                    ),
                                                    'check',
                                                )
                                            "
                                            >Confirm</Button
                                        >
                                        <Button
                                            variant="outline"
                                            class="max-lg:min-h-11"
                                            data-test="profile-reject"
                                            @click="
                                                askDecide(
                                                    profileTarget(
                                                        person,
                                                        person.waiting,
                                                    ),
                                                    'reject',
                                                )
                                            "
                                            >Reject</Button
                                        >
                                    </template>
                                    <p
                                        v-else-if="person.waiting.decideRefusal"
                                        class="text-sm text-muted-foreground"
                                    >
                                        {{ person.waiting.decideRefusal }}
                                    </p>
                                    <Button
                                        v-if="person.waiting.canWithdraw"
                                        variant="outline"
                                        class="max-lg:min-h-11"
                                        data-test="profile-withdraw"
                                        @click="
                                            askWithdraw(
                                                profileTarget(
                                                    person,
                                                    person.waiting,
                                                ),
                                            )
                                        "
                                        >Withdraw</Button
                                    >
                                </div>
                            </div>
                        </div>

                        <p
                            v-if="person.upcoming"
                            class="text-sm text-muted-foreground tabular-nums lg:ml-12"
                        >
                            From {{ day(person.upcoming.effectiveFrom) }}:
                            {{ rateLine(person.upcoming) }} (confirmed)
                        </p>
                        <details
                            v-if="person.earlier.length"
                            class="text-sm lg:ml-12"
                        >
                            <summary
                                class="flex min-h-11 cursor-pointer items-center text-muted-foreground lg:min-h-0"
                            >
                                Earlier pay profiles ({{
                                    person.earlier.length
                                }})
                            </summary>
                            <ul class="mt-2 flex flex-col gap-1">
                                <li
                                    v-for="p in person.earlier"
                                    :key="p.id"
                                    class="tabular-nums"
                                >
                                    {{ day(p.effectiveFrom) }} ·
                                    {{ rateLine(p) }} ·
                                    {{ profileWords[p.status]
                                    }}<template v-if="p.reason"
                                        >: {{ p.reason }}</template
                                    >
                                </li>
                            </ul>
                        </details>
                    </article>
                </div>
            </section>

            <!-- Tables, a page of HR Policies -->
            <template v-if="payroll.tab === 'tables' && payroll.tables">
                <PolicyCard
                    title="Statutory tables"
                    sub="EPF, SOCSO, EIS and the HRD Corp levy, entered by the clinic from the official tables. KPJaya ships no statutory number."
                    data-test="statutory-tables"
                >
                    <template #actions
                        ><Button
                            class="min-h-11 sm:min-h-9"
                            data-test="table-enter"
                            @click="tableSheet = true"
                            >Enter a table</Button
                        ></template
                    >
                    <EmptyState
                        v-if="!payroll.tables.tables.length"
                        title="No tables checked yet."
                        description="Enter a table from the official figures; it counts after it is checked."
                    />
                </PolicyCard>
                <div
                    v-if="payroll.tables.tables.length"
                    class="grid items-start gap-4 xl:grid-cols-2"
                >
                    <PolicyCard
                        v-for="t in payroll.tables.tables"
                        :key="t.id"
                        :title="`${t.schemeLabel} · ${t.category}`"
                        :sub="`From ${day(t.effectiveFrom)} · ${t.roundingLabel} · Source: ${t.sourceNote}`"
                        data-test="statutory-table"
                    >
                        <template #chip
                            ><StatusBadge
                                :status="t.status"
                                :label="
                                    t.reason
                                        ? `${tableWords[t.status]}: ${t.reason}`
                                        : tableWords[t.status]
                                "
                                :tone="tone(t.status)"
                        /></template>
                        <ul class="flex flex-col sm:hidden" aria-label="Bands">
                            <li
                                v-for="(r, i) in t.rows"
                                :key="i"
                                class="border-t border-border/60 py-2 text-[13.5px]"
                            >
                                <dl class="flex flex-col gap-0.5">
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-muted-foreground">
                                            Wages from
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{ r.from }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-muted-foreground">
                                            To
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{ r.to ?? 'and above' }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-muted-foreground">
                                            Employee
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{ r.employee }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between gap-3">
                                        <dt class="text-muted-foreground">
                                            Employer
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{ r.employer }}
                                        </dd>
                                    </div>
                                </dl>
                            </li>
                        </ul>
                        <PolicyTable
                            class="max-sm:hidden"
                            caption="Bands"
                            :heads="[
                                'Wages from',
                                'To',
                                'Employee',
                                'Employer',
                            ]"
                        >
                            <tr v-for="(r, i) in t.rows" :key="i">
                                <td class="tabular-nums">{{ r.from }}</td>
                                <td class="tabular-nums">
                                    {{ r.to ?? 'and above' }}
                                </td>
                                <td class="tabular-nums">{{ r.employee }}</td>
                                <td class="text-left! tabular-nums">
                                    {{ r.employer }}
                                </td>
                            </tr>
                        </PolicyTable>
                        <p :class="HR_NOTE">
                            Entered by {{ t.enteredBy }} on {{ on(t.enteredAt)
                            }}<template v-if="t.decidedBy && t.decidedAt">
                                ·
                                {{
                                    t.status === 'rejected'
                                        ? 'Rejected'
                                        : 'Checked'
                                }}
                                by {{ t.decidedBy }} on
                                {{ on(t.decidedAt) }}</template
                            >
                        </p>
                        <div
                            v-if="t.status === 'entered'"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <template v-if="t.canDecide">
                                <Button
                                    class="min-h-11 bg-success text-white hover:bg-success/90 sm:min-h-9"
                                    data-test="table-check"
                                    @click="askDecide(tableTarget(t), 'check')"
                                    >Check</Button
                                >
                                <Button
                                    variant="outline"
                                    class="min-h-11 border-destructive/40 text-destructive hover:text-destructive sm:min-h-9"
                                    data-test="table-reject"
                                    @click="askDecide(tableTarget(t), 'reject')"
                                    >Reject</Button
                                >
                            </template>
                            <p
                                v-else-if="t.decideRefusal"
                                class="text-sm text-muted-foreground"
                            >
                                {{ t.decideRefusal }}
                            </p>
                            <Button
                                v-if="t.canWithdraw"
                                variant="outline"
                                class="min-h-11 sm:min-h-9"
                                data-test="table-withdraw"
                                @click="askWithdraw(tableTarget(t))"
                                >Withdraw</Button
                            >
                        </div>
                    </PolicyCard>
                </div>

                <!-- HR-7d: the yearly MTD schedules (HR-PLAN 18.2), after the statutory tables. -->
                <PolicyCard
                    title="MTD (PCB) schedules"
                    sub="The year's chargeable income bands and reliefs, entered by the clinic from LHDN's published schedule. Once checked, KPJaya works out MTD on monthly runs for staff whose pay profile has MTD details. KPJaya ships no tax number."
                    data-test="mtd-schedules"
                >
                    <template #actions
                        ><Button
                            class="min-h-11 sm:min-h-9"
                            data-test="mtd-enter"
                            @click="mtdSheet = true"
                            >Enter an MTD schedule</Button
                        ></template
                    >
                    <EmptyState
                        v-if="!payroll.tables.mtdSchedules.length"
                        title="No MTD schedule yet."
                        description="Until a schedule is checked for the year, MTD is typed for each person on each run."
                    />
                </PolicyCard>
                <PolicyCard
                    v-for="m in payroll.tables.mtdSchedules"
                    :key="m.id"
                    :title="`MTD schedule · ${m.year}`"
                    :sub="`${m.rounding} · nothing deducted below ${m.minimum} · Source: ${m.sourceNote}`"
                    data-test="mtd-schedule"
                >
                    <template #chip
                        ><StatusBadge
                            :status="m.status"
                            :label="
                                m.reason
                                    ? `${tableWords[m.status]}: ${m.reason}`
                                    : tableWords[m.status]
                            "
                            :tone="tone(m.status)"
                    /></template>
                    <PolicyFacts
                        :facts="
                            m.reliefs.map((r) => ({
                                label: r.label,
                                value: r.amount,
                            }))
                        "
                    />
                    <ul class="flex flex-col sm:hidden" aria-label="Bands">
                        <li
                            v-for="(r, i) in m.rows"
                            :key="i"
                            class="border-t border-border/60 py-2 text-[13.5px]"
                        >
                            <dl class="flex flex-col gap-0.5">
                                <div class="flex justify-between gap-3">
                                    <dt class="text-muted-foreground">
                                        From (M)
                                    </dt>
                                    <dd class="tabular-nums">{{ r.from }}</dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-muted-foreground">To</dt>
                                    <dd class="tabular-nums">
                                        {{ r.to ?? 'and above' }}
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-muted-foreground">
                                        Rate (R)
                                    </dt>
                                    <dd class="tabular-nums">{{ r.rate }}</dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-muted-foreground">
                                        Tax on M, categories 1 and 3
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{ r.baseCat13 }}
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <dt class="text-muted-foreground">
                                        Tax on M, category 2
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{ r.baseCat2 }}
                                    </dd>
                                </div>
                            </dl>
                        </li>
                    </ul>
                    <PolicyTable
                        class="max-sm:hidden"
                        caption="Bands"
                        :heads="[
                            'From (M)',
                            'To',
                            'Rate (R)',
                            'Tax on M, categories 1 and 3',
                            'Tax on M, category 2',
                        ]"
                    >
                        <tr v-for="(r, i) in m.rows" :key="i">
                            <td class="tabular-nums">{{ r.from }}</td>
                            <td class="tabular-nums">
                                {{ r.to ?? 'and above' }}
                            </td>
                            <td class="tabular-nums">{{ r.rate }}</td>
                            <td class="tabular-nums">{{ r.baseCat13 }}</td>
                            <td class="text-left! tabular-nums">
                                {{ r.baseCat2 }}
                            </td>
                        </tr>
                    </PolicyTable>
                    <p :class="HR_NOTE">
                        Entered by {{ m.enteredBy }} on {{ on(m.enteredAt)
                        }}<template v-if="m.decidedBy && m.decidedAt">
                            ·
                            {{
                                m.status === 'rejected' ? 'Rejected' : 'Checked'
                            }}
                            by {{ m.decidedBy }} on
                            {{ on(m.decidedAt) }}</template
                        >
                    </p>
                    <div
                        v-if="m.status === 'entered'"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <template v-if="m.canDecide">
                            <Button
                                class="min-h-11 bg-success text-white hover:bg-success/90 sm:min-h-9"
                                data-test="mtd-check"
                                @click="askDecide(mtdTarget(m), 'check')"
                                >Check</Button
                            >
                            <Button
                                variant="outline"
                                class="min-h-11 border-destructive/40 text-destructive hover:text-destructive sm:min-h-9"
                                data-test="mtd-reject"
                                @click="askDecide(mtdTarget(m), 'reject')"
                                >Reject</Button
                            >
                        </template>
                        <p
                            v-else-if="m.decideRefusal"
                            class="text-sm text-muted-foreground"
                        >
                            {{ m.decideRefusal }}
                        </p>
                        <Button
                            v-if="m.canWithdraw"
                            variant="outline"
                            class="min-h-11 sm:min-h-9"
                            data-test="mtd-withdraw"
                            @click="askWithdraw(mtdTarget(m))"
                            >Withdraw</Button
                        >
                    </div>
                </PolicyCard>
            </template>

            <!-- Settings, a page of HR Policies -->
            <template v-if="payroll.tab === 'settings' && payroll.settings">
                <PolicyCard
                    title="Payroll settings"
                    data-test="payroll-settings"
                >
                    <PolicyTabs
                        v-model="settingsSection"
                        :options="settingsSections"
                        label="Payroll settings"
                        remember="hr-payroll-settings"
                        data-test="settings-sections"
                    />
                </PolicyCard>
                <PolicyCard
                    v-if="settingsSection === 'groups'"
                    title="Pay groups"
                >
                    <template #actions
                        ><Button
                            class="min-h-11 sm:min-h-9"
                            data-test="group-add"
                            @click="openGroup(null)"
                            >Add a pay group</Button
                        ></template
                    >
                    <EmptyState
                        v-if="!payroll.settings.groups.length"
                        title="No pay group yet."
                        description="For example one monthly group for everyone."
                    />
                    <PolicyTable
                        v-else
                        caption="Pay groups"
                        :heads="['Name', 'Pay day', '']"
                        :widths="['w-[38%]', '', 'w-20']"
                    >
                        <tr
                            v-for="g in payroll.settings.groups"
                            :key="g.id"
                            data-test="pay-group"
                        >
                            <th scope="row">{{ g.name }}</th>
                            <td>
                                {{
                                    g.payDay
                                        ? `Pay day ${g.payDay} of each month`
                                        : 'Pay day not set'
                                }}
                                · {{ g.isActive ? 'In use' : 'Not in use' }}
                            </td>
                            <td>
                                <button
                                    type="button"
                                    :class="HR_ROW.blue"
                                    :aria-label="`Change ${g.name}`"
                                    @click="openGroup(g)"
                                >
                                    Change
                                </button>
                            </td>
                        </tr>
                    </PolicyTable>
                </PolicyCard>
                <PolicyCard
                    v-if="settingsSection === 'types'"
                    title="Pay item types"
                    sub="The clinic decides which items count for each scheme. Each save is a new version."
                >
                    <template #actions
                        ><Button
                            class="min-h-11 sm:min-h-9"
                            data-test="type-add"
                            @click="openType(null)"
                            >Add a pay item type</Button
                        ></template
                    >
                    <PolicyTable
                        v-if="payroll.settings.itemTypes.length"
                        caption="Pay item types"
                        :heads="['Name', 'Counts for', '']"
                        :widths="['w-[28%]', '', 'w-20']"
                    >
                        <tr
                            v-for="t in payroll.settings.itemTypes"
                            :key="t.id"
                            data-test="item-type"
                        >
                            <th scope="row">{{ t.name }}</th>
                            <td>
                                {{ t.kindLabel }} · counts for
                                {{
                                    schemeFlags
                                        .filter((f) => t[f.key])
                                        .map((f) => f.label)
                                        .join(', ') || 'no scheme'
                                }}
                                · {{ t.isActive ? 'In use' : 'Not in use' }} ·
                                version {{ t.version }}
                            </td>
                            <td>
                                <button
                                    type="button"
                                    :class="HR_ROW.blue"
                                    :aria-label="`Change ${t.name}`"
                                    @click="openType(t)"
                                >
                                    Change
                                </button>
                            </td>
                        </tr>
                    </PolicyTable>
                    <div
                        v-if="unusedSuggestions.length"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span class="text-[13px] text-muted-foreground"
                            >Suggested:</span
                        >
                        <Button
                            v-for="name in unusedSuggestions"
                            :key="name"
                            variant="outline"
                            size="sm"
                            class="max-lg:min-h-11"
                            @click="openType(null, name)"
                            >{{ name }}</Button
                        >
                    </div>
                </PolicyCard>
                <PolicyCard
                    v-if="settingsSection === 'lines'"
                    title="Pay item types used by runs"
                    sub="Which pay item type a run uses for overtime, unpaid leave and staff claim refunds, so it knows which schemes each counts for. Each save is a new version. Unpaid leave lowers the EPF, SOCSO or EIS wage only when its pay item type counts for that scheme."
                >
                    <template #actions
                        ><Button
                            variant="outline"
                            class="min-h-11 sm:min-h-9"
                            @click="linesOpen = true"
                            >Change</Button
                        ></template
                    >
                    <PolicyFacts :facts="lineFacts" />
                    <HrFormDialog
                        v-model:open="linesOpen"
                        title="Change run line types"
                        :hero="{
                            label: 'Payroll runs',
                            value: 'Pay item types',
                            detail: 'Each save is a new version',
                        }"
                        width="sm:max-w-[480px]"
                    >
                        <form
                            id="line-types-form"
                            class="grid gap-4"
                            data-test="line-types"
                            @submit.prevent="
                                saveLineTypes(() => (linesOpen = false))
                            "
                        >
                            <ErrorState v-if="failure" :message="failure" />

                            <div class="grid content-start gap-1.5">
                                <Label for="line-overtime"
                                    ><span id="line-overtime-label"
                                        >Overtime</span
                                    ></Label
                                >
                                <OperationalSelect
                                    id="line-overtime"
                                    v-model="lineTypes.overtime"
                                    labelledby="line-overtime-label"
                                    label="Overtime"
                                    placeholder="Choose an earnings type"
                                    trigger-class="max-lg:h-11"
                                    :options="payroll.options.allowanceTypes"
                                    :invalid="!!errors.overtime_type_id"
                                />
                                <InputError
                                    :message="errors.overtime_type_id"
                                />
                            </div>
                            <div class="grid content-start gap-1.5">
                                <Label for="line-unpaid"
                                    ><span id="line-unpaid-label"
                                        >Unpaid leave</span
                                    ></Label
                                >
                                <OperationalSelect
                                    id="line-unpaid"
                                    v-model="lineTypes.unpaidLeave"
                                    labelledby="line-unpaid-label"
                                    label="Unpaid leave"
                                    placeholder="Choose a deduction type"
                                    trigger-class="max-lg:h-11"
                                    :options="payroll.options.deductionTypes"
                                    :invalid="!!errors.unpaid_leave_type_id"
                                />
                                <InputError
                                    :message="errors.unpaid_leave_type_id"
                                />
                            </div>
                            <div class="grid content-start gap-1.5">
                                <Label for="line-claim"
                                    ><span id="line-claim-label"
                                        >Staff claim refunds</span
                                    ></Label
                                >
                                <OperationalSelect
                                    id="line-claim"
                                    v-model="lineTypes.claim"
                                    labelledby="line-claim-label"
                                    label="Staff claim refunds"
                                    placeholder="Choose a refund type"
                                    trigger-class="max-lg:h-11"
                                    :options="payroll.options.refundTypes"
                                    :invalid="!!errors.claim_type_id"
                                />
                                <InputError :message="errors.claim_type_id" />
                            </div>
                        </form>
                        <template #foot
                            ><Button
                                type="button"
                                variant="outline"
                                @click="linesOpen = false"
                                >Cancel</Button
                            ><Button
                                type="submit"
                                form="line-types-form"
                                :disabled="lineTypes.processing"
                                data-test="line-types-save"
                                >{{
                                    lineTypes.processing
                                        ? 'Saving…'
                                        : 'Save run line types'
                                }}</Button
                            ></template
                        >
                    </HrFormDialog>
                </PolicyCard>
                <PolicyCard
                    v-if="settingsSection === 'rates'"
                    title="Rate settings"
                    sub="How a day's and an hour's rate come from a monthly salary, for overtime and unpaid leave. KPJaya ships no divisor; the clinic enters them."
                >
                    <template #actions
                        ><Button
                            variant="outline"
                            class="min-h-11 sm:min-h-9"
                            @click="ratesOpen = true"
                            >Change</Button
                        ></template
                    >
                    <PolicyFacts
                        :facts="[
                            {
                                label: 'Days in a month',
                                value:
                                    payroll.settings.rates.daily || 'Not set',
                            },
                            {
                                label: 'Hours in a day',
                                value:
                                    payroll.settings.rates.hourly || 'Not set',
                            },
                        ]"
                    />
                    <PolicyVersions
                        title="Saved versions"
                        :rows="
                            payroll.settings.rates.history.map((h) => ({
                                id: h.version,
                                text: `Version ${h.version}: ${h.daily} days, ${h.hourly} hours · ${h.by} on ${on(h.at)}`,
                            }))
                        "
                    />
                    <HrFormDialog
                        v-model:open="ratesOpen"
                        title="Change rate settings"
                        :hero="{
                            label: 'Rate settings',
                            value: `${rates.daily || '–'} days · ${rates.hourly || '–'} hours`,
                            detail: 'Each save is a new version',
                        }"
                        width="sm:max-w-[480px]"
                    >
                        <form
                            id="rates-form"
                            class="grid gap-4 sm:grid-cols-2"
                            data-test="rate-settings"
                            @submit.prevent="
                                saveRates(() => (ratesOpen = false))
                            "
                        >
                            <ErrorState
                                v-if="failure"
                                class="sm:col-span-2"
                                :message="failure"
                            />

                            <div class="grid content-start gap-1.5">
                                <Label for="rate-daily"
                                    >Days in a month *</Label
                                >
                                <Input
                                    id="rate-daily"
                                    v-model="rates.daily"
                                    inputmode="decimal"
                                    class="tabular-nums max-lg:h-11"
                                    aria-describedby="rate-daily-help"
                                    :aria-invalid="!!errors.daily_divisor"
                                />
                                <p
                                    id="rate-daily-help"
                                    class="text-xs text-muted-foreground"
                                >
                                    Basic salary ÷ this = a day's rate. For
                                    example 26.
                                </p>
                                <InputError :message="errors.daily_divisor" />
                            </div>
                            <div class="grid content-start gap-1.5">
                                <Label for="rate-hourly"
                                    >Hours in a day *</Label
                                >
                                <Input
                                    id="rate-hourly"
                                    v-model="rates.hourly"
                                    inputmode="decimal"
                                    class="tabular-nums max-lg:h-11"
                                    aria-describedby="rate-hourly-help"
                                    :aria-invalid="!!errors.hourly_divisor"
                                />
                                <p
                                    id="rate-hourly-help"
                                    class="text-xs text-muted-foreground"
                                >
                                    A day's rate ÷ this = an hour's rate. For
                                    example 8.
                                </p>
                                <InputError :message="errors.hourly_divisor" />
                            </div>
                        </form>
                        <template #foot
                            ><Button
                                type="button"
                                variant="outline"
                                @click="ratesOpen = false"
                                >Cancel</Button
                            ><Button
                                type="submit"
                                form="rates-form"
                                :disabled="rates.processing"
                                data-test="rates-save"
                                >{{
                                    rates.processing
                                        ? 'Saving…'
                                        : 'Save rate settings'
                                }}</Button
                            ></template
                        >
                    </HrFormDialog>
                </PolicyCard>
            </template>
        </div>

        <ProfileSheet
            v-model:open="profileSheet.open"
            :person="profileSheet.person"
            :groups="payroll.options.groups"
            :allowance-types="payroll.options.allowanceTypes"
            :categories="payroll.options.categories"
            :max-items="payroll.options.maxItems"
            :today="payroll.today"
            :mtd-categories="payroll.options.mtdCategories"
        />
        <TableSheet
            v-model:open="tableSheet"
            :schemes="payroll.options.schemes"
            :rounding="payroll.options.rounding"
            :max-rows="payroll.options.maxRows"
        />
        <MtdScheduleSheet
            v-model:open="mtdSheet"
            :rounding="payroll.options.mtdRounding"
            :reliefs="payroll.options.mtdReliefs"
            :max-bands="payroll.options.maxMtdBands"
            :year="Number(payroll.today.slice(0, 4))"
        />

        <OperationalConfirmDialog
            :open="decision.target !== null"
            :title="
                decision.action === 'reject'
                    ? `Reject this ${noun(decision.target)}?`
                    : decision.target?.kind === 'profile'
                      ? 'Confirm this pay profile?'
                      : `Check this ${noun(decision.target)}?`
            "
            :description="decisionText"
            :hero="{
                label: entryName(decision.target),
                value: decision.target?.label,
                detail: 'Waiting for a check',
            }"
            :destructive="decision.action === 'reject'"
            :confirm-label="
                decision.action === 'reject'
                    ? 'Reject'
                    : decision.target?.kind === 'profile'
                      ? 'Confirm'
                      : 'Check'
            "
            processing-label="Saving…"
            :processing="busy"
            :error="failure"
            @update:open="(v: boolean) => !v && (decision.target = null)"
            @confirm="decide"
        >
            <div v-if="decision.action === 'reject'" class="grid gap-1.5">
                <Label for="payroll-reject-reason"
                    ><span id="payroll-reject-reason-label"
                        >Why it is rejected *</span
                    ></Label
                >
                <OperationalSelect
                    id="payroll-reject-reason"
                    v-model="decision.reason"
                    labelledby="payroll-reject-reason-label"
                    label="Why it is rejected"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:h-11"
                    :options="
                        decision.target?.kind === 'profile'
                            ? payroll.options.profileRejectReasons
                            : payroll.options.tableRejectReasons
                    "
                    :invalid="!!errors.reason"
                />
                <InputError :message="errors.reason" />
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="withdrawing.target !== null"
            title="Withdraw this entry?"
            description="It is kept as withdrawn and nobody checks it."
            :hero="{
                label: entryName(withdrawing.target),
                value: withdrawing.target?.label,
                detail: 'Waiting for a check',
            }"
            destructive
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
            :processing="busy"
            :error="failure"
            @update:open="(v: boolean) => !v && (withdrawing.target = null)"
            @confirm="withdraw"
        />

        <HrFormDialog
            v-model:open="groupForm.open"
            :title="
                groupForm.group
                    ? `Change ${groupForm.group.name}`
                    : 'Add a pay group'
            "
            :hero="{
                label: 'Pay group',
                value: groupForm.name.trim() || 'New pay group',
                detail: groupChips.join(' · '),
            }"
            width="sm:max-w-[480px]"
            data-test="group-sheet"
        >
            <form
                id="group-form"
                class="flex flex-col gap-3"
                @submit.prevent="saveGroup"
            >
                <ErrorState v-if="failure" :message="failure" />
                <section
                    class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid gap-1.5">
                        <Label for="group-name">Name *</Label>
                        <Input
                            id="group-name"
                            v-model="groupForm.name"
                            maxlength="60"
                            class="max-lg:h-11"
                            :aria-invalid="!!errors.name"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="group-pay-day">Pay day (optional)</Label>
                        <Input
                            id="group-pay-day"
                            v-model="groupForm.payDay"
                            inputmode="numeric"
                            class="w-24 text-right tabular-nums max-lg:h-11"
                            aria-describedby="group-pay-day-help"
                            :aria-invalid="!!errors.pay_day"
                        />
                        <p
                            id="group-pay-day-help"
                            class="text-xs text-muted-foreground"
                        >
                            Day of the month, 1 to 31.
                        </p>
                        <InputError :message="errors.pay_day" />
                    </div>
                </section>
                <section
                    v-if="groupForm.group"
                    class="flex min-h-11 items-center justify-between gap-3 rounded-[18px] bg-muted/50 px-4 py-2"
                >
                    <Label for="group-in-use">In use</Label>
                    <Switch
                        id="group-in-use"
                        :model-value="groupForm.isActive"
                        hide-word
                        @update:model-value="(v) => (groupForm.isActive = v)"
                    />
                </section>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="groupForm.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="group-form"
                    :disabled="groupForm.processing"
                    >{{
                        groupForm.processing ? 'Saving…' : 'Save pay group'
                    }}</Button
                >
            </template></HrFormDialog
        >

        <HrFormDialog
            v-model:open="typeForm.open"
            :title="
                typeForm.type
                    ? `Change ${typeForm.type.name}`
                    : 'Add a pay item type'
            "
            :hero="{
                label: typeKindLabel,
                value: typeForm.name.trim() || 'New pay item type',
                detail: typeChips.join(' · '),
            }"
            width="sm:max-w-[560px]"
            data-test="type-sheet"
        >
            <form
                id="type-form"
                class="flex flex-col gap-3"
                @submit.prevent="saveType"
            >
                <ErrorState v-if="failure" :message="failure" />
                <section
                    class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid gap-1.5">
                        <Label for="type-name">Name *</Label>
                        <Input
                            id="type-name"
                            v-model="typeForm.name"
                            maxlength="60"
                            class="max-lg:h-11"
                            :aria-invalid="!!errors.name"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="type-kind"
                            ><span id="type-kind-label">Kind *</span></Label
                        >
                        <div
                            id="type-kind"
                            class="relative grid grid-cols-3 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="type-kind-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="k in payroll.options.kinds"
                                :key="k.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="
                                    sheetPill(typeForm.kind === String(k.value))
                                "
                                :aria-pressed="
                                    typeForm.kind === String(k.value)
                                "
                                @click="typeForm.kind = String(k.value)"
                                >{{ k.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.kind" />
                    </div>
                </section>
                <fieldset
                    class="flex flex-col rounded-[18px] bg-muted/50 px-4 py-2"
                >
                    <legend class="sr-only">Counts as wages for</legend>
                    <p class="pt-1 text-sm font-medium" aria-hidden="true">
                        Counts as wages for
                    </p>
                    <div
                        v-for="f in schemeFlags"
                        :key="f.key"
                        class="flex min-h-11 items-center justify-between gap-3"
                    >
                        <Label :for="`type-flag-${f.key}`">{{ f.label }}</Label>
                        <Switch
                            :id="`type-flag-${f.key}`"
                            :model-value="typeForm.flags[f.key]"
                            hide-word
                            @update:model-value="
                                (v) => (typeForm.flags[f.key] = v)
                            "
                        />
                    </div>
                </fieldset>
                <section
                    v-if="typeForm.type"
                    class="flex min-h-11 items-center justify-between gap-3 rounded-[18px] bg-muted/50 px-4 py-2"
                >
                    <Label for="type-in-use">In use</Label>
                    <Switch
                        id="type-in-use"
                        :model-value="typeForm.isActive"
                        hide-word
                        @update:model-value="(v) => (typeForm.isActive = v)"
                    />
                </section>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="typeForm.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="type-form"
                    :disabled="typeForm.processing"
                    >{{
                        typeForm.processing
                            ? 'Saving…'
                            : typeForm.type
                              ? 'Save new version'
                              : 'Save pay item type'
                    }}</Button
                >
            </template></HrFormDialog
        >
    </div>
</template>
