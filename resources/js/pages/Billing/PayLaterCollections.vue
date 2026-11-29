<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import CollectCloseTabs from '@/components/billing/CollectCloseTabs.vue';
import MergedFromNote from '@/components/patient/MergedFromNote.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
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
// Clean Look (demo Billing): the helpful-information panel beside the list; the choice lives only in the browser.
const showPanel = ref(true);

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

const visit = (page: number, overdueOnly = props.collections.overdueOnly) =>
    router.get(
        '/pay-later-collections',
        overdueOnly ? { page, overdue: 1 } : { page },
        { preserveScroll: true },
    );
</script>

<template>
    <Head title="Bills to collect" />
    <main
        class="mx-auto w-full max-w-7xl space-y-4 px-4 py-6 md:px-6 lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,320px)] lg:items-start lg:gap-x-5 lg:[&>*]:col-start-1 lg:[&>aside]:col-start-2 lg:[&>aside]:row-span-20 lg:[&>aside]:row-start-3 lg:[&>aside]:mt-0 lg:[&>header]:col-span-2 lg:[&>nav]:col-span-2"
    >
        <PageHeader
            title="Bills to collect"
            :description="`${collections.branch} · Money patients still owe: approved pay later and money due on completed visits, oldest first`"
        >
            <template #actions>
                <ActionLink href="/workspace" variant="secondary">
                    Return to Workspace
                </ActionLink>
            </template>
        </PageHeader>

        <CollectCloseTabs current="bills" />

        <div class="flex justify-end">
            <Button
                type="button"
                size="sm"
                variant="ghost"
                class="rounded-full bg-muted px-3 text-[12.5px] max-lg:min-h-11"
                :aria-expanded="showPanel ? 'true' : 'false'"
                aria-controls="bills-helpful-info"
                @click="showPanel = !showPanel"
                >{{
                    showPanel ? 'Hide helpful info' : 'Show helpful info'
                }}</Button
            >
        </div>

        <section
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
            data-testid="pay-later-totals"
        >
            <div class="rounded-[14px] bg-card px-5 py-[18px] shadow-card">
                <p class="text-xs text-muted-foreground">Still owed</p>
                <p
                    class="mt-1 text-2xl font-semibold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                >
                    {{ myr(collections.all.totalSen) }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ collections.all.count }} patient
                    {{ collections.all.count === 1 ? 'bill' : 'bills' }}
                </p>
            </div>
            <div class="rounded-[14px] bg-card px-5 py-[18px] shadow-card">
                <p class="text-xs text-muted-foreground">
                    Owed on bills past due (today is {{ collections.today }})
                </p>
                <p
                    class="mt-1 text-2xl font-semibold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                >
                    {{ myr(collections.all.overdueSen) }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ collections.all.overdueCount }} patient
                    {{ collections.all.overdueCount === 1 ? 'bill' : 'bills' }}
                </p>
            </div>
            <!-- CL3 (owner decision 29 Nov 2026): pay-later money received since Monday, less reversals. -->
            <div
                v-if="collections.paidThisWeekSen !== undefined"
                class="rounded-[14px] bg-card px-5 py-[18px] shadow-card"
                data-testid="pay-later-paid-this-week"
            >
                <p class="text-xs text-muted-foreground">
                    Pay later received this week
                </p>
                <p
                    class="mt-1 text-2xl font-semibold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                >
                    {{ myr(collections.paidThisWeekSen) }}
                </p>
                <p class="text-xs text-muted-foreground">
                    Since Monday, less reversals
                </p>
            </div>
        </section>

        <!-- CL3 (demo BillsToCollect): the due-date filter and "About this list" as two cards above the list. -->
        <div
            class="grid gap-3 lg:grid-cols-[minmax(0,240px)_minmax(0,1fr)]"
            data-testid="pay-later-filters"
        >
            <div class="rounded-xl border bg-card px-4 py-2">
                <label class="flex min-h-11 items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        :checked="collections.overdueOnly"
                        data-testid="overdue-only"
                        @change="
                            visit(
                                1,
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    Show only bills past their due date
                </label>
            </div>
            <p
                class="rounded-xl border bg-card px-4 py-3 text-xs text-muted-foreground"
            >
                Open the patient's billing page to record the payment. This list
                does not record anything. Due now is money that should have been
                paid at the visit; it counts from the visit day. A payment pays
                due now before pay later.
                <template v-if="collections.reviewRequired?.length">
                    Review required: the invoice is being corrected or its items
                    changed, so the amount may change. Open billing before
                    asking the patient to pay.</template
                >
            </p>
        </div>

        <EmptyState
            v-if="collections.data.length === 0"
            title="Nothing to collect"
            :description="
                collections.overdueOnly
                    ? `No bill in ${collections.branch} is past due.`
                    : `No patient owes money in ${collections.branch}.`
            "
        />

        <section
            v-if="collections.data.length > 0"
            class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:hidden"
            aria-label="Bills to collect"
        >
            <article
                v-for="row in collections.data"
                :key="row.invoiceNumber"
                class="grid min-w-0 grid-cols-1 gap-2 rounded-xl border bg-card p-4"
                data-testid="pay-later-card"
            >
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <p v-if="needsReview(row)" class="mb-1">
                            <StatusBadge
                                status="review_required"
                                label="Review required"
                                tone="neutral"
                                data-testid="bill-review-required"
                            /><span class="sr-only"
                                >, the amount may change; open billing before
                                collecting.</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">Still owed</p>
                        <p class="text-xl font-semibold tabular-nums">
                            {{ myr(owedOf(row)) }}
                        </p>
                    </div>
                    <span
                        v-if="row.daysOverdue > 0 && dueNowOf(row) > 0"
                        class="block w-fit rounded-lg border border-warning/25 bg-warning-wash px-2 text-xs font-semibold text-warning-strong"
                        data-testid="bill-days-since-visit"
                        >{{ daysSinceVisit(row.daysOverdue) }}</span
                    >
                    <span
                        v-else-if="row.daysOverdue > 0"
                        class="block w-fit rounded-lg border border-warning/25 bg-warning-wash px-2 text-xs font-semibold text-warning-strong"
                        >{{ row.daysOverdue }}
                        {{ row.daysOverdue === 1 ? 'day' : 'days' }} past
                        due</span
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
                                    collections.payLaterDue?.[row.visitNumber]
                                "
                                class="text-muted-foreground"
                                data-testid="bill-card-pay-later-due"
                                >· due
                                {{
                                    collections.payLaterDue[row.visitNumber]
                                }}</span
                            >
                        </dd>
                    </div>
                    <div
                        v-if="dueNowOf(row) > 0"
                        class="flex flex-wrap justify-between gap-x-3"
                    >
                        <dt class="text-muted-foreground">Due now</dt>
                        <dd class="tabular-nums">{{ myr(dueNowOf(row)) }}</dd>
                    </div>
                </dl>
                <p
                    v-if="row.remainingSen > 0 && dueNowOf(row) > 0"
                    class="text-xs text-muted-foreground"
                    data-testid="pay-later-card-due-now"
                >
                    {{ myr(dueNowOf(row)) }} is also due now. A payment pays
                    that first.
                </p>
                <div class="min-w-0">
                    <p class="font-medium break-words">{{ row.patientName }}</p>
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
                        <dd>{{ dueNowOf(row) > 0 ? 'Now' : row.dueDate }}</dd>
                    </div>
                    <div class="flex flex-wrap justify-between gap-x-3">
                        <dt class="text-muted-foreground">Visit date</dt>
                        <dd>{{ row.visitDate }}</dd>
                    </div>
                    <div class="flex flex-wrap justify-between gap-x-3">
                        <dt class="text-muted-foreground">Visit</dt>
                        <dd>{{ row.visitNumber }}</dd>
                    </div>
                    <div class="flex flex-wrap justify-between gap-x-3">
                        <dt class="text-muted-foreground">Invoice</dt>
                        <dd class="font-mono">{{ row.invoiceNumber }}</dd>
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
                                row.approvedSen > 0 ? myr(row.approvedSen) : '–'
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="detailOf(row)?.approvedBy"
                        class="flex flex-wrap justify-between gap-x-3"
                    >
                        <dt class="text-muted-foreground">Approved by</dt>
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
                        <dt class="text-muted-foreground">Paid so far</dt>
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

        <div v-if="collections.data.length > 0" class="hidden min-w-0 lg:block">
            <OperationalTable
                label="Bills to collect"
                :columns="9"
                min-width="1120px"
            >
                <template #head>
                    <tr>
                        <th scope="col">Patient</th>
                        <th scope="col">Visit / Invoice</th>
                        <th scope="col">Visit date</th>
                        <th scope="col">Due date</th>
                        <th scope="col" class="text-right">
                            Approved pay later
                        </th>
                        <th scope="col" class="text-right">Pay later</th>
                        <th scope="col" class="text-right">Due now</th>
                        <th scope="col" class="text-right">Still owed</th>
                        <th scope="col" class="text-right">Action</th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="row in collections.data"
                        :key="row.invoiceNumber"
                        data-testid="pay-later-row"
                    >
                        <td>
                            <span class="block font-medium text-foreground">
                                {{ row.patientName }}
                            </span>
                            <span
                                class="block font-mono text-xs text-muted-foreground"
                            >
                                {{ row.patientNumber }}
                            </span>
                            <MergedFromNote
                                v-if="row.mergedFrom"
                                :numbers="[row.mergedFrom]"
                            />
                        </td>
                        <td>
                            <span class="block">{{ row.visitNumber }}</span>
                            <span
                                class="block font-mono text-xs text-muted-foreground"
                                >{{ row.invoiceNumber }}</span
                            >
                            <span
                                v-if="detailOf(row)?.doctor"
                                class="block text-xs text-muted-foreground"
                                >{{ detailOf(row)?.doctor }}</span
                            >
                        </td>
                        <td class="whitespace-nowrap">{{ row.visitDate }}</td>
                        <td class="whitespace-nowrap">
                            {{ dueNowOf(row) > 0 ? 'Now' : row.dueDate }}
                            <span
                                v-if="row.daysOverdue > 0 && dueNowOf(row) > 0"
                                class="mt-1 block w-fit rounded-lg border border-warning/25 bg-warning-wash px-2 text-xs font-semibold text-warning-strong"
                                >{{ daysSinceVisit(row.daysOverdue) }}</span
                            >
                            <span
                                v-else-if="row.daysOverdue > 0"
                                class="mt-1 block w-fit rounded-lg border border-warning/25 bg-warning-wash px-2 text-xs font-semibold text-warning-strong"
                                >{{ row.daysOverdue }}
                                {{ row.daysOverdue === 1 ? 'day' : 'days' }}
                                past due</span
                            >
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            {{
                                row.approvedSen > 0 ? myr(row.approvedSen) : '–'
                            }}
                            <span
                                v-if="detailOf(row)?.approvedBy"
                                class="block text-xs whitespace-normal text-muted-foreground"
                                >Approved by
                                {{ detailOf(row)?.approvedBy }}</span
                            >
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            {{
                                row.remainingSen > 0
                                    ? myr(row.remainingSen)
                                    : '–'
                            }}
                            <span
                                v-if="
                                    collections.payLaterDue?.[row.visitNumber]
                                "
                                class="block text-xs text-muted-foreground"
                                data-testid="bill-pay-later-due"
                                >due
                                {{
                                    collections.payLaterDue[row.visitNumber]
                                }}</span
                            >
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            <span
                                v-if="dueNowOf(row) > 0"
                                data-testid="pay-later-due-now"
                                >{{ myr(dueNowOf(row)) }}</span
                            >
                            <span v-else>–</span>
                        </td>
                        <td
                            class="text-right font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(owedOf(row)) }}
                            <span v-if="needsReview(row)" class="mt-1 block">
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
                            <span
                                v-if="detailOf(row)"
                                class="block text-xs font-normal text-muted-foreground"
                                >Paid so far
                                {{ myr(detailOf(row)?.paidSen ?? 0) }}</span
                            >
                        </td>
                        <td class="text-right">
                            <ActionLink
                                :href="row.url"
                                variant="secondary"
                                size="sm"
                                :aria-label="`Open billing for ${row.visitNumber}`"
                            >
                                Open billing
                            </ActionLink>
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </div>

        <CompactPagination
            v-if="collections.shown.count > 0"
            :current-page="collections.currentPage"
            :last-page="collections.lastPage"
            :total="collections.shown.count"
            @change="(page: number) => visit(page)"
        />

        <aside
            v-if="showPanel"
            id="bills-helpful-info"
            aria-label="Helpful information"
            class="flex w-full min-w-0 flex-col gap-2.5"
        >
            <section class="rounded-[14px] bg-card px-4 py-3 shadow-card">
                <h2 class="text-[13.5px] font-semibold">About this tab</h2>
                <p class="mt-2 text-[12.5px] text-foreground/80">
                    Open the patient's billing page to record the payment. This
                    list does not record anything. Due now is money that should
                    have been paid at the visit; it counts from the visit day. A
                    payment pays due now before pay later.
                </p>
            </section>
            <section class="rounded-[14px] bg-card px-4 py-3 shadow-card">
                <h2 class="text-[13.5px] font-semibold">Today at a glance</h2>
                <dl class="mt-2 text-[13px]">
                    <div
                        class="flex min-h-9 items-center justify-between border-t"
                    >
                        <dt>Bills to collect</dt>
                        <dd class="text-muted-foreground tabular-nums">
                            {{ collections.all.count }}
                        </dd>
                    </div>
                    <div
                        class="flex min-h-9 items-center justify-between border-t"
                    >
                        <dt>Past due</dt>
                        <dd class="text-muted-foreground tabular-nums">
                            {{ collections.all.overdueCount }}
                        </dd>
                    </div>
                </dl>
            </section>
        </aside>
    </main>
</template>
