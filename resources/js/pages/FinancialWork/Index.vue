<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BillingHubTabs from '@/components/billing/BillingHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { openRow } from '@/composables/useRowLink';
import { myr } from '@/types/billing';

type FinancialState = {
    total: number;
    self_pay: number;
    panel: number;
    deferred: number;
    due_now: number;
};

const props = defineProps<{
    work: {
        mode: 'panel' | 'finance';
        branch: string;
        data: Array<{
            invoiceNumber: string;
            visitNumber: string;
            patientName: string;
            branch: string;
            status: string;
            reviewUrl: string;
            amountSen?: number;
            requestedAt?: string;
            overLimit?: boolean;
            ownProposal?: boolean;
            requestedShort?: string;
            totalSen?: number;
            panelName?: string | null;
            proposedBy?: string | null;
            approve?: {
                url: string;
                lockVersion: number;
                proposalLockVersion: number;
                branchId: number;
            } | null;
            state?: FinancialState;
        }>;
        /** Panel mode only: the actor's own Panel approval limit at this branch (BP-01), read-only; null when none is set. */
        approvalLimitSen?: number | null;
        /** Panel mode only: the chosen pill and the counts behind the pills. */
        view?: 'waiting' | 'approved' | 'all';
        counts?: { waiting: number; approved: number };
        total: number;
        currentPage: number;
        lastPage: number;
    };
}>();

const panel = computed(() => props.work.mode === 'panel');
// Billing and Panel build, page 1 (from the prototype): one Billing page with its pill tabs; the subtitle names the list
// and the branch.
const title = computed(() =>
    panel.value ? 'Panel responsibility' : 'Billing desk',
);
const description = computed(() =>
    panel.value
        ? 'Coverage responsibility review'
        : `Finalized invoices · ${props.work.branch}`,
);
const countLine = computed(
    () =>
        `${props.work.total} ${props.work.total === 1 ? 'invoice' : 'invoices'}`,
);
// One branch on every row: the page subtitle already names it, so the Branch column is shown only when rows differ.
const singleBranch = computed(
    () => new Set(props.work.data.map((row) => row.branch)).size <= 1,
);
// Page 117 layout A (owner, 10 Dec 2026): one table, a column for each part of the invoice. The amounts are the
// server's, unchanged; an empty part shows a dash (read out as RM 0.00), in one span so a phone card keeps it on the
// label's line.
const PARTS = [
    { key: 'self_pay', label: 'Received' },
    { key: 'panel', label: 'Panel' },
    { key: 'deferred', label: 'Pay later' },
    { key: 'due_now', label: 'Due now' },
] as const;
const columnCount = computed(
    () => PARTS.length + 3 + (singleBranch.value ? 0 : 1),
);
type Row = (typeof props.work.data)[number];
const page = usePage();
const busy = ref<string | null>(null);
// A refused approval comes back to this list with the service's message.
const approveError = computed(
    () => (page.props.errors as Record<string, string>)?.responsibility ?? '',
);
const approve = (row: Row) => {
    if (!row.approve || busy.value) {
        return;
    }

    busy.value = row.invoiceNumber;
    router.post(
        row.approve.url,
        {
            expected_branch_id: row.approve.branchId,
            lock_version: row.approve.lockVersion,
            proposal_lock_version: row.approve.proposalLockVersion,
            return_to: 'panel-responsibility',
        },
        { preserveScroll: true, onFinish: () => (busy.value = null) },
    );
};
const views = computed(() => [
    {
        key: 'waiting',
        label: 'Waiting',
        count: props.work.counts?.waiting ?? 0,
    },
    {
        key: 'approved',
        label: 'Approved',
        count: props.work.counts?.approved ?? 0,
    },
    { key: 'all', label: 'All', count: null },
]);
// Idea 4: one coloured chip per row.
const chip = (row: Row) =>
    row.status === 'approved'
        ? { label: 'Approved', tone: 'bg-success-wash text-success' }
        : row.overLimit
          ? { label: 'Over your limit', tone: 'bg-danger-wash text-danger' }
          : { label: 'Waiting', tone: 'bg-warning-wash text-warning' };
const turnPage = (page: number) =>
    router.get(
        panel.value ? '/panel-responsibility' : '/financial-work',
        panel.value ? { page, view: props.work.view } : { page },
    );
</script>

<template>
    <Head :title="title" />
    <main class="w-full space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <PageHeader title="Billing" :description="description" />

        <BillingHubTabs :current="panel ? 'panel' : 'desk'" />

        <EmptyState
            v-if="!panel && work.data.length === 0"
            title="No finalized invoices"
            :description="`No authorized work is currently available in ${work.branch}.`"
        />

        <section
            v-if="panel"
            aria-labelledby="panel-review-title"
            class="rounded-[18px] bg-card px-3.5 pt-3.5 pb-3.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            data-testid="panel-review-card"
        >
            <h2 id="panel-review-title" class="sr-only">{{ title }}</h2>
            <!-- Billing page 2, ideas 1 and 7 (owner OK 24 Dec 2026): status pills with counts; the limit as a small pill. -->
            <div class="mb-3 flex flex-wrap items-center gap-3">
                <nav
                    aria-label="Panel shares"
                    class="relative flex w-fit flex-nowrap gap-0.5 rounded-full bg-muted p-1"
                    data-testid="panel-review-views"
                >
                    <SlidingPill remember="panel-review-views" />
                    <Link
                        v-for="item in views"
                        :key="item.key"
                        :href="`/panel-responsibility?view=${item.key}`"
                        preserve-scroll
                        :aria-current="
                            item.key === work.view ? 'page' : undefined
                        "
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3.5 text-[13.5px] font-semibold whitespace-nowrap lg:min-h-9"
                        :class="
                            item.key === work.view
                                ? 'bg-card text-foreground shadow-card'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                    >
                        {{ item.label }}
                        <span
                            v-if="item.count !== null"
                            class="rounded-full px-1.5 text-[11px] leading-[18px] tabular-nums"
                            :class="
                                item.key === work.view
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-border text-foreground/70'
                            "
                            >{{ item.count }}</span
                        >
                    </Link>
                </nav>
                <span
                    v-if="work.approvalLimitSen != null"
                    class="ml-auto rounded-full bg-info-wash px-3.5 py-1.5 text-[13px] text-info"
                    data-testid="approval-limit-line"
                    >Your limit at {{ work.branch }}
                    <b class="text-[15px] tabular-nums">{{
                        myr(work.approvalLimitSen)
                    }}</b>
                    per invoice</span
                >
            </div>
            <p
                v-if="approveError"
                role="alert"
                class="bg-danger-wash text-danger mb-2 rounded-[12px] px-3 py-2 text-[13px]"
            >
                {{ approveError }}
            </p>
            <p
                v-if="work.data.length === 0"
                class="px-2 py-6 text-center text-[13.5px] text-muted-foreground"
            >
                {{
                    work.view === 'waiting'
                        ? 'Nothing is waiting for review.'
                        : 'No Panel shares here.'
                }}
            </p>
            <OperationalTable
                v-else
                :label="title"
                :columns="6"
                min-width="900px"
                fit
                class="!rounded-none !border-0 !shadow-none [&_thead]:!bg-transparent [&_thead]:!text-[12.5px] [&_thead]:!font-medium"
                data-testid="panel-review-list"
            >
                <template #head>
                    <tr>
                        <th scope="col">Patient</th>
                        <th scope="col">Panel</th>
                        <th scope="col" class="text-right whitespace-nowrap">
                            Panel pays
                        </th>
                        <th scope="col" class="text-right whitespace-nowrap">
                            Bill total
                        </th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="sr-only">Action</span></th>
                    </tr>
                </template>
                <template #body>
                    <!-- Idea 2: the whole row opens the bill. -->
                    <tr
                        v-for="row in work.data"
                        :key="row.invoiceNumber"
                        class="cursor-pointer"
                        data-testid="panel-review-row"
                        @click="openRow($event, row.reviewUrl)"
                    >
                        <td>
                            <span
                                class="block text-[14px] font-semibold text-foreground"
                                >{{ row.patientName }}</span
                            >
                            <span
                                class="block text-[12px] whitespace-nowrap text-muted-foreground"
                                >{{ row.invoiceNumber }} ·
                                {{ row.visitNumber }}</span
                            >
                        </td>
                        <td>
                            <span class="block text-foreground">{{
                                row.panelName ?? 'Panel'
                            }}</span>
                            <span
                                v-if="row.proposedBy"
                                class="block text-[12px] whitespace-nowrap text-muted-foreground"
                                >by
                                {{ row.ownProposal ? 'you' : row.proposedBy }} ·
                                {{ row.requestedShort }}</span
                            >
                        </td>
                        <td
                            class="text-right text-[14px] font-semibold whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ myr(row.amountSen!) }}
                        </td>
                        <td
                            class="text-right whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ myr(row.totalSen ?? 0) }}
                        </td>
                        <td class="whitespace-nowrap">
                            <span
                                class="inline-block rounded-full px-2.5 py-0.5 text-[12px] font-semibold"
                                :class="chip(row).tone"
                                >{{ chip(row).label }}</span
                            >
                            <span
                                v-if="row.ownProposal"
                                class="block text-[12px] text-muted-foreground"
                                >needs another approver</span
                            >
                        </td>
                        <td class="!pr-3 text-right whitespace-nowrap">
                            <button
                                v-if="row.approve"
                                type="button"
                                class="inline-flex min-h-11 items-center rounded-full bg-primary px-4 text-[13.5px] font-semibold whitespace-nowrap text-primary-foreground hover:bg-primary/90 disabled:opacity-60 lg:min-h-9"
                                :disabled="busy !== null"
                                :aria-label="`Approve ${myr(row.amountSen!)} for ${row.invoiceNumber}`"
                                @click.stop="approve(row)"
                            >
                                {{
                                    busy === row.invoiceNumber
                                        ? 'Approving…'
                                        : `Approve ${myr(row.amountSen!)}`
                                }}
                            </button>
                            <ActionLink
                                v-else
                                :href="row.reviewUrl"
                                variant="outline"
                                size="sm"
                                class="min-h-11 rounded-full px-4 font-semibold lg:min-h-9"
                                :aria-label="`Review ${row.invoiceNumber}`"
                            >
                                Review
                            </ActionLink>
                            <span
                                aria-hidden="true"
                                class="ml-1.5 text-[18px] text-muted-foreground/60"
                                >›</span
                            >
                        </td>
                    </tr>
                </template>
            </OperationalTable>
            <p
                class="mt-2 rounded-[12px] bg-muted px-3.5 py-2.5 text-[13px] text-muted-foreground"
            >
                Coverage responsibility review only. Claims submission is not
                available in this workspace.
            </p>
        </section>

        <section
            v-else-if="work.data.length > 0"
            aria-labelledby="billing-desk-title"
            class="rounded-[18px] bg-card px-3.5 pt-3.5 pb-2 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            data-testid="billing-desk-card"
        >
            <h2
                id="billing-desk-title"
                class="text-[15px] font-semibold tracking-[-0.01em]"
            >
                Finalized invoices
            </h2>
            <p class="mb-2 text-[12px] text-muted-foreground">
                {{ countLine }}
            </p>
            <OperationalTable
                :label="title"
                :columns="columnCount"
                min-width="900px"
                fit
                class="!rounded-none !border-0 !shadow-none [&_thead]:!bg-transparent [&_thead]:!text-[12.5px] [&_thead]:!font-medium"
                data-testid="billing-desk-list"
            >
                <template #head>
                    <tr>
                        <th scope="col">Patient</th>
                        <th
                            v-if="!singleBranch"
                            scope="col"
                            data-priority="low"
                        >
                            Branch
                        </th>
                        <th v-for="part in PARTS" :key="part.key" scope="col">
                            {{ part.label }}
                        </th>
                        <th scope="col">Total</th>
                        <th scope="col">Action</th>
                    </tr>
                </template>

                <template #body>
                    <tr
                        v-for="row in work.data"
                        :key="row.invoiceNumber"
                        class="cursor-pointer"
                        data-testid="billing-desk-row"
                        @click="openRow($event, row.reviewUrl)"
                    >
                        <td>
                            <span
                                class="block text-[14px] font-semibold text-foreground"
                                >{{ row.patientName }}</span
                            >
                            <span
                                class="block text-[12px] text-muted-foreground"
                                >{{ row.visitNumber }} ·
                                {{ row.invoiceNumber }}</span
                            >
                        </td>
                        <td v-if="!singleBranch">{{ row.branch }}</td>
                        <template v-if="row.state">
                            <td
                                v-for="part in PARTS"
                                :key="part.key"
                                class="whitespace-nowrap tabular-nums"
                                :class="
                                    part.key === 'due_now'
                                        ? 'text-[14px] font-semibold text-foreground'
                                        : 'text-foreground'
                                "
                            >
                                {{ myr(row.state[part.key]) }}
                            </td>
                            <td
                                class="whitespace-nowrap text-foreground tabular-nums"
                            >
                                {{ myr(row.state.total) }}
                            </td>
                        </template>
                        <td>
                            <ActionLink
                                :href="row.reviewUrl"
                                variant="secondary"
                                size="sm"
                                class="min-h-11 rounded-full px-3.5 font-semibold lg:min-h-8"
                                :aria-label="`Review ${row.invoiceNumber}`"
                            >
                                Review
                            </ActionLink>
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>

        <CompactPagination
            v-if="work.total > 0"
            :current-page="work.currentPage"
            :last-page="work.lastPage"
            :total="work.total"
            @change="turnPage"
        />
    </main>
</template>
