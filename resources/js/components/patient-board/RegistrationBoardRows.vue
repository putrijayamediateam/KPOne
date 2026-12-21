<script setup lang="ts">
// CL3 (Clean Look stage 3, owner 28 Nov 2026): the Registration board laid out like the demo. Clinic operation build
// (owner, 19-20 Dec 2026, from the prototype): the row shows No., Patient, Coverage, Doctor, Status and the time at this
// step, with WhatsApp at its end; a click opens the visit pop-up (VisitRowDialog) holding the details, the not-ready flag
// and every action the row and its menu offered. Every action calls the same route through the same event as before; the
// Queue board keeps its own table in PatientBoard.vue.
import { router } from '@inertiajs/vue3';
import { LoaderCircle } from '@lucide/vue';
import { ref } from 'vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import VisitRowDialog from '@/components/patient-board/VisitRowDialog.vue';
import type {
    RowEvent,
    RowMainAction,
} from '@/components/patient-board/VisitRowDialog.vue';
import { doctorDisplayName } from '@/lib/presentation';
import type { PatientBoardRow } from '@/types';

const props = defineProps<{
    rows: PatientBoardRow[];
    branchId?: number;
    from?: 'registration' | 'queue';
    busyKey?: string | null;
    emptyMessage?: string;
    // The Dispensing and Awaiting billing tabs: a row opens its work page straight away (DSP-PAY-1), as in the prototype.
    directWork?: boolean;
}>();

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
}>();

const visitHref = (number: string) => `/visits/${encodeURIComponent(number)}`;

// CL3: the row's one main step, in the order of the visit's journey; it is the pop-up's main button.
const mainAction = (row: PatientBoardRow): RowMainAction => {
    if (row.can.sendToWaiting) {
        return {
            kind: 'emit',
            label: 'Send to waiting',
            event: 'sendToWaiting',
        };
    }

    // Owner, 20 Dec 2026: a waiting consultation with no triage yet goes to Triage first.
    if (row.triageUrl) {
        return { kind: 'link', label: 'Record triage', href: row.triageUrl };
    }

    if (row.can.call) {
        return {
            kind: 'emit',
            // The assigned doctor's room today (the room Call In itself resolves), when there is one.
            label: row.callRoom ? `Call in to ${row.callRoom}` : 'Call in',
            event: 'call',
            disabled: !!row.callHold?.active,
            title: row.callHold?.active
                ? `Not ready to call: ${row.callHold.reason}`
                : undefined,
        };
    }

    if (row.can.openConsultation) {
        return {
            kind: 'emit',
            label: 'Open consultation',
            event: 'openConsultation',
        };
    }

    if (row.can.callDispensary) {
        return {
            kind: 'emit',
            label: 'Call to dispensary',
            event: 'callDispensary',
        };
    }

    if (row.can.dispense) {
        return { kind: 'emit', label: 'Dispense', event: 'dispense' };
    }

    if (row.can.openDispensary && row.dispensaryUrl) {
        return {
            kind: 'link',
            label: 'Open dispensary',
            href: row.dispensaryUrl,
        };
    }

    if (row.can.openBilling && row.billingUrl) {
        // Owner, 21 Dec 2026 (card A): an open visit's billing link opens the pay pop-up over the board.
        return {
            kind: 'link',
            label: row.awaitingBilling ? 'Take payment' : 'Open billing',
            href: row.billingUrl,
        };
    }

    return {
        kind: 'link',
        label: 'Open visit',
        href: visitHref(row.visitNumber),
    };
};
// DSP-PAY-1 (owner, 14 Dec 2026): a Dispensing row opens its dispensary page and an Awaiting billing row
// opens the payment page, the same links the row's own buttons already offer. (Kept beside the click handler
// in both board tables, so the page render tests need no new import.)
const rowWork = (row: PatientBoardRow): string | null =>
    (row.can.openDispensary && row.dispensaryUrl) ||
    (row.awaitingBilling && row.billingUrl) ||
    null;
// The row opens the visit pop-up; on the Dispensing and Awaiting billing tabs it opens the row's work page.
const dialogOpen = ref(false);
const dialogRow = ref<PatientBoardRow | null>(null);
const openRow = (event: Event, row: PatientBoardRow) => {
    const target = event.target as HTMLElement | null;

    if (target?.closest('a, button')) {
        return;
    }

    const work = props.directWork ? rowWork(row) : null;

    if (work) {
        router.visit(work);

        return;
    }

    dialogRow.value = row;
    dialogOpen.value = true;
};
const onDialogAction = (event: RowEvent) => {
    const row = dialogRow.value;

    if (!row) {
        return;
    }

    switch (event) {
        case 'sendToWaiting':
            emit('sendToWaiting', row);
            break;
        case 'call':
            emit('call', row);
            break;
        case 'recall':
            emit('recall', row);
            break;
        case 'callTreatment':
            emit('callTreatment', row);
            break;
        case 'openConsultation':
            emit('openConsultation', row);
            break;
        case 'callDispensary':
            emit('callDispensary', row);
            break;
        case 'dispense':
            emit('dispense', row);
            break;
        case 'cancel':
            emit('cancel', row);
            break;
    }
};

// Rebuilt 21 Dec 2026 (owner: "same as the prototype, font to button"): the prototype's chip colours, each with a dark
// variant (DARK-2). Unknown words fall back to the Completed grey.
const STATUS_CHIP: Record<string, string> = {
    Triage: 'bg-[#fff1e0] text-[#8a4a00] dark:bg-amber-500/15 dark:text-amber-300',
    Waiting:
        'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/15 dark:text-blue-300',
    Registered:
        'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/15 dark:text-blue-300',
    'Serving Now':
        'bg-[#e3f4e8] text-[#1d6b34] dark:bg-green-500/15 dark:text-green-300',
    'Treatment room':
        'bg-[#dff4f4] text-[#0f5f61] dark:bg-teal-500/15 dark:text-teal-300',
    Dispensing:
        'bg-[#efe8fb] text-[#4b2a8a] dark:bg-violet-500/15 dark:text-violet-300',
    Pending:
        'bg-[#efe8fb] text-[#4b2a8a] dark:bg-violet-500/15 dark:text-violet-300',
    "Waiting for doctor's check":
        'bg-[#efe8fb] text-[#4b2a8a] dark:bg-violet-500/15 dark:text-violet-300',
    'Awaiting billing':
        'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300',
    'On Hold':
        'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300',
    Completed:
        'bg-[#ececf0] text-[#48484a] dark:bg-white/10 dark:text-zinc-300',
};
const statusChip = (row: PatientBoardRow) =>
    STATUS_CHIP[row.statusLabel] ??
    'bg-[#ececf0] text-[#6e6e73] dark:bg-white/10 dark:text-zinc-400';
const coverageChip = (row: PatientBoardRow) =>
    row.coverageLabel === 'Self-pay' || row.coverageLabel === 'OTC'
        ? 'bg-[#ececf0] text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300'
        : 'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300';
// "N min here" (prototype); past an hour it reads "1 hr 5 min" so it fits the column.
const minutesHere = (minutes: number) =>
    minutes >= 60
        ? `${Math.floor(minutes / 60)} hr ${minutes % 60} min`
        : `${minutes} min here`;
const ended = (row: PatientBoardRow) =>
    row.statusTone === 'cancelled' || row.statusTone === 'removed';
const stepTime = (row: PatientBoardRow) => {
    if (row.completedAt) {
        return `Done ${row.completedAt.split(', ').pop()}`;
    }

    if (ended(row) || row.statusTone === 'held') {
        return '';
    }

    if (row.stepMinutes !== undefined) {
        return row.stepMinutes === null ? '' : minutesHere(row.stepMinutes);
    }

    return row.durationLabel === '—' ? '' : row.durationLabel;
};
// Prototype: red past 20 minutes at an open step.
const late = (row: PatientBoardRow) =>
    !row.completedAt &&
    !ended(row) &&
    (row.stepMinutes ?? row.waitingMinutes ?? 0) > 20;
type TriageZone = 'red' | 'yellow' | 'green';
const zoneDot = (zone?: TriageZone | null) =>
    zone
        ? {
              red: 'bg-[#c7141f]',
              yellow: 'bg-[#ffb020] dark:bg-amber-400',
              green: 'bg-[#34c759]',
          }[zone]
        : 'bg-[#d1d1d6] dark:bg-white/20';
const subLine = (row: PatientBoardRow) =>
    [row.patientNumber, row.patientAgeSex, row.visitNotes]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <div
        class="registration-board overflow-x-auto"
        data-testid="registration-board"
    >
        <!-- Rebuilt 21 Dec 2026 from the prototype: a six-column grid, header 12px grey, rows with a hairline top border;
             the row opens the visit pop-up (VisitRowDialog). WhatsApp sits at the row end. -->
        <div role="table" aria-label="Patients" class="min-w-[760px]">
            <div
                role="row"
                class="board-grid px-2.5 py-2 text-xs font-semibold text-[#6e6e73] dark:text-zinc-400"
            >
                <span role="columnheader">No.</span>
                <span role="columnheader">Patient</span>
                <span role="columnheader">Coverage</span>
                <span role="columnheader">Doctor</span>
                <span role="columnheader">Status</span>
                <span role="columnheader">Time at this step</span>
            </div>
            <div
                v-for="row in rows"
                :key="row.key"
                role="row"
                tabindex="0"
                class="board-grid cursor-pointer items-center border-t border-black/[0.07] p-2.5 text-left transition-colors hover:bg-black/[0.035] focus-visible:bg-black/[0.05] focus-visible:outline-none dark:border-white/10 dark:hover:bg-white/5"
                :data-history-url="row.historyUrl ?? undefined"
                :data-visit="row.visitNumber"
                @click="openRow($event, row)"
                @keydown.enter.prevent="openRow($event, row)"
            >
                <span
                    role="cell"
                    data-label="No."
                    class="flex items-center gap-1.5 text-[15px] font-extrabold whitespace-nowrap tabular-nums"
                    ><span
                        aria-hidden="true"
                        class="size-2 shrink-0 rounded-full"
                        :class="zoneDot(row.triage?.zone)"
                    />{{ row.queueNumber ?? '—' }}</span
                >
                <span role="cell" data-label="Patient" class="min-w-0">
                    <span class="block truncate font-semibold">{{
                        row.patientName
                    }}</span>
                    <span
                        class="block truncate text-xs text-[#6e6e73] dark:text-zinc-400"
                        >{{ subLine(row) }}</span
                    >
                </span>
                <span role="cell" data-label="Payment" class="min-w-0">
                    <span
                        class="inline-block max-w-full truncate rounded-full px-2 py-0.5 text-xs font-semibold"
                        :class="coverageChip(row)"
                        :title="row.panelNote ?? row.coverageLabel"
                        >{{ row.coverageLabel }}</span
                    >
                </span>
                <span
                    role="cell"
                    data-label="Doctor"
                    class="line-clamp-2 min-w-0 text-[13px]"
                    >{{ doctorDisplayName(row.doctorName) }}</span
                >
                <span
                    role="cell"
                    data-label="Status"
                    class="flex flex-wrap gap-1"
                >
                    <span
                        class="rounded-full px-[9px] py-0.5 text-xs font-bold"
                        :class="statusChip(row)"
                        >{{ row.statusLabel }}</span
                    >
                    <span
                        v-if="row.callHold?.active"
                        class="rounded-full bg-[#fde7e9] px-2 py-0.5 text-[11px] font-bold text-[#a3121c] dark:bg-red-500/15 dark:text-red-300"
                        :title="`Not ready to call: ${row.callHold.reason}`"
                        >Not ready</span
                    >
                    <span
                        v-if="row.priority === 'urgent'"
                        class="rounded-full bg-[#c7141f] px-2 py-0.5 text-[11px] font-bold text-white"
                        >Urgent</span
                    >
                    <span
                        v-if="row.carryOver"
                        class="rounded-full bg-[#fff4dc] px-2 py-0.5 text-[11px] font-bold text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300"
                        data-testid="board-carry-over"
                        title="Registered on an earlier day and not finished yet"
                        >Carry-over</span
                    >
                    <span
                        v-if="row.returnedFromDispensary"
                        class="rounded-full bg-[#ececf0] px-2 py-0.5 text-[11px] font-bold text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300"
                        >Returned</span
                    >
                </span>
                <span
                    role="cell"
                    data-label="Actions"
                    class="flex items-center justify-between gap-1.5"
                >
                    <span
                        class="text-[13px] font-bold whitespace-nowrap tabular-nums"
                        :class="
                            late(row)
                                ? 'text-[#c7141f] dark:text-red-400'
                                : 'text-[#3a3a3c] dark:text-zinc-300'
                        "
                        :data-late="late(row) ? 'true' : undefined"
                        >{{ stepTime(row) }}</span
                    >
                    <span class="inline-flex items-center gap-1">
                        <LoaderCircle
                            v-if="busyKey === row.key"
                            class="size-4 animate-spin text-muted-foreground"
                        />
                        <WhatsAppLink
                            :can-whatsapp="row.canWhatsapp"
                            :route-key="row.visitNumber"
                            context="visit"
                            compact
                        />
                    </span>
                </span>
            </div>
            <div
                v-if="!rows.length"
                class="board-empty-row border-t border-black/[0.07] p-7 text-center text-[#6e6e73] dark:border-white/10 dark:text-zinc-400"
            >
                {{
                    emptyMessage ??
                    'No patients match. Clear the search, or try another tab.'
                }}
            </div>
        </div>
        <VisitRowDialog
            v-model:open="dialogOpen"
            :row="dialogRow"
            :main="dialogRow ? mainAction(dialogRow) : null"
            :branch-id="branchId"
            :from="from"
            :busy="!!dialogRow && busyKey === dialogRow.key"
            :view-only="from === 'queue' && dialogRow?.statusTone === 'removed'"
            @action="onDialogAction"
            @readiness-changed="$emit('readinessChanged')"
        />
    </div>
</template>

<style scoped>
.board-grid {
    display: grid;
    grid-template-columns:
        64px minmax(0, 2fr) minmax(0, 1.1fr) minmax(0, 1.1fr)
        minmax(0, 1.3fr) minmax(0, 1fr);
    gap: 8px;
}
</style>
