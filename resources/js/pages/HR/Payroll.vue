<script setup lang="ts">
// HR-7a /hr/payroll: Pay profiles, Tables and Settings for payroll preparers and approvers (HR-PLAN 14.2 and 14.6, with
// Daniel's early look folded in). Nothing is calculated yet: payroll runs come with HR-7b. KPJaya ships no statutory
// number, makes no payment and files nothing.
import { Head } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref } from 'vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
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
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
import { usePayrollPage } from '@/composables/hr/usePayrollPage';
import type { PayrollPageProps } from '@/composables/hr/usePayrollPage';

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
    { value: 'lines', label: 'Items used by runs' },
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
</script>

<template>
    <Head title="Payroll" />
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-payroll"
    >
        <PageHeader eyebrow="Human Capital" title="Payroll">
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
                    settings. A second person checks each one before it counts.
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

            <!-- Tables -->
            <section
                v-if="payroll.tab === 'tables' && payroll.tables"
                aria-labelledby="tables-title"
                class="flex flex-col gap-3"
                data-test="statutory-tables"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-col gap-1">
                        <h2 id="tables-title" class="text-base font-semibold">
                            Statutory tables
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            EPF, SOCSO, EIS and the HRD Corp levy, entered by
                            the clinic from the official tables. KPJaya ships no
                            statutory number.
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        class="max-lg:min-h-11"
                        data-test="table-enter"
                        @click="tableSheet = true"
                        >Enter a table</Button
                    >
                </div>
                <EmptyState
                    v-if="!payroll.tables.tables.length"
                    title="No tables checked yet."
                    description="Enter a table from the official figures; someone else checks it before it counts."
                />
                <article
                    v-for="t in payroll.tables.tables"
                    :key="t.id"
                    class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    :aria-labelledby="`table-${t.id}`"
                    data-test="statutory-table"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <h3
                                :id="`table-${t.id}`"
                                class="text-base font-semibold break-words"
                            >
                                {{ t.schemeLabel }} · {{ t.category }}
                            </h3>
                            <p class="text-sm text-muted-foreground">
                                From {{ day(t.effectiveFrom) }} ·
                                {{ t.roundingLabel }}
                            </p>
                        </div>
                        <StatusBadge
                            :status="t.status"
                            :label="
                                t.reason
                                    ? `${tableWords[t.status]}: ${t.reason}`
                                    : tableWords[t.status]
                            "
                            :tone="tone(t.status)"
                        />
                    </div>
                    <p class="text-sm break-words">
                        Source: {{ t.sourceNote }}
                    </p>
                    <ul
                        class="flex flex-col gap-2 sm:hidden"
                        aria-label="Bands"
                    >
                        <li
                            v-for="(r, i) in t.rows"
                            :key="i"
                            class="rounded-[18px] bg-muted/40 p-3 text-sm"
                        >
                            <dl class="flex flex-col gap-1">
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">
                                        Wages from
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.from }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">To</dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.to ?? 'and above' }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">
                                        Employee
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.employee }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">
                                        Employer
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.employer }}
                                    </dd>
                                </div>
                            </dl>
                        </li>
                    </ul>
                    <div
                        class="hidden overflow-x-auto rounded-lg border sm:block"
                    >
                        <table
                            class="w-full text-[13px] [&_td]:px-2 [&_th]:px-2"
                        >
                            <thead class="bg-muted/50 text-left">
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        Wages from
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        To
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Employee
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Employer
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(r, i) in t.rows"
                                    :key="i"
                                    class="border-t tabular-nums"
                                >
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ r.from }}
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ r.to ?? 'and above' }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right whitespace-nowrap"
                                    >
                                        {{ r.employee }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right whitespace-nowrap"
                                    >
                                        {{ r.employer }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Entered by {{ t.enteredBy }} on {{ on(t.enteredAt)
                        }}<template v-if="t.decidedBy && t.decidedAt">
                            ·
                            {{
                                t.status === 'rejected' ? 'Rejected' : 'Checked'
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
                                variant="outline"
                                class="max-lg:min-h-11"
                                data-test="table-check"
                                @click="askDecide(tableTarget(t), 'check')"
                                >Check</Button
                            >
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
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
                            class="max-lg:min-h-11"
                            data-test="table-withdraw"
                            @click="askWithdraw(tableTarget(t))"
                            >Withdraw</Button
                        >
                    </div>
                </article>
            </section>

            <!-- HR-7d: the yearly MTD schedules (HR-PLAN 18.2), on the Tables tab after the statutory tables. -->
            <section
                v-if="payroll.tab === 'tables' && payroll.tables"
                aria-labelledby="mtd-title"
                class="flex flex-col gap-3"
                data-test="mtd-schedules"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-col gap-1">
                        <h2 id="mtd-title" class="text-base font-semibold">
                            MTD (PCB) schedules
                        </h2>
                        <p class="max-w-prose text-sm text-muted-foreground">
                            The year's chargeable income bands and reliefs,
                            entered by the clinic from LHDN's published
                            schedule. Once checked, KPJaya works out MTD on
                            monthly runs for staff whose pay profile has MTD
                            details. KPJaya ships no tax number.
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        class="max-lg:min-h-11"
                        data-test="mtd-enter"
                        @click="mtdSheet = true"
                        >Enter an MTD schedule</Button
                    >
                </div>
                <EmptyState
                    v-if="!payroll.tables.mtdSchedules.length"
                    title="No MTD schedule yet."
                    description="Until a schedule is checked for the year, MTD is typed for each person on each run."
                />
                <article
                    v-for="m in payroll.tables.mtdSchedules"
                    :key="m.id"
                    class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    :aria-labelledby="`mtd-${m.id}`"
                    data-test="mtd-schedule"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <h3
                                :id="`mtd-${m.id}`"
                                class="text-base font-semibold"
                            >
                                MTD schedule · {{ m.year }}
                            </h3>
                            <p class="text-sm text-muted-foreground">
                                {{ m.rounding }} · nothing deducted below
                                {{ m.minimum }}
                            </p>
                        </div>
                        <StatusBadge
                            :status="m.status"
                            :label="
                                m.reason
                                    ? `${tableWords[m.status]}: ${m.reason}`
                                    : tableWords[m.status]
                            "
                            :tone="tone(m.status)"
                        />
                    </div>
                    <p class="text-sm break-words">
                        Source: {{ m.sourceNote }}
                    </p>
                    <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                        <div
                            v-for="r in m.reliefs"
                            :key="r.label"
                            class="flex justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">
                                {{ r.label }}
                            </dt>
                            <dd class="tabular-nums">{{ r.amount }}</dd>
                        </div>
                    </dl>
                    <ul
                        class="flex flex-col gap-2 sm:hidden"
                        aria-label="Bands"
                    >
                        <li
                            v-for="(r, i) in m.rows"
                            :key="i"
                            class="rounded-[18px] bg-muted/40 p-3 text-sm"
                        >
                            <dl class="flex flex-col gap-1">
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">
                                        From (M)
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.from }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">To</dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.to ?? 'and above' }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">
                                        Rate (R)
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.rate }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">
                                        Tax on M, categories 1 and 3
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.baseCat13 }}
                                    </dd>
                                </div>
                                <div
                                    class="flex items-baseline justify-between gap-3"
                                >
                                    <dt class="text-muted-foreground">
                                        Tax on M, category 2
                                    </dt>
                                    <dd class="text-right tabular-nums">
                                        {{ r.baseCat2 }}
                                    </dd>
                                </div>
                            </dl>
                        </li>
                    </ul>
                    <div
                        class="hidden overflow-x-auto rounded-lg border sm:block"
                    >
                        <table
                            class="w-full text-[13px] [&_td]:px-2 [&_th]:px-2"
                        >
                            <caption class="sr-only">
                                Chargeable income bands for
                                {{
                                    m.year
                                }}
                            </caption>
                            <thead class="bg-muted/50 text-left">
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        From (M)
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        To
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Rate (R)
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Tax on M, categories 1 and 3
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Tax on M, category 2
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(r, i) in m.rows"
                                    :key="i"
                                    class="border-t tabular-nums"
                                >
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ r.from }}
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        {{ r.to ?? 'and above' }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right whitespace-nowrap"
                                    >
                                        {{ r.rate }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right whitespace-nowrap"
                                    >
                                        {{ r.baseCat13 }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right whitespace-nowrap"
                                    >
                                        {{ r.baseCat2 }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-xs text-muted-foreground">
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
                                variant="outline"
                                class="max-lg:min-h-11"
                                data-test="mtd-check"
                                @click="askDecide(mtdTarget(m), 'check')"
                                >Check</Button
                            >
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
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
                            class="max-lg:min-h-11"
                            data-test="mtd-withdraw"
                            @click="askWithdraw(mtdTarget(m))"
                            >Withdraw</Button
                        >
                    </div>
                </article>
            </section>

            <!-- Settings -->
            <section
                v-if="payroll.tab === 'settings' && payroll.settings"
                aria-labelledby="settings-title"
                class="flex flex-col gap-4"
                data-test="payroll-settings"
            >
                <h2 id="settings-title" class="sr-only">Payroll settings</h2>
                <div
                    class="relative inline-flex w-fit max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                    role="group"
                    aria-label="Settings section"
                    data-test="settings-sections"
                >
                    <SlidingPill remember="hr-payroll-settings" />
                    <button
                        v-for="sec in settingsSections"
                        :key="sec.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            settingsSection === sec.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="settingsSection === sec.value"
                        :aria-controls="`payroll-settings-${sec.value}`"
                        @click="settingsSection = sec.value"
                    >
                        {{ sec.label }}
                    </button>
                </div>

                <div
                    v-show="settingsSection === 'groups'"
                    id="payroll-settings-groups"
                    class="flex flex-col gap-3"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h3 class="text-base font-semibold">Pay groups</h3>
                        <Button
                            variant="outline"
                            class="max-lg:min-h-11"
                            data-test="group-add"
                            @click="openGroup(null)"
                            >Add a pay group</Button
                        >
                    </div>
                    <EmptyState
                        v-if="!payroll.settings.groups.length"
                        title="No pay group yet."
                        description="For example one monthly group for everyone."
                    />
                    <ul
                        v-else
                        class="flex flex-col divide-y rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                    >
                        <li
                            v-for="g in payroll.settings.groups"
                            :key="g.id"
                            class="flex flex-wrap items-center justify-between gap-2 p-3"
                            data-test="pay-group"
                        >
                            <div class="min-w-0">
                                <p class="font-medium break-words">
                                    {{ g.name }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        g.payDay
                                            ? `Pay day ${g.payDay} of each month`
                                            : 'Pay day not set'
                                    }}
                                    ·
                                    {{ g.isActive ? 'In use' : 'Not in use' }}
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                :aria-label="`Change ${g.name}`"
                                @click="openGroup(g)"
                                >Change</Button
                            >
                        </li>
                    </ul>
                </div>

                <div
                    v-show="settingsSection === 'types'"
                    id="payroll-settings-types"
                    class="flex flex-col gap-3"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div>
                            <h3 class="text-base font-semibold">
                                Pay item types
                            </h3>
                            <p class="text-sm text-muted-foreground">
                                The clinic decides which items count for each
                                scheme. Each save is a new version.
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            class="max-lg:min-h-11"
                            data-test="type-add"
                            @click="openType(null)"
                            >Add a pay item type</Button
                        >
                    </div>
                    <div
                        v-if="unusedSuggestions.length"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span class="text-sm text-muted-foreground"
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
                    <ul
                        v-if="payroll.settings.itemTypes.length"
                        class="flex flex-col divide-y rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                    >
                        <li
                            v-for="t in payroll.settings.itemTypes"
                            :key="t.id"
                            class="flex flex-wrap items-center justify-between gap-2 p-3"
                            data-test="item-type"
                        >
                            <div class="min-w-0">
                                <p class="font-medium break-words">
                                    {{ t.name }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ t.kindLabel }} · counts for
                                    {{
                                        schemeFlags
                                            .filter((f) => t[f.key])
                                            .map((f) => f.label)
                                            .join(', ') || 'no scheme'
                                    }}
                                    ·
                                    {{ t.isActive ? 'In use' : 'Not in use' }}
                                    · version {{ t.version }}
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                :aria-label="`Change ${t.name}`"
                                @click="openType(t)"
                                >Change</Button
                            >
                        </li>
                    </ul>
                </div>

                <form
                    v-show="settingsSection === 'lines'"
                    id="payroll-settings-lines"
                    class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    aria-labelledby="line-types-title"
                    data-test="line-types"
                    @submit.prevent="saveLineTypes"
                >
                    <div>
                        <h3
                            id="line-types-title"
                            class="text-base font-semibold"
                        >
                            Pay item types used by runs
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            Which pay item type a run uses for overtime, unpaid
                            leave and staff claim refunds, so it knows which
                            schemes each counts for. Each save is a new version.
                            Unpaid leave lowers the EPF, SOCSO or EIS wage only
                            when its pay item type counts for that scheme.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-4">
                        <div class="grid min-w-52 gap-1.5">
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
                            <InputError :message="errors.overtime_type_id" />
                        </div>
                        <div class="grid min-w-52 gap-1.5">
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
                        <div class="grid min-w-52 gap-1.5">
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
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        class="self-start max-lg:min-h-11"
                        :disabled="lineTypes.processing"
                        data-test="line-types-save"
                        >{{
                            lineTypes.processing
                                ? 'Saving…'
                                : 'Save run line types'
                        }}</Button
                    >
                </form>

                <form
                    v-show="settingsSection === 'rates'"
                    id="payroll-settings-rates"
                    class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    aria-labelledby="rates-title"
                    data-test="rate-settings"
                    @submit.prevent="saveRates"
                >
                    <div>
                        <h3 id="rates-title" class="text-base font-semibold">
                            Rate settings
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            How a day's and an hour's rate come from a monthly
                            salary, for overtime and unpaid leave. KPJaya ships
                            no divisor; the clinic enters them.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-4">
                        <div class="grid gap-1.5">
                            <Label for="rate-daily">Days in a month *</Label>
                            <Input
                                id="rate-daily"
                                v-model="rates.daily"
                                inputmode="decimal"
                                class="w-32 text-right tabular-nums max-lg:h-11"
                                aria-describedby="rate-daily-help"
                                :aria-invalid="!!errors.daily_divisor"
                            />
                            <p
                                id="rate-daily-help"
                                class="text-xs text-muted-foreground"
                            >
                                Basic salary ÷ this = a day's rate. For example
                                26.
                            </p>
                            <InputError :message="errors.daily_divisor" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="rate-hourly">Hours in a day *</Label>
                            <Input
                                id="rate-hourly"
                                v-model="rates.hourly"
                                inputmode="decimal"
                                class="w-32 text-right tabular-nums max-lg:h-11"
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
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        class="self-start max-lg:min-h-11"
                        :disabled="rates.processing"
                        data-test="rates-save"
                        >{{
                            rates.processing ? 'Saving…' : 'Save rate settings'
                        }}</Button
                    >
                    <ul
                        v-if="payroll.settings.rates.history.length"
                        class="flex flex-col gap-1 text-xs text-muted-foreground"
                    >
                        <li
                            v-for="h in payroll.settings.rates.history"
                            :key="h.version"
                        >
                            Version {{ h.version }}: {{ h.daily }} days,
                            {{ h.hourly }} hours · {{ h.by }} on
                            {{ on(h.at) }}
                        </li>
                    </ul>
                </form>
            </section>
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

        <Sheet v-model:open="groupForm.open">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-md"
                data-test="group-sheet"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>{{
                        groupForm.group
                            ? `Change ${groupForm.group.name}`
                            : 'Add a pay group'
                    }}</SheetTitle>
                    <SheetDescription class="sr-only"
                        >Each pay profile belongs to one pay
                        group.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="group-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="saveGroup"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <!-- Owner picked A (9 Dec): the group as typed in the band, soft groups, a switch. -->
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-test="group-band"
                    >
                        <p class="text-[12.5px] text-white/85">Pay group</p>
                        <p class="truncate text-xl font-extrabold">
                            {{ groupForm.name.trim() || 'New pay group' }}
                        </p>
                        <p class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                v-for="c in groupChips"
                                :key="c"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >{{ c }}</span
                            >
                        </p>
                    </div>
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
                            <Label for="group-pay-day"
                                >Pay day (optional)</Label
                            >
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
                            @update:model-value="
                                (v) => (groupForm.isActive = v)
                            "
                        />
                    </section>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="group-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="groupForm.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="group-form"
                        class="min-h-11 flex-[2]"
                        :disabled="groupForm.processing"
                        >{{
                            groupForm.processing ? 'Saving…' : 'Save pay group'
                        }}</Button
                    >
                </div>
            </SheetContent>
        </Sheet>

        <Sheet v-model:open="typeForm.open">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-md"
                data-test="type-sheet"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>{{
                        typeForm.type
                            ? `Change ${typeForm.type.name}`
                            : 'Add a pay item type'
                    }}</SheetTitle>
                    <SheetDescription class="sr-only"
                        >Saves a new version; profiles keep the version they
                        used.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="type-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="saveType"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-test="type-band"
                    >
                        <p class="text-[12.5px] text-white/85">
                            {{ typeKindLabel }}
                        </p>
                        <p class="truncate text-xl font-extrabold">
                            {{ typeForm.name.trim() || 'New pay item type' }}
                        </p>
                        <p class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                v-for="c in typeChips"
                                :key="c"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >{{ c }}</span
                            >
                        </p>
                    </div>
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
                                        sheetPill(
                                            typeForm.kind === String(k.value),
                                        )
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
                            <Label :for="`type-flag-${f.key}`">{{
                                f.label
                            }}</Label>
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
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="type-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="typeForm.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="type-form"
                        class="min-h-11 flex-[2]"
                        :disabled="typeForm.processing"
                        >{{
                            typeForm.processing
                                ? 'Saving…'
                                : typeForm.type
                                  ? 'Save new version'
                                  : 'Save pay item type'
                        }}</Button
                    >
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>
