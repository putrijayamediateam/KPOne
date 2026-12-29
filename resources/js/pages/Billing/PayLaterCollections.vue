<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BillingHubTabs from '@/components/billing/BillingHubTabs.vue';
import CollectPaymentDialog from '@/components/billing/CollectPaymentDialog.vue';
import type { CollectBill } from '@/components/billing/CollectPaymentDialog.vue';
import MergedFromNote from '@/components/patient/MergedFromNote.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { openRow } from '@/composables/useRowLink';
import { myr } from '@/types/billing';

type Which = 'all' | 'review' | 'past' | 'soon' | 'later';
const WHICH: Array<{ key: Which; label: string }> = [
    { key: 'all', label: 'All' },
    { key: 'review', label: 'Review required' },
    { key: 'past', label: 'Past due' },
    { key: 'soon', label: 'Due within 7 days' },
    { key: 'later', label: 'Later' },
];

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
        which?: Which;
        counts?: Record<Which, number>;
        methods?: Array<{
            code: string;
            name: string;
            requiresReference: boolean;
            cash: boolean;
        }>;
        branchId?: number;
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
            invoicePublicId?: string;
            lockVersion?: number;
            totalSen?: number;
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
const which = computed<Which>(
    () =>
        props.collections.which ??
        (props.collections.overdueOnly ? 'past' : 'all'),
);
const whichLabel = computed(
    () => WHICH.find((choice) => choice.key === which.value)?.label ?? 'All',
);
const visit = (page: number, choice: Which = which.value) =>
    router.get(
        '/pay-later-collections',
        choice === 'all' ? { page } : { page, which: choice },
        { preserveScroll: true },
    );

// Take RM X (owner OK 22 Dec 2026): only for a person who may record payments, never on a bill under review.
const canTake = computed(() => (props.collections.methods?.length ?? 0) > 0);
const takeOpen = ref(false);
const takeBill = ref<CollectBill | null>(null);
const startTake = (row: Row) => {
    takeBill.value = {
        patientName: row.patientName,
        patientNumber: row.patientNumber,
        visitNumber: row.visitNumber,
        invoiceNumber: row.invoiceNumber,
        invoicePublicId: row.invoicePublicId ?? '',
        lockVersion: row.lockVersion ?? 0,
        totalSen: row.totalSen ?? 0,
        paidSen: detailOf(row)?.paidSen ?? 0,
        owedSen: owedOf(row),
        doctor: detailOf(row)?.doctor ?? null,
        dueDate: dueNowOf(row) > 0 ? 'Now' : row.dueDate,
    };
    takeOpen.value = true;
};
</script>

<template>
    <Head title="Bills to collect" />
    <main class="w-full space-y-4 px-4 py-6 md:px-6 lg:px-8">
        <!-- Billing and Panel build, page 3 (prototype): Bills to collect is a Billing pill. -->
        <PageHeader
            title="Billing"
            :description="`Bills to collect · ${collections.branch}`"
        />

        <BillingHubTabs current="bills" />

        <section
            class="rounded-[18px] bg-card px-3.5 pt-3.5 pb-3.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            data-testid="pay-later-totals"
        >
            <div class="mb-3 flex flex-wrap items-start gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-[15px] font-semibold tracking-[-0.01em]">
                        Still owed
                    </h2>
                    <!-- CL3 (owner decision 29 Nov 2026): pay-later money received since Monday, less reversals. -->
                    <p
                        v-if="collections.paidThisWeekSen !== undefined"
                        class="text-[12px] text-muted-foreground"
                        data-testid="pay-later-paid-this-week"
                    >
                        Pay later received this week · since Monday, less
                        reversals: {{ myr(collections.paidThisWeekSen) }}
                    </p>
                </div>
                <div
                    role="group"
                    aria-label="Which bills"
                    class="flex flex-wrap gap-2"
                    data-testid="pay-later-filter"
                >
                    <button
                        v-for="choice in WHICH"
                        :key="choice.key"
                        type="button"
                        class="min-h-11 rounded-full border px-4 text-[13.5px] font-semibold lg:min-h-9"
                        :class="
                            which === choice.key
                                ? 'border-foreground bg-foreground text-background'
                                : 'border-border bg-card text-foreground hover:bg-muted'
                        "
                        :aria-pressed="which === choice.key"
                        @click="visit(1, choice.key)"
                    >
                        {{ choice.label }}
                        <span
                            v-if="collections.counts"
                            class="ml-1 rounded-full px-1.5 text-[12px] leading-[18px] tabular-nums"
                            :class="
                                which === choice.key
                                    ? 'bg-background text-foreground'
                                    : 'bg-border text-foreground'
                            "
                            >{{ collections.counts[choice.key] }}</span
                        >
                    </button>
                </div>
            </div>
            <div
                class="rounded-[14px] bg-warning-wash px-4 py-3 text-warning-strong"
            >
                <p class="text-[12.5px] font-semibold">Still owed</p>
                <p
                    class="text-[26px] leading-tight font-bold tracking-[-0.02em] tabular-nums"
                >
                    {{ myr(collections.all.totalSen) }}
                </p>
                <p class="text-[12px]">
                    {{ collections.all.count }}
                    {{ collections.all.count === 1 ? 'bill' : 'bills' }}
                </p>
            </div>
        </section>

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

        <!-- Billing and Panel build, page 3 (prototype): one table; a row opens the bill. -->
        <section
            v-if="collections.data.length > 0"
            class="hidden rounded-[18px] bg-card px-3.5 pt-3.5 pb-2 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] lg:block"
            aria-label="Bills to collect"
            data-testid="pay-later-list"
        >
            <h2 class="text-[15px] font-semibold tracking-[-0.01em]">
                Bills to collect
            </h2>
            <p class="mb-2 text-[12px] text-muted-foreground">
                Which bills: {{ whichLabel }}
            </p>
            <OperationalTable
                label="Bills to collect"
                :columns="8"
                fit
                class="!rounded-none !border-0 !shadow-none [&_thead]:!bg-transparent [&_thead]:!text-[12.5px] [&_thead]:!font-medium"
            >
                <template #head>
                    <tr>
                        <th scope="col">Patient</th>
                        <th scope="col">Visit / Invoice</th>
                        <th scope="col" class="whitespace-nowrap">
                            Approved pay later
                        </th>
                        <th scope="col" class="whitespace-nowrap">
                            Paid so far
                        </th>
                        <th scope="col">Due</th>
                        <th scope="col">Due date</th>
                        <th scope="col">Approved by</th>
                        <th scope="col"><span class="sr-only">Action</span></th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="row in collections.data"
                        :key="row.invoiceNumber"
                        class="cursor-pointer"
                        data-testid="pay-later-row"
                        @click="openRow($event, row.url)"
                    >
                        <td>
                            <span
                                class="block text-[14px] font-semibold text-foreground"
                                >{{ row.patientName }}</span
                            >
                            <span
                                class="block text-[12px] text-muted-foreground"
                                >{{ row.patientNumber }}</span
                            >
                            <MergedFromNote
                                v-if="row.mergedFrom"
                                :numbers="[row.mergedFrom]"
                            />
                        </td>
                        <td>
                            <Link
                                :href="row.url"
                                class="text-[14px] font-semibold whitespace-nowrap text-primary"
                                @click.stop
                                >{{ row.invoiceNumber }}</Link
                            >
                            <span
                                class="block text-[12px] text-muted-foreground"
                                >{{ row.visitNumber }}</span
                            >
                        </td>
                        <td class="whitespace-nowrap tabular-nums">
                            {{ myr(row.approvedSen) }}
                        </td>
                        <td class="whitespace-nowrap tabular-nums">
                            {{ myr(detailOf(row)?.paidSen ?? 0) }}
                        </td>
                        <td class="whitespace-nowrap">
                            <span
                                class="text-[14px] font-semibold tabular-nums"
                                >{{ myr(owedOf(row)) }}</span
                            >
                            <span
                                v-if="dueNowOf(row) > 0 && row.remainingSen > 0"
                                class="block text-[12px] text-muted-foreground"
                                data-testid="pay-later-due-now"
                                >{{ myr(dueNowOf(row)) }} due now</span
                            >
                            <span v-if="needsReview(row)" class="block">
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
                        </td>
                        <td class="whitespace-nowrap">
                            <span
                                v-if="row.daysOverdue > 0"
                                class="bg-danger-wash text-danger inline-block rounded-full px-2.5 py-0.5 text-[12px] font-semibold"
                                >{{ dueNowOf(row) > 0 ? 'Now' : row.dueDate }} ·
                                Past due</span
                            >
                            <span v-else>{{
                                dueNowOf(row) > 0 ? 'Now' : row.dueDate
                            }}</span>
                        </td>
                        <td>
                            <span class="block">{{
                                detailOf(row)?.approvedBy ?? '–'
                            }}</span>
                            <span
                                v-if="detailOf(row)?.doctor"
                                class="block text-[12px] text-muted-foreground"
                                >Doctor {{ detailOf(row)?.doctor }}</span
                            >
                        </td>
                        <td class="text-right">
                            <span
                                class="inline-flex flex-col items-end gap-1.5"
                            >
                                <button
                                    v-if="canTake && !needsReview(row)"
                                    type="button"
                                    class="inline-flex min-h-9 items-center rounded-full bg-primary px-4 text-[13.5px] font-semibold whitespace-nowrap text-primary-foreground hover:bg-primary/90"
                                    :aria-label="`Take ${myr(owedOf(row))} for ${row.invoiceNumber}`"
                                    @click.stop="startTake(row)"
                                >
                                    Take {{ myr(owedOf(row)) }}
                                </button>
                                <ActionLink
                                    :href="row.url"
                                    variant="outline"
                                    size="sm"
                                    class="min-h-9 rounded-full px-4 font-semibold"
                                    :aria-label="`Open billing for ${row.visitNumber}`"
                                    @click.stop
                                >
                                    Open billing
                                </ActionLink>
                            </span>
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>

        <CollectPaymentDialog
            v-model:open="takeOpen"
            :bill="takeBill"
            :methods="collections.methods ?? []"
            :branch-id="collections.branchId ?? 0"
        />

        <CompactPagination
            v-if="collections.shown.count > 0"
            :current-page="collections.currentPage"
            :last-page="collections.lastPage"
            :total="collections.shown.count"
            @change="(page: number) => visit(page)"
        />
    </main>
</template>
