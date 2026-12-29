<script setup lang="ts">
// HR-7a /hr/payroll: Pay profiles, Tables and Settings for payroll preparers and approvers (HR-PLAN 14.2 and 14.6, with
// Daniel's early look folded in). Nothing is calculated yet: payroll runs come with HR-7b. KPJaya ships no statutory
// number, makes no payment and files nothing.
import { Head } from '@inertiajs/vue3';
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
import TablesPolicy from '@/components/hr/payroll/TablesPolicy.vue';
import { day, on, profileWords } from '@/components/hr/payroll/types';
import type { Profile } from '@/components/hr/payroll/types';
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
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { OperationalTable } from '@/components/ui/table';
import { usePayrollPage } from '@/composables/hr/usePayrollPage';
import type { PayrollPageProps } from '@/composables/hr/usePayrollPage';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_LINK,
    HR_NOTE,
    HR_ROW,
    HR_TABLE,
} from '@/lib/hr-ui';

const props = defineProps<PayrollPageProps>();
const {
    errors,
    failure,
    money,
    rateLine,
    busy,
    anyDialog,
    profileSheet,
    enterFor,
    profileOpen,
    person,
    seeProfiles,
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

type PeopleFilter = 'all' | 'waiting' | 'missing' | 'confirmed';
type Person = NonNullable<typeof props.payroll.profiles>['people'][number];
const peopleFilter = ref<PeopleFilter | string>('all');
const isWaiting = (p: Person) => !!p.waiting;
const isMissing = (p: Person) => !p.current && !p.outside && p.active;
const isConfirmed = (p: Person) => !!p.current && !p.waiting && !p.outside;
const people = computed(() => props.payroll.profiles?.people ?? []);
const peopleCounts = computed(() => ({
    waiting: people.value.filter(isWaiting).length,
    missing: people.value.filter(isMissing).length,
    confirmed: people.value.filter(isConfirmed).length,
}));
// Waiting profiles first, then the server's order.
const shownPeople = computed(() =>
    people.value
        .filter((p) =>
            peopleFilter.value === 'waiting'
                ? isWaiting(p)
                : peopleFilter.value === 'missing'
                  ? isMissing(p)
                  : peopleFilter.value === 'confirmed'
                    ? isConfirmed(p)
                    : true,
        )
        .sort((a, b) => Number(isWaiting(b)) - Number(isWaiting(a))),
);
const peopleFilters = computed(() => [
    { value: 'all', label: 'All' },
    {
        value: 'waiting',
        label: 'Waiting',
        count: peopleCounts.value.waiting,
        due: peopleCounts.value.waiting > 0,
    },
    {
        value: 'missing',
        label: 'No profile',
        count: peopleCounts.value.missing,
        due: peopleCounts.value.missing > 0,
    },
    {
        value: 'confirmed',
        label: 'Confirmed',
        count: peopleCounts.value.confirmed,
    },
]);
/** The rest of a pay profile after its rate: the group and date, then the schemes and allowances. */
const profileFacts = (p: Profile) => [
    { label: 'Pay group', value: p.payGroup },
    { label: 'Applies from', value: day(p.effectiveFrom) },
    ...(p.changeReason ? [{ label: 'Why', value: p.changeReason }] : []),
    { label: 'Schemes', value: p.schemes.join(' · ') || 'None' },
    ...p.items.map((i) => ({ label: i.name, value: money(i.amountSen) })),
];
const chipOf = (p: Person) =>
    p.waiting
        ? { text: profileWords.waiting, tone: HR_CHIP.amber }
        : p.outside
          ? { text: 'Outside KPJaya', tone: HR_CHIP.grey }
          : p.current
            ? { text: profileWords.confirmed, tone: HR_CHIP.green }
            : { text: 'No profile', tone: HR_CHIP.red };
const canEnter = (p: Person) =>
    props.payroll.setUp.groups && !p.outside && !p.enterRefusal;
const hasMore = (p: Person) => !!(p.waiting || p.upcoming || p.earlier.length);
/** A row opens the person's profiles, or the form when there is only something to enter. */
const openPay = (p: Person) =>
    hasMore(p) || p.current ? seeProfiles(p) : canEnter(p) && enterFor(p);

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
    <header
        v-else
        class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7"
    >
        <h1 class="text-[26px] leading-tight font-bold tracking-[-0.02em]">
            Payroll
        </h1>
        <p class="text-[13px] text-muted-foreground">
            Payroll runs, pay profiles, statutory tables and pay settings. Each
            one counts after it is checked. KPJaya makes no payment and files
            nothing.
        </p>
        <HrHubTabs hub="pay" current="payroll" :section="payroll.tab" />
    </header>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        :class="!policySection && 'lg:px-7'"
        data-test="hr-payroll"
    >
        <div class="flex min-w-0 flex-col gap-4">
            <ErrorState v-if="failure && !anyDialog" :message="failure" />

            <RunsTab
                v-if="payroll.tab === 'runs' && payroll.runs && payroll.close"
                :key="`${payroll.close.month}:${payroll.close.group}`"
                :runs="payroll.runs.runs"
                :months="payroll.runs.months"
                :groups="payroll.options.groups"
                :ready="payroll.setUp.groups && payroll.setUp.checkedTables"
                :prepare-refusal="payroll.runs.prepareRefusal"
                :close="payroll.close"
            />

            <ExportsTab
                v-if="payroll.tab === 'exports' && payroll.exports"
                :runs="payroll.exports.runs"
            />

            <!-- Pay profiles: one list; a row opens the person's profiles (owner, 28 Dec 2026). -->
            <section
                v-if="payroll.tab === 'profiles' && payroll.profiles"
                aria-labelledby="profiles-title"
                :class="HR_CARD"
                class="flex flex-col gap-3 p-[18px]"
                data-test="pay-profiles"
            >
                <div>
                    <h2 id="profiles-title" :class="HR_H2">Pay profiles</h2>
                    <p
                        class="text-[13px] text-muted-foreground"
                        data-test="managers-outside"
                    >
                        A profile counts once it is confirmed. The Director's
                        and the HR Manager's own pay is kept outside KPJaya.
                    </p>
                </div>
                <PolicyTabs
                    v-if="people.length"
                    v-model="peopleFilter"
                    :options="peopleFilters"
                    label="Show"
                    remember="hr-payroll-people"
                    data-test="people-filter"
                />
                <EmptyState
                    v-if="!payroll.setUp.groups"
                    title="No pay group yet."
                    description="Add a pay group in HR Policies, Payroll policy, first; each pay profile belongs to one."
                />
                <EmptyState
                    v-else-if="!people.length"
                    title="No staff files yet."
                    description="Pay profiles are entered for staff who have a staff file."
                />
                <EmptyState
                    v-else-if="!shownPeople.length"
                    title="Nobody here."
                    description="Choose All to see everyone."
                />
                <OperationalTable
                    v-if="shownPeople.length"
                    label="Pay profiles"
                    :columns="4"
                    fit
                    min-width="760px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Person</th>
                            <th scope="col">Pay in force</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="p in shownPeople"
                            :key="p.id"
                            class="cursor-pointer"
                            data-test="pay-person"
                            @click="openPay(p)"
                        >
                            <td>
                                <span class="font-semibold">{{ p.name }}</span>
                                <span
                                    v-if="!p.active"
                                    class="block text-[12.5px] text-muted-foreground"
                                    >Account inactive</span
                                >
                            </td>
                            <td>
                                <span
                                    v-if="p.outside"
                                    class="text-muted-foreground"
                                    data-test="pay-outside"
                                    >Pay kept outside KPJaya in this
                                    version.</span
                                >
                                <template v-else-if="p.current">
                                    <span class="tabular-nums">{{
                                        rateLine(p.current)
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground tabular-nums"
                                        data-test="profile-current"
                                        >{{
                                            dots(
                                                `from ${day(p.current.effectiveFrom)}`,
                                                p.current.schemes.length > 0 &&
                                                    p.current.schemes
                                                        .map(
                                                            (s) =>
                                                                s.split(
                                                                    ' (',
                                                                )[0],
                                                        )
                                                        .join(', '),
                                                ...p.current.items.map(
                                                    (i) =>
                                                        `${i.name} ${money(i.amountSen)}`,
                                                ),
                                            )
                                        }}</span
                                    >
                                </template>
                                <span v-else class="text-muted-foreground">{{
                                    p.waiting
                                        ? 'No pay profile in force yet.'
                                        : 'No confirmed pay profile.'
                                }}</span>
                            </td>
                            <td>
                                <span
                                    :class="chipOf(p).tone"
                                    class="!whitespace-normal"
                                    >{{ chipOf(p).text }}</span
                                >
                            </td>
                            <td class="text-right">
                                <Button
                                    v-if="p.waiting"
                                    :class="HR_ROW"
                                    data-test="profile-see"
                                    @click.stop="seeProfiles(p)"
                                    >See new profile<span class="sr-only">
                                        for {{ p.name }}</span
                                    ></Button
                                >
                                <Button
                                    v-else-if="canEnter(p)"
                                    :variant="p.current ? 'outline' : 'default'"
                                    :class="HR_ROW"
                                    data-test="profile-enter"
                                    @click.stop="enterFor(p)"
                                    >{{
                                        p.current
                                            ? 'Change pay profile'
                                            : 'Enter pay profile'
                                    }}<span class="sr-only">
                                        for {{ p.name }}</span
                                    ></Button
                                >
                                <span
                                    v-else-if="p.enterRefusal && !p.outside"
                                    class="text-[12.5px] text-muted-foreground"
                                    >{{ p.enterRefusal }}</span
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>

            <HrFormDialog
                v-if="person"
                v-model:open="profileOpen"
                :title="person.waiting ? 'New pay profile' : 'Pay profile'"
                :hero="{
                    label: person.name,
                    value: rateLine(
                        person.waiting ?? person.current ?? person.earlier[0],
                    ),
                    detail: person.waiting
                        ? `Waiting · applies from ${day(person.waiting.effectiveFrom)}`
                        : person.current
                          ? `In force from ${day(person.current.effectiveFrom)}`
                          : 'Not in force',
                }"
                data-test="profile-dialog"
            >
                <div
                    v-if="person.waiting"
                    class="flex flex-col gap-1"
                    data-test="profile-waiting"
                >
                    <p
                        v-if="person.current"
                        class="text-[13px] text-muted-foreground tabular-nums"
                    >
                        {{ rateLine(person.waiting) }} (now
                        {{ money(person.current.rateSen) }})
                    </p>
                </div>
                <dl v-if="person.waiting ?? person.current">
                    <div
                        v-for="f in profileFacts(
                            (person.waiting ?? person.current)!,
                        )"
                        :key="f.label"
                        class="flex items-baseline justify-between gap-4 border-t border-border/60 py-2 text-[13.5px] first:border-t-0"
                    >
                        <dt class="text-muted-foreground">{{ f.label }}</dt>
                        <dd class="text-right font-medium tabular-nums">
                            {{ f.value }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="person.waiting ?? person.current"
                    class="text-[12.5px] text-muted-foreground"
                >
                    {{
                        dots(
                            `Entered by ${(person.waiting ?? person.current)!.enteredBy}, ${on((person.waiting ?? person.current)!.enteredAt)}`,
                            !person.waiting &&
                                person.current?.decidedBy &&
                                `confirmed by ${person.current.decidedBy}`,
                        )
                    }}
                </p>
                <p
                    v-if="
                        person.waiting &&
                        !person.waiting.canDecide &&
                        person.waiting.decideRefusal
                    "
                    :class="HR_NOTE"
                >
                    {{ person.waiting.decideRefusal }}
                </p>
                <p v-if="person.upcoming" :class="HR_NOTE" class="tabular-nums">
                    From {{ day(person.upcoming.effectiveFrom) }}:
                    {{ rateLine(person.upcoming) }} (confirmed)
                </p>
                <section v-if="person.earlier.length">
                    <h3 class="text-[14.5px] font-semibold">
                        Earlier pay profiles
                    </h3>
                    <ul>
                        <li
                            v-for="p in person.earlier"
                            :key="p.id"
                            class="flex items-baseline justify-between gap-4 border-t border-border/60 py-2 text-[13px] tabular-nums first:border-t-0"
                        >
                            <span
                                >{{ rateLine(p)
                                }}<span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >from {{ day(p.effectiveFrom) }}</span
                                ></span
                            >
                            <span class="text-right text-muted-foreground"
                                >{{ profileWords[p.status]
                                }}<template v-if="p.reason"
                                    >: {{ p.reason }}</template
                                ></span
                            >
                        </li>
                    </ul>
                </section>
                <template v-if="person.waiting?.canWithdraw" #more>
                    <button
                        type="button"
                        :class="HR_LINK.red"
                        data-test="profile-withdraw"
                        @click="
                            askWithdraw(profileTarget(person, person.waiting))
                        "
                    >
                        Withdraw this change
                    </button>
                </template>
                <template #foot>
                    <template v-if="person.waiting?.canDecide">
                        <Button
                            variant="outline"
                            data-test="profile-reject"
                            @click="
                                askDecide(
                                    profileTarget(person, person.waiting),
                                    'reject',
                                )
                            "
                            >Reject</Button
                        >
                        <Button
                            data-test="profile-confirm"
                            @click="
                                askDecide(
                                    profileTarget(person, person.waiting),
                                    'check',
                                )
                            "
                            >Confirm</Button
                        >
                    </template>
                    <template v-else>
                        <Button variant="outline" @click="profileOpen = false"
                            >Close</Button
                        >
                        <Button
                            v-if="canEnter(person)"
                            @click="enterFor(person)"
                            >Change pay profile</Button
                        >
                    </template>
                </template>
            </HrFormDialog>

            <div v-if="!policySection" class="order-last px-1">
                <AccountantNote />
            </div>

            <!-- Tables, a page of HR Policies -->
            <template v-if="payroll.tab === 'tables' && payroll.tables">
                <TablesPolicy
                    :tables="payroll.tables.tables"
                    :mtd-schedules="payroll.tables.mtdSchedules"
                    @enter-table="tableSheet = true"
                    @enter-mtd="mtdSheet = true"
                    @decide-table="
                        (t, action) => askDecide(tableTarget(t), action)
                    "
                    @decide-mtd="(m, action) => askDecide(mtdTarget(m), action)"
                    @withdraw-table="(t) => askWithdraw(tableTarget(t))"
                    @withdraw-mtd="(m) => askWithdraw(mtdTarget(m))"
                />
            </template>

            <!-- Settings, a page of HR Policies -->
            <template v-if="payroll.tab === 'settings' && payroll.settings">
                <PolicyTabs
                    v-model="settingsSection"
                    :options="settingsSections"
                    label="Payroll settings"
                    remember="hr-payroll-settings"
                    data-test="settings-sections"
                />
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
                        stack
                        :heads="['Name', 'Pay day', 'Status', '']"
                        :widths="['w-[38%]', '', '', 'w-28']"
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
                                        ? `Day ${g.payDay} of each month`
                                        : 'Not set'
                                }}
                            </td>
                            <td>{{ g.isActive ? 'In use' : 'Not in use' }}</td>
                            <td>
                                <Button
                                    type="button"
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`Change ${g.name}`"
                                    @click="openGroup(g)"
                                >
                                    Change
                                </Button>
                            </td>
                        </tr>
                    </PolicyTable>
                </PolicyCard>
                <PolicyCard
                    v-if="settingsSection === 'types'"
                    title="Pay item types"
                    sub="Which items count for EPF, SOCSO, EIS and HRD Corp."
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
                        stack
                        :heads="['Name', 'Counts for', 'Status', '']"
                        :widths="['w-[32%]', '', 'w-[18%]', 'w-28']"
                    >
                        <tr
                            v-for="t in payroll.settings.itemTypes"
                            :key="t.id"
                            data-test="item-type"
                        >
                            <th scope="row">
                                {{ t.name
                                }}<span
                                    class="block text-[12.5px] font-normal text-muted-foreground"
                                    >{{ t.kindLabel }} · version
                                    {{ t.version }}</span
                                >
                            </th>
                            <td data-label="Counts for">
                                {{
                                    schemeFlags
                                        .filter((f) => t[f.key])
                                        .map((f) => f.label)
                                        .join(', ') || 'No scheme'
                                }}
                            </td>
                            <td>{{ t.isActive ? 'In use' : 'Not in use' }}</td>
                            <td>
                                <Button
                                    type="button"
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`Change ${t.name}`"
                                    @click="openType(t)"
                                >
                                    Change
                                </Button>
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
                    sub="The pay item type each payroll run uses."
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
                        description="Unpaid leave lowers the EPF, SOCSO or EIS wage only when its pay item type counts for that scheme."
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
                    sub="Turns a monthly salary into a day and an hour rate, for overtime and unpaid leave."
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
            :change-reasons="payroll.options.changeReasons"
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
