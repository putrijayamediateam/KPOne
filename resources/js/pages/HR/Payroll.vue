<script setup lang="ts">
// HR-7a /hr/payroll: Pay profiles, Tables and Settings for payroll preparers and approvers (HR-PLAN 14.2 and 14.6, with
// Daniel's early look folded in). Nothing is calculated yet: payroll runs come with HR-7b. KPOne ships no statutory
// number, makes no payment and files nothing.
import { Head } from '@inertiajs/vue3';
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
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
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
</script>

<template>
    <Head title="Payroll" />
    <div
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-payroll"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <div class="text-[13px] font-semibold">Payroll</div>
            <span
                class="rounded-full bg-warning-wash px-2.5 py-1 text-xs font-semibold text-warning"
                >KPOne makes no payment and files nothing.</span
            >
        </header>

        <div class="flex flex-col gap-1 px-5 pt-3">
            <h1 class="sr-only">Payroll</h1>
            <p class="text-[12.5px] text-muted-foreground">
                Payroll runs, pay profiles, statutory tables and pay settings. A
                second person checks each one before it counts.
            </p>
            <AccountantNote />
        </div>

        <div
            class="grid items-start gap-4 px-5 pt-3 pb-5 xl:grid-cols-[260px_minmax(0,1fr)]"
        >
            <aside
                aria-labelledby="h-payroll-sections"
                class="flex flex-col gap-0.5 rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04]"
            >
                <h2
                    id="h-payroll-sections"
                    class="px-2 pb-2.5 text-[17px] font-semibold tracking-[-0.01em]"
                >
                    Payroll
                </h2>
                <nav
                    aria-label="Payroll sections"
                    class="flex flex-col gap-0.5"
                >
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        class="flex min-h-11 cursor-pointer items-center rounded-[14px] px-3 text-left text-[14px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            payroll.tab === t.value
                                ? 'bg-background font-semibold'
                                : 'text-muted-foreground hover:bg-background'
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
                <p
                    class="mt-3 rounded-xl bg-background p-3 text-[12.5px] text-muted-foreground"
                >
                    In this first version, the Director's and the HR Manager's
                    own pay is kept outside KPOne.
                </p>
            </aside>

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
                    <div class="flex flex-col gap-1">
                        <h2 id="profiles-title" class="text-base font-semibold">
                            Pay profiles
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ payroll.profiles.waitingCount }} waiting for
                            confirmation ·
                            {{ payroll.profiles.missingCount }} without a
                            confirmed profile
                        </p>
                        <p
                            class="text-sm text-muted-foreground"
                            data-test="managers-outside"
                        >
                            In this first version, the Director's and the HR
                            Manager's own pay is kept outside KPOne.
                        </p>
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
                    <article
                        v-for="person in payroll.profiles.people"
                        :key="person.id"
                        class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                        :aria-labelledby="`person-${person.id}`"
                        data-test="pay-person"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <h3
                                    :id="`person-${person.id}`"
                                    class="text-base font-semibold break-words"
                                >
                                    {{ person.name }}
                                </h3>
                                <p
                                    v-if="!person.active"
                                    class="text-sm text-muted-foreground"
                                >
                                    Account inactive
                                </p>
                            </div>
                            <Button
                                v-if="
                                    payroll.setUp.groups &&
                                    !person.outside &&
                                    !person.enterRefusal
                                "
                                variant="outline"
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
                                class="text-sm text-muted-foreground"
                            >
                                {{ person.enterRefusal }}
                            </p>
                        </div>

                        <p
                            v-if="person.outside"
                            class="text-sm text-muted-foreground"
                            data-test="pay-outside"
                        >
                            Pay kept outside KPOne in this version.
                        </p>
                        <div
                            v-else
                            class="grid gap-3"
                            :class="
                                person.waiting && person.current
                                    ? 'md:grid-cols-2'
                                    : ''
                            "
                        >
                            <div
                                v-if="person.current"
                                class="flex flex-col gap-1 rounded-lg border p-3"
                                data-test="profile-current"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span class="text-sm font-medium"
                                        >In force now</span
                                    >
                                    <StatusBadge
                                        status="confirmed"
                                        :label="profileWords.confirmed"
                                        :tone="tone('confirmed')"
                                    />
                                </div>
                                <p class="text-sm tabular-nums">
                                    {{ rateLine(person.current) }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ person.current.payGroup }} · from
                                    {{ day(person.current.effectiveFrom) }}
                                </p>
                                <p
                                    v-if="person.current.schemes.length"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ person.current.schemes.join(' · ') }}
                                </p>
                                <ul
                                    v-if="person.current.items.length"
                                    class="text-sm tabular-nums"
                                >
                                    <li
                                        v-for="(item, i) in person.current
                                            .items"
                                        :key="i"
                                    >
                                        {{ item.name }} ·
                                        {{ money(item.amountSen) }}
                                    </li>
                                </ul>
                                <p class="text-xs text-muted-foreground">
                                    Confirmed by {{ person.current.decidedBy }}
                                </p>
                            </div>
                            <p
                                v-else-if="!person.waiting"
                                class="text-sm text-muted-foreground"
                            >
                                No confirmed pay profile.
                            </p>

                            <div
                                v-if="person.waiting"
                                class="flex flex-col gap-1 rounded-lg border border-dashed p-3"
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
                            class="text-sm text-muted-foreground tabular-nums"
                        >
                            From {{ day(person.upcoming.effectiveFrom) }}:
                            {{ rateLine(person.upcoming) }} (confirmed)
                        </p>
                        <details v-if="person.earlier.length" class="text-sm">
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
                </section>

                <!-- Tables -->
                <section
                    v-if="payroll.tab === 'tables' && payroll.tables"
                    aria-labelledby="tables-title"
                    class="flex flex-col gap-3"
                    data-test="statutory-tables"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex flex-col gap-1">
                            <h2
                                id="tables-title"
                                class="text-base font-semibold"
                            >
                                Statutory tables
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                EPF, SOCSO, EIS and the HRD Corp levy, entered
                                by the clinic from the official tables. KPOne
                                ships no statutory number.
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
                                        <dt class="text-muted-foreground">
                                            To
                                        </dt>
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
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex flex-col gap-1">
                            <h2 id="mtd-title" class="text-base font-semibold">
                                MTD (PCB) schedules
                            </h2>
                            <p
                                class="max-w-prose text-sm text-muted-foreground"
                            >
                                The year's chargeable income bands and reliefs,
                                entered by the clinic from LHDN's published
                                schedule. Once checked, KPOne works out MTD on
                                monthly runs for staff whose pay profile has MTD
                                details. KPOne ships no tax number.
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
                                        <dt class="text-muted-foreground">
                                            To
                                        </dt>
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
                                    m.status === 'rejected'
                                        ? 'Rejected'
                                        : 'Checked'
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
                    class="flex flex-col gap-6"
                    data-test="payroll-settings"
                >
                    <h2 id="settings-title" class="sr-only">
                        Payroll settings
                    </h2>

                    <div class="flex flex-col gap-3">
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
                                        {{
                                            g.isActive ? 'In use' : 'Not in use'
                                        }}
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

                    <div class="flex flex-col gap-3">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div>
                                <h3 class="text-base font-semibold">
                                    Pay item types
                                </h3>
                                <p class="text-sm text-muted-foreground">
                                    The clinic decides which items count for
                                    each scheme. Each save is a new version.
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
                                        {{
                                            t.isActive ? 'In use' : 'Not in use'
                                        }}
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
                                Which pay item type a run uses for overtime,
                                unpaid leave and staff claim refunds, so it
                                knows which schemes each counts for. Each save
                                is a new version. Unpaid leave lowers the EPF,
                                SOCSO or EIS wage only when its pay item type
                                counts for that scheme.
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
                                <InputError
                                    :message="errors.overtime_type_id"
                                />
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
                        class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                        aria-labelledby="rates-title"
                        data-test="rate-settings"
                        @submit.prevent="saveRates"
                    >
                        <div>
                            <h3
                                id="rates-title"
                                class="text-base font-semibold"
                            >
                                Rate settings
                            </h3>
                            <p class="text-sm text-muted-foreground">
                                How a day's and an hour's rate come from a
                                monthly salary, for overtime and unpaid leave.
                                KPOne ships no divisor; the clinic enters them.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-4">
                            <div class="grid gap-1.5">
                                <Label for="rate-daily"
                                    >Days in a month *</Label
                                >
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
                                    Basic salary ÷ this = a day's rate. For
                                    example 26.
                                </p>
                                <InputError :message="errors.daily_divisor" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="rate-hourly"
                                    >Hours in a day *</Label
                                >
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
                                rates.processing
                                    ? 'Saving…'
                                    : 'Save rate settings'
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
            :description="
                decision.target
                    ? decision.action === 'reject'
                        ? `${decision.target.label}. The rejection is kept with its reason; enter a new one to correct it.`
                        : decision.target.kind === 'table'
                          ? `${decision.target.label}. Compare every band with the official table. A checked table never changes.`
                          : decision.target.kind === 'mtd'
                            ? `${decision.target.label}. Compare every band and relief with LHDN's published schedule. KPOne works out MTD with it for that year, and it never changes.`
                            : `${decision.target.label}. It counts from that date and never changes; a later change is a new profile.`
                    : ''
            "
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
            title="Withdraw this?"
            :description="
                withdrawing.target
                    ? `${withdrawing.target.label}. It is kept as withdrawn and nobody checks it.`
                    : ''
            "
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
            :processing="busy"
            :error="failure"
            @update:open="(v: boolean) => !v && (withdrawing.target = null)"
            @confirm="withdraw"
        />

        <Sheet v-model:open="groupForm.open">
            <SheetContent
                class="w-full overflow-y-auto sm:max-w-md"
                data-test="group-sheet"
            >
                <SheetHeader>
                    <SheetTitle>{{
                        groupForm.group
                            ? `Change ${groupForm.group.name}`
                            : 'Add a pay group'
                    }}</SheetTitle>
                    <SheetDescription
                        >Each pay profile belongs to one pay
                        group.</SheetDescription
                    >
                </SheetHeader>
                <form
                    class="flex flex-col gap-4 px-4 pb-6"
                    @submit.prevent="saveGroup"
                >
                    <ErrorState v-if="failure" :message="failure" />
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
                    <label
                        v-if="groupForm.group"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-0"
                    >
                        <input
                            v-model="groupForm.isActive"
                            type="checkbox"
                            class="size-4"
                        />
                        In use
                    </label>
                    <Button
                        type="submit"
                        class="max-lg:min-h-11"
                        :disabled="groupForm.processing"
                        >{{
                            groupForm.processing ? 'Saving…' : 'Save pay group'
                        }}</Button
                    >
                </form>
            </SheetContent>
        </Sheet>

        <Sheet v-model:open="typeForm.open">
            <SheetContent
                class="w-full overflow-y-auto sm:max-w-md"
                data-test="type-sheet"
            >
                <SheetHeader>
                    <SheetTitle>{{
                        typeForm.type
                            ? `Change ${typeForm.type.name}`
                            : 'Add a pay item type'
                    }}</SheetTitle>
                    <SheetDescription
                        >Saves a new version; profiles keep the version they
                        used.</SheetDescription
                    >
                </SheetHeader>
                <form
                    class="flex flex-col gap-4 px-4 pb-6"
                    @submit.prevent="saveType"
                >
                    <ErrorState v-if="failure" :message="failure" />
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
                        <OperationalSelect
                            id="type-kind"
                            v-model="typeForm.kind"
                            labelledby="type-kind-label"
                            label="Kind"
                            trigger-class="max-lg:h-11"
                            :options="payroll.options.kinds"
                            :invalid="!!errors.kind"
                        />
                        <InputError :message="errors.kind" />
                    </div>
                    <fieldset class="flex flex-col gap-1">
                        <legend class="mb-1 text-sm font-medium">
                            Counts as wages for
                        </legend>
                        <label
                            v-for="f in schemeFlags"
                            :key="f.key"
                            class="flex min-h-11 items-center gap-2 text-sm lg:min-h-0"
                        >
                            <input
                                v-model="typeForm.flags[f.key]"
                                type="checkbox"
                                class="size-4"
                            />
                            {{ f.label }}
                        </label>
                    </fieldset>
                    <label
                        v-if="typeForm.type"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-0"
                    >
                        <input
                            v-model="typeForm.isActive"
                            type="checkbox"
                            class="size-4"
                        />
                        In use
                    </label>
                    <Button
                        type="submit"
                        class="max-lg:min-h-11"
                        :disabled="typeForm.processing"
                        >{{
                            typeForm.processing
                                ? 'Saving…'
                                : typeForm.type
                                  ? 'Save new version'
                                  : 'Save pay item type'
                        }}</Button
                    >
                </form>
            </SheetContent>
        </Sheet>
    </div>
</template>
