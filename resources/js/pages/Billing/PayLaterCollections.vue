<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref } from 'vue';
import CollectCloseTabs from '@/components/billing/CollectCloseTabs.vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import MergedFromNote from '@/components/patient/MergedFromNote.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { myr } from '@/types/billing';

type Totals = {
    count: number;
    totalSen: number;
    overdueCount: number;
    overdueSen: number;
};

const props = defineProps<{
    collections: {
        branch: string;
        today: string;
        overdueOnly: boolean;
        all: Totals;
        shown: Totals;
        currentPage: number;
        lastPage: number;
        /** BIL-17: money due after a receipt correction, by visit number; it is paid before pay-later. */
        dueNow?: Record<string, number>;
        payLaterDue?: Record<string, string>;
        /** BIL-26: visit numbers on this page whose invoice must be reviewed before settlement. */
        reviewRequired?: string[];
        paidThisWeekSen?: number;
        // CL3 (demo BillsToCollect detail): beside the rows, by visit number.
        details?: Record<
            string,
            {
                doctor: string | null;
                approvedBy: string | null;
                paidSen: number;
            }
        >;
        data: Array<{
            patientName: string;
            patientNumber: string;
            mergedFrom: string | null;
            visitNumber: string;
            invoiceNumber: string;
            visitDate: string;
            dueDate: string;
            daysOverdue: number;
            approvedSen: number;
            remainingSen: number;
            url: string;
        }>;
    };
}>();
// BIL-23: money due now on a completed visit (after a receipt correction) and what the bill still owes in all.
const detailOf = (row: { visitNumber: string }) =>
    props.collections.details?.[row.visitNumber];
const dueNowOf = (row: { visitNumber: string }) =>
    props.collections.dueNow?.[row.visitNumber] ?? 0;
const owedOf = (row: { visitNumber: string; remainingSen: number }) =>
    row.remainingSen + dueNowOf(row);
// BIL-26: the invoice is on hold for a correction or its items changed, so the amount may change (Siti: neutral tag,
// "Review required" as on the Billing page and Outstanding bills; amber stays for past due).
const needsReview = (row: { visitNumber: string }) =>
    props.collections.reviewRequired?.includes(row.visitNumber) ?? false;
// Money due now with no pay-later date counts from the visit day (owner decision, BIL-23).
const daysSinceVisit = (days: number) =>
    `${days} ${days === 1 ? 'day' : 'days'} since visit`;

// Page 39 (owner, 8 Dec 2026): the page's bills grouped by urgency. Both dates come from the server as branch-local
// "j M Y", so comparing calendar days needs no time zone; an unreadable date falls into Later.
const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];
const dayNumber = (date: string) => {
    const [day, month, year] = date.split(' ');

    return (
        Date.UTC(Number(year), MONTHS.indexOf(month), Number(day)) / 86_400_000
    );
};
type Row = (typeof props.collections.data)[number];
const groups = computed(() => {
    const today = dayNumber(props.collections.today);
    const all: Array<{ key: string; label: string; rows: Row[] }> = [
        { key: 'past', label: 'Past due', rows: [] },
        { key: 'soon', label: 'Due within 7 days', rows: [] },
        { key: 'later', label: 'Later', rows: [] },
    ];

    for (const row of props.collections.data) {
        const at =
            row.daysOverdue > 0
                ? 0
                : dayNumber(row.dueDate) - today <= 7
                  ? 1
                  : 2;
        all[at].rows.push(row);
    }

    return all
        .filter((group) => group.rows.length)
        .map((group) => ({
            ...group,
            totalSen: group.rows.reduce((sum, row) => sum + owedOf(row), 0),
        }));
});
// Which one-line rows are open; it lives only in the browser.
const opened = ref(new Set<string>());
const isOpen = (invoiceNumber: string) => opened.value.has(invoiceNumber);
const toggle = (invoiceNumber: string) =>
    opened.value.has(invoiceNumber)
        ? opened.value.delete(invoiceNumber)
        : opened.value.add(invoiceNumber);

const visit = (page: number, overdueOnly = props.collections.overdueOnly) =>
    router.get(
        '/pay-later-collections',
        overdueOnly ? { page, overdue: 1 } : { page },
        { preserveScroll: true },
    );
</script>

<template>
    <Head title="Bills to collect" />
    <main class="w-full space-y-4 px-4 py-6 md:px-6 lg:px-8">
        <!-- Owner, 8 Dec 2026: the four collect-and-close pages share one header; the pill names the page. -->
        <PageHeader
            title="Collect and close"
            :description="collections.branch"
        />

        <CollectCloseTabs current="bills" />

        <!-- Page 39 (layout C): the same blue card as Manage payments and Invoice, slim, with the All / Past due choice. -->
        <section
            class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
            data-testid="pay-later-totals"
        >
            <div class="flex flex-wrap items-center gap-x-8 gap-y-3">
                <div>
                    <p class="text-xs font-medium text-muted-foreground">
                        Still owed
                    </p>
                    <p
                        class="text-2xl font-semibold tracking-tight whitespace-nowrap tabular-nums"
                    >
                        {{ myr(collections.all.totalSen) }}
                        <span
                            class="text-xs font-normal tracking-normal text-muted-foreground"
                            >· {{ collections.all.count }} patient
                            {{
                                collections.all.count === 1 ? 'bill' : 'bills'
                            }}</span
                        >
                    </p>
                </div>
                <dl class="contents">
                    <div class="flex flex-col-reverse">
                        <dt class="text-xs text-muted-foreground">
                            Past due · {{ collections.all.overdueCount }}
                            {{
                                collections.all.overdueCount === 1
                                    ? 'bill'
                                    : 'bills'
                            }}
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(collections.all.overdueSen) }}
                        </dd>
                    </div>
                    <!-- CL3 (owner decision 29 Nov 2026): pay-later money received since Monday, less reversals. -->
                    <div
                        v-if="collections.paidThisWeekSen !== undefined"
                        class="flex flex-col-reverse"
                        data-testid="pay-later-paid-this-week"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Pay later received this week · since Monday, less
                            reversals
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(collections.paidThisWeekSen) }}
                        </dd>
                    </div>
                </dl>
                <div
                    role="group"
                    aria-label="Which bills"
                    class="flex w-fit gap-0.5 rounded-full bg-card/60 p-[3px] lg:ml-auto dark:bg-white/10"
                    data-testid="pay-later-filter"
                >
                    <SlidingPill />
                    <button
                        v-for="choice in [
                            {
                                label: 'All',
                                count: collections.all.count,
                                overdue: false,
                            },
                            {
                                label: 'Past due',
                                count: collections.all.overdueCount,
                                overdue: true,
                            },
                        ]"
                        :key="choice.label"
                        type="button"
                        class="min-h-9 rounded-full px-4 text-sm max-lg:min-h-11"
                        :class="
                            collections.overdueOnly === choice.overdue
                                ? 'bg-card font-semibold text-foreground shadow-card'
                                : 'text-foreground'
                        "
                        :aria-pressed="
                            collections.overdueOnly === choice.overdue
                        "
                        @click="visit(1, choice.overdue)"
                    >
                        {{ choice.label }}
                        <!-- Owner rule, 8 Dec 2026: every count on a pill is a solid blue badge. -->
                        <span
                            class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ choice.count }}</span
                        >
                    </button>
                </div>
            </div>
        </section>

        <p class="text-xs text-muted-foreground empty:hidden">
            <template v-if="collections.reviewRequired?.length">
                Review required: the invoice is being corrected or its items
                changed, so the amount may change. Open billing before asking
                the patient to pay.</template
            >
        </p>

        <EmptyState
            v-if="collections.data.length === 0"
            title="Nothing to collect"
            :description="
                collections.overdueOnly
                    ? `No bill in ${collections.branch} is past due.`
                    : `No patient owes money in ${collections.branch}.`
            "
        />

        <!-- Page 39 (owner, 8 Dec 2026): on a phone the cards sit under the same urgency headings. -->
        <div v-if="collections.data.length > 0" class="space-y-2 lg:hidden">
            <template v-for="group in groups" :key="group.key">
                <h3
                    class="pt-2 text-xs font-semibold tracking-wide uppercase"
                    :class="
                        group.key === 'past'
                            ? 'text-warning-strong'
                            : 'text-muted-foreground'
                    "
                >
                    {{ group.label }} · {{ group.rows.length }} ·
                    {{ myr(group.totalSen) }}
                </h3>
                <section
                    class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:hidden"
                    :aria-label="group.label"
                >
                    <article
                        v-for="row in group.rows"
                        :key="row.invoiceNumber"
                        class="grid min-w-0 grid-cols-1 gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        data-testid="pay-later-card"
                    >
                        <div
                            class="flex flex-wrap items-end justify-between gap-2"
                        >
                            <div>
                                <p v-if="needsReview(row)" class="mb-1">
                                    <StatusBadge
                                        status="review_required"
                                        label="Review required"
                                        tone="neutral"
                                        data-testid="bill-review-required"
                                    /><span class="sr-only"
                                        >, the amount may change; open billing
                                        before collecting.</span
                                    >
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Still owed
                                </p>
                                <p class="text-xl font-semibold tabular-nums">
                                    {{ myr(owedOf(row)) }}
                                </p>
                            </div>
                            <span
                                v-if="row.daysOverdue > 0 && dueNowOf(row) > 0"
                                class="block w-fit rounded-lg bg-warning-wash px-2 text-xs font-semibold text-warning-strong"
                                data-testid="bill-days-since-visit"
                                >{{ daysSinceVisit(row.daysOverdue) }}</span
                            >
                            <span
                                v-else-if="row.daysOverdue > 0"
                                class="block w-fit rounded-lg bg-warning-wash px-2 text-xs font-semibold text-warning-strong"
                                >{{ row.daysOverdue }}
                                {{ row.daysOverdue === 1 ? 'day' : 'days' }}
                                past due</span
                            >
                        </div>
                        <dl
                            class="grid gap-1 text-xs"
                            data-testid="bill-card-breakdown"
                        >
                            <div
                                v-if="row.remainingSen > 0"
                                class="flex flex-wrap justify-between gap-x-3"
                            >
                                <dt class="text-muted-foreground">Pay later</dt>
                                <dd class="tabular-nums">
                                    {{ myr(row.remainingSen) }}
                                    <span
                                        v-if="
                                            collections.payLaterDue?.[
                                                row.visitNumber
                                            ]
                                        "
                                        class="text-muted-foreground"
                                        data-testid="bill-card-pay-later-due"
                                        >· due
                                        {{
                                            collections.payLaterDue[
                                                row.visitNumber
                                            ]
                                        }}</span
                                    >
                                </dd>
                            </div>
                            <div
                                v-if="dueNowOf(row) > 0"
                                class="flex flex-wrap justify-between gap-x-3"
                            >
                                <dt class="text-muted-foreground">Due now</dt>
                                <dd class="tabular-nums">
                                    {{ myr(dueNowOf(row)) }}
                                </dd>
                            </div>
                        </dl>
                        <p
                            v-if="row.remainingSen > 0 && dueNowOf(row) > 0"
                            class="text-xs text-muted-foreground"
                            data-testid="pay-later-card-due-now"
                        >
                            {{ myr(dueNowOf(row)) }} is also due now. A payment
                            pays that first.
                        </p>
                        <div class="min-w-0">
                            <p class="font-medium break-words">
                                {{ row.patientName }}
                            </p>
                            <p class="font-mono text-xs text-muted-foreground">
                                {{ row.patientNumber }}
                            </p>
                            <MergedFromNote
                                v-if="row.mergedFrom"
                                :numbers="[row.mergedFrom]"
                            />
                        </div>
                        <dl class="grid gap-1 text-xs">
                            <div class="flex flex-wrap justify-between gap-x-3">
                                <dt class="text-muted-foreground">Due date</dt>
                                <dd>
                                    {{
                                        dueNowOf(row) > 0 ? 'Now' : row.dueDate
                                    }}
                                </dd>
                            </div>
                            <div class="flex flex-wrap justify-between gap-x-3">
                                <dt class="text-muted-foreground">
                                    Visit date
                                </dt>
                                <dd>{{ row.visitDate }}</dd>
                            </div>
                            <div class="flex flex-wrap justify-between gap-x-3">
                                <dt class="text-muted-foreground">Visit</dt>
                                <dd>{{ row.visitNumber }}</dd>
                            </div>
                            <div class="flex flex-wrap justify-between gap-x-3">
                                <dt class="text-muted-foreground">Invoice</dt>
                                <dd class="font-mono">
                                    {{ row.invoiceNumber }}
                                </dd>
                            </div>
                            <div
                                v-if="row.approvedSen > 0"
                                class="flex flex-wrap justify-between gap-x-3"
                            >
                                <dt class="text-muted-foreground">
                                    Approved pay later
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        row.approvedSen > 0
                                            ? myr(row.approvedSen)
                                            : '–'
                                    }}
                                </dd>
                            </div>
                            <div
                                v-if="detailOf(row)?.approvedBy"
                                class="flex flex-wrap justify-between gap-x-3"
                            >
                                <dt class="text-muted-foreground">
                                    Approved by
                                </dt>
                                <dd>{{ detailOf(row)?.approvedBy }}</dd>
                            </div>
                            <div
                                v-if="detailOf(row)?.doctor"
                                class="flex flex-wrap justify-between gap-x-3"
                            >
                                <dt class="text-muted-foreground">Doctor</dt>
                                <dd>{{ detailOf(row)?.doctor }}</dd>
                            </div>
                            <div
                                v-if="detailOf(row)"
                                class="flex flex-wrap justify-between gap-x-3"
                            >
                                <dt class="text-muted-foreground">
                                    Paid so far
                                </dt>
                                <dd class="tabular-nums">
                                    {{ myr(detailOf(row)?.paidSen ?? 0) }}
                                </dd>
                            </div>
                        </dl>
                        <ActionLink
                            :href="row.url"
                            variant="secondary"
                            class="min-h-11 w-full"
                            :aria-label="`Open billing for ${row.visitNumber}`"
                        >
                            Open billing
                        </ActionLink>
                    </article>
                </section>
            </template>
        </div>

        <!-- Page 39 (owner, 8 Dec 2026): from lg up one line per bill, grouped by urgency; a click opens its details. -->
        <section
            v-if="collections.data.length > 0"
            class="hidden rounded-2xl bg-card px-5 pt-2 pb-3 shadow-card lg:block dark:ring-1 dark:ring-white/5"
            aria-label="Bills to collect"
            data-testid="pay-later-list"
        >
            <div
                aria-hidden="true"
                class="grid grid-cols-[minmax(0,1.5fr)_minmax(0,1.2fr)_minmax(0,1.2fr)_minmax(0,1fr)_auto_2rem] gap-4 py-2 text-xs text-muted-foreground"
            >
                <span>Patient</span><span>Visit</span><span>Due</span
                ><span class="text-right">Still owed</span
                ><span class="w-[104px]"></span><span></span>
            </div>
            <template v-for="group in groups" :key="group.key">
                <h3
                    class="mt-2 border-t pt-3 pb-1 text-xs font-semibold tracking-wide uppercase"
                    :class="
                        group.key === 'past'
                            ? 'text-warning-strong'
                            : 'text-muted-foreground'
                    "
                    data-testid="bill-group"
                >
                    {{ group.label }} · {{ group.rows.length }} ·
                    {{ myr(group.totalSen) }}
                </h3>
                <ul :aria-label="group.label">
                    <li
                        v-for="row in group.rows"
                        :key="row.invoiceNumber"
                        class="border-t border-border/60 first:border-t-0"
                        data-testid="pay-later-row"
                    >
                        <div
                            class="grid cursor-pointer grid-cols-[minmax(0,1.5fr)_minmax(0,1.2fr)_minmax(0,1.2fr)_minmax(0,1fr)_auto_2rem] items-center gap-4 py-2"
                            @click="toggle(row.invoiceNumber)"
                        >
                            <div class="min-w-0 truncate">
                                <span class="font-semibold">{{
                                    row.patientName
                                }}</span>
                                <span
                                    class="ml-2 font-mono text-xs text-muted-foreground"
                                    >{{ row.patientNumber }}</span
                                >
                                <MergedFromNote
                                    v-if="row.mergedFrom"
                                    :numbers="[row.mergedFrom]"
                                />
                            </div>
                            <p
                                class="min-w-0 truncate text-xs text-muted-foreground"
                            >
                                {{ row.visitDate
                                }}<template v-if="detailOf(row)?.doctor">
                                    · {{ detailOf(row)?.doctor }}</template
                                >
                            </p>
                            <div
                                class="flex min-w-0 flex-wrap items-center gap-2"
                            >
                                <span class="whitespace-nowrap">{{
                                    dueNowOf(row) > 0 ? 'Now' : row.dueDate
                                }}</span>
                                <span
                                    v-if="
                                        row.daysOverdue > 0 && dueNowOf(row) > 0
                                    "
                                    class="rounded-md bg-warning-wash px-1.5 text-xs font-semibold whitespace-nowrap text-warning-strong"
                                    >{{ daysSinceVisit(row.daysOverdue) }}</span
                                >
                                <span
                                    v-else-if="row.daysOverdue > 0"
                                    class="rounded-md bg-warning-wash px-1.5 text-xs font-semibold whitespace-nowrap text-warning-strong"
                                    >{{ row.daysOverdue }}
                                    {{ row.daysOverdue === 1 ? 'day' : 'days' }}
                                    past due</span
                                >
                            </div>
                            <div class="text-right">
                                <span
                                    class="font-semibold whitespace-nowrap tabular-nums"
                                    >{{ myr(owedOf(row)) }}</span
                                >
                                <span v-if="needsReview(row)" class="ml-2">
                                    <StatusBadge
                                        status="review_required"
                                        label="Review required"
                                        tone="neutral"
                                        data-testid="bill-review-required"
                                    /><span class="sr-only"
                                        >, the amount may change; open billing
                                        before collecting.</span
                                    >
                                </span>
                            </div>
                            <ActionLink
                                :href="row.url"
                                variant="secondary"
                                size="sm"
                                :aria-label="`Open billing for ${row.visitNumber}`"
                                @click.stop
                            >
                                Open billing
                            </ActionLink>
                            <button
                                type="button"
                                class="flex size-8 items-center justify-center rounded-full text-muted-foreground hover:bg-muted"
                                :aria-expanded="isOpen(row.invoiceNumber)"
                                :aria-label="`Details for ${row.patientName}`"
                                @click.stop="toggle(row.invoiceNumber)"
                            >
                                <ChevronDown
                                    class="size-4 transition-transform"
                                    :class="
                                        isOpen(row.invoiceNumber) &&
                                        'rotate-180'
                                    "
                                />
                            </button>
                        </div>
                        <dl
                            v-if="isOpen(row.invoiceNumber)"
                            class="mb-2 grid grid-cols-4 gap-x-6 gap-y-2 rounded-xl bg-muted/50 p-3 text-xs dark:bg-white/5"
                            data-testid="bill-details"
                        >
                            <div v-if="row.remainingSen > 0">
                                <dt class="text-muted-foreground">Pay later</dt>
                                <dd class="tabular-nums">
                                    {{ myr(row.remainingSen) }}
                                    <span
                                        v-if="
                                            collections.payLaterDue?.[
                                                row.visitNumber
                                            ]
                                        "
                                        data-testid="bill-pay-later-due"
                                        >· due
                                        {{
                                            collections.payLaterDue[
                                                row.visitNumber
                                            ]
                                        }}</span
                                    >
                                </dd>
                            </div>
                            <div v-if="dueNowOf(row) > 0">
                                <dt class="text-muted-foreground">Due now</dt>
                                <dd
                                    class="tabular-nums"
                                    data-testid="pay-later-due-now"
                                >
                                    {{ myr(dueNowOf(row)) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Visit / Invoice
                                </dt>
                                <dd>
                                    {{ row.visitNumber }} ·
                                    <span class="font-mono">{{
                                        row.invoiceNumber
                                    }}</span>
                                </dd>
                            </div>
                            <div v-if="row.approvedSen > 0">
                                <dt class="text-muted-foreground">
                                    Approved pay later
                                </dt>
                                <dd class="tabular-nums">
                                    {{ myr(row.approvedSen)
                                    }}<template
                                        v-if="detailOf(row)?.approvedBy"
                                    >
                                        ·
                                        {{
                                            detailOf(row)?.approvedBy
                                        }}</template
                                    >
                                </dd>
                            </div>
                            <div v-if="detailOf(row)">
                                <dt class="text-muted-foreground">
                                    Paid so far
                                </dt>
                                <dd class="tabular-nums">
                                    {{ myr(detailOf(row)?.paidSen ?? 0) }}
                                </dd>
                            </div>
                        </dl>
                    </li>
                </ul>
            </template>
        </section>

        <CompactPagination
            v-if="collections.shown.count > 0"
            :current-page="collections.currentPage"
            :last-page="collections.lastPage"
            :total="collections.shown.count"
            @change="(page: number) => visit(page)"
        />

        <!-- Page 39 (layout C): the page's help, once and folded. -->
        <HelpfulInfo
            about="Money patients still owe: approved pay later and money due on completed visits, oldest first. Open the patient's billing page to record the payment. This list does not record anything. Due now is money that should have been paid at the visit; it counts from the visit day. A payment pays due now before pay later."
        />
    </main>
</template>
