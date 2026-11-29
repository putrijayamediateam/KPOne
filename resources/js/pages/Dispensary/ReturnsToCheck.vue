<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import { ActionLink } from '@/components/ui/action-link';
import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import {
    RETURN_CHECK_OUTCOMES,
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
    // CL3: the line's dispensed quantity, the visit's queue number and the minutes since the return was recorded.
    dispensed?: string | null;
    queueNumber?: string | null;
    waitingMinutes?: number | null;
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
        // CL3: the whole active branch, whatever the medicine filter.
        summary?: {
            waiting: number;
            controlledWaiting: number;
            oldestWaitingMinutes: number | null;
            checked: number;
            checkedByOutcome: Record<
                'dispose' | 'quarantine' | 'refuse',
                number
            >;
        } | null;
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
// CL3: "12 min", "1 h 5 min", "3 days"; the minutes come from the server.
const duration = (minutes: number) => {
    if (minutes < 60) {
        return `${minutes} min`;
    }

    if (minutes < 1440) {
        return `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`;
    }

    const days = Math.floor(minutes / 1440);

    return `${days} ${days === 1 ? 'day' : 'days'}`;
};
const summary = computed(() => props.returns.summary ?? null);
const strip = computed(() => {
    const s = summary.value;

    if (!s) {
        return [];
    }

    return [
        {
            key: 'waiting',
            value: String(s.waiting),
            label: `waiting at ${props.returns.branchName}`,
        },
        {
            key: 'oldest',
            value:
                s.oldestWaitingMinutes === null
                    ? 'None'
                    : duration(s.oldestWaitingMinutes),
            label: 'oldest wait',
        },
        {
            key: 'controlled',
            value: String(s.controlledWaiting),
            label: 'controlled waiting',
        },
        {
            key: 'checked',
            value: String(s.checked),
            label: `checked in ${props.returns.monthLabel ?? 'this month'}`,
            note: `${s.checkedByOutcome.dispose} disposed · ${s.checkedByOutcome.quarantine} quarantined · ${s.checkedByOutcome.refuse} refused`,
        },
    ];
});
// CL3 (demo): on a wide screen the waiting list is a master-detail; the first return is shown until one is picked.
const selectedId = ref<string | null>(null);
const selected = computed(
    () =>
        props.returns.rows.find((row) => row.publicId === selectedId.value) ??
        props.returns.rows[0] ??
        null,
);
const rowLine = (row: Row) =>
    [
        row.queueNumber,
        row.waitingMinutes === null || row.waitingMinutes === undefined
            ? null
            : `waiting ${duration(row.waitingMinutes)}`,
        `qty ${row.quantity} ${row.unit}`,
    ]
        .filter(Boolean)
        .join(' · ');
const returnedOf = (row: Row) =>
    row.dispensed
        ? `${row.quantity} ${row.unit} returned (${row.dispensed} dispensed)`
        : `${row.quantity} ${row.unit}`;
const facts = (row: Row) => [
    { key: 'Patient', value: row.patient },
    { key: 'Quantity returned', value: returnedOf(row) },
    { key: 'Reason', value: reason(row) },
    { key: 'Condition seen', value: condition(row) },
    { key: 'Recorded by', value: by(row) },
    { key: 'Recorded at', value: row.recordedAt },
    { key: 'Visit', value: row.visitNumber },
];
const outcomeKeys = ['dispose', 'quarantine', 'refuse'] as const;
const checkNote =
    'A CA Supervisor who did not record the return checks it on the case page. Nothing moves in stock until then.';
const controlledNote =
    'Controlled medicines are never quarantined: dispose, or refuse if recorded by mistake.';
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
        <!-- CL3 (demo): the branch summary strip; it counts the whole branch, whatever the medicine filter. -->
        <dl
            v-if="strip.length"
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
            data-testid="returns-summary"
        >
            <div
                v-for="tile in strip"
                :key="tile.key"
                class="flex min-w-0 flex-col gap-0.5 rounded-xl border bg-card px-4 py-3 shadow-card"
                :data-testid="`returns-summary-${tile.key}`"
            >
                <!-- The label comes first for screen readers; the figure is shown on top. -->
                <dt class="order-2 text-xs text-muted-foreground">
                    {{ tile.label }}
                </dt>
                <dd
                    class="order-1 text-xl font-semibold text-foreground tabular-nums"
                >
                    {{ tile.value }}
                </dd>
                <dd
                    v-if="tile.note"
                    class="order-3 text-xs text-muted-foreground tabular-nums"
                >
                    {{ tile.note }}
                </dd>
            </div>
        </dl>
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
            <!-- CL3 (demo): from 1024 px the waiting list is a list beside the chosen return. Still read only: the
                 check is saved on the case page. -->
            <div
                v-if="!checked && selected"
                class="hidden items-start gap-4 lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]"
                data-testid="returns-master-detail"
            >
                <section
                    class="flex min-w-0 flex-col gap-1 rounded-xl border bg-card p-3 shadow-card"
                    aria-labelledby="returns-waiting-heading"
                >
                    <h2
                        id="returns-waiting-heading"
                        class="flex items-center gap-2 px-2 pt-1 pb-2 text-sm font-semibold"
                    >
                        Waiting for a check
                        <span
                            class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums"
                            >{{ returns.total }}</span
                        >
                    </h2>
                    <ul class="flex flex-col gap-1">
                        <li v-for="row in returns.rows" :key="row.publicId">
                            <button
                                type="button"
                                class="flex min-h-11 w-full items-center gap-3 rounded-lg border-l-[3px] px-3 py-2 text-left transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                :class="
                                    selected.publicId === row.publicId
                                        ? 'border-primary bg-muted'
                                        : 'border-transparent hover:bg-muted/60'
                                "
                                :aria-pressed="
                                    selected.publicId === row.publicId
                                "
                                aria-controls="return-detail"
                                data-testid="return-pick"
                                @click="selectedId = row.publicId"
                            >
                                <span class="flex min-w-0 flex-1 flex-col">
                                    <span
                                        class="truncate text-sm font-medium text-foreground"
                                        >{{ row.medicine }}</span
                                    >
                                    <span
                                        class="truncate text-xs text-muted-foreground tabular-nums"
                                        >{{ rowLine(row) }}</span
                                    >
                                </span>
                                <Badge v-if="row.controlled" variant="outline"
                                    >Controlled</Badge
                                >
                            </button>
                        </li>
                    </ul>
                </section>
                <aside
                    id="return-detail"
                    class="sticky top-4 flex min-w-0 flex-col gap-4 rounded-xl border bg-card p-5 shadow-card"
                    data-testid="return-detail"
                >
                    <div class="flex flex-wrap items-start gap-2">
                        <h2 class="min-w-0 flex-1 text-base font-semibold">
                            {{ selected.medicine }}
                        </h2>
                        <Badge variant="outline">{{
                            selected.controlled
                                ? 'Controlled medicine'
                                : 'Not controlled'
                        }}</Badge>
                    </div>
                    <dl
                        class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm"
                    >
                        <template
                            v-for="fact in facts(selected)"
                            :key="fact.key"
                        >
                            <dt class="text-muted-foreground">
                                {{ fact.key }}
                            </dt>
                            <dd class="min-w-0 text-right break-words">
                                {{ fact.value }}
                            </dd>
                        </template>
                    </dl>
                    <div class="flex flex-col gap-2">
                        <h3 class="text-sm font-semibold">Outcome</h3>
                        <ul
                            class="flex flex-col gap-2"
                            data-testid="return-outcomes"
                        >
                            <li
                                v-for="key in outcomeKeys"
                                :key="key"
                                class="rounded-lg border px-3 py-2 text-sm"
                                :class="
                                    key === 'quarantine' && selected.controlled
                                        ? 'opacity-60'
                                        : ''
                                "
                            >
                                <span class="block font-medium">{{
                                    RETURN_CHECK_OUTCOMES[key].label
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        key === 'quarantine' &&
                                        selected.controlled
                                            ? 'Not for controlled medicines.'
                                            : RETURN_CHECK_OUTCOMES[key].help
                                    }}</span
                                >
                            </li>
                        </ul>
                    </div>
                    <div
                        class="flex flex-col gap-1 rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground"
                    >
                        <p v-if="selected.recordedByMe">{{ ownNote }}</p>
                        <p>{{ checkNote }}</p>
                        <p v-if="selected.controlled">{{ controlledNote }}</p>
                    </div>
                    <ActionLink
                        :href="caseLink(selected)"
                        variant="default"
                        size="default"
                        class="min-h-11 w-full justify-center"
                        :aria-label="`Open case for ${selected.medicine}, ${selected.visitNumber}`"
                        data-testid="return-open-case"
                    >
                        Open case to check
                    </ActionLink>
                </aside>
            </div>
            <div class="hidden md:block">
                <div :class="checked ? '' : 'lg:hidden'">
                    <OperationalTable
                        label="Returns to check"
                        :columns="6"
                        min-width="900px"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Medicine</th>
                                <th scope="col">Patient / Visit</th>
                                <th scope="col" class="text-right">
                                    Qty returned
                                </th>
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
                                            <StatusBadge
                                                status="waiting_check"
                                            />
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
