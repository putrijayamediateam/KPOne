<script setup lang="ts">
// CL3 (Clean Look stage 3, owner 28 Nov 2026): the Registration board laid out like the demo. Clinic operation build
// (owner, 19-20 Dec 2026, from the prototype): the row shows No., Patient, Coverage, Doctor, Status and the time at this
// step, with WhatsApp at its end; a click opens the visit pop-up (VisitRowDialog) holding the details, the not-ready flag
// and every action the row and its menu offered. Every action calls the same route through the same event as before; the
// Queue board keeps its own table in PatientBoard.vue.
import { router } from '@inertiajs/vue3';
import { LoaderCircle } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import VisitRowDialog from '@/components/patient-board/VisitRowDialog.vue';
import type {
    RowEvent,
    RowMainAction,
} from '@/components/patient-board/VisitRowDialog.vue';
import { doctorDisplayName } from '@/lib/presentation';
import type { PatientBoardRow } from '@/types';
import { statusChip } from './boardChips';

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
    visitSaved: [];
}>();

// CL3: the row's one main step, in the order of the visit's journey; it is the pop-up's main button.
const mainAction = (row: PatientBoardRow): RowMainAction | null => {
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

    // Rebuild page 3 (owner, 22 Dec 2026): as in the prototype, no next step for this person leaves only Close
    // (Visit details stays an icon).
    return null;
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
// A change saved in the pop-up reloads the board; the open pop-up follows its row.
watch(
    () => props.rows,
    (rows) => {
        const open = dialogRow.value;

        if (open) {
            dialogRow.value =
                rows.find((row) => row.visitNumber === open.visitNumber) ??
                open;
        }
    },
);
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

const coverageChip = (row: PatientBoardRow) =>
    row.coverageLabel === 'Self-pay' || row.coverageLabel === 'OTC'
        ? 'bg-[#ececf0] text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300'
        : 'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300';
// "N min here" (prototype); past an hour it reads "1 hr 5 min" so it fits the column.
// Rebuild page 8: the Consultation queue's Duration column reads "33 min" (no "here"), never red.
const minutesHere = (minutes: number) =>
    minutes >= 60
        ? `${Math.floor(minutes / 60)} hr ${minutes % 60} min`
        : props.from === 'queue'
          ? `${minutes} min`
          : `${minutes} min here`;
const onQueue = () => props.from === 'queue';
const doctorCell = (row: PatientBoardRow) =>
    [doctorDisplayName(row.doctorName), onQueue() ? row.doctorRoom : null]
        .filter(Boolean)
        .join(' · ');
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
    !onQueue() &&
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
// Owner pick C (24 Dec 2026): open rows from earlier days sit in their own group under today's rows,
// headed "From earlier days (N)", each with its date beside the name (replaces the Carry-over chip).
const todayRows = computed(() => props.rows.filter((row) => !row.carryOver));
const earlierRows = computed(() => props.rows.filter((row) => row.carryOver));
const orderedRows = computed(() => [...todayRows.value, ...earlierRows.value]);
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
                <span role="columnheader">{{
                    onQueue() ? 'Payment' : 'Coverage'
                }}</span>
                <span role="columnheader">{{
                    onQueue() ? 'Doctor and room' : 'Doctor'
                }}</span>
                <span role="columnheader">Status</span>
                <span role="columnheader">{{
                    onQueue() ? 'Duration' : 'Time at this step'
                }}</span>
            </div>
            <template v-for="row in orderedRows" :key="row.key">
                <div
                    v-if="row === earlierRows[0]"
                    role="row"
                    class="flex items-center gap-2 border-t border-black/[0.07] bg-[#f5f5f7] px-2.5 py-2 text-xs font-semibold text-[#6e6e73] dark:border-white/10 dark:bg-white/5 dark:text-zinc-400"
                    data-testid="board-earlier-days"
                >
                    <span role="cell"
                        >From earlier days ({{ earlierRows.length }})</span
                    >
                </div>
                <div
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
                        <span class="flex min-w-0 items-baseline gap-1.5"
                            ><span class="truncate font-semibold">{{
                                row.patientName
                            }}</span
                            ><span
                                v-if="row.carryOver"
                                class="shrink-0 rounded-full bg-[#fff4dc] px-2 py-0.5 text-xs font-semibold text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300"
                                data-testid="board-carry-over"
                                title="Registered on an earlier day and not finished yet"
                                >{{ row.arrivedDate }}</span
                            ></span
                        >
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
                        >{{ doctorCell(row) }}</span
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
            </template>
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
            @saved="$emit('visitSaved')"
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
