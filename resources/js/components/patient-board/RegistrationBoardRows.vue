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
import { waitingTone, waitingToneDescription } from '@/lib/waiting-time';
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
// The status word already says Waiting, so the wait chip beside it shows only the time ("1 hr 14 min").
const durationChip = (row: PatientBoardRow) =>
    row.statusLabel === 'Waiting'
        ? row.durationLabel.replace(/^Waiting\s+/, '')
        : row.durationLabel;
// Sentence case for the row word (the tab names are for the owner to decide).
const statusWord = (row: PatientBoardRow) =>
    row.statusLabel === 'Serving Now' ? 'Serving now' : row.statusLabel;
// Q-1: the time at this step turns amber, then red, past the fixed limits.
const rowWaitingTone = (row: PatientBoardRow) =>
    waitingTone(row.waitingMinutes);
const timeClass = (row: PatientBoardRow) =>
    ({
        normal: 'text-foreground/80',
        amber: 'text-amber-700 dark:text-amber-300',
        red: 'text-destructive',
    })[rowWaitingTone(row)];
const stepTime = (row: PatientBoardRow) =>
    row.completedAt
        ? `Done ${row.completedAt.split(', ').pop()}`
        : durationChip(row);
type TriageZone = 'red' | 'yellow' | 'green';
const triageDotClass = (zone: TriageZone) =>
    ({ red: 'bg-destructive', yellow: 'bg-warning', green: 'bg-success' })[
        zone
    ];
</script>

<template>
    <div
        class="registration-board overflow-x-auto"
        data-testid="registration-board"
    >
        <!-- Clinic operation build (owner, 19-20 Dec 2026, from the prototype): one quiet row per visit; the row opens the
             visit pop-up (VisitRowDialog) with the details and every action. WhatsApp sits at the row end. -->
        <table
            class="w-full table-fixed text-left text-[13px] leading-5 md:min-w-[860px]"
        >
            <thead class="border-b text-xs font-medium text-muted-foreground">
                <tr>
                    <th class="w-[88px] px-3 py-2.5">No.</th>
                    <th class="w-[25%] px-3 py-2.5">Patient</th>
                    <th class="w-[13%] px-3 py-2.5">Coverage</th>
                    <th class="w-[17%] px-3 py-2.5">Doctor</th>
                    <th class="w-[20%] px-3 py-2.5">Status</th>
                    <th class="px-3 py-2.5">Time at this step</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in rows"
                    :key="row.key"
                    role="button"
                    tabindex="0"
                    class="cursor-pointer border-b border-border/60 transition-colors last:border-0 hover:bg-muted/30 focus-visible:bg-muted/40 focus-visible:outline-none"
                    :data-history-url="row.historyUrl ?? undefined"
                    :data-visit="row.visitNumber"
                    @click="openRow($event, row)"
                    @keydown.enter.prevent="openRow($event, row)"
                >
                    <td
                        class="px-3 py-2.5 align-middle font-semibold whitespace-nowrap tabular-nums"
                        data-label="No."
                    >
                        <span class="inline-flex items-center gap-1.5"
                            ><span
                                aria-hidden="true"
                                class="size-2 shrink-0 rounded-full"
                                :class="
                                    row.triage?.zone
                                        ? triageDotClass(row.triage.zone)
                                        : 'bg-muted-foreground/25'
                                "
                            />{{ row.queueNumber ?? '—' }}</span
                        >
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Patient">
                        <div class="truncate font-medium text-foreground">
                            {{ row.patientName }}
                        </div>
                        <div
                            class="truncate text-[12px] text-muted-foreground tabular-nums"
                        >
                            {{ row.patientNumber }} · arrived
                            {{ row.arrivedTime }}
                        </div>
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Payment">
                        <span
                            class="inline-block max-w-full truncate rounded-full px-2 py-0.5 text-xs font-semibold"
                            :class="
                                row.coverageLabel === 'Self-pay'
                                    ? 'bg-muted text-foreground/80'
                                    : 'bg-amber-100 text-amber-900 dark:bg-amber-950/70 dark:text-amber-200'
                            "
                            :title="row.panelNote ?? row.coverageLabel"
                            >{{ row.coverageLabel }}</span
                        >
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Doctor">
                        <span class="line-clamp-2 break-words">{{
                            doctorDisplayName(row.doctorName)
                        }}</span>
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Status">
                        <div class="flex flex-wrap items-center gap-1">
                            <span
                                class="inline-flex rounded-full bg-muted px-2 py-0.5 text-xs font-semibold"
                                :class="statusClass(row.statusTone)"
                                >{{ statusWord(row) }}</span
                            >
                            <span
                                v-if="row.priority === 'urgent'"
                                class="inline-flex rounded-full bg-destructive/10 px-2 py-0.5 text-xs font-semibold text-destructive"
                                >Urgent</span
                            >
                            <span
                                v-if="row.carryOver"
                                class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300"
                                data-testid="board-carry-over"
                                title="Registered on an earlier day and not finished yet"
                                >Carry-over</span
                            >
                            <span
                                v-if="row.callHold?.active"
                                class="inline-flex rounded-full bg-destructive/10 px-2 py-0.5 text-xs font-semibold text-destructive"
                                >Not ready to call</span
                            >
                            <span
                                v-if="row.returnedFromDispensary"
                                class="inline-flex rounded-full bg-muted px-2 py-0.5 text-xs"
                                >Returned</span
                            >
                        </div>
                    </td>
                    <td class="px-3 py-2.5 align-middle" data-label="Actions">
                        <div
                            class="flex min-h-9 items-center justify-between gap-2"
                        >
                            <span
                                class="text-[13px] font-semibold tabular-nums"
                                :class="timeClass(row)"
                                :data-waiting-tone="rowWaitingTone(row)"
                                >{{ stepTime(row)
                                }}<span
                                    v-if="rowWaitingTone(row) !== 'normal'"
                                    class="sr-only"
                                >
                                    ({{
                                        waitingToneDescription(
                                            rowWaitingTone(row),
                                        )
                                    }})</span
                                ></span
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
                        </div>
                    </td>
                </tr>
                <tr v-if="!rows.length" class="board-empty-row">
                    <td
                        colspan="6"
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
/* Phones: each visit is one block inside the board's surface, no card inside the card. */
@media (width < 768px) {
    .registration-board table,
    .registration-board tbody {
        display: block;
    }
    .registration-board thead {
        display: none;
    }
    .registration-board tbody > tr {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        border: 0;
        border-bottom: 1px solid var(--border);
        padding: 8px 4px;
    }
    .registration-board tbody > tr.board-details-row,
    .registration-board tbody > tr.board-empty-row {
        display: block;
    }
    .registration-board td {
        display: block;
        min-width: 0;
        padding: 4px 6px;
    }
    .registration-board td[data-label='No.'] {
        grid-column: 1;
    }
    .registration-board td[data-label='Patient'],
    .registration-board td[data-label='Status'],
    .registration-board td[data-label='Doctor'],
    .registration-board td[data-label='Payment'],
    .registration-board td[data-label='Actions'] {
        grid-column: 1 / -1;
    }
    .registration-board td[data-label='Actions'] > div {
        justify-content: flex-start;
    }
}
</style>
