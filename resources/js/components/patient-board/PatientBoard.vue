<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ChevronRight,
    Clock3,
    Ellipsis,
    LoaderCircle,
    UserRound,
} from '@lucide/vue';
import { computed, defineAsyncComponent, defineComponent, h, ref } from 'vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import CallReadinessActions from '@/components/queue/CallReadinessActions.vue';
import TreatmentProgressActions from '@/components/queue/TreatmentProgressActions.vue';
import TreatmentProgressBadge from '@/components/queue/TreatmentProgressBadge.vue';
import { Button } from '@/components/ui/button';
import { DisclosureText } from '@/components/ui/disclosure';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { doctorDisplayName, formatElapsedMinutes } from '@/lib/presentation';
import { waitingTone, waitingToneDescription } from '@/lib/waiting-time';
import type { WaitingTone } from '@/lib/waiting-time';
import type { PatientBoardRow } from '@/types';

const props = defineProps<{
    rows: PatientBoardRow[];
    branchId?: number;
    from?: 'registration' | 'queue';
    busyKey?: string | null;
    emptyMessage?: string;
    // CL3 (owner 28 Nov 2026): 'rows' is the Registration board's demo layout (RegistrationBoardRows), with the same
    // events and routes. The Queue board keeps this table.
    layout?: 'table' | 'rows';
}>();

// CL3: loaded only where the Registration layout is used, so the Queue board and its tests load nothing new.
const RegistrationBoardRows = defineAsyncComponent({
    loader: () =>
        import('@/components/patient-board/RegistrationBoardRows.vue'),
    // If the board's code cannot load (for example after an update mid-session), say so instead of showing nothing.
    errorComponent: defineComponent({
        setup: () => () =>
            h(
                'p',
                {
                    role: 'alert',
                    class: 'px-4 py-12 text-center text-sm text-muted-foreground',
                },
                'The board could not load. Reload the page to try again.',
            ),
    }),
});

const emit = defineEmits<{
    sendToWaiting: [row: PatientBoardRow];
    call: [row: PatientBoardRow];
    recall: [row: PatientBoardRow];
    callTreatment: [row: PatientBoardRow];
    openConsultation: [row: PatientBoardRow];
    dispense: [row: PatientBoardRow];
    callDispensary: [row: PatientBoardRow];
    cancel: [row: PatientBoardRow];
    readinessChanged: [];
    // Q-16c: ask the page to open the read-only details dialog of this row.
    showDetails: [row: PatientBoardRow];
}>();

// Q-2: one treatment dialog at a time, opened from the row menu or the inline "Mark done" button.
const emitAction = (
    name: 'sendToWaiting' | 'call' | 'openConsultation' | 'dispense',
    row: PatientBoardRow,
) => {
    if (name === 'sendToWaiting') {
        emit('sendToWaiting', row);
    } else if (name === 'call') {
        emit('call', row);
    } else if (name === 'openConsultation') {
        emit('openConsultation', row);
    } else {
        emit('dispense', row);
    }
};
// Details: the read-only details dialog where the page offers it (Queue), otherwise the visit page.
const showDetailsDialog = (row: PatientBoardRow) =>
    !!row.triage && props.from === 'queue';

// Daniel (28 Nov): as in the demo, only the first row that can be called in has a filled Call In; the rest are
// outline buttons, so the next patient stands out.
const firstCallKey = computed(
    () => props.rows.find((row) => row.can.call)?.key ?? null,
);
const actions = computed(() =>
    Object.fromEntries(
        props.rows.map((row) => {
            const action = mainAction(row, emitAction);

            return [
                row.key,
                action && row.can.call
                    ? { ...action, primary: row.key === firstCallKey.value }
                    : action,
            ];
        }),
    ),
);

const treatmentDialogKey = ref<string | null>(null);
const openTreatmentDialog = (key: string) => {
    // Let the menu close and return focus first, so the dialog keeps focus.
    setTimeout(() => (treatmentDialogKey.value = key), 0);
};

// A completed visit opens its read-only history when its row is clicked. Clicks on links,
// buttons and the actions menu keep their own behaviour.
const openHistory = (event: MouseEvent, row: PatientBoardRow) => {
    if (!row.historyUrl) {
        return;
    }

    const target = event.target as HTMLElement | null;

    if (target?.closest('a, button, [role="menuitem"], [role="menu"]')) {
        return;
    }

    router.visit(row.historyUrl);
};

// Registration board = demo: a row opens to its details (a read-only block the server sends with the row).
const expandedKeys = ref<string[]>([]);
const isExpanded = (row: PatientBoardRow) =>
    expandedKeys.value.includes(row.key);
const toggleExpanded = (row: PatientBoardRow) => {
    expandedKeys.value = isExpanded(row)
        ? expandedKeys.value.filter((key) => key !== row.key)
        : [...expandedKeys.value, row.key];
};
const triagedAt = (row: PatientBoardRow) =>
    row.details?.timeline?.find((step) => step.what === 'Triaged')?.at ?? null;
const paymentTooltip = (row: PatientBoardRow) =>
    [row.coverageLabel, row.panelNote].filter(Boolean).join('\n');

// CL3 (Daniel's review, 28 Nov): the row's main action is a visible button, chosen from what the row already
// allows; it emits the same event or opens the same link as its row-menu item. Details sits beside it.
type MainAction = {
    label: string;
    primary: boolean;
    href?: string;
    disabled?: boolean;
    title?: string;
    run?: () => void;
};
const mainAction = (
    row: PatientBoardRow,
    emitAction: (
        name: 'sendToWaiting' | 'call' | 'openConsultation' | 'dispense',
        row: PatientBoardRow,
    ) => void,
): MainAction | null => {
    if (row.can.call) {
        return {
            label: row.callRoom ? `Call in to ${row.callRoom}` : 'Call In',
            primary: true,
            disabled: !!row.callHold?.active,
            title: row.callHold?.active
                ? `Not ready to call: ${row.callHold.reason}`
                : undefined,
            run: () => emitAction('call', row),
        };
    }

    if (row.can.sendToWaiting) {
        return {
            label: 'Send to Waiting',
            primary: true,
            run: () => emitAction('sendToWaiting', row),
        };
    }

    if (row.can.openConsultation) {
        return {
            label: 'Open Consultation',
            primary: false,
            run: () => emitAction('openConsultation', row),
        };
    }

    if (row.can.dispense) {
        return {
            label: 'Dispense',
            primary: true,
            run: () => emitAction('dispense', row),
        };
    }

    if (row.can.openDispensary && row.dispensaryUrl) {
        return {
            label: 'Open Dispensary',
            primary: false,
            href: row.dispensaryUrl,
        };
    }

    if (row.can.openBilling && row.billingUrl) {
        return { label: 'Open Billing', primary: true, href: row.billingUrl };
    }

    return null;
};

const patientHref = (number: string) =>
    `/patients/${encodeURIComponent(number)}`;
const visitHref = (number: string) => `/visits/${encodeURIComponent(number)}`;
const editHref = (number: string) => `${visitHref(number)}/edit`;
// DD-38 (Yasmin): theme tokens, so the chips read in dark mode. Waiting is neutral because the Q-1 time chip
// carries the long-wait amber and red; On Hold is the warning exception; Serving uses the accent tone. The
// quiet states are outline only: muted text on a muted fill measured 4.44:1, outline 4.58:1 light, 7.85:1 dark.
const statusClass = (tone: PatientBoardRow['statusTone']) =>
    ({
        neutral: 'text-muted-foreground',
        waiting: 'text-foreground',
        serving: 'text-info',
        held: 'text-warning-strong',
        cancelled: 'text-muted-foreground',
        removed: 'text-muted-foreground',
    })[tone];
// Q-1: the waiting-time chip turns amber, then red, past the fixed limits.
const durationClass = (tone: WaitingTone) =>
    ({
        normal: 'bg-muted/65 font-normal',
        amber: 'bg-amber-100 font-medium text-amber-900 dark:bg-amber-950/70 dark:text-amber-200',
        red: 'bg-red-100 font-semibold text-red-800 dark:bg-red-950/70 dark:text-red-200',
    })[tone];
const durationIconClass = (tone: WaitingTone) =>
    tone === 'normal' ? 'text-muted-foreground' : 'text-current';
const rowWaitingTone = (row: PatientBoardRow) =>
    waitingTone(row.waitingMinutes);
// TRI-1c: the triage zone chip. A readings-only triage (no approved guideline yet) shows "Triaged".
type TriageZone = 'red' | 'yellow' | 'green';
const triageLabel = (zone: TriageZone | null) =>
    zone
        ? { red: 'Red zone', yellow: 'Yellow zone', green: 'Green zone' }[zone]
        : 'Triaged';
const triageDotClass = (zone: TriageZone) =>
    ({ red: 'bg-destructive', yellow: 'bg-warning', green: 'bg-success' })[
        zone
    ];
const triageTextClass = (zone: TriageZone | null) =>
    zone === 'red'
        ? 'text-destructive'
        : zone === 'yellow'
          ? 'text-warning-strong'
          : 'text-foreground';
</script>

<template>
    <RegistrationBoardRows
        v-if="layout === 'rows'"
        :rows="rows"
        :branch-id="branchId"
        :from="from"
        :busy-key="busyKey"
        :empty-message="emptyMessage"
        @send-to-waiting="$emit('sendToWaiting', $event)"
        @call="$emit('call', $event)"
        @recall="$emit('recall', $event)"
        @call-treatment="$emit('callTreatment', $event)"
        @open-consultation="$emit('openConsultation', $event)"
        @dispense="$emit('dispense', $event)"
        @call-dispensary="$emit('callDispensary', $event)"
        @cancel="$emit('cancel', $event)"
        @readiness-changed="$emit('readinessChanged')"
    />
    <div v-else class="patient-board overflow-x-auto">
        <table
            class="w-full table-fixed text-left text-[13px] leading-5 md:min-w-[1160px]"
        >
            <thead
                class="border-y bg-card-quiet text-[13px] font-semibold text-muted-foreground"
            >
                <tr>
                    <th class="w-[14%] px-3 py-2">Patient</th>
                    <th class="w-[7%] px-3 py-2">Queue</th>
                    <th class="w-[9%] px-3 py-2">Arrived</th>
                    <th class="w-[8%] px-3 py-2">Visit notes</th>
                    <th class="w-[14%] px-3 py-2">Doctor</th>
                    <th class="w-[12%] px-3 py-2">Payment</th>
                    <th class="w-[15%] px-3 py-2">Duration</th>
                    <th class="w-[15%] px-3 py-2">Status</th>
                    <th class="w-[300px] px-3 py-2 text-right">Actions</th>
                </tr>
            </thead>
            <tbody
                v-for="row in rows"
                :key="row.key"
                class="border-b border-border/60 last:border-0"
            >
                <tr
                    class="border-b border-border/60 transition-colors last:border-0 hover:bg-muted/20"
                    :class="row.historyUrl ? 'cursor-pointer' : ''"
                    :data-history-url="row.historyUrl ?? undefined"
                    @click="openHistory($event, row)"
                >
                    <td class="px-3 py-2.5 align-middle" data-label="Patient">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <button
                                type="button"
                                class="grid size-7 shrink-0 place-items-center rounded-full text-muted-foreground hover:bg-muted max-md:size-11"
                                :aria-expanded="isExpanded(row)"
                                :aria-controls="`details-${row.key}`"
                                :aria-label="`${isExpanded(row) ? 'Hide' : 'Show'} details for ${row.patientName}`"
                                data-testid="board-expand"
                                @click="toggleExpanded(row)"
                            >
                                <ChevronRight
                                    class="size-4 transition-transform"
                                    :class="isExpanded(row) ? 'rotate-90' : ''"
                                    aria-hidden="true"
                                />
                            </button>
                            <span
                                class="grid size-8 shrink-0 place-items-center rounded-full bg-muted/75 text-muted-foreground max-2xl:hidden"
                                aria-hidden="true"
                            >
                                <UserRound class="size-3.5" />
                            </span>
                            <div class="min-w-0">
                                <div
                                    class="line-clamp-2 font-medium break-words text-foreground"
                                >
                                    {{ row.patientName }}
                                </div>
                                <div
                                    class="truncate text-[11px] font-normal text-muted-foreground"
                                >
                                    {{ row.patientNumber }}
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Queue">
                        <span
                            class="inline-flex min-w-9 justify-center rounded-md bg-muted/65 px-2 py-0.5 font-normal whitespace-nowrap text-foreground tabular-nums"
                            >{{ row.queueNumber ?? '—' }}</span
                        >
                    </td>
                    <td
                        class="px-3 py-2.5 align-middle font-normal tabular-nums"
                        data-label="Arrived"
                    >
                        <span
                            class="block whitespace-nowrap"
                            :title="row.arrivedDate"
                            >{{ row.arrivedDate }}</span
                        >
                        <span
                            class="block text-xs whitespace-nowrap text-muted-foreground"
                            >{{ row.arrivedTime }}</span
                        >
                    </td>
                    <td
                        class="px-3 py-2.5 align-middle"
                        data-label="Visit notes"
                    >
                        <div class="text-xs leading-5">
                            <DisclosureText
                                :text="row.visitNotes"
                                variant="clamp-2"
                                fallback="No reason recorded"
                            />
                        </div>
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Doctor">
                        <TooltipProvider :delay-duration="350">
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <span
                                        class="flex max-w-full items-start rounded-md bg-muted/70 px-2 py-0.5 font-normal transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring/35 focus-visible:outline-none"
                                        tabindex="0"
                                    >
                                        <span class="line-clamp-2">{{
                                            doctorDisplayName(row.doctorName)
                                        }}</span>
                                    </span>
                                </TooltipTrigger>
                                <TooltipContent
                                    side="top"
                                    class="max-w-56 rounded-lg px-2 py-1 text-[11px] shadow-lg"
                                >
                                    {{ doctorDisplayName(row.doctorName) }}
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Payment">
                        <TooltipProvider :delay-duration="350">
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <span
                                        tabindex="0"
                                        class="block min-h-10 max-w-full rounded-sm focus-visible:ring-2 focus-visible:ring-ring/35 focus-visible:outline-none"
                                        :title="paymentTooltip(row)"
                                        data-testid="board-payment"
                                        @click.stop
                                    >
                                        <span
                                            class="block font-semibold break-words"
                                            data-testid="board-payment-name"
                                            >{{ row.coverageLabel }}</span
                                        >
                                        <span
                                            v-if="row.panelNote"
                                            class="block truncate text-[11px] leading-4 text-muted-foreground"
                                            data-testid="board-panel-note"
                                            >{{ row.panelNote }}</span
                                        >
                                    </span>
                                </TooltipTrigger>
                                <TooltipContent class="max-w-80 break-words">
                                    <span class="block font-semibold">{{
                                        row.coverageLabel
                                    }}</span>
                                    <span
                                        v-if="row.panelNote"
                                        class="block whitespace-pre-wrap"
                                        >{{ row.panelNote }}</span
                                    >
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Duration">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 whitespace-nowrap tabular-nums"
                            :class="durationClass(rowWaitingTone(row))"
                            :data-waiting-tone="rowWaitingTone(row)"
                        >
                            <Clock3
                                class="size-3"
                                :class="durationIconClass(rowWaitingTone(row))"
                                aria-hidden="true"
                            />
                            {{ row.durationLabel }}
                            <span
                                v-if="
                                    waitingToneDescription(rowWaitingTone(row))
                                "
                                class="sr-only"
                                >({{
                                    waitingToneDescription(rowWaitingTone(row))
                                }})</span
                            >
                        </span>
                    </td>
                    <td
                        class="px-3 py-2.5 align-middle"
                        data-label="Status"
                        :data-treatment-row="
                            row.treatmentProgress?.state ||
                            row.treatmentProgress?.canManage
                                ? ''
                                : undefined
                        "
                    >
                        <div class="flex flex-wrap items-center gap-1.5">
                            <!-- The duration chip already reads "Waiting N min": show one Waiting chip, not two. -->
                            <span
                                v-if="
                                    !(
                                        row.statusTone === 'waiting' &&
                                        row.durationLabel.startsWith('Waiting')
                                    )
                                "
                                class="inline-flex items-center text-[13px] font-medium"
                                :class="statusClass(row.statusTone)"
                                ><span
                                    v-if="row.statusTone === 'held'"
                                    aria-hidden="true"
                                    class="mr-1.5 inline-block size-1.5 shrink-0 self-center rounded-full bg-current"
                                />{{ row.statusLabel }}</span
                            >
                            <!-- Registration board = demo: a plain status word, then coloured flags. Long wait uses the same
                                 30 and 60 minute limits as the Duration chip (Q-1). -->
                            <span
                                v-if="rowWaitingTone(row) !== 'normal'"
                                class="inline-flex rounded-md border border-warning/25 bg-warning/10 px-2 py-0.5 text-[11px] font-medium text-warning-strong"
                                data-testid="long-wait-flag"
                                >Long wait</span
                            >
                            <span
                                v-if="row.priority === 'urgent'"
                                class="inline-flex rounded-md border border-destructive/25 bg-destructive/10 px-2 py-0.5 text-[11px] font-normal text-destructive"
                                >Urgent</span
                            >
                            <!-- TRI-1c: the triage zone (CA, CA Supervisor and the patient's own doctor only; the server
                                 sends nothing to anyone else). The word is always shown, never colour alone. -->
                            <span
                                v-if="row.triage?.triaged"
                                class="inline-flex items-center gap-1 rounded-md border border-border bg-background px-2 py-0.5 text-[11px] font-medium"
                                :class="triageTextClass(row.triage.zone)"
                                data-testid="triage-zone-chip"
                                ><span
                                    v-if="row.triage.zone"
                                    aria-hidden="true"
                                    class="size-2 shrink-0 rounded-full"
                                    :class="triageDotClass(row.triage.zone)"
                                />{{ triageLabel(row.triage.zone) }}</span
                            >
                            <span
                                v-else-if="row.triage"
                                class="inline-flex rounded-md border border-dashed border-border px-2 py-0.5 text-[11px] font-normal text-muted-foreground"
                                data-testid="triage-missing-chip"
                                >No triage yet</span
                            >
                            <span
                                v-if="row.returnedFromDispensary"
                                class="inline-flex rounded-md border border-border bg-muted px-2 py-0.5 text-[11px] font-normal text-foreground"
                                >Returned</span
                            >
                            <!-- Q-13 (Daniel): the doctor's own row whose dispensary case waits for the doctor's check. Plain text
                                 under the status; not interactive (the row's open-consultation action is the only way in). -->
                            <span
                                v-if="row.dispensaryCheckWaiting"
                                class="block w-full rounded-md border border-warning/25 bg-warning/10 p-2 text-xs break-words text-warning-strong"
                                data-testid="dispensary-check-waiting"
                            >
                                <span
                                    class="flex items-start gap-1.5 font-medium"
                                    ><AlertTriangle
                                        class="mt-0.5 size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />Medicine ready for your check</span
                                >
                                <span class="mt-1 block text-warning-strong/80"
                                    >Open the consultation to verify.</span
                                >
                            </span>
                            <span
                                v-if="row.completedAt"
                                class="text-[11px] text-muted-foreground"
                                >{{ row.completedAt }}</span
                            >
                            <span
                                v-if="
                                    row.callHold?.active ||
                                    row.callHold?.overridden
                                "
                                class="block w-full rounded-md border border-warning/25 bg-warning/10 p-2 text-xs break-words text-warning-strong"
                                data-testid="call-readiness-badge"
                            >
                                {{
                                    row.callHold.active
                                        ? 'Not ready to call'
                                        : 'Overridden by doctor'
                                }}: {{ row.callHold.reason }}
                            </span>
                            <CallReadinessActions
                                v-if="branchId"
                                :row="row"
                                :branch-id="branchId"
                                :from="from ?? 'queue'"
                                @changed="$emit('readinessChanged')"
                            />
                            <TreatmentProgressBadge
                                :progress="row.treatmentProgress"
                                :minutes="row.treatmentMinutes"
                            />
                            <TreatmentProgressActions
                                v-if="branchId && row.treatmentProgress"
                                :open="treatmentDialogKey === row.key"
                                :progress="row.treatmentProgress"
                                :visit-number="row.visitNumber"
                                :branch-id="branchId"
                                from="queue"
                                inline="running"
                                :subject="`${row.queueNumber ?? row.visitNumber} · ${row.patientName}`"
                                @update:open="
                                    treatmentDialogKey = $event ? row.key : null
                                "
                            />
                        </div>
                    </td>
                    <td
                        class="py-2 pr-3 pl-5 text-right align-middle"
                        data-label="Actions"
                    >
                        <div
                            class="flex min-h-11 items-center justify-end gap-1.5 max-md:justify-start"
                        >
                            <template v-if="actions[row.key]">
                                <Button
                                    v-if="actions[row.key]?.href"
                                    as-child
                                    size="sm"
                                    :variant="
                                        actions[row.key]!.primary
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="rounded-full whitespace-nowrap max-md:h-11"
                                    data-testid="board-main-action"
                                    ><Link :href="actions[row.key]!.href">{{
                                        actions[row.key]!.label
                                    }}</Link></Button
                                >
                                <Button
                                    v-else
                                    type="button"
                                    size="sm"
                                    :variant="
                                        actions[row.key]!.primary
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="rounded-full whitespace-nowrap max-md:h-11"
                                    :disabled="
                                        busyKey === row.key ||
                                        actions[row.key]!.disabled
                                    "
                                    :title="actions[row.key]!.title"
                                    data-testid="board-main-action"
                                    @click="actions[row.key]!.run?.()"
                                    >{{ actions[row.key]!.label }}</Button
                                >
                            </template>
                            <Button
                                v-if="showDetailsDialog(row)"
                                type="button"
                                size="sm"
                                variant="outline"
                                class="rounded-full max-md:h-11"
                                data-testid="board-details"
                                @click="emit('showDetails', row)"
                                >Details</Button
                            >
                            <Button
                                v-else
                                as-child
                                size="sm"
                                variant="outline"
                                class="rounded-full max-md:h-11"
                                data-testid="board-details"
                                ><Link :href="visitHref(row.visitNumber)"
                                    >Details</Link
                                ></Button
                            >
                            <WhatsAppLink
                                :can-whatsapp="row.canWhatsapp"
                                :route-key="row.visitNumber"
                                context="visit"
                                compact
                            />
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="min-h-11 min-w-11"
                                        :aria-label="`Actions for ${row.patientName}`"
                                        :data-row-menu="row.visitNumber"
                                    >
                                        <LoaderCircle
                                            v-if="busyKey === row.key"
                                            class="size-4 animate-spin"
                                        />
                                        <Ellipsis v-else class="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    class="w-48 rounded-xl border-border/70 p-1.5 shadow-xl shadow-black/5"
                                >
                                    <DropdownMenuItem
                                        as-child
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                    >
                                        <Link :href="visitHref(row.visitNumber)"
                                            >View Visit</Link
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="row.can.viewPatient"
                                        as-child
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                    >
                                        <Link
                                            :href="
                                                patientHref(row.patientNumber)
                                            "
                                            >View Patient</Link
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="row.triage && from === 'queue'"
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        data-testid="row-details-menu"
                                        @select="$emit('showDetails', row)"
                                    >
                                        Show details
                                    </DropdownMenuItem>
                                    <!-- TRI-1e: the patient's own doctor reads the triage record (view only). -->
                                    <DropdownMenuItem
                                        v-if="row.triageViewUrl"
                                        as-child
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                    >
                                        <Link
                                            :href="row.triageViewUrl"
                                            data-testid="view-triage-menu"
                                            >View triage</Link
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="row.can.update"
                                        as-child
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                    >
                                        <Link :href="editHref(row.visitNumber)"
                                            >Edit Visit</Link
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="
                                            branchId &&
                                            row.treatmentProgress?.canManage
                                        "
                                        class="min-h-11 rounded-lg px-2.5 text-[13px]"
                                        data-testid="treatment-progress-menu"
                                        @select="openTreatmentDialog(row.key)"
                                        >Treatment progress…</DropdownMenuItem
                                    >
                                    <DropdownMenuSeparator
                                        v-if="
                                            row.can.sendToWaiting ||
                                            row.can.call ||
                                            row.can.recall ||
                                            row.can.callTreatment ||
                                            row.can.openConsultation ||
                                            row.can.openDispensary ||
                                            row.can.cancel
                                        "
                                    />
                                    <DropdownMenuItem
                                        v-if="row.can.sendToWaiting"
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        @select="$emit('sendToWaiting', row)"
                                        >Send to Waiting</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="row.can.call"
                                        :disabled="row.callHold?.active"
                                        :title="
                                            row.callHold?.active
                                                ? `Not ready to call: ${row.callHold.reason}`
                                                : undefined
                                        "
                                        class="min-h-11 rounded-lg px-2.5 text-[13px]"
                                        @select="$emit('call', row)"
                                        >{{
                                            row.callHold?.active
                                                ? `Call In — ${row.callHold.reason}`
                                                : 'Call In'
                                        }}</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="
                                            row.can.call &&
                                            row.callHold?.active &&
                                            row.callHold.canOverride
                                        "
                                        class="min-h-11 whitespace-normal"
                                        @select="$emit('call', row)"
                                        >Override flag and
                                        call</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="row.can.recall"
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        @select="$emit('recall', row)"
                                        >Call again</DropdownMenuItem
                                    >
                                    <!-- prettier-ignore -->
                                    <DropdownMenuItem
                                        v-if="row.can.callTreatment"
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        @select="$emit('callTreatment', row)"
                                        >Call to treatment room</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="row.can.openConsultation"
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        @select="$emit('openConsultation', row)"
                                        >Open Consultation</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="row.can.callDispensary"
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        data-action="call-dispensary"
                                        @select="$emit('callDispensary', row)"
                                        >Call to Dispensary</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="row.can.dispense"
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        data-action="dispense"
                                        @select="$emit('dispense', row)"
                                        >Dispense</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="
                                            row.can.openDispensary &&
                                            row.dispensaryUrl
                                        "
                                        as-child
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                    >
                                        <Link :href="row.dispensaryUrl"
                                            >Open Dispensary</Link
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="row.can.cancel"
                                        variant="destructive"
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        @select="$emit('cancel', row)"
                                        >Cancel Visit</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        v-if="row.historyUrl"
                                        as-child
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                    >
                                        <Link :href="row.historyUrl"
                                            >Invoices</Link
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="
                                            row.can.openBilling &&
                                            row.billingUrl
                                        "
                                        as-child
                                        class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                    >
                                        <Link :href="row.billingUrl"
                                            >Open Billing</Link
                                        >
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </td>
                </tr>
                <tr
                    v-if="isExpanded(row)"
                    class="border-b border-border/60 bg-card-quiet"
                    :data-expanded-for="row.visitNumber"
                >
                    <td colspan="9" class="px-5 py-4">
                        <div
                            :id="`details-${row.key}`"
                            class="grid gap-x-8 gap-y-4 text-[13px] md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]"
                        >
                            <dl
                                class="grid grid-cols-[8.5rem_minmax(0,1fr)] gap-x-3 gap-y-2"
                            >
                                <template v-if="row.triage?.triaged">
                                    <dt class="text-muted-foreground">
                                        Triage
                                    </dt>
                                    <dd>
                                        {{ triageLabel(row.triage.zone) }}
                                        <template v-if="row.visitNotes">
                                            · {{ row.visitNotes }}</template
                                        >
                                        <template v-if="triagedAt(row)">
                                            · {{ triagedAt(row) }}</template
                                        >
                                    </dd>
                                </template>
                                <dt class="text-muted-foreground">Who pays</dt>
                                <dd>
                                    {{ row.coverageLabel }}
                                    <template
                                        v-if="row.details?.memberReference"
                                    >
                                        ·
                                        {{
                                            row.details.memberReference
                                        }}</template
                                    >
                                    <span
                                        v-if="row.panelNote"
                                        class="block text-muted-foreground"
                                        >{{ row.panelNote }}</span
                                    >
                                </dd>
                                <template
                                    v-if="
                                        typeof row.waitingMinutes === 'number'
                                    "
                                >
                                    <dt class="text-muted-foreground">
                                        Waiting
                                    </dt>
                                    <dd>
                                        {{
                                            formatElapsedMinutes(
                                                row.waitingMinutes,
                                            )
                                        }}
                                    </dd>
                                </template>
                                <dt class="text-muted-foreground">
                                    Doctor and room
                                </dt>
                                <dd>
                                    {{ doctorDisplayName(row.doctorName) }}
                                    <template v-if="row.callRoom">
                                        · {{ row.callRoom }}</template
                                    >
                                </dd>
                                <dt class="text-muted-foreground">Reason</dt>
                                <dd>
                                    {{ row.visitNotes ?? 'No reason recorded' }}
                                </dd>
                                <dt class="text-muted-foreground">Phone</dt>
                                <dd class="tabular-nums">
                                    {{ row.details?.phone ?? 'Not recorded' }}
                                </dd>
                            </dl>
                            <div class="flex flex-col gap-3">
                                <div v-if="row.details?.timeline?.length">
                                    <div
                                        class="mb-1.5 text-[12px] font-semibold text-muted-foreground"
                                    >
                                        Today
                                    </div>
                                    <ol class="flex flex-col gap-1">
                                        <li
                                            v-for="step in row.details.timeline"
                                            :key="step.at + step.what"
                                            class="flex gap-3"
                                        >
                                            <span
                                                class="w-11 shrink-0 text-muted-foreground tabular-nums"
                                                >{{ step.at }}</span
                                            >
                                            <span>{{ step.what }}</span>
                                        </li>
                                    </ol>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <Button
                                        as-child
                                        size="sm"
                                        variant="outline"
                                        class="rounded-full"
                                    >
                                        <Link :href="visitHref(row.visitNumber)"
                                            >Visit details</Link
                                        >
                                    </Button>
                                    <Button
                                        v-if="row.triageViewUrl"
                                        as-child
                                        size="sm"
                                        variant="outline"
                                        class="rounded-full"
                                    >
                                        <Link :href="row.triageViewUrl"
                                            >Triage</Link
                                        >
                                    </Button>
                                    <Button
                                        v-if="row.can.update"
                                        as-child
                                        size="sm"
                                        variant="outline"
                                        class="rounded-full"
                                    >
                                        <Link :href="editHref(row.visitNumber)"
                                            >Edit visit</Link
                                        >
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            </tbody>
            <tbody v-if="!rows.length">
                <tr class="board-empty-row">
                    <td
                        colspan="9"
                        class="px-4 py-12 text-center text-sm text-muted-foreground"
                    >
                        {{
                            emptyMessage ??
                            'No patients match. Clear the search, or try another tab.'
                        }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
@media (width < 768px) {
    .patient-board table,
    .patient-board tbody {
        display: block;
    }
    .patient-board thead {
        display: none;
    }
    /* Rows are separated by dividers inside the list surface: no card inside the card. */
    .patient-board tbody > tr {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        border: 0;
        border-bottom: 1px solid var(--border);
        border-radius: 0;
        padding: 12px 8px;
    }
    .patient-board tbody > tr:last-child {
        border-bottom: 0;
    }
    /* The empty message sits on the board's own surface: no card inside the card. */
    .patient-board tbody > tr.board-empty-row {
        display: block;
        margin-bottom: 0;
        border: 0;
        padding: 0;
    }
    .patient-board td {
        display: block;
        min-width: 0;
        padding: 6px;
    }
    .patient-board td::before {
        content: attr(data-label);
        display: block;
        color: var(--muted-foreground);
        font-size: 11px;
    }
    .patient-board td[data-label='Patient'],
    .patient-board td[data-label='Visit notes'],
    .patient-board td[data-label='Payment'] {
        grid-column: 1 / -1;
    }
    /* CL3 (Daniel, 390): a short card of about four lines. Arrival and visit notes stay in Details; the
       self-explanatory cells drop their small labels, and the actions take the full width. */
    .patient-board td[data-label='Arrived'],
    .patient-board td[data-label='Visit notes'] {
        display: none;
    }
    .patient-board td[data-label='Patient']::before,
    .patient-board td[data-label='Queue']::before,
    .patient-board td[data-label='Duration']::before,
    .patient-board td[data-label='Status']::before,
    .patient-board td[data-label='Doctor']::before,
    .patient-board td[data-label='Payment']::before,
    .patient-board td[data-label='Actions']::before {
        display: none;
    }
    .patient-board td[data-label='Actions'] {
        grid-column: 1 / -1;
    }
    /* Q-2: a row with treatment progress gives its Status cell the full card width. */
    .patient-board td[data-label='Status'][data-treatment-row] {
        grid-column: 1 / -1;
    }
}
</style>
