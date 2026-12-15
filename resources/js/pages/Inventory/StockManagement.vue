<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { PageHeader } from '@/components/ui/page-header';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { formatDate } from '@/lib/presentation';
import { trimQuantity } from '@/lib/supplier-terms';

type BranchRow = {
    branchId: number;
    branch: string;
    finished: number;
    matched: number;
    accuracy: number | null;
    differences: number;
    writeoffs: number;
    reversals: number;
};
type HistoryRow = {
    id: number;
    on: string;
    kind: 'count' | 'writeoff' | 'reversal';
    reason: string;
    item: string | null;
    sku: string;
    batch: string;
    location: string;
    quantity: string;
    unit: string;
    direction: 'in' | 'out';
    proposer: string;
    approver: string;
};

defineProps<{
    summary: {
        branchId: number;
        branchName: string;
        days: number;
        target: number;
        branches: BranchRow[];
        history: HistoryRow[];
    };
}>();

const kindLabel = (row: HistoryRow) =>
    row.kind === 'count'
        ? 'Count difference'
        : row.kind === 'writeoff'
          ? 'Write-off'
          : 'Reversal';
const change = (row: HistoryRow) =>
    `${row.direction === 'out' ? '−' : '+'}${trimQuantity(row.quantity)} ${row.unit}`;
const below = (row: BranchRow, target: number) =>
    row.accuracy !== null && row.accuracy < target;
</script>

<template>
    <Head title="Stock management" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Stock control" :description="summary.branchName">
        </PageHeader>
        <InventoryHubTabs hub="control" current="management" />

        <p class="text-[12.5px] text-muted-foreground">
            The last {{ summary.days }} days. Read only: counts and write-offs
            are done in Stock take and Losses. Accuracy is the share of finished
            counts that matched the system, against a {{ summary.target }}%
            target.
        </p>

        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.4fr)]"
        >
            <div class="grid min-w-0 gap-4">
                <!-- Owner pick B (15 Dec 2026): branches on the left, history on the right. -->
                <section
                    aria-labelledby="accuracy-heading"
                    class="grid gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-3 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
                    data-testid="stock-accuracy"
                >
                    <h2 id="accuracy-heading" class="text-[15px] font-semibold">
                        Stock accuracy
                    </h2>
                    <ul class="grid gap-2">
                        <li
                            v-for="row in summary.branches"
                            :key="row.branchId"
                            class="grid gap-1 rounded-[18px] bg-card p-3.5 shadow-card"
                        >
                            <span class="text-sm font-medium">{{
                                row.branch
                            }}</span>
                            <span
                                class="text-2xl font-semibold tabular-nums"
                                :class="
                                    below(row, summary.target)
                                        ? 'text-warning-strong'
                                        : ''
                                "
                                >{{
                                    row.accuracy === null
                                        ? '—'
                                        : `${row.accuracy}%`
                                }}</span
                            >
                            <span class="text-[12.5px] text-muted-foreground">{{
                                row.finished === 0
                                    ? 'No counts finished yet'
                                    : `${row.matched} of ${row.finished} counts matched${below(row, summary.target) ? ` · below ${summary.target}%` : ''}`
                            }}</span>
                        </li>
                    </ul>
                </section>

                <!-- Losses: posted differences and write-offs, as counts of entries (no cost). -->
                <section
                    aria-labelledby="losses-heading"
                    class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="stock-losses"
                >
                    <h2
                        id="losses-heading"
                        class="mb-2 text-[15px] font-semibold"
                    >
                        Losses by branch
                    </h2>
                    <table class="w-full text-sm">
                        <thead>
                            <tr
                                class="text-left text-[12.5px] text-muted-foreground"
                            >
                                <th class="py-2 font-medium">Branch</th>
                                <th class="py-2 text-right font-medium">
                                    Count differences
                                </th>
                                <th class="py-2 text-right font-medium">
                                    Write-offs
                                </th>
                                <th class="py-2 text-right font-medium">
                                    Reversed
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in summary.branches"
                                :key="row.branchId"
                                class="border-t border-border"
                            >
                                <td class="py-2">{{ row.branch }}</td>
                                <td class="py-2 text-right tabular-nums">
                                    {{ row.differences }}
                                </td>
                                <td class="py-2 text-right tabular-nums">
                                    {{ row.writeoffs }}
                                </td>
                                <td class="py-2 text-right tabular-nums">
                                    {{ row.reversals }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>

            <!-- History: the latest posted adjustments at this branch. -->
            <section
                aria-labelledby="history-heading"
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-testid="stock-adjustment-history"
            >
                <h2 id="history-heading" class="text-[15px] font-semibold">
                    Adjustment history
                </h2>
                <p class="mb-2 text-[12.5px] text-muted-foreground">
                    The latest {{ summary.history.length }} posted at
                    {{ summary.branchName }}.
                </p>
                <p
                    v-if="summary.history.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Nothing posted yet.
                </p>
                <ul v-else class="divide-y divide-border">
                    <li
                        v-for="row in summary.history"
                        :key="row.id"
                        class="flex min-w-0 items-start justify-between gap-3 py-2.5"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-medium wrap-anywhere">
                                {{ row.item ?? row.sku }}
                            </p>
                            <p
                                class="text-[12.5px] wrap-anywhere text-muted-foreground"
                            >
                                {{ kindLabel(row) }} ·
                                {{ formatInventoryReason(row.reason) }} ·
                                {{ row.batch }} · {{ row.location }}
                            </p>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ formatDate(row.on) }} · by
                                {{ row.proposer }}, approved by
                                {{ row.approver }}
                            </p>
                        </div>
                        <span
                            class="shrink-0 text-sm font-semibold whitespace-nowrap tabular-nums"
                            :class="
                                row.direction === 'out'
                                    ? 'text-warning-strong'
                                    : ''
                            "
                            >{{ change(row) }}</span
                        >
                    </li>
                </ul>
            </section>
        </div>
    </main>
</template>
