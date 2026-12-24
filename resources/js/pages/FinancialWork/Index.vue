<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BillingHubTabs from '@/components/billing/BillingHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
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
const turnPage = (page: number) =>
    router.get(panel.value ? '/panel-responsibility' : '/financial-work', {
        page,
    });
</script>

<template>
    <Head :title="title" />
    <main class="w-full space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <PageHeader title="Billing" :description="description" />

        <BillingHubTabs :current="panel ? 'panel' : 'desk'" />

        <EmptyState
            v-if="work.data.length === 0"
            :title="panel ? 'No Panel reviews' : 'No finalized invoices'"
            :description="`No authorized work is currently available in ${work.branch}.`"
        />

        <section
            v-else-if="panel"
            aria-labelledby="panel-review-title"
            class="rounded-[18px] bg-card px-3.5 pt-3.5 pb-3.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            data-testid="panel-review-card"
        >
            <h2
                id="panel-review-title"
                class="text-[15px] font-semibold tracking-[-0.01em]"
            >
                Waiting for review · {{ work.total }}
            </h2>
            <p class="mb-2 text-[12px] text-muted-foreground">
                oldest first · reviews from Billing
            </p>
            <div
                v-if="work.approvalLimitSen != null"
                class="mb-2 rounded-[14px] bg-info-wash px-4 py-3 text-info"
                data-testid="approval-limit-line"
            >
                <span class="block text-[12.5px] font-semibold"
                    >Your approval limit at {{ work.branch }}</span
                >
                <span
                    class="block text-[26px] leading-tight font-bold tracking-[-0.02em] tabular-nums"
                    >{{ myr(work.approvalLimitSen) }}</span
                >
                <span class="block text-[12px]">per invoice</span>
            </div>
            <p
                v-if="approveError"
                role="alert"
                class="bg-danger-wash text-danger mb-2 rounded-[12px] px-3 py-2 text-[13px]"
            >
                {{ approveError }}
            </p>
            <OperationalTable
                :label="title"
                :columns="4"
                min-width="760px"
                fit
                class="!rounded-none !border-0 !shadow-none [&_thead]:!bg-transparent [&_thead]:!text-[12.5px] [&_thead]:!font-medium"
                data-testid="panel-review-list"
            >
                <template #head>
                    <tr>
                        <th scope="col">Patient</th>
                        <th scope="col">Panel</th>
                        <th scope="col">Total</th>
                        <th scope="col" class="text-right">Action</th>
                    </tr>
                </template>
                <template #body>
                    <tr v-for="row in work.data" :key="row.invoiceNumber">
                        <td>
                            <Link
                                :href="row.reviewUrl"
                                class="text-[14px] font-semibold text-primary underline underline-offset-2"
                                >{{ row.patientName }} ·
                                {{ row.invoiceNumber }}</Link
                            >
                            <span
                                class="block text-[12px] text-muted-foreground"
                                >{{ row.visitNumber }}</span
                            >
                        </td>
                        <td>
                            <span
                                class="block whitespace-nowrap text-foreground tabular-nums"
                                >{{ row.panelName ?? 'Panel' }} ·
                                {{ myr(row.amountSen!) }}</span
                            >
                            <span
                                v-if="row.overLimit"
                                class="text-danger block text-[12px] font-semibold"
                                >Over your limit</span
                            >
                            <span
                                v-else-if="row.status === 'approved'"
                                class="block text-[12px] text-success"
                                >Approved</span
                            >
                            <span
                                v-else-if="row.proposedBy"
                                class="block text-[12px] text-muted-foreground"
                                >Proposed by {{ row.proposedBy }}</span
                            >
                        </td>
                        <td
                            class="whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ myr(row.totalSen ?? 0) }}
                        </td>
                        <td class="text-right">
                            <button
                                v-if="row.approve"
                                type="button"
                                class="inline-flex min-h-11 items-center rounded-full bg-primary px-4 text-[14px] font-semibold whitespace-nowrap text-primary-foreground hover:bg-primary/90 disabled:opacity-60 lg:min-h-9"
                                :disabled="busy !== null"
                                :aria-label="`Approve ${myr(row.amountSen!)} for ${row.invoiceNumber}`"
                                @click="approve(row)"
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
                                variant="default"
                                size="sm"
                                class="min-h-11 rounded-full px-4 font-semibold lg:min-h-9"
                                :aria-label="`Review ${row.invoiceNumber}`"
                            >
                                Review
                            </ActionLink>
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
            v-else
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
