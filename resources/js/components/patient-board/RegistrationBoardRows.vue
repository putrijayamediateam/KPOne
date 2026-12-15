<script setup lang="ts">
// CL3 (Clean Look stage 3, owner 28 Nov 2026): the Registration board laid out like the demo. One row per visit with No.,
// Patient, Status, Doctor and Payment, the row's one main action and the same row menu as the patient board, and the
// details under the row behind its chevron. Every action calls the same route through the same event as before; the
// Queue board keeps its own table in PatientBoard.vue.
import { Link, router } from '@inertiajs/vue3';
import { ChevronRight, Ellipsis, LoaderCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import CallReadinessActions from '@/components/queue/CallReadinessActions.vue';
import { Button } from '@/components/ui/button';
import { DisclosureText } from '@/components/ui/disclosure';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import SlideToggle from '@/components/ui/slide/SlideToggle.vue';
import { doctorDisplayName } from '@/lib/presentation';
import { waitingTone, waitingToneDescription } from '@/lib/waiting-time';
import type { WaitingTone } from '@/lib/waiting-time';
import type { PatientBoardRow } from '@/types';

const props = defineProps<{
    rows: PatientBoardRow[];
    branchId?: number;
    from?: 'registration' | 'queue';
    busyKey?: string | null;
    emptyMessage?: string;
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

// CL3: rows whose details are open under them (Registration layout only).
const openRows = ref<Record<string, boolean>>({});
const toggleRow = (key: string) => {
    openRows.value = { ...openRows.value, [key]: !openRows.value[key] };
};

// CL3: the one main action on a Registration row. It is the first action the row menu already offers, in the order of
// the visit's journey, and calls the same route through the same event or link; every other action stays in the menu.
type MainAction =
    | {
          kind: 'emit';
          label: string;
          event:
              | 'sendToWaiting'
              | 'call'
              | 'openConsultation'
              | 'callDispensary'
              | 'dispense';
          disabled?: boolean;
          title?: string;
      }
    | { kind: 'link'; label: string; href: string };
const mainAction = (row: PatientBoardRow): MainAction => {
    if (row.can.sendToWaiting) {
        return {
            kind: 'emit',
            label: 'Send to waiting',
            event: 'sendToWaiting',
        };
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
        return { kind: 'link', label: 'Open billing', href: row.billingUrl };
    }

    return {
        kind: 'link',
        label: 'Open visit',
        href: visitHref(row.visitNumber),
    };
};
// Owner, 4 Dec 2026 (page review): the row menu never repeats the row's main button (same action, same link).
const sameAsMain = (row: PatientBoardRow, key: string): boolean => {
    const action = mainAction(row);

    if (action.kind === 'emit') {
        return action.event === key;
    }

    return (
        {
            'Open dispensary': 'openDispensary',
            'Open billing': 'openBilling',
        }[action.label] === key
    );
};
const menuActions = (row: PatientBoardRow): boolean =>
    (row.can.sendToWaiting && !sameAsMain(row, 'sendToWaiting')) ||
    (row.can.call && !sameAsMain(row, 'call')) ||
    (!!row.can.call && !!row.callHold?.active && !!row.callHold.canOverride) ||
    !!row.can.recall ||
    !!row.can.callTreatment ||
    (row.can.openConsultation && !sameAsMain(row, 'openConsultation')) ||
    (row.can.callDispensary && !sameAsMain(row, 'callDispensary')) ||
    (row.can.dispense && !sameAsMain(row, 'dispense')) ||
    (!!row.can.openDispensary &&
        !!row.dispensaryUrl &&
        !sameAsMain(row, 'openDispensary')) ||
    !!row.can.cancel;
// The journey's next step is the filled button; opening a page is outline.
// A next step (Send to waiting, Call in, Open billing), as opposed to opening a page.
const isNextStep = (row: PatientBoardRow) => {
    const action = mainAction(row);

    return action.kind === 'emit'
        ? action.event === 'sendToWaiting' || action.event === 'call'
        : action.label === 'Open billing';
};
// CL3 follow-up (Daniel, 28 Nov): only one row with a next step is the filled button, so a long list of Registered rows
// does not turn into a column of filled buttons. It is the patient who arrived first (the next one to send), whatever the
// list order; the other rows keep the same action, outlined. Arrival is the visit's registration date and time.
const arrivalOf = (row: PatientBoardRow) => {
    const visit = row.source as
        { registeredAtDate?: string; registeredAt?: string } | undefined;

    return visit?.registeredAtDate && visit.registeredAt
        ? `${visit.registeredAtDate} ${visit.registeredAt.padStart(5, '0')}`
        : null;
};
const nextStepKey = computed(() => {
    const candidates = props.rows.filter((row) => isNextStep(row));
    let chosen: PatientBoardRow | null = null;

    for (const row of candidates) {
        const arrival = arrivalOf(row);
        const best = chosen ? arrivalOf(chosen) : null;

        // Earliest arrival wins; on a tie or a missing time, the later row in the list (the board lists newest first).
        if (
            !chosen ||
            (arrival !== null && (best === null || arrival <= best))
        ) {
            chosen = row;
        }
    }

    return chosen?.key ?? null;
});
const mainIsPrimary = (row: PatientBoardRow) => row.key === nextStepKey.value;
const runMain = (row: PatientBoardRow) => {
    const action = mainAction(row);

    if (action.kind !== 'emit' || action.disabled) {
        return;
    }

    switch (action.event) {
        case 'sendToWaiting':
            emit('sendToWaiting', row);
            break;
        case 'call':
            emit('call', row);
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
    }
};
const mainHref = (row: PatientBoardRow) => {
    const action = mainAction(row);

    return action.kind === 'link' ? action.href : undefined;
};
const mainDisabled = (row: PatientBoardRow) => {
    const action = mainAction(row);

    return action.kind === 'emit' && !!action.disabled;
};
const mainTitle = (row: PatientBoardRow) => {
    const action = mainAction(row);

    return action.kind === 'emit' ? action.title : undefined;
};

// DSP-PAY-1 (owner, 14 Dec 2026): a Dispensing row opens its dispensary page and an Awaiting billing row
// opens the payment page, the same links the row's own buttons already offer. (Kept beside the click handler
// in both board tables, so the page render tests need no new import.)
const rowWork = (row: PatientBoardRow): string | null =>
    (row.can.openDispensary && row.dispensaryUrl) ||
    (row.awaitingBilling && row.billingUrl) ||
    null;
// A completed visit opens its read-only history when its row is clicked. Clicks on links,
// buttons and the actions menu keep their own behaviour.
const openHistory = (event: MouseEvent, row: PatientBoardRow) => {
    const target = event.target as HTMLElement | null;

    if (target?.closest('a, button, [role="menuitem"], [role="menu"]')) {
        return;
    }

    const work = rowWork(row);

    if (work) {
        router.visit(work);

        return;
    }

    if (!row.historyUrl) {
        return;
    }

    router.visit(row.historyUrl);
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
// The status word already says Waiting, so the wait chip beside it shows only the time ("1 hr 14 min").
const durationChip = (row: PatientBoardRow) =>
    row.statusLabel === 'Waiting'
        ? row.durationLabel.replace(/^Waiting\s+/, '')
        : row.durationLabel;
// Sentence case for the row word (the tab names are for the owner to decide).
const statusWord = (row: PatientBoardRow) =>
    row.statusLabel === 'Serving Now' ? 'Serving now' : row.statusLabel;
// Q-1: the waiting-time chip turns amber, then red, past the fixed limits.
const durationClass = (tone: WaitingTone) =>
    ({
        normal: 'bg-muted/65 font-normal',
        amber: 'bg-amber-100 font-medium text-amber-900 dark:bg-amber-950/70 dark:text-amber-200',
        red: 'bg-red-100 font-semibold text-red-800 dark:bg-red-950/70 dark:text-red-200',
    })[tone];
const rowWaitingTone = (row: PatientBoardRow) =>
    waitingTone(row.waitingMinutes);
// The time the latest triage was recorded, from the row's own timeline (only present where the zone is visible).
const triagedAt = (row: PatientBoardRow) =>
    row.details?.timeline?.find((step) => step.what === 'Triaged')?.at ?? null;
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
    <div
        class="registration-board overflow-x-auto"
        data-testid="registration-board"
    >
        <table
            class="w-full table-fixed text-left text-[13px] leading-5 md:min-w-[860px]"
        >
            <thead class="border-b text-xs font-medium text-muted-foreground">
                <tr>
                    <th class="w-10 px-3 py-2.5">
                        <span class="sr-only">Details</span>
                    </th>
                    <th class="w-[72px] px-3 py-2.5">No.</th>
                    <th class="w-[24%] px-3 py-2.5">Patient</th>
                    <th class="w-[20%] px-3 py-2.5">Status</th>
                    <th class="w-[19%] px-3 py-2.5">Doctor</th>
                    <th class="w-[15%] px-3 py-2.5">Payment</th>
                    <th class="w-[216px] px-3 py-2.5 text-right">
                        <span class="sr-only">Actions</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in rows" :key="row.key">
                    <tr
                        class="border-b border-border/60 transition-colors last:border-0"
                        :class="[
                            row.historyUrl || rowWork(row)
                                ? 'cursor-pointer'
                                : '',
                            // Owner, 7 Dec 2026: an opened row is soft grey, not blue (same as the doctor's queue).
                            openRows[row.key]
                                ? 'bg-muted'
                                : 'hover:bg-muted/20',
                        ]"
                        :data-history-url="row.historyUrl ?? undefined"
                        @click="openHistory($event, row)"
                    >
                        <!-- CL3: Registration layout (demo): details toggle, No., Patient, Status, Doctor, Payment (KPJaya's own column name, owner 4 Dec 2026). -->
                        <td
                            class="px-2 py-2.5 align-middle"
                            data-label="Details"
                        >
                            <button
                                type="button"
                                class="grid size-11 place-items-center rounded-lg text-muted-foreground hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :aria-expanded="
                                    openRows[row.key] ? 'true' : 'false'
                                "
                                :aria-label="`${openRows[row.key] ? 'Hide details for' : 'Show details for'} ${row.patientName}`"
                                @click.stop="toggleRow(row.key)"
                            >
                                <ChevronRight
                                    class="size-4 transition-transform"
                                    :class="
                                        openRows[row.key] ? 'rotate-90' : ''
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                        </td>
                        <td
                            class="px-3 py-2.5 align-middle font-semibold tabular-nums"
                            data-label="No."
                        >
                            {{ row.queueNumber ?? '—' }}
                        </td>
                        <td
                            class="px-3 py-2.5 align-middle"
                            data-label="Patient"
                        >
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
                        <td
                            class="px-3 py-2.5 align-middle"
                            data-label="Status"
                        >
                            <div class="flex flex-wrap items-center gap-1.5">
                                <!-- Registration board = demo: the status is a plain word; the flags beside it are coloured. -->
                                <span
                                    class="inline-flex items-center text-[13px] font-medium"
                                    :class="statusClass(row.statusTone)"
                                    >{{ statusWord(row) }}</span
                                >
                                <span
                                    v-if="row.priority === 'urgent'"
                                    class="inline-flex rounded-full border border-destructive/25 bg-destructive/10 px-2 py-0.5 text-xs font-medium text-destructive"
                                    >Urgent</span
                                >
                                <span
                                    v-if="rowWaitingTone(row) !== 'normal'"
                                    class="inline-flex rounded-full px-2 py-0.5 text-xs tabular-nums"
                                    :class="durationClass(rowWaitingTone(row))"
                                    :data-waiting-tone="rowWaitingTone(row)"
                                    >{{ durationChip(row)
                                    }}<span class="sr-only">
                                        ({{
                                            waitingToneDescription(
                                                rowWaitingTone(row),
                                            )
                                        }})</span
                                    ></span
                                >
                                <span
                                    v-if="row.callHold?.active"
                                    class="inline-flex rounded-full border border-warning/25 bg-warning/10 px-2 py-0.5 text-xs font-medium text-warning-strong"
                                    >Not ready to call</span
                                >
                                <span
                                    v-if="row.triage?.triaged"
                                    class="inline-flex items-center gap-1 rounded-full border border-border bg-background px-2 py-0.5 text-xs font-medium"
                                    :class="triageTextClass(row.triage.zone)"
                                    ><span
                                        v-if="row.triage.zone"
                                        aria-hidden="true"
                                        class="size-2 shrink-0 rounded-full"
                                        :class="triageDotClass(row.triage.zone)"
                                    />{{ triageLabel(row.triage.zone) }}</span
                                >
                                <span
                                    v-if="row.returnedFromDispensary"
                                    class="inline-flex rounded-full border border-border bg-muted px-2 py-0.5 text-xs text-foreground"
                                    >Returned</span
                                >
                            </div>
                        </td>
                        <td
                            class="px-3 py-2.5 align-middle"
                            data-label="Doctor"
                        >
                            <span class="line-clamp-2 break-words">{{
                                doctorDisplayName(row.doctorName)
                            }}</span>
                        </td>
                        <td
                            class="px-3 py-2.5 align-middle"
                            data-label="Payment"
                        >
                            <span class="block truncate">{{
                                row.coverageLabel
                            }}</span>
                            <span
                                v-if="row.panelNote"
                                class="line-clamp-2 block text-xs break-words text-muted-foreground"
                                :title="row.panelNote"
                                >{{ row.panelNote }}</span
                            >
                        </td>
                        <td
                            class="px-3 py-2.5 text-right align-middle"
                            data-label="Actions"
                        >
                            <div class="flex min-h-11 items-center justify-end">
                                <!-- CL3: the row's one main action (Registration layout), the same route as its menu item. -->
                                <Button
                                    v-if="mainAction(row).kind === 'link'"
                                    as-child
                                    size="sm"
                                    :variant="
                                        mainIsPrimary(row) ? 'default' : 'ghost'
                                    "
                                    :class="
                                        mainIsPrimary(row)
                                            ? 'mr-1 h-[30px] min-w-[104px] rounded-full px-3 text-[13px] font-medium max-lg:min-h-11'
                                            : 'mr-1 h-[30px] min-w-[104px] rounded-full bg-muted px-3 text-[13px] font-medium text-foreground hover:bg-muted/70 max-lg:min-h-11'
                                    "
                                    ><Link :href="mainHref(row)">{{
                                        mainAction(row).label
                                    }}</Link></Button
                                >
                                <Button
                                    v-else
                                    type="button"
                                    size="sm"
                                    :variant="
                                        mainIsPrimary(row) ? 'default' : 'ghost'
                                    "
                                    :class="
                                        mainIsPrimary(row)
                                            ? 'mr-1 h-[30px] min-w-[104px] rounded-full px-3 text-[13px] font-medium max-lg:min-h-11'
                                            : 'mr-1 h-[30px] min-w-[104px] rounded-full bg-muted px-3 text-[13px] font-medium text-foreground hover:bg-muted/70 max-lg:min-h-11'
                                    "
                                    :disabled="
                                        busyKey === row.key || mainDisabled(row)
                                    "
                                    :title="mainTitle(row)"
                                    :data-main-action="row.visitNumber"
                                    @click.stop="runMain(row)"
                                    >{{ mainAction(row).label }}</Button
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
                                            v-if="row.can.viewPatient"
                                            as-child
                                            class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                        >
                                            <Link
                                                :href="
                                                    patientHref(
                                                        row.patientNumber,
                                                    )
                                                "
                                                >View Patient</Link
                                            >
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
                                        <DropdownMenuSeparator
                                            v-if="menuActions(row)"
                                        />
                                        <DropdownMenuItem
                                            v-if="
                                                row.can.sendToWaiting &&
                                                !sameAsMain(
                                                    row,
                                                    'sendToWaiting',
                                                )
                                            "
                                            class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                            @select="
                                                $emit('sendToWaiting', row)
                                            "
                                            >Send to Waiting</DropdownMenuItem
                                        >
                                        <DropdownMenuItem
                                            v-if="
                                                row.can.call &&
                                                !sameAsMain(row, 'call')
                                            "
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
                                            v-if="
                                                row.can.openConsultation &&
                                                !sameAsMain(
                                                    row,
                                                    'openConsultation',
                                                )
                                            "
                                            class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                            @select="
                                                $emit('openConsultation', row)
                                            "
                                            >Open Consultation</DropdownMenuItem
                                        >
                                        <DropdownMenuItem
                                            v-if="
                                                row.can.callDispensary &&
                                                !sameAsMain(
                                                    row,
                                                    'callDispensary',
                                                )
                                            "
                                            class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                            data-action="call-dispensary"
                                            @select="
                                                $emit('callDispensary', row)
                                            "
                                            >Call to
                                            Dispensary</DropdownMenuItem
                                        >
                                        <DropdownMenuItem
                                            v-if="
                                                row.can.dispense &&
                                                !sameAsMain(row, 'dispense')
                                            "
                                            class="min-h-8 rounded-lg px-2.5 text-[13px]"
                                            data-action="dispense"
                                            @select="$emit('dispense', row)"
                                            >Dispense</DropdownMenuItem
                                        >
                                        <DropdownMenuItem
                                            v-if="
                                                row.can.openDispensary &&
                                                row.dispensaryUrl &&
                                                !sameAsMain(
                                                    row,
                                                    'openDispensary',
                                                )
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
                                                row.billingUrl &&
                                                !sameAsMain(row, 'openBilling')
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
                    <!-- CL3: the row's details, opened with the chevron (Registration layout). -->
                    <SlideToggle>
                        <tr
                            v-if="openRows[row.key]"
                            class="board-details-row border-b border-border/60 bg-muted"
                        >
                            <td colspan="7" class="px-4 pt-0.5 pb-4">
                                <div class="rounded-[14px] bg-card p-4">
                                    <dl
                                        class="grid gap-x-6 gap-y-2 text-[13px] sm:grid-cols-[repeat(auto-fit,minmax(190px,1fr))]"
                                    >
                                        <div>
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Visit notes
                                            </dt>
                                            <dd>
                                                <DisclosureText
                                                    :text="row.visitNotes"
                                                    variant="clamp-2"
                                                    fallback="No reason recorded"
                                                />
                                            </dd>
                                        </div>
                                        <div>
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Arrived
                                            </dt>
                                            <dd class="tabular-nums">
                                                {{ row.arrivedDate }} ·
                                                {{ row.arrivedTime }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Duration
                                            </dt>
                                            <dd class="tabular-nums">
                                                {{ row.durationLabel }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Visit
                                            </dt>
                                            <dd class="tabular-nums">
                                                {{ row.visitNumber }}
                                            </dd>
                                        </div>
                                        <div v-if="row.completedAt">
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Completed
                                            </dt>
                                            <dd class="tabular-nums">
                                                {{ row.completedAt }}
                                            </dd>
                                        </div>
                                        <div v-if="row.triage?.triaged">
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Triage
                                            </dt>
                                            <dd>
                                                {{
                                                    triageLabel(row.triage.zone)
                                                }}
                                                <template v-if="triagedAt(row)">
                                                    ·
                                                    {{
                                                        triagedAt(row)
                                                    }}</template
                                                >
                                            </dd>
                                        </div>
                                        <div>
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Coverage
                                            </dt>
                                            <dd>
                                                {{ row.coverageLabel }}
                                                <template
                                                    v-if="
                                                        row.details
                                                            ?.memberReference
                                                    "
                                                >
                                                    ·
                                                    {{
                                                        row.details
                                                            .memberReference
                                                    }}
                                                </template>
                                                <span
                                                    v-if="row.panelNote"
                                                    class="block text-muted-foreground"
                                                    >{{ row.panelNote }}</span
                                                >
                                            </dd>
                                        </div>
                                        <div>
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Doctor and room
                                            </dt>
                                            <dd>
                                                {{
                                                    doctorDisplayName(
                                                        row.doctorName,
                                                    )
                                                }}
                                                <template v-if="row.callRoom">
                                                    ·
                                                    {{ row.callRoom }}</template
                                                >
                                            </dd>
                                        </div>
                                        <div>
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Phone
                                            </dt>
                                            <dd class="tabular-nums">
                                                {{
                                                    row.details?.phone ??
                                                    'Not recorded'
                                                }}
                                            </dd>
                                        </div>
                                    </dl>
                                    <div
                                        v-if="row.details?.timeline?.length"
                                        class="mt-3"
                                    >
                                        <div
                                            class="mb-1 text-xs text-muted-foreground"
                                        >
                                            Today
                                        </div>
                                        <ol
                                            class="flex flex-col gap-1 text-[13px]"
                                        >
                                            <li
                                                v-for="step in row.details
                                                    .timeline"
                                                :key="step.at + step.what"
                                                class="flex items-center gap-2"
                                            >
                                                <span
                                                    class="size-1.5 shrink-0 rounded-full bg-muted-foreground/40"
                                                    aria-hidden="true"
                                                ></span>
                                                <span>{{ step.what }}</span>
                                                <span
                                                    class="ml-auto text-muted-foreground tabular-nums"
                                                    >{{ step.at }}</span
                                                >
                                            </li>
                                        </ol>
                                    </div>
                                    <div
                                        class="mt-3 flex flex-wrap items-center gap-2"
                                    >
                                        <Button
                                            as-child
                                            size="sm"
                                            variant="ghost"
                                            class="rounded-full bg-card hover:bg-card/70"
                                            ><Link
                                                :href="
                                                    visitHref(row.visitNumber)
                                                "
                                                >Visit details</Link
                                            ></Button
                                        >
                                        <Button
                                            v-if="row.triageViewUrl"
                                            as-child
                                            size="sm"
                                            variant="ghost"
                                            class="rounded-full bg-card hover:bg-card/70"
                                            ><Link :href="row.triageViewUrl"
                                                >Triage</Link
                                            ></Button
                                        >
                                        <Button
                                            v-if="row.can.update"
                                            as-child
                                            size="sm"
                                            variant="ghost"
                                            class="rounded-full bg-card hover:bg-card/70"
                                            ><Link
                                                :href="
                                                    editHref(row.visitNumber)
                                                "
                                                >Edit visit</Link
                                            ></Button
                                        >
                                    </div>
                                    <div
                                        class="mt-3 flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            v-if="
                                                row.triage &&
                                                !row.triage.triaged
                                            "
                                            class="inline-flex rounded-md border border-dashed border-border px-2 py-0.5 text-xs text-muted-foreground"
                                            >No triage yet</span
                                        >
                                        <span
                                            v-if="
                                                row.callHold?.active ||
                                                row.callHold?.overridden
                                            "
                                            class="block w-full rounded-md border border-warning/25 bg-warning/10 p-2 text-xs break-words text-warning-strong"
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
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </SlideToggle>
                </template>
                <tr v-if="!rows.length" class="board-empty-row">
                    <td
                        colspan="7"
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
        grid-template-columns: 44px minmax(0, 1fr) auto;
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
        grid-column: 2;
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
