<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import BillingHubTabs from '@/components/billing/BillingHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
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
        ? `${props.work.branch} · Current Panel responsibility reviews`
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
const turnPage = (page: number) =>
    router.get(panel.value ? '/panel-responsibility' : '/financial-work', {
        page,
    });
</script>

<template>
    <Head :title="title" />
    <main class="w-full space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <PageHeader title="Billing" :description="description">
            <template v-if="panel" #actions>
                <ActionLink href="/workspace" variant="secondary">
                    Return to Workspace
                </ActionLink>
            </template>
        </PageHeader>

        <BillingHubTabs :current="panel ? 'panel' : 'desk'" />

        <p
            v-if="panel"
            class="rounded-[18px] bg-card px-4 py-3 text-sm text-muted-foreground shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
        >
            Coverage responsibility review only. Claims submission is not
            available in this workspace.
        </p>

        <p
            v-if="panel && work.approvalLimitSen != null"
            class="text-sm text-muted-foreground"
            data-testid="approval-limit-line"
        >
            Your approval limit at {{ work.branch }}:
            <span class="font-medium text-foreground tabular-nums">{{
                myr(work.approvalLimitSen)
            }}</span>
            per invoice
        </p>

        <EmptyState
            v-if="work.data.length === 0"
            :title="panel ? 'No Panel reviews' : 'No finalized invoices'"
            :description="`No authorized work is currently available in ${work.branch}.`"
        />

        <section
            v-else-if="panel"
            :aria-label="title"
            class="rounded-[26px] bg-card p-3 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
        >
            <div class="mx-2 mb-2 flex flex-wrap items-baseline gap-2.5 pt-1">
                <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                    Waiting for review · {{ work.total }}
                </h2>
                <span class="text-[12.5px] text-muted-foreground"
                    >oldest first · reviews from Billing</span
                >
            </div>
            <ul class="flex flex-col">
                <li
                    v-for="row in work.data"
                    :key="row.invoiceNumber"
                    class="flex min-h-14 flex-wrap items-center gap-x-3.5 gap-y-1 rounded-[14px] px-3 py-2 hover:bg-muted/50"
                >
                    <span
                        aria-hidden="true"
                        class="flex size-8 shrink-0 items-center justify-center rounded-full bg-info-wash text-xs font-semibold text-info"
                        >{{
                            row.patientName
                                .split(' ')
                                .slice(0, 2)
                                .map((part) => part.charAt(0))
                                .join('')
                                .toUpperCase()
                        }}</span
                    >
                    <span class="min-w-0 flex-[1_1_200px]">
                        <span class="block font-medium text-foreground">{{
                            row.patientName
                        }}</span>
                        <span class="block text-xs text-muted-foreground"
                            >{{ row.visitNumber }} ·
                            <span class="font-mono">{{
                                row.invoiceNumber
                            }}</span>
                            · {{ row.branch }}</span
                        >
                    </span>
                    <span
                        class="flex flex-wrap items-center gap-x-3.5 gap-y-1 max-sm:basis-full max-sm:pl-11"
                    >
                        <span
                            class="font-semibold tabular-nums sm:w-28 sm:text-right"
                            >{{ myr(row.amountSen!) }}</span
                        >
                        <span
                            class="flex flex-row flex-wrap items-center gap-1 sm:w-40 sm:flex-col sm:items-start"
                        >
                            <StatusBadge :status="row.status" />
                            <StatusBadge
                                v-if="row.overLimit"
                                status="over_limit"
                                label="Over your limit"
                                tone="danger"
                                dot
                            />
                        </span>
                        <span
                            class="text-xs whitespace-nowrap text-muted-foreground sm:w-36"
                            >{{ row.requestedAt }}</span
                        >
                    </span>
                    <ActionLink
                        :href="row.reviewUrl"
                        variant="secondary"
                        size="sm"
                        class="min-h-11 rounded-full px-4 max-sm:ml-11"
                        :aria-label="`Review ${row.invoiceNumber}`"
                    >
                        Review
                    </ActionLink>
                </li>
            </ul>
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
