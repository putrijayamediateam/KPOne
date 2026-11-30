<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { DateField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { formatDate, formatDateTime } from '@/lib/presentation';

type Stamp = { slot: '0700' | '1400'; builtAt: string | null };
type ClinicFigures = {
    registered: number;
    served: number;
    averageWaitMinutes: number;
    averageConsultationMinutes: number;
};
type MoneyFigures = {
    netSalesSen: number;
    totalReceivedSen: number;
    cashNetSen: number;
    nonCashNetSen: number;
    panelApprovedSen: number;
    payLaterDueSen: number;
};
type Lina = Stamp & {
    date: string;
    kind: 'whole_day' | 'so_far';
    comparedWith: string | null;
    clinic: { now: ClinicFigures; before: ClinicFigures | null } | null;
    doctors:
        | {
              doctorId: number;
              doctor: string;
              seen: number;
              averageConsultationMinutes: number;
              seenBefore: number | null;
          }[]
        | null;
    money: { now: MoneyFigures; before: MoneyFigures | null } | null;
    panel: {
        unclaimedInvoices: number;
        unclaimedSen: number;
        overdueUnclaimedInvoices: number;
        overdueUnclaimedSen: number;
        acceptedUnpaidClaims: number;
        acceptedOutstandingSen: number;
    } | null;
    stock: { lowStock: number; expiring: number; expired: number } | null;
};
type HanaCount = { total: number; pending: number };
type Hana = Stamp & {
    date: string;
    counts: Record<'restock' | 'expiry' | 'transfer' | 'slowMoving', HanaCount>;
    // Transfers the receiving branch asked for: the sending branch decides them, so this is read only.
    transferFrom?: { branch: string; total: number; pending: number }[];
};
type Rizal = Stamp & {
    countsDue: number;
    openCases: number;
    unresolvedVariances: number;
    due: {
        sku: string;
        skuCode: string;
        item: string;
        locationLabel: string;
        lastCompletedCountDate: string | null;
    }[];
};
type Faris = Stamp & { allClear: boolean; summary: string };
type BranchBlock = {
    code: string;
    name: string;
    linaMorning: Lina | null;
    linaAfternoon: Lina | null;
    hana: Hana | null;
    rizal: Rizal | null;
};

const props = defineProps<{
    summary: {
        date: string;
        today: string;
        earliest: string;
        canInbox: boolean;
        activeBranchCode: string | null;
        branches: BranchBlock[];
        faris: Faris | null;
    };
}>();

const chosen = ref(props.summary.date);
const show = () => {
    router.get(
        '/agents/daily-summary',
        { date: chosen.value },
        { preserveScroll: true },
    );
};

// Left rail: the most recent days that can be chosen (earliest to today); the chosen day is always listed.
const DAYS_SHOWN = 7;
const shiftDay = (day: string, by: number) => {
    const [y, m, d] = day.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d + by)).toISOString().slice(0, 10);
};
const days = computed(() => {
    const list: string[] = [];

    for (let i = 0; i < DAYS_SHOWN; i++) {
        const day = shiftDay(props.summary.today, -i);

        if (day < props.summary.earliest) {
            break;
        }

        list.push(day);
    }

    if (!list.includes(props.summary.date)) {
        list.push(props.summary.date);
    }

    return list;
});
const pickDay = (day: string) => {
    chosen.value = day;
    show();
};

// Right rail: the runs on the page, from the build stamps the page already carries.
type Run = {
    key: string;
    slot: Stamp['slot'];
    agent: string;
    scope: string | null;
    builtAt: string | null;
};
const runs = computed<Run[]>(() => {
    const list: Run[] = [];
    const faris = props.summary.faris;

    if (faris) {
        list.push({
            key: 'faris',
            slot: faris.slot,
            agent: 'Faris',
            scope: null,
            builtAt: faris.builtAt,
        });
    }

    for (const branch of props.summary.branches) {
        const entries: [string, Stamp | null][] = [
            ['Lina', branch.linaMorning],
            ['Lina', branch.linaAfternoon],
            ['Hana', branch.hana],
            ['Rizal', branch.rizal],
        ];

        for (const [agent, stamp] of entries) {
            if (stamp) {
                list.push({
                    key: `${branch.code}-${agent}-${stamp.slot}`,
                    slot: stamp.slot,
                    agent,
                    scope: branch.name,
                    builtAt: stamp.builtAt,
                });
            }
        }
    }

    return list.sort((a, b) => a.slot.localeCompare(b.slot));
});
const runTime = (slot: Stamp['slot']) => (slot === '0700' ? '07:00' : '14:00');
// The runs rail shows the time only (the chosen day is already in the header), so the time and agent fit.
const builtTime = (value: string) =>
    new Intl.DateTimeFormat('en-MY', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date(value));
// Older runs fold away: the rail keeps the latest few and offers the rest on request.
const RUNS_SHOWN = 6;
const showAllRuns = ref(false);
const shownRuns = computed(() =>
    showAllRuns.value || runs.value.length <= RUNS_SHOWN
        ? runs.value
        : runs.value.slice(-RUNS_SHOWN),
);

const ringgit = (sen: number) =>
    `RM ${(sen / 100).toLocaleString('en-MY', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
const slotLabel = (slot: Stamp['slot']) =>
    slot === '0700' ? '07:00 run' : '14:00 update';
const builtLine = (stamp: Stamp) =>
    stamp.builtAt
        ? `${slotLabel(stamp.slot)}, built ${formatDateTime(stamp.builtAt)}`
        : slotLabel(stamp.slot);

// Lina's headings already name the slot, so her line gives only the build time.
const builtAtLine = (stamp: Stamp) =>
    stamp.builtAt ? `Built ${formatDateTime(stamp.builtAt)}` : 'Built';
// No green or red: "up" is not always good (a longer wait is up), so the words carry the direction.
type Trend = { symbol: string; words: string; tone: string };
const trend = (
    now: number,
    before: number | null | undefined,
): Trend | null => {
    // No comparison at all, or nothing on either day: "0, same as 0" says nothing.
    if (
        before === null ||
        before === undefined ||
        (now === 0 && before === 0)
    ) {
        return null;
    }

    if (now > before) {
        return {
            symbol: '▲',
            words: `up from ${before}`,
            tone: 'text-foreground',
        };
    }

    if (now < before) {
        return {
            symbol: '▼',
            words: `down from ${before}`,
            tone: 'text-foreground',
        };
    }

    return {
        symbol: '=',
        words: `same as ${before}`,
        tone: 'text-muted-foreground',
    };
};
const moneyTrend = (
    now: number,
    before: number | null | undefined,
): Trend | null => {
    const result = trend(now, before);

    if (result === null || before === null || before === undefined) {
        return result;
    }

    return {
        ...result,
        words: result.words.replace(String(before), ringgit(before)),
    };
};

const clinicRows = (lina: Lina) => {
    const now = lina.clinic!.now;
    const before = lina.clinic!.before;

    return [
        {
            label: 'Registered',
            value: String(now.registered),
            trend: trend(now.registered, before?.registered),
        },
        {
            label: 'Seen by a doctor',
            value: String(now.served),
            trend: trend(now.served, before?.served),
        },
        {
            label: 'Average wait (minutes)',
            value: String(now.averageWaitMinutes),
            trend: trend(now.averageWaitMinutes, before?.averageWaitMinutes),
        },
        {
            label: 'Average consultation (minutes)',
            value: String(now.averageConsultationMinutes),
            trend: trend(
                now.averageConsultationMinutes,
                before?.averageConsultationMinutes,
            ),
        },
    ];
};
const moneyRows = (lina: Lina) => {
    const now = lina.money!.now;
    const before = lina.money!.before;

    return [
        {
            label: 'Net invoice sales',
            value: ringgit(now.netSalesSen),
            trend: moneyTrend(now.netSalesSen, before?.netSalesSen),
        },
        {
            label: 'Total received (Cash + Non-cash)',
            value: ringgit(now.totalReceivedSen),
            trend: moneyTrend(now.totalReceivedSen, before?.totalReceivedSen),
        },
        {
            label: 'Cash received (net)',
            value: ringgit(now.cashNetSen),
            trend: moneyTrend(now.cashNetSen, before?.cashNetSen),
        },
        {
            label: 'Non-cash received (net)',
            value: ringgit(now.nonCashNetSen),
            trend: moneyTrend(now.nonCashNetSen, before?.nonCashNetSen),
        },
        {
            label: 'Panel approved',
            value: ringgit(now.panelApprovedSen),
            trend: moneyTrend(now.panelApprovedSen, before?.panelApprovedSen),
        },
        {
            label: 'Pay later due',
            value: ringgit(now.payLaterDueSen),
            trend: moneyTrend(now.payLaterDueSen, before?.payLaterDueSen),
        },
    ];
};
// What this branch still has to decide itself: transfers it asked for are decided at the sending branch.
const ownWaiting = (hana: Hana) =>
    Object.values(hana.counts).reduce((sum, count) => sum + count.pending, 0) -
    (hana.transferFrom ?? []).reduce((sum, row) => sum + row.pending, 0);
const fromLine = (row: { branch: string; total: number; pending: number }) =>
    `From ${row.branch}: ${row.total} ${row.total === 1 ? 'suggestion' : 'suggestions'}, ${row.pending} waiting for a decision there.`;
const hanaLabels: Record<keyof Hana['counts'], string> = {
    restock: 'Restock',
    expiry: 'Expiry warning',
    transfer: 'Transfer',
    slowMoving: 'Slow-moving',
};
const linaHeading = (lina: Lina) =>
    lina.kind === 'whole_day'
        ? `07:00 report · covers ${formatDate(lina.date)}`
        : `14:00 update · today so far (${formatDate(lina.date)})`;

// Today so far first once the 14:00 update exists; the 07:00 report stays open right below it.
const reports = (branch: BranchBlock): Lina[] =>
    [branch.linaAfternoon, branch.linaMorning].filter(
        (lina): lina is Lina => lina !== null,
    );

// One line for a folded branch: the newest report's headline figures.
const headline = (branch: BranchBlock): string => {
    const lina = branch.linaAfternoon ?? branch.linaMorning;

    if (lina === null) {
        return 'No report yet';
    }

    const parts = [branch.name];

    if (lina.clinic) {
        parts.push(`${lina.clinic.now.registered} registered`);
    }

    if (lina.money) {
        parts.push(`Net sales ${ringgit(lina.money.now.netSalesSen)}`);
    }

    return parts.length > 1 ? parts.slice(1).join(' · ') : 'Report ready';
};
// The active branch opens; when it is not listed (or none is chosen), the first branch opens.
const openFirst = (code: string, index: number) =>
    props.summary.branches.some(
        (branch) => branch.code === props.summary.activeBranchCode,
    )
        ? code === props.summary.activeBranchCode
        : index === 0;
const RIZAL_SHOWN = 5;
</script>

<template>
    <Head title="Daily summary" />
    <PageFrame>
        <PageHeader
            title="Daily summary"
            description="Built by AI agents at 07:00 and updated at 14:00. Figures are totals only."
        >
            <template v-if="summary.date === summary.today" #title-extra>
                <StatusBadge status="today" label="Today" tone="success" />
            </template>
        </PageHeader>

        <div
            class="grid items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_300px]"
        >
            <aside class="flex min-w-0 flex-col gap-3.5 lg:row-span-2">
                <nav
                    aria-label="Summary days"
                    class="rounded-[14px] bg-card p-3 shadow-card"
                    data-test="summary-days"
                >
                    <h2
                        class="px-2 pb-1.5 text-[12.5px] font-semibold text-muted-foreground"
                    >
                        Summary on
                    </h2>
                    <ul
                        class="flex gap-1 overflow-x-auto lg:flex-col lg:overflow-visible"
                    >
                        <li v-for="day in days" :key="day" class="shrink-0">
                            <button
                                type="button"
                                :aria-pressed="day === summary.date"
                                class="flex min-h-11 w-full items-center justify-between gap-3 rounded-[10px] px-3 text-left text-sm whitespace-nowrap transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-pressed:bg-muted aria-pressed:font-semibold lg:min-h-10"
                                @click="pickDay(day)"
                            >
                                <span>{{ formatDate(day) }}</span>
                                <span
                                    v-if="day === summary.today"
                                    class="text-[12.5px] font-normal text-muted-foreground"
                                    >Today</span
                                >
                            </button>
                        </li>
                    </ul>
                </nav>
                <form
                    class="flex flex-wrap items-end gap-3 rounded-[14px] bg-card p-3 shadow-card"
                    data-test="summary-date"
                    @submit.prevent="show"
                >
                    <div class="grid gap-1.5">
                        <Label for="summary-date">Summary on</Label>
                        <DateField
                            id="summary-date"
                            v-model="chosen"
                            class="w-44 max-lg:min-h-11"
                            :min="summary.earliest"
                            :max="summary.today"
                        />
                    </div>
                    <Button type="submit" class="max-lg:min-h-11">Show</Button>
                </form>
            </aside>

            <div class="flex min-w-0 flex-col gap-4">
                <p
                    class="text-sm text-muted-foreground"
                    data-test="summary-notice"
                >
                    AI agents read the clinic's totals and write this page; they
                    change nothing and send no messages. You see only the parts
                    your role can already see elsewhere in KPOne.
                </p>

                <section
                    v-if="summary.faris"
                    aria-labelledby="faris-heading"
                    class="rounded-[14px] bg-card p-4 shadow-card"
                    data-test="summary-faris"
                >
                    <h2 id="faris-heading" class="text-base font-semibold">
                        System health · Faris (AI agent)
                    </h2>
                    <p
                        class="mt-1 text-sm"
                        :class="
                            summary.faris.allClear
                                ? 'text-muted-foreground'
                                : 'font-medium'
                        "
                    >
                        {{ summary.faris.summary }}
                    </p>
                    <p class="mt-1 text-[12.5px] text-muted-foreground">
                        {{ builtLine(summary.faris) }}
                    </p>
                </section>

                <EmptyState
                    v-if="summary.branches.length === 0"
                    title="No branch to show"
                    description="The daily summary lists the branches you work at today."
                />

                <Collapsible
                    v-for="(branch, index) in summary.branches"
                    :key="branch.code"
                    v-slot="{ open }"
                    :default-open="openFirst(branch.code, index)"
                    as="section"
                    :aria-labelledby="`branch-${branch.code}`"
                    class="rounded-[14px] bg-card shadow-card"
                    data-test="summary-branch"
                >
                    <h2
                        :id="`branch-${branch.code}`"
                        class="text-lg font-semibold"
                    >
                        <CollapsibleTrigger
                            class="flex min-h-11 w-full items-center gap-3 rounded-[14px] p-4 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            data-test="summary-branch-toggle"
                        >
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span>{{ branch.name }}</span>
                                <span
                                    v-if="!open"
                                    class="text-sm font-normal text-muted-foreground"
                                    data-test="summary-branch-headline"
                                    >{{ headline(branch) }}</span
                                >
                            </span>
                            <ChevronDown
                                class="size-5 shrink-0 text-muted-foreground transition-transform"
                                :class="open ? 'rotate-180' : ''"
                                aria-hidden="true"
                            />
                        </CollapsibleTrigger>
                    </h2>

                    <CollapsibleContent class="flex flex-col gap-4 px-4 pb-4">
                        <template
                            v-for="lina in reports(branch)"
                            :key="lina.slot"
                        >
                            <div
                                class="flex flex-col gap-3"
                                :data-test="`lina-${lina.slot}`"
                            >
                                <div>
                                    <h3
                                        class="flex items-start gap-2 text-base font-semibold"
                                    >
                                        <span
                                            aria-hidden="true"
                                            class="inline-flex size-6 flex-none items-center justify-center rounded-md bg-muted text-[12.5px] font-semibold"
                                            >A</span
                                        ><span
                                            >{{ linaHeading(lina) }} · Lina (AI
                                            agent)</span
                                        >
                                    </h3>
                                    <p
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        {{ builtAtLine(lina) }}.
                                        <template v-if="lina.comparedWith">
                                            Arrows compare with
                                            {{ formatDate(lina.comparedWith) }},
                                            the same weekday last week.
                                        </template>
                                        <template v-else>
                                            Half a day, so no comparison is
                                            shown.
                                        </template>
                                    </p>
                                </div>

                                <section
                                    v-if="
                                        lina.clinic ||
                                        (lina.doctors &&
                                            lina.doctors.length > 0)
                                    "
                                    class="flex flex-col gap-3 rounded-[14px] bg-card p-4 shadow-card"
                                    aria-label="Clinic day"
                                    data-test="summary-clinic-day"
                                >
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <h4 class="text-[15px] font-semibold">
                                            Clinic day
                                        </h4>
                                        <span
                                            class="rounded-full bg-success-wash px-2 py-0.5 text-[12.5px] font-semibold text-success"
                                            >Shown</span
                                        >
                                    </div>
                                    <dl
                                        v-if="lina.clinic"
                                        class="grid gap-2 sm:grid-cols-2"
                                        data-test="lina-clinic"
                                    >
                                        <div
                                            v-for="row in clinicRows(lina)"
                                            :key="row.label"
                                            class="rounded-[12px] bg-muted/50 px-3 py-2"
                                        >
                                            <dt
                                                class="text-[12.5px] text-muted-foreground"
                                            >
                                                {{ row.label }}
                                            </dt>
                                            <dd
                                                class="flex items-baseline gap-2 text-base font-semibold"
                                            >
                                                {{ row.value }}
                                                <span
                                                    v-if="row.trend"
                                                    class="text-[12.5px] font-medium"
                                                    :class="row.trend.tone"
                                                >
                                                    <span aria-hidden="true">{{
                                                        row.trend.symbol
                                                    }}</span>
                                                    {{ row.trend.words }}
                                                </span>
                                            </dd>
                                        </div>
                                    </dl>

                                    <div
                                        v-if="
                                            lina.doctors &&
                                            lina.doctors.length > 0
                                        "
                                        data-test="lina-doctors"
                                    >
                                        <h4 class="text-sm font-semibold">
                                            Seen by each doctor
                                        </h4>
                                        <ul class="mt-1 grid gap-1 text-sm">
                                            <li
                                                v-for="doctor in lina.doctors"
                                                :key="doctor.doctorId"
                                                class="flex flex-wrap gap-x-2"
                                            >
                                                <span class="font-medium">{{
                                                    doctor.doctor
                                                }}</span>
                                                <span v-if="doctor.seen > 0"
                                                    >{{ doctor.seen }} seen,
                                                    about
                                                    {{
                                                        doctor.averageConsultationMinutes
                                                    }}
                                                    min each</span
                                                >
                                                <span
                                                    v-else
                                                    data-test="lina-doctor-none"
                                                    >None seen</span
                                                >
                                                <span
                                                    v-if="
                                                        trend(
                                                            doctor.seen,
                                                            doctor.seenBefore,
                                                        )
                                                    "
                                                    class="text-[12.5px]"
                                                    :class="
                                                        trend(
                                                            doctor.seen,
                                                            doctor.seenBefore,
                                                        )!.tone
                                                    "
                                                >
                                                    <span aria-hidden="true">{{
                                                        trend(
                                                            doctor.seen,
                                                            doctor.seenBefore,
                                                        )!.symbol
                                                    }}</span>
                                                    {{
                                                        trend(
                                                            doctor.seen,
                                                            doctor.seenBefore,
                                                        )!.words
                                                    }}
                                                </span>
                                            </li>
                                        </ul>
                                    </div>
                                </section>

                                <section
                                    v-if="lina.money || lina.panel"
                                    class="flex flex-col gap-3 rounded-[14px] bg-card p-4 shadow-card"
                                    aria-label="Money day"
                                    data-test="summary-money-day"
                                >
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <h4 class="text-[15px] font-semibold">
                                            Money day
                                        </h4>
                                        <span
                                            class="rounded-full bg-success-wash px-2 py-0.5 text-[12.5px] font-semibold text-success"
                                            >Shown</span
                                        >
                                    </div>
                                    <dl
                                        v-if="lina.money"
                                        class="grid gap-2 sm:grid-cols-2"
                                        data-test="lina-money"
                                    >
                                        <div
                                            v-for="row in moneyRows(lina)"
                                            :key="row.label"
                                            class="rounded-[12px] bg-muted/50 px-3 py-2"
                                        >
                                            <dt
                                                class="text-[12.5px] text-muted-foreground"
                                            >
                                                {{ row.label }}
                                            </dt>
                                            <dd
                                                class="flex flex-wrap items-baseline gap-x-2 text-base font-semibold"
                                            >
                                                {{ row.value }}
                                                <span
                                                    v-if="row.trend"
                                                    class="text-[12.5px] font-medium"
                                                    :class="row.trend.tone"
                                                >
                                                    <span aria-hidden="true">{{
                                                        row.trend.symbol
                                                    }}</span>
                                                    {{ row.trend.words }}
                                                </span>
                                            </dd>
                                        </div>
                                    </dl>

                                    <p
                                        v-if="lina.panel"
                                        class="text-sm"
                                        data-test="lina-panel"
                                    >
                                        Panel, as of this run:
                                        {{ lina.panel.unclaimedInvoices }}
                                        invoices not claimed yet ({{
                                            ringgit(lina.panel.unclaimedSen)
                                        }}),
                                        {{
                                            lina.panel.overdueUnclaimedInvoices
                                        }}
                                        of them overdue;
                                        {{ lina.panel.acceptedUnpaidClaims }}
                                        accepted claims waiting for payment ({{
                                            ringgit(
                                                lina.panel
                                                    .acceptedOutstandingSen,
                                            )
                                        }}).
                                    </p>
                                </section>
                                <p
                                    v-if="lina.stock"
                                    class="text-sm"
                                    data-test="lina-stock"
                                >
                                    Stock, as of this run:
                                    {{ lina.stock.lowStock }} low,
                                    {{ lina.stock.expiring }} expiring soon (up
                                    to 90 days),
                                    {{ lina.stock.expired }} expired on hand.
                                </p>
                            </div>
                        </template>
                        <p
                            v-if="!branch.linaMorning && !branch.linaAfternoon"
                            class="text-sm text-muted-foreground"
                            data-test="lina-missing"
                        >
                            No report from Lina for this date yet.
                        </p>

                        <div
                            v-if="branch.hana"
                            class="rounded-[14px] bg-card p-4 shadow-card"
                            data-test="summary-hana"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <h3
                                    class="flex items-start gap-2 text-base font-semibold"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="inline-flex size-6 flex-none items-center justify-center rounded-md bg-muted text-[12.5px] font-semibold"
                                        >B</span
                                    ><span
                                        >Stock suggestions · Hana (AI
                                        agent)</span
                                    >
                                </h3>
                                <span
                                    class="rounded-full bg-success-wash px-2 py-0.5 text-[12.5px] font-semibold text-success"
                                    >Shown</span
                                >
                            </div>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ builtLine(branch.hana) }}.
                            </p>
                            <ul class="mt-2 grid gap-2 text-sm sm:grid-cols-2">
                                <li
                                    v-for="(label, key) in hanaLabels"
                                    :key="key"
                                    class="rounded-[12px] bg-muted/50 px-3 py-2"
                                >
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ label }}:</span
                                    >
                                    <span class="block"
                                        ><span
                                            class="text-base font-semibold tabular-nums"
                                            >{{
                                                branch.hana.counts[key].total
                                            }}</span
                                        >
                                        made,
                                        {{
                                            branch.hana.counts[key].pending
                                        }}
                                        waiting for a decision</span
                                    >
                                </li>
                            </ul>
                            <p
                                v-for="sender in branch.hana.transferFrom ?? []"
                                :key="sender.branch"
                                class="mt-1 text-[12.5px] text-muted-foreground"
                                data-test="summary-transfer-from"
                            >
                                {{ fromLine(sender) }}
                            </p>
                            <div
                                v-if="summary.canInbox"
                                class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1"
                            >
                                <Button
                                    as-child
                                    variant="outline"
                                    size="sm"
                                    class="max-lg:min-h-11"
                                >
                                    <Link
                                        href="/agents/inbox"
                                        data-test="summary-inbox-link"
                                    >
                                        Open the approval inbox
                                    </Link>
                                </Button>
                                <span
                                    class="text-[12.5px] text-muted-foreground"
                                    >The inbox lists your active branch.
                                    {{
                                        ownWaiting(branch.hana) === 0
                                            ? ' Nothing is waiting here.'
                                            : ''
                                    }}</span
                                >
                            </div>
                        </div>

                        <div
                            v-if="branch.rizal"
                            class="rounded-[14px] bg-card p-4 shadow-card"
                            data-test="summary-rizal"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <h3
                                    class="flex items-start gap-2 text-base font-semibold"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="inline-flex size-6 flex-none items-center justify-center rounded-md bg-muted text-[12.5px] font-semibold"
                                        >C</span
                                    ><span
                                        >Stock counts · Rizal (AI agent)</span
                                    >
                                </h3>
                                <span
                                    class="rounded-full bg-success-wash px-2 py-0.5 text-[12.5px] font-semibold text-success"
                                    >Shown</span
                                >
                            </div>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ builtLine(branch.rizal) }}.
                            </p>
                            <dl class="mt-2 grid gap-2 sm:grid-cols-3">
                                <div
                                    class="rounded-[12px] bg-muted/50 px-3 py-2"
                                >
                                    <dd
                                        class="text-base font-semibold tabular-nums"
                                    >
                                        {{ branch.rizal.countsDue }}
                                    </dd>
                                    <dt
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        counts due
                                    </dt>
                                </div>
                                <div
                                    class="rounded-[12px] bg-muted/50 px-3 py-2"
                                >
                                    <dd
                                        class="text-base font-semibold tabular-nums"
                                    >
                                        {{ branch.rizal.openCases }}
                                    </dd>
                                    <dt
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        open count cases
                                    </dt>
                                </div>
                                <div
                                    class="rounded-[12px] bg-muted/50 px-3 py-2"
                                >
                                    <dd
                                        class="text-base font-semibold tabular-nums"
                                    >
                                        {{ branch.rizal.unresolvedVariances }}
                                    </dd>
                                    <dt
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        differences not yet resolved
                                    </dt>
                                </div>
                            </dl>
                            <ul
                                v-if="branch.rizal.due.length > 0"
                                class="mt-1 grid gap-1 text-sm"
                            >
                                <li
                                    v-for="item in branch.rizal.due.slice(
                                        0,
                                        RIZAL_SHOWN,
                                    )"
                                    :key="`${item.sku}-${item.locationLabel}`"
                                >
                                    {{ item.item }} ({{ item.skuCode }}) at
                                    {{ item.locationLabel }}:
                                    {{
                                        item.lastCompletedCountDate
                                            ? `last counted ${formatDate(item.lastCompletedCountDate)}`
                                            : 'never counted'
                                    }}
                                </li>
                            </ul>
                            <Collapsible
                                v-if="branch.rizal.due.length > RIZAL_SHOWN"
                                v-slot="{ open: more }"
                                data-test="summary-rizal-more"
                            >
                                <CollapsibleContent>
                                    <ul class="mt-1 grid gap-1 text-sm">
                                        <li
                                            v-for="item in branch.rizal.due.slice(
                                                RIZAL_SHOWN,
                                            )"
                                            :key="`${item.sku}-${item.locationLabel}`"
                                        >
                                            {{ item.item }} ({{ item.skuCode }})
                                            at {{ item.locationLabel }}:
                                            {{
                                                item.lastCompletedCountDate
                                                    ? `last counted ${formatDate(item.lastCompletedCountDate)}`
                                                    : 'never counted'
                                            }}
                                        </li>
                                    </ul>
                                </CollapsibleContent>
                                <CollapsibleTrigger
                                    class="mt-1 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary underline underline-offset-4 lg:min-h-0"
                                >
                                    {{
                                        more
                                            ? 'Show fewer'
                                            : `and ${branch.rizal.due.length - RIZAL_SHOWN} more`
                                    }}
                                    <ChevronDown
                                        class="size-4"
                                        :class="more ? 'rotate-180' : ''"
                                        aria-hidden="true"
                                    />
                                </CollapsibleTrigger>
                            </Collapsible>
                        </div>
                    </CollapsibleContent>
                </Collapsible>
            </div>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <section
                    class="rounded-[14px] bg-card p-4 shadow-card"
                    aria-labelledby="summary-runs-heading"
                    data-test="summary-runs"
                >
                    <h2
                        id="summary-runs-heading"
                        class="mb-1 text-[17px] font-semibold"
                    >
                        {{
                            summary.date === summary.today
                                ? "Today's runs"
                                : 'Runs for this day'
                        }}
                    </h2>
                    <p
                        v-if="runs.length === 0"
                        class="py-2 text-[13px] text-muted-foreground"
                    >
                        No run to show.
                    </p>
                    <ul v-else>
                        <li
                            v-for="run in shownRuns"
                            :key="run.key"
                            class="flex min-h-12 items-center gap-3 border-b py-2 last:border-b-0"
                        >
                            <span
                                class="w-12 flex-none text-sm font-semibold tabular-nums"
                                >{{ runTime(run.slot) }}</span
                            >
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm">{{
                                    run.agent
                                }}</span>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{
                                        run.builtAt
                                            ? `Built ${builtTime(run.builtAt)}`
                                            : 'Not built yet'
                                    }}<template v-if="run.scope">
                                        · {{ run.scope }}</template
                                    ></span
                                >
                            </span>
                            <StatusBadge
                                :status="run.builtAt ? 'built' : 'pending'"
                                :label="run.builtAt ? 'Built' : 'Waiting'"
                                :tone="run.builtAt ? 'success' : 'neutral'"
                            />
                        </li>
                    </ul>
                    <button
                        v-if="runs.length > RUNS_SHOWN"
                        type="button"
                        class="mt-2 min-h-11 rounded-[10px] px-2 text-[13px] font-medium text-link focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        :aria-expanded="showAllRuns"
                        @click="showAllRuns = !showAllRuns"
                    >
                        {{
                            showAllRuns
                                ? 'Show fewer runs'
                                : `Show earlier runs (${runs.length - RUNS_SHOWN})`
                        }}
                    </button>
                </section>
            </aside>
        </div>
    </PageFrame>
</template>
