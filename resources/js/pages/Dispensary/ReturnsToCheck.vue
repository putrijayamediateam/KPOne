<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed, nextTick, onMounted } from 'vue';
import { ActionLink } from '@/components/ui/action-link';
import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import {
    refuseReasonLabels,
    returnConditionLabels,
    returnReasonLabels,
} from '@/lib/dispensary-returns';

/**
 * DSP-7b (approved by B.E.R.N.I.S.S for the owner, 2026-11-06): the branch list of medicine returns waiting for a
 * check. Read only: each row opens its case, where a CA Supervisor who did not record the return checks it.
 */
type Row = {
    publicId: string;
    recordedAt: string;
    patient: string;
    visitNumber: string;
    medicine: string;
    quantity: string;
    unit: string;
    reason: string;
    condition: string;
    controlled: boolean;
    recordedBy: string;
    recordedByMe: boolean;
    caseUrl: string;
    // DSP-28: set only on the checked list.
    outcome?: 'dispose' | 'quarantine' | 'refuse' | null;
    refuseReason?: string | null;
    checkedBy?: string | null;
    checkedByMe?: boolean;
    checkedAt?: string | null;
};

const props = defineProps<{
    returns: {
        branchName: string;
        view?: 'waiting' | 'checked';
        controlled?: 'all' | 'yes' | 'no';
        monthLabel?: string;
        counts?: { waiting: number; checked: number };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const caseLink = (row: Row) => `${row.caseUrl}#medicine-returns`;
const reason = (row: Row) => returnReasonLabels[row.reason] ?? row.reason;
const condition = (row: Row) =>
    returnConditionLabels[row.condition] ?? row.condition;
const by = (row: Row) => (row.recordedByMe ? 'You' : row.recordedBy);
// DSP-28 (owner, 25 Nov 2026, Clean Look gap list B3 and B5): a second tab for the returns checked this month, and a
// controlled-medicine filter on both. Still read only: paging, the tab and the filter are plain GETs.
const view = computed(() => props.returns.view ?? 'waiting');
const controlled = computed(() => props.returns.controlled ?? 'all');
const checked = computed(() => view.value === 'checked');
const go = (params: { page?: number; view?: string; controlled?: string }) =>
    router.get(
        '/dispensary/returns-to-check',
        {
            page: params.page ?? 1,
            view:
                (params.view ?? view.value) === 'checked'
                    ? 'checked'
                    : undefined,
            controlled:
                (params.controlled ?? controlled.value) === 'all'
                    ? undefined
                    : (params.controlled ?? controlled.value),
        },
        { preserveScroll: false },
    );
const visit = (page: number) => go({ page });
const tabs = computed(() => [
    {
        value: 'waiting',
        label: 'Waiting for a check',
        count: props.returns.counts?.waiting,
    },
    {
        value: 'checked',
        label: 'Checked this month',
        count: props.returns.counts?.checked,
    },
]);
const filters = [
    { value: 'all', label: 'All medicines' },
    { value: 'yes', label: 'Controlled only' },
    { value: 'no', label: 'Not controlled' },
] as const;
// Daniel: the outcome as a dot-plus-word chip; Quarantined is the info tone, the rest neutral.
const outcomeClass = (row: Row) =>
    row.outcome === 'quarantine'
        ? 'border-border bg-info-wash text-info'
        : 'border-border text-foreground';
onMounted(() =>
    // DD-30: a tab chosen from the address is scrolled into view, with its count, on a phone.
    nextTick(() =>
        document
            .querySelector<HTMLElement>('[role="tab"][aria-selected="true"]')
            ?.scrollIntoView?.({ block: 'nearest', inline: 'end' }),
    ),
);
const outcome = (row: Row) =>
    row.outcome === 'dispose'
        ? 'Disposed'
        : row.outcome === 'quarantine'
          ? 'Quarantined'
          : row.outcome === 'refuse'
            ? `Refused: ${refuseReasonLabels[row.refuseReason ?? ''] ?? row.refuseReason ?? 'Other'}`
            : '';
// CL3: kept as one string so the wording stays on one line inside the toolbar card.
const waitingNote =
    'Open the case to dispose, quarantine or refuse a return. This list does not check anything. You cannot check a return you recorded.';
const ownNote = 'You recorded this. Another CA Supervisor must check it.';
const help = computed(() =>
    checked.value
        ? `${props.returns.branchName} · Medicine returns checked in ${props.returns.monthLabel ?? 'this month'}, newest first`
        : `${props.returns.branchName} · Medicine returns waiting for a check, oldest first`,
);
</script>

<template>
    <Head title="Returns to check" />
    <main
        class="mx-auto flex w-full max-w-7xl min-w-0 flex-col gap-4 px-4 py-6 md:px-6"
    >
        <Link
            href="/dispensary"
            class="-mb-3 inline-flex min-h-7 items-center gap-1 self-start text-[13px] font-medium text-primary hover:underline max-lg:min-h-11"
            data-testid="returns-back"
            ><ArrowLeft class="size-3.5" aria-hidden="true" />Dispensary</Link
        >
        <PageHeader title="Returns to check" :description="help" />
        <OperationalTabs
            :model-value="view"
            label="Medicine returns"
            :tabs="tabs"
            @update:model-value="(value: string) => go({ view: value })"
        />
        <!-- CL3: the medicine filter and the list note in one toolbar card, as on the Dispensary list. -->
        <div
            class="flex flex-col gap-2 rounded-xl border bg-card p-3 shadow-card"
            data-testid="returns-toolbar"
        >
            <div
                class="grid w-full grid-cols-3 gap-1 rounded-full bg-muted p-1 sm:inline-grid sm:w-fit"
                role="group"
                aria-label="Which medicines"
            >
                <button
                    v-for="option in filters"
                    :key="option.value"
                    type="button"
                    class="rounded-full px-2 text-center text-sm leading-tight transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring max-lg:min-h-11 sm:px-3 lg:h-8"
                    :class="
                        controlled === option.value
                            ? 'bg-background font-medium text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="controlled === option.value"
                    data-testid="returns-controlled-filter"
                    @click="go({ controlled: option.value })"
                >
                    {{ option.label }}
                </button>
            </div>
            <p v-if="checked" class="text-xs text-muted-foreground">
                Returns checked this month. Opening a case shows what was
                decided.
            </p>
            <p v-else class="text-xs text-muted-foreground">
                {{ waitingNote }}
            </p>
        </div>

        <EmptyState
            v-if="returns.rows.length === 0 && checked"
            title="No returns checked"
            :description="`No medicine return in ${returns.branchName} was checked in ${returns.monthLabel ?? 'this month'}.`"
        />
        <EmptyState
            v-else-if="returns.rows.length === 0"
            title="No returns waiting"
            :description="`No medicine return in ${returns.branchName} is waiting for a check.`"
        />

        <template v-else>
            <div class="hidden md:block">
                <OperationalTable
                    label="Returns to check"
                    :columns="6"
                    min-width="900px"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Medicine</th>
                            <th scope="col">Patient / Visit</th>
                            <th scope="col" class="text-right">Qty returned</th>
                            <th scope="col">Reason / Condition</th>
                            <th scope="col">Recorded by</th>
                            <th scope="col" class="text-right">State</th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="row in returns.rows"
                            :key="row.publicId"
                            data-testid="return-to-check-row"
                        >
                            <td>
                                <span
                                    class="mr-2 font-medium text-foreground"
                                    >{{ row.medicine }}</span
                                >
                                <Badge
                                    v-if="row.controlled"
                                    variant="outline"
                                    data-testid="return-controlled"
                                    >Controlled</Badge
                                >
                            </td>
                            <td>
                                <span class="block">
                                    {{ row.patient }}
                                </span>
                                <span
                                    class="block font-mono text-xs text-muted-foreground"
                                    >{{ row.visitNumber }}</span
                                >
                            </td>
                            <td
                                class="text-right whitespace-nowrap tabular-nums"
                            >
                                {{ row.quantity }} {{ row.unit }}
                            </td>
                            <td>
                                <span class="block">{{ reason(row) }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ condition(row) }}</span
                                >
                            </td>
                            <td>
                                <span class="block">{{ by(row) }}</span>
                                <span
                                    class="block text-xs whitespace-nowrap text-muted-foreground"
                                    ><span class="sr-only">Recorded </span
                                    >{{ row.recordedAt }}</span
                                >
                            </td>
                            <td class="text-right">
                                <div class="flex flex-col items-end gap-1">
                                    <template v-if="checked">
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium"
                                            :class="outcomeClass(row)"
                                            data-testid="return-outcome"
                                            ><span
                                                class="size-1.5 rounded-full bg-current"
                                                aria-hidden="true"
                                            ></span
                                            >{{ outcome(row) }}</span
                                        >
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{ row.checkedAt }} · by
                                            {{
                                                row.checkedByMe
                                                    ? 'you'
                                                    : row.checkedBy
                                            }}</span
                                        >
                                    </template>
                                    <template v-else>
                                        <StatusBadge status="waiting_check" />
                                    </template>
                                    <span
                                        v-if="row.recordedByMe && !checked"
                                        class="text-xs text-muted-foreground"
                                        >{{ ownNote }}</span
                                    >
                                    <ActionLink
                                        :href="caseLink(row)"
                                        variant="outline"
                                        size="sm"
                                        :aria-label="`Open case for ${row.medicine}, ${row.visitNumber}`"
                                    >
                                        Open case
                                    </ActionLink>
                                </div>
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </div>

            <ul class="space-y-3 md:hidden" aria-label="Returns to check">
                <li
                    v-for="row in returns.rows"
                    :key="row.publicId"
                    class="space-y-2 rounded-xl border bg-card p-4 text-sm"
                    data-testid="return-to-check-card"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <h2 class="text-sm font-medium">
                            {{ row.medicine }}
                            <Badge
                                v-if="row.controlled"
                                variant="outline"
                                class="ml-1"
                                >Controlled</Badge
                            >
                        </h2>
                        <span
                            v-if="checked"
                            class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium"
                            :class="outcomeClass(row)"
                            data-testid="return-outcome-card"
                            ><span
                                class="size-1.5 rounded-full bg-current"
                                aria-hidden="true"
                            ></span
                            >{{ outcome(row) }}</span
                        >
                        <template v-else>
                            <StatusBadge status="waiting_check" />
                        </template>
                    </div>
                    <p v-if="checked" class="text-xs text-muted-foreground">
                        Checked {{ row.checkedAt }} · by
                        {{ row.checkedByMe ? 'you' : row.checkedBy }}
                    </p>
                    <p class="tabular-nums">
                        Qty returned {{ row.quantity }} {{ row.unit }} ·
                        {{ reason(row) }}
                    </p>
                    <p>
                        {{ row.patient }} ·
                        <span class="font-mono text-xs text-muted-foreground">{{
                            row.visitNumber
                        }}</span>
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ row.recordedAt }} · by
                        {{ row.recordedByMe ? 'you' : row.recordedBy }} ·
                        {{ condition(row) }}
                    </p>
                    <p
                        v-if="row.recordedByMe && !checked"
                        class="text-xs text-muted-foreground"
                    >
                        {{ ownNote }}
                    </p>
                    <ActionLink
                        :href="caseLink(row)"
                        variant="outline"
                        class="min-h-11 w-full justify-center"
                        :aria-label="`Open case for ${row.medicine}, ${row.visitNumber}`"
                    >
                        Open case
                    </ActionLink>
                </li>
            </ul>

            <CompactPagination
                :current-page="returns.page"
                :last-page="returns.lastPage"
                :total="returns.total"
                @change="(page: number) => visit(page)"
            />
        </template>
    </main>
</template>
