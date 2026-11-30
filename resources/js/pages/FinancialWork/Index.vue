<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { myr, outstandingSen } from '@/types/billing';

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
const title = computed(() =>
    panel.value ? 'Panel responsibility' : 'Billing Desk',
);
const description = computed(() =>
    panel.value
        ? `${props.work.branch} · Current Panel responsibility reviews`
        : `${props.work.branch} · Current finalized invoices`,
);
// One branch on every row: the page subtitle already names it, so the Branch column is left out.
const singleBranch = computed(
    () => new Set(props.work.data.map((row) => row.branch)).size <= 1,
);
const columnCount = computed(
    () => (panel.value ? 7 : 11) - (singleBranch.value ? 1 : 0),
);
const turnPage = (page: number) =>
    router.get(panel.value ? '/panel-responsibility' : '/financial-work', {
        page,
    });
</script>

<template>
    <Head :title="title" />
    <main
        class="mx-auto w-full max-w-[1600px] space-y-4 px-4 py-6 sm:px-6 lg:px-8"
    >
        <PageHeader :title="title" :description="description">
            <template #actions>
                <ActionLink href="/workspace" variant="secondary">
                    Return to Workspace
                </ActionLink>
            </template>
        </PageHeader>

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
            :title="panel ? 'No Panel reviews' : 'No Finance work'"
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
                        class="flex size-8 shrink-0 items-center justify-center rounded-full bg-info-wash text-[11px] font-semibold text-info"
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

        <OperationalTable
            v-else
            :label="title"
            :columns="columnCount"
            :min-width="panel ? '900px' : '1320px'"
            fit
        >
            <template #head>
                <tr>
                    <th scope="col">Patient / Visit</th>
                    <th scope="col" data-priority="low">Invoice</th>
                    <th v-if="!singleBranch" scope="col" data-priority="low">
                        Branch
                    </th>
                    <template v-if="panel">
                        <th scope="col" class="text-right">Responsibility</th>
                        <th scope="col">Requested</th>
                    </template>
                    <template v-else>
                        <th scope="col" class="text-right">Invoice Total</th>
                        <th scope="col" class="text-right">Received</th>
                        <th scope="col" class="text-right">Panel</th>
                        <th scope="col" class="text-right">Pay Later</th>
                        <th scope="col" class="text-right">Outstanding</th>
                        <th scope="col" class="text-right">Due Now</th>
                    </template>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-right">Action</th>
                </tr>
            </template>

            <template #body>
                <tr v-for="row in work.data" :key="row.invoiceNumber">
                    <td>
                        <span class="block font-medium text-foreground">
                            {{ row.patientName }}
                        </span>
                        <span class="block text-xs text-muted-foreground">
                            {{ row.visitNumber }}
                        </span>
                    </td>
                    <td class="font-mono text-xs">{{ row.invoiceNumber }}</td>
                    <td v-if="!singleBranch">{{ row.branch }}</td>
                    <template v-if="panel">
                        <td class="text-right font-medium tabular-nums">
                            {{ myr(row.amountSen!) }}
                        </td>
                        <td class="whitespace-nowrap">{{ row.requestedAt }}</td>
                    </template>
                    <template v-else-if="row.state">
                        <td class="text-right whitespace-nowrap tabular-nums">
                            {{ myr(row.state.total) }}
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            {{ myr(row.state.self_pay) }}
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            {{ myr(row.state.panel) }}
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            {{ myr(row.state.deferred) }}
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            {{ myr(outstandingSen(row.state)) }}
                        </td>
                        <td
                            class="text-right font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(row.state.due_now) }}
                        </td>
                    </template>
                    <td><StatusBadge :status="row.status" /></td>
                    <td class="text-right">
                        <ActionLink
                            :href="row.reviewUrl"
                            variant="secondary"
                            size="sm"
                            :aria-label="`Review ${row.invoiceNumber}`"
                        >
                            Review
                        </ActionLink>
                    </td>
                </tr>
            </template>
        </OperationalTable>

        <CompactPagination
            v-if="work.total > 0"
            :current-page="work.currentPage"
            :last-page="work.lastPage"
            :total="work.total"
            @change="turnPage"
        />
    </main>
</template>
