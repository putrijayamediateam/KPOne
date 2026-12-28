<script setup lang="ts">
// HR-15g /hr/locum-pay (owner, 18 Nov 2026): a locum's month statement from approved shifts and confirmed rates. HR
// enters rates, marks shifts not worked and adds corrections; Finance confirms rates (never one they entered) and
// records that the clinic paid. KPJaya pays nothing.
import { Head } from '@inertiajs/vue3';
import { ChevronDown, ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import StatementView from '@/components/hr/locum-pay/StatementView.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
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
import { useLocumPayPage } from '@/composables/hr/useLocumPayPage';
import type { LocumPayPageProps } from '@/composables/hr/useLocumPayPage';
import { openRow } from '@/composables/useRowLink';

const props = defineProps<LocumPayPageProps>();

const {
    errors,
    failure,
    tabs,
    selectTab,
    showMonth,
    openLocum,
    closeLocum,
    statusTone,
    rateTone,
    busy,
    rateForm,
    startRate,
    saveRate,
    decideRate,
    confirmForm,
    startConfirm,
    confirmRate,
    rejectForm,
    startReject,
    reject,
    notWorked,
    startNotWorked,
    saveNotWorked,
    countAgain,
    removeMark,
    correction,
    startCorrection,
    saveCorrection,
    removing,
    startRemoveCorrection,
    removeCorrection,
    paid,
    startPaid,
    savePaid,
} = useLocumPayPage(props);

// Statement panel: the status that used to sit in the title, and the band's count tiles.
const statementStatus = computed(() =>
    props.locumPay.statement?.paid
        ? 'Paid'
        : (props.locumPay.locums.find(
              (l) => l.id === props.locumPay.statement?.workerId,
          )?.statusLabel ?? 'Not paid yet'),
);
const statementTiles = computed(() => {
    const st = props.locumPay.statement;

    return [
        {
            label: 'Shifts',
            value: st?.lines.filter((l) => !l.notWorked).length ?? 0,
        },
        {
            label: 'Not worked',
            value: st?.lines.filter((l) => l.notWorked).length ?? 0,
        },
        { label: 'Corrections', value: st?.corrections.length ?? 0 },
    ];
});

// Page 84 layout C (owner, 9 Dec 2026): the month and what is still to pay sit in the blue hero.
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_TILE =
    'relative flex min-w-0 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:min-w-40';
const HERO_STEP =
    'size-11 rounded-full text-white hover:bg-white/15 hover:text-white disabled:text-white/40 sm:size-8';
const STEP = 'size-11 rounded-full text-primary sm:size-8';
const paidCount = computed(
    () => props.locumPay.locums.filter((l) => l.status === 'paid').length,
);
const initials = (name: string) => {
    const words = name
        .replace(/\(.*?\)/g, '')
        .trim()
        .split(/\s+/);

    return (
        (words[0]?.[0] ?? '') +
        (words.length > 1 ? (words.at(-1)?.[0] ?? '') : '')
    ).toUpperCase();
};

const anyOpen = () =>
    rateForm.open ||
    rejectForm.open ||
    notWorked.open ||
    correction.open ||
    paid.open;
</script>

<template>
    <Head title="Locum pay" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-[14px] leading-[1.45] [&>:not(header)]:mx-5"
        :class="locumPay.statement ? 'xl:pr-[48rem]' : ''"
        data-test="hr-locum-pay"
    >
        <PageHeader eyebrow="Human Capital" title="Locum pay" class="mx-5">
            <template #title-extra>
                <HrHubTabs hub="pay" current="locum-pay" />
            </template>
            <template v-if="tabs.length > 1" #actions>
                <nav
                    aria-label="Locum pay sections"
                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                >
                    <SlidingPill remember="hr-locum-pay-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            locumPay.tab === t.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-current="
                            locumPay.tab === t.value ? 'page' : undefined
                        "
                        @click="selectTab(t.value)"
                    >
                        {{ t.label }}
                    </button>
                </nav>
            </template>
        </PageHeader>
        <!-- Owner, 9 Dec 2026: the notes fold away, as on Payroll. -->
        <details
            class="group rounded-[26px] bg-card text-sm shadow-card ring-1 ring-foreground/[0.04]"
            data-test="locum-pay-about"
        >
            <summary
                class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-[26px] px-4 font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
            >
                About locum pay
                <ChevronDown
                    class="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                    aria-hidden="true"
                />
            </summary>
            <div class="flex flex-col gap-1 px-4 pb-4">
                <p class="text-[13px] text-muted-foreground">
                    {{
                        locumPay.tab === 'mine'
                            ? 'What your approved shifts add up to so far. The clinic pays you outside KPJaya.'
                            : 'Monthly statements from approved shifts and confirmed rates. Payment is made outside KPJaya and recorded here.'
                    }}
                </p>
                <SyntheticNote />
            </div>
        </details>
        <ErrorState v-if="failure && !anyOpen()" :message="failure" />

        <!-- Month switcher (My pay); Statements has it in the hero -->
        <nav
            v-if="locumPay.tab === 'mine'"
            aria-label="Month"
            class="flex items-center gap-1"
            data-test="locum-month"
        >
            <Button
                variant="ghost"
                size="icon"
                :class="STEP"
                aria-label="Previous month"
                @click="showMonth(locumPay.previousMonth)"
                ><ChevronLeft class="size-5" aria-hidden="true"
            /></Button>
            <h2 class="min-w-36 text-center text-[16px] font-semibold">
                {{ locumPay.monthLabel }}
            </h2>
            <Button
                variant="ghost"
                size="icon"
                :class="STEP"
                :disabled="!locumPay.nextMonth"
                aria-label="Next month"
                @click="showMonth(locumPay.nextMonth)"
                ><ChevronRight class="size-5" aria-hidden="true"
            /></Button>
        </nav>

        <!-- A locum: their own statement -->
        <template v-if="locumPay.tab === 'mine'">
            <EmptyState
                v-if="!locumPay.mine"
                title="Your sign-in is not linked to a locum file yet."
                description="Ask HR."
            />
            <template v-else>
                <p
                    class="text-sm text-muted-foreground"
                    data-test="locum-my-rate"
                >
                    {{
                        locumPay.mine.rate
                            ? `Your rate: ${locumPay.mine.rate.amountLabel}.`
                            : 'HR has not confirmed a rate for you yet.'
                    }}
                    Only approved shifts count.
                </p>
                <StatementView :statement="locumPay.mine.statement" own />
            </template>
        </template>

        <!-- Statements: every locum for the month -->
        <template v-else-if="locumPay.tab === 'statements'">
            <section
                :class="[
                    HERO,
                    locumPay.statement ? 'xl:flex-col! xl:items-stretch!' : '',
                ]"
                aria-label="This month at a glance"
                data-test="locum-hero"
            >
                <span
                    aria-hidden="true"
                    class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
                ></span>
                <div class="relative flex min-w-0 flex-1 flex-col gap-1">
                    <nav
                        aria-label="Month"
                        class="flex items-center gap-1"
                        data-test="locum-month"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            :class="HERO_STEP"
                            aria-label="Previous month"
                            @click="showMonth(locumPay.previousMonth)"
                            ><ChevronLeft class="size-5" aria-hidden="true"
                        /></Button>
                        <h2 class="text-[16px] font-semibold">
                            {{ locumPay.monthLabel }}
                        </h2>
                        <Button
                            variant="ghost"
                            size="icon"
                            :class="HERO_STEP"
                            :disabled="!locumPay.nextMonth"
                            aria-label="Next month"
                            @click="showMonth(locumPay.nextMonth)"
                            ><ChevronRight class="size-5" aria-hidden="true"
                        /></Button>
                    </nav>
                    <template v-if="locumPay.summary">
                        <p class="text-[13px] opacity-85">
                            {{
                                locumPay.summary.toPayIsSoFar
                                    ? 'Still to pay (so far)'
                                    : 'Still to pay'
                            }}
                        </p>
                        <p
                            class="text-[32px] leading-tight font-bold tracking-[-0.02em] tabular-nums lg:text-[38px]"
                        >
                            {{ locumPay.summary.toPayLabel }}
                        </p>
                        <p
                            v-if="locumPay.locums.length"
                            class="text-[13px] opacity-90"
                        >
                            {{ paidCount }} of {{ locumPay.locums.length }}
                            {{
                                locumPay.locums.length === 1
                                    ? 'locum'
                                    : 'locums'
                            }}
                            paid
                        </p>
                    </template>
                </div>
                <dl
                    v-if="locumPay.summary"
                    class="relative grid grid-cols-2 gap-3 lg:flex"
                    data-test="locum-summary"
                >
                    <div :class="HERO_TILE">
                        <dt class="text-[12px] opacity-85">Paid</dt>
                        <dd class="text-[20px] font-bold tabular-nums">
                            {{ locumPay.summary.paidLabel }}
                        </dd>
                    </div>
                    <div :class="HERO_TILE">
                        <dt class="text-[12px] opacity-85">Rate missing</dt>
                        <dd class="text-[20px] font-bold tabular-nums">
                            {{ locumPay.summary.needRate }}
                            {{
                                locumPay.summary.needRate === 1
                                    ? 'locum'
                                    : 'locums'
                            }}
                        </dd>
                        <dd
                            v-if="locumPay.summary.needRate > 0"
                            class="text-[12px] opacity-90"
                        >
                            Enter it on Rates
                        </dd>
                    </div>
                </dl>
            </section>
            <EmptyState
                v-if="locumPay.locums.length === 0"
                title="No locums with a sign-in or a rate."
                description="Locums appear here once HR links their sign-in or enters a rate."
            />
            <div
                v-if="locumPay.locums.length"
                class="@container rounded-[26px] bg-card p-2 shadow-card ring-1 ring-foreground/[0.04]"
                data-test="locum-list"
            >
                <div
                    class="hidden grid-cols-[minmax(0,1fr)_6rem_9rem_11rem] gap-3 px-3 py-2 text-[12px] font-semibold text-muted-foreground @2xl:grid"
                    aria-hidden="true"
                >
                    <span>Locum</span><span class="text-right">Shifts</span
                    ><span class="text-right">Total</span><span>Status</span>
                </div>
                <ul class="flex flex-col">
                    <li
                        v-for="row in locumPay.locums"
                        :key="row.id"
                        class="grid cursor-pointer grid-cols-1 items-center gap-x-3 gap-y-2 rounded-[18px] border-t border-foreground/[0.06] px-3 py-2.5 first:border-t-0 hover:bg-muted/40 @2xl:grid-cols-[minmax(0,1fr)_6rem_9rem_11rem]"
                        data-test="locum-row"
                        @click="openRow($event, () => openLocum(row.id))"
                        :class="
                            locumPay.statement?.workerId === row.id
                                ? 'row-chosen'
                                : ''
                        "
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span
                                aria-hidden="true"
                                class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[12px] font-semibold text-primary"
                                >{{ initials(row.name) }}</span
                            >
                            <div class="min-w-0">
                                <!-- Owner, 9 Dec 2026: the whole row opens the statement; the name is the keyboard way in. -->
                                <button
                                    type="button"
                                    class="block max-w-full cursor-pointer rounded-sm text-left font-semibold break-words focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none @2xl:truncate"
                                    :aria-label="`Open the statement for ${row.name}`"
                                    data-test="locum-open"
                                    @click="openLocum(row.id)"
                                >
                                    {{ row.name }}
                                </button>
                                <p
                                    class="text-[12.5px] text-muted-foreground @2xl:hidden"
                                >
                                    {{ row.shifts }}
                                    {{ row.shifts === 1 ? 'shift' : 'shifts' }}
                                    ·
                                    <span
                                        class="whitespace-nowrap tabular-nums"
                                        >{{ row.totalLabel }}</span
                                    >
                                </p>
                            </div>
                        </div>
                        <span
                            class="hidden text-right tabular-nums @2xl:block"
                            >{{ row.shifts }}</span
                        >
                        <span
                            class="hidden text-right font-semibold whitespace-nowrap tabular-nums @2xl:block"
                            >{{ row.totalLabel }}</span
                        >
                        <span>
                            <StatusBadge
                                :status="row.status"
                                :label="row.statusLabel"
                                :tone="statusTone(row.status)"
                            />
                        </span>
                    </li>
                </ul>
            </div>
        </template>

        <!-- Rates -->
        <template v-else>
            <EmptyState
                v-if="locumPay.rates.length === 0"
                title="No locum files yet."
                description="Add a locum from Staff files first."
            />
            <ul v-else class="flex flex-col gap-3" data-test="locum-rates">
                <li
                    v-for="row in locumPay.rates"
                    :key="row.workerId"
                    class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                >
                    <div
                        class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between"
                    >
                        <div class="min-w-0">
                            <p class="font-medium">{{ row.name }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    row.current
                                        ? `${row.current.amountLabel}, from ${row.current.fromLabel}`
                                        : 'No confirmed rate'
                                }}
                            </p>
                        </div>
                        <Button
                            v-if="locumPay.canManage && !row.waiting"
                            variant="outline"
                            class="max-lg:min-h-11"
                            :aria-label="`Enter a rate for ${row.name}`"
                            data-test="locum-rate-new"
                            @click="startRate(row)"
                            >Enter a rate</Button
                        >
                    </div>
                    <div
                        v-if="row.waiting"
                        class="flex flex-col gap-2 rounded-[18px] bg-warning-wash/60 p-3"
                        data-test="locum-rate-waiting"
                    >
                        <p class="text-sm">
                            <StatusBadge
                                :status="row.waiting.status"
                                :label="row.waiting.statusLabel"
                                tone="warning"
                            />
                            <span class="ml-2 font-medium">{{
                                row.waiting.amountLabel
                            }}</span>
                            from {{ row.waiting.fromLabel }}, entered by
                            {{ row.waiting.enteredBy }}
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="locumPay.canFinance"
                                class="max-lg:min-h-11"
                                :disabled="
                                    !row.waiting.canDecide ||
                                    busy.id === row.waiting.id
                                "
                                :aria-label="`Confirm the rate for ${row.name}`"
                                data-test="locum-rate-confirm"
                                @click="startConfirm(row.waiting, row.name)"
                                >Confirm rate</Button
                            >
                            <Button
                                v-if="locumPay.canFinance"
                                variant="outline"
                                class="max-lg:min-h-11"
                                :disabled="!row.waiting.canDecide"
                                :aria-label="`Do not confirm the rate for ${row.name}`"
                                @click="startReject(row.waiting)"
                                >Do not confirm</Button
                            >
                            <Button
                                v-if="row.waiting.canWithdraw"
                                variant="outline"
                                class="max-lg:min-h-11"
                                :disabled="busy.id === row.waiting.id"
                                :aria-label="`Withdraw the rate for ${row.name}`"
                                @click="decideRate(row.waiting, 'withdraw')"
                                >Withdraw</Button
                            >
                        </div>
                        <p
                            v-if="locumPay.canFinance && row.waiting.ownEntry"
                            class="text-xs text-muted-foreground"
                        >
                            You entered this rate, so someone else confirms it.
                        </p>
                    </div>
                    <details v-if="row.history.length > 0" class="text-sm">
                        <summary class="cursor-pointer text-muted-foreground">
                            Earlier rates
                        </summary>
                        <ul class="mt-2 flex flex-col gap-1">
                            <li
                                v-for="h in row.history"
                                :key="h.id"
                                class="flex flex-wrap items-center gap-2"
                            >
                                <StatusBadge
                                    :status="h.status"
                                    :label="h.statusLabel"
                                    :tone="rateTone(h.status)"
                                />
                                <span
                                    >{{ h.amountLabel }} from
                                    {{ h.fromLabel }}</span
                                >
                                <span
                                    v-if="h.rejectReason"
                                    class="text-muted-foreground"
                                    >· {{ h.rejectReason }}</span
                                >
                            </li>
                        </ul>
                    </details>
                </li>
            </ul>
        </template>

        <!-- One locum's statement -->
        <Sheet
            :open="locumPay.statement !== null"
            @update:open="(v: boolean) => !v && closeLocum()"
        >
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto sm:max-w-3xl"
                data-test="locum-statement-sheet"
            >
                <template v-if="locumPay.statement">
                    <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                        <SheetTitle class="truncate">{{
                            locumPay.statement.name
                        }}</SheetTitle>
                        <p class="text-sm text-muted-foreground">
                            {{ locumPay.monthLabel }} · {{ statementStatus }}
                        </p>
                        <SheetDescription class="sr-only"
                            >Approved shifts × the confirmed rate on each
                            shift's date, plus corrections.</SheetDescription
                        >
                    </SheetHeader>
                    <div class="flex flex-1 flex-col gap-3 px-4 pb-4">
                        <ErrorState
                            v-if="failure && !anyOpen()"
                            :message="failure"
                        />
                        <!-- Owner picked C (9 Dec): a total band with count tiles; the buttons stay at the bottom. -->
                        <div
                            class="flex flex-col gap-3 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white sm:flex-row sm:items-end sm:justify-between dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                            data-test="locum-statement-band"
                        >
                            <div class="flex min-w-0 flex-col gap-0.5">
                                <p class="text-[12.5px] text-white/85">
                                    {{
                                        locumPay.statement.paid
                                            ? 'Paid'
                                            : 'Total so far'
                                    }}
                                    · {{ locumPay.monthLabel }}
                                </p>
                                <p
                                    class="text-[26px] leading-tight font-extrabold tabular-nums"
                                >
                                    {{ locumPay.statement.totalLabel }}
                                </p>
                                <p class="mt-1 flex flex-wrap gap-1.5">
                                    <span
                                        class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                        >{{ statementStatus }}</span
                                    >
                                    <span
                                        class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                        >Shifts × rate on each day, plus
                                        corrections</span
                                    >
                                </p>
                            </div>
                            <dl class="grid shrink-0 grid-cols-3 gap-2">
                                <div
                                    v-for="t in statementTiles"
                                    :key="t.label"
                                    class="min-w-20 rounded-[14px] bg-white/[0.18] px-3 py-1.5"
                                >
                                    <dt class="text-xs text-white/85">
                                        {{ t.label }}
                                    </dt>
                                    <dd class="text-lg font-bold tabular-nums">
                                        {{ t.value }}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                        <ul
                            v-if="locumPay.statement.problems.length > 0"
                            class="flex flex-col gap-1 rounded-[18px] bg-warning/10 px-4 py-3 text-sm text-warning-strong"
                            data-test="locum-statement-problems"
                        >
                            <li
                                v-for="problem in locumPay.statement.problems"
                                :key="problem"
                            >
                                {{ problem }}
                            </li>
                        </ul>
                        <ul
                            v-if="locumPay.statement.staleMarks.length > 0"
                            class="flex flex-col divide-y divide-border/60 rounded-[18px] bg-muted/50 px-4"
                            data-test="locum-stale-marks"
                        >
                            <li
                                v-for="mark in locumPay.statement.staleMarks"
                                :key="mark.id"
                                class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm"
                            >
                                <span
                                    >Old mark: {{ mark.dateLabel }} ·
                                    {{ mark.reason }}</span
                                >
                                <Button
                                    variant="secondary"
                                    class="rounded-full max-lg:min-h-11"
                                    :disabled="busy.id === mark.id"
                                    :aria-label="`Remove the old not-worked mark of ${mark.dateLabel}`"
                                    @click="removeMark(mark)"
                                    >Remove old mark</Button
                                >
                            </li>
                        </ul>
                        <StatementView
                            :statement="locumPay.statement"
                            :can-edit="locumPay.statement.canEdit"
                            :busy-id="busy.id"
                            @not-worked="startNotWorked"
                            @count-again="countAgain"
                            @remove-correction="startRemoveCorrection"
                        />
                        <p
                            v-if="
                                locumPay.canFinance &&
                                !locumPay.statement.paid &&
                                !locumPay.monthEnded
                            "
                            class="text-sm text-muted-foreground"
                        >
                            A month can be recorded as paid once it has ended.
                        </p>
                    </div>
                    <div
                        v-if="
                            !locumPay.statement.paid &&
                            (locumPay.statement.canEdit || locumPay.canFinance)
                        "
                        class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                        data-test="locum-statement-foot"
                    >
                        <Button
                            v-if="locumPay.statement.canEdit"
                            variant="secondary"
                            class="min-h-11 flex-1"
                            data-test="locum-correction-new"
                            @click="startCorrection"
                            >Add a correction</Button
                        >
                        <Button
                            v-if="locumPay.canFinance"
                            class="min-h-11 flex-[2]"
                            :disabled="!locumPay.statement.canMarkPaid"
                            data-test="locum-mark-paid"
                            @click="startPaid"
                            >Record payment</Button
                        >
                    </div>
                </template>
            </SheetContent>
        </Sheet>

        <!-- Enter a rate -->
        <OperationalConfirmDialog
            :open="rateForm.open"
            title="Enter a rate"
            description="It counts once a Finance Officer or the Director who did not enter it confirms it. It prices shifts from its start date."
            :hero="{ label: 'Locum', value: rateForm.name, detail: 'New rate' }"
            confirm-label="Enter rate"
            processing-label="Entering…"
            :processing="busy.id === 'rate'"
            :error="failure"
            @update:open="(v: boolean) => (rateForm.open = v)"
            @confirm="saveRate"
        >
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <Label id="locum-rate-kind-label">How it is paid</Label>
                    <OperationalSelect
                        :model-value="rateForm.kind"
                        :options="locumPay.kinds"
                        label="How it is paid"
                        labelledby="locum-rate-kind-label"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="(v) => (rateForm.kind = String(v))"
                    />
                    <InputError :message="errors.kind" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="locum-rate-amount">{{
                        rateForm.kind === 'hour'
                            ? 'Amount an hour (RM)'
                            : 'Amount a session (RM)'
                    }}</Label>
                    <Input
                        id="locum-rate-amount"
                        v-model="rateForm.amount"
                        inputmode="decimal"
                        class="max-lg:min-h-11"
                        :aria-invalid="errors.amount ? 'true' : undefined"
                    />
                    <InputError :message="errors.amount" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="locum-rate-from">Starts on</Label>
                    <DateField
                        id="locum-rate-from"
                        v-model="rateForm.effective_from"
                        :aria-invalid="
                            errors.effective_from ? 'true' : undefined
                        "
                    />
                    <InputError :message="errors.effective_from" />
                </div>
            </div>
        </OperationalConfirmDialog>

        <!-- Confirm a rate -->
        <OperationalConfirmDialog
            :open="confirmForm.open"
            title="Confirm this rate?"
            description="You did not enter this rate: the person who enters a rate can never confirm it. Once confirmed, it prices shifts from that date in months not yet paid."
            :hero="{
                label: 'Locum rate',
                value: confirmForm.rate?.amountLabel,
                detail: `${confirmForm.name} · from ${confirmForm.rate?.fromLabel ?? ''} · entered by ${confirmForm.rate?.enteredBy ?? ''}`,
            }"
            confirm-label="Confirm rate"
            processing-label="Confirming…"
            :processing="busy.id === confirmForm.rate?.id"
            :error="failure"
            @update:open="(v: boolean) => (confirmForm.open = v)"
            @confirm="confirmRate"
        />

        <!-- Remove a correction -->
        <OperationalConfirmDialog
            :open="removing.open"
            title="Remove this correction?"
            description="It no longer counts in this month. The record of it is kept."
            :hero="{
                label: 'Correction',
                value: removing.item?.amountLabel,
                detail: removing.item?.reason,
            }"
            confirm-label="Remove correction"
            processing-label="Removing…"
            destructive
            :processing="busy.id === removing.item?.id"
            :error="failure"
            @update:open="(v: boolean) => (removing.open = v)"
            @confirm="removeCorrection"
        />

        <!-- Do not confirm a rate -->
        <OperationalConfirmDialog
            :open="rejectForm.open"
            title="Do not confirm this rate?"
            description="HR sees the reason and can enter the rate again."
            :hero="{
                label: 'Locum rate',
                value: rejectForm.rate?.amountLabel,
                detail: `From ${rejectForm.rate?.fromLabel ?? ''} · entered by ${rejectForm.rate?.enteredBy ?? ''}`,
            }"
            destructive
            confirm-label="Do not confirm"
            processing-label="Saving…"
            :processing="busy.id === rejectForm.rate?.id"
            :error="errors.reason ?? failure"
            @update:open="(v: boolean) => (rejectForm.open = v)"
            :confirm-disabled="!rejectForm.reason"
            confirm-disabled-reason="Pick a reason to continue."
            @confirm="reject"
        >
            <div class="flex flex-col gap-2">
                <Label id="locum-reject-reason-label">Reason</Label>
                <OperationalSelect
                    :model-value="rejectForm.reason"
                    :options="locumPay.rejectReasons"
                    label="Reason"
                    labelledby="locum-reject-reason-label"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (rejectForm.reason = String(v))"
                />
            </div>
        </OperationalConfirmDialog>

        <!-- Not worked -->
        <OperationalConfirmDialog
            :open="notWorked.open"
            title="Mark this shift not worked?"
            description="The shift pays nothing this month. You can count it again until the month is paid."
            :hero="{
                label: 'Shift',
                value: notWorked.line?.dateLabel,
                detail: locumPay.statement?.name,
            }"
            confirm-label="Mark not worked"
            processing-label="Saving…"
            :processing="busy.id === notWorked.line?.shiftId"
            :error="errors.reason ?? failure"
            @update:open="(v: boolean) => (notWorked.open = v)"
            :confirm-disabled="!notWorked.reason"
            confirm-disabled-reason="Pick a reason to continue."
            @confirm="saveNotWorked"
        >
            <div class="flex flex-col gap-2">
                <Label id="locum-not-worked-label">Reason</Label>
                <OperationalSelect
                    :model-value="notWorked.reason"
                    :options="locumPay.reasons"
                    label="Reason"
                    labelledby="locum-not-worked-label"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (notWorked.reason = String(v))"
                />
            </div>
        </OperationalConfirmDialog>

        <!-- Add a correction -->
        <OperationalConfirmDialog
            :open="correction.open"
            title="Add a correction"
            description="A paid month cannot change, so a correction for it goes into this month."
            :hero="{
                label: 'Pay month',
                value: locumPay.monthLabel,
                detail: locumPay.statement?.name,
            }"
            confirm-label="Add correction"
            processing-label="Adding…"
            :processing="busy.id === 'correction'"
            :error="failure"
            @update:open="(v: boolean) => (correction.open = v)"
            :confirm-disabled="!correction.reason || !correction.amount"
            confirm-disabled-reason="Enter an amount and pick a reason to continue."
            @confirm="saveCorrection"
        >
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <Label id="locum-correction-direction-label"
                        >Adds or takes away</Label
                    >
                    <OperationalSelect
                        :model-value="correction.direction"
                        :options="[
                            { value: 'add', label: 'Adds to the pay' },
                            { value: 'deduct', label: 'Takes from the pay' },
                        ]"
                        label="Adds or takes away"
                        labelledby="locum-correction-direction-label"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="
                            (v) => (correction.direction = String(v))
                        "
                    />
                    <InputError :message="errors.direction" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="locum-correction-amount">Amount (RM)</Label>
                    <Input
                        id="locum-correction-amount"
                        v-model="correction.amount"
                        inputmode="decimal"
                        class="max-lg:min-h-11"
                        :aria-invalid="errors.amount ? 'true' : undefined"
                    />
                    <InputError :message="errors.amount" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label id="locum-correction-reason-label">Reason</Label>
                    <OperationalSelect
                        :model-value="correction.reason"
                        :options="locumPay.correctionReasons"
                        label="Reason"
                        labelledby="locum-correction-reason-label"
                        placeholder="Choose a reason"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="
                            (v) => (correction.reason = String(v))
                        "
                    />
                    <InputError :message="errors.reason" />
                </div>
                <div
                    v-if="correction.reason === 'earlier_month'"
                    class="flex flex-col gap-2"
                >
                    <Label for="locum-correction-for">For the month</Label>
                    <Input
                        id="locum-correction-for"
                        v-model="correction.for_month"
                        type="month"
                        :max="locumPay.previousMonth"
                        class="max-lg:min-h-11"
                        :aria-invalid="errors.for_month ? 'true' : undefined"
                    />
                    <InputError :message="errors.for_month" />
                </div>
            </div>
        </OperationalConfirmDialog>

        <!-- Record payment -->
        <OperationalConfirmDialog
            :open="paid.open"
            title="Record this as paid?"
            description="Record this only after the clinic has paid the locum outside KPJaya. The month is then locked and cannot be undone."
            :hero="{
                label: 'Locum pay',
                value: locumPay.statement?.totalLabel,
                detail: `${locumPay.statement?.name ?? ''} · ${locumPay.monthLabel}`,
            }"
            confirm-label="Record as paid"
            processing-label="Recording…"
            :processing="busy.id === 'paid'"
            :error="failure"
            @update:open="(v: boolean) => (paid.open = v)"
            :confirm-disabled="!paid.paid_on"
            confirm-disabled-reason="Pick the date paid to continue."
            @confirm="savePaid"
        >
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <Label for="locum-paid-on">Paid on</Label>
                    <DateField
                        id="locum-paid-on"
                        v-model="paid.paid_on"
                        :max="locumPay.today"
                        :aria-invalid="errors.paid_on ? 'true' : undefined"
                    />
                    <InputError :message="errors.paid_on" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="locum-paid-reference"
                        >Payment reference (optional)</Label
                    >
                    <Input
                        id="locum-paid-reference"
                        v-model="paid.reference"
                        maxlength="40"
                        class="max-lg:min-h-11"
                        aria-describedby="locum-paid-reference-help"
                        :aria-invalid="errors.reference ? 'true' : undefined"
                    />
                    <p
                        id="locum-paid-reference-help"
                        class="text-xs text-muted-foreground"
                    >
                        Shown afterwards with only its last 4 characters.
                    </p>
                    <InputError :message="errors.reference" />
                </div>
            </div>
        </OperationalConfirmDialog>
    </div>
</template>
