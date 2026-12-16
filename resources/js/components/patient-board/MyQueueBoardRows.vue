<script setup lang="ts">
// Demo port (owner, 1 Dec 2026: "design sama, perkataan ikut KPJaya"): the doctor's own Consultation queue laid out like
// the demo MyQueue board. A quiet table with an expand chevron per row: No., Patient (name, then KP number and who
// pays), Zone, Reason, Duration and the row's actions. Every action emits the same event, or opens the same link, as
// the patient board's table, and the row menu is the same menu. The branch board keeps its table in PatientBoard.vue.
import { Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ChevronRight,
    Clock3,
    Ellipsis,
    LoaderCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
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
import SlideToggle from '@/components/ui/slide/SlideToggle.vue';
import { waitingTone, waitingToneDescription } from '@/lib/waiting-time';
import type { WaitingTone } from '@/lib/waiting-time';
import type { PatientBoardRow } from '@/types';

const props = defineProps<{
    rows: PatientBoardRow[];
    branchId?: number;
    busyKey?: string | null;
    emptyMessage?: string;
    // The branch board (owner, 3 Dec 2026): the doctor's name follows who pays on the patient line.
    showDoctor?: boolean;
}>();

const emit = defineEmits<{
    call: [row: PatientBoardRow];
    recall: [row: PatientBoardRow];
    callTreatment: [row: PatientBoardRow];
    openConsultation: [row: PatientBoardRow];
    dispense: [row: PatientBoardRow];
    callDispensary: [row: PatientBoardRow];
    cancel: [row: PatientBoardRow];
    readinessChanged: [];
    showDetails: [row: PatientBoardRow];
}>();

// Rows whose details are open under them.
const openRows = ref<Record<string, boolean>>({});
const toggleRow = (key: string) => {
    openRows.value = { ...openRows.value, [key]: !openRows.value[key] };
};

// The row's one visible action, chosen as on the patient board's table: Call In (filled only on the first row that can
// be called), otherwise Open Consultation. Both emit the same event as their row-menu items.
type MainAction = {
    label: string;
    primary: boolean;
    disabled?: boolean;
    title?: string;
    run: () => void;
};
const firstCallKey = computed(
    () => props.rows.find((row) => row.can.call)?.key ?? null,
);
const mainAction = (row: PatientBoardRow): MainAction | null => {
    if (row.can.call) {
        return {
            label: 'Call In',
            primary: row.key === firstCallKey.value,
            disabled: !!row.callHold?.active,
            title: row.callHold?.active
                ? `Not ready to call: ${row.callHold.reason}`
                : undefined,
            run: () => emit('call', row),
        };
    }

    if (row.can.openConsultation) {
        return {
            label: 'Open Consultation',
            primary: false,
            run: () => emit('openConsultation', row),
        };
    }

    return null;
};
const actions = computed(() =>
    Object.fromEntries(props.rows.map((row) => [row.key, mainAction(row)])),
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

// The full-width line under a row: the safety notes that must never hide behind the chevron.
const readinessCanAct = (row: PatientBoardRow) =>
    !!props.branchId &&
    row.statusTone === 'waiting' &&
    (row.callHold?.active ? !!row.callHold.canClear : !!row.callHold?.canSet);
const hasNotes = (row: PatientBoardRow) =>
    !!row.dispensaryCheckWaiting ||
    !!row.callHold?.active ||
    !!row.callHold?.overridden ||
    readinessCanAct(row) ||
    !!row.treatmentProgress?.state ||
    !!row.treatmentProgress?.waiting?.length;

const patientHref = (number: string) =>
    `/patients/${encodeURIComponent(number)}`;
const visitHref = (number: string) => `/visits/${encodeURIComponent(number)}`;
const editHref = (number: string) => `${visitHref(number)}/edit`;
// DD-38: theme tokens, so the chips read in dark mode. Waiting is not shown as a chip (the Duration cell says it).
const statusClass = (tone: PatientBoardRow['statusTone']) =>
    ({
        neutral: 'border-border text-muted-foreground',
        waiting: 'border-border bg-muted text-foreground',
        serving: 'border-info/25 bg-info-wash text-info',
        held: 'border-warning/25 bg-warning/10 text-warning-strong',
        cancelled: 'border-border text-muted-foreground',
        removed: 'border-border text-muted-foreground',
    })[tone];
// A status chip beside the name only where the Duration cell does not already say it ("Waiting 12 min").
const showStatusChip = (row: PatientBoardRow) =>
    !(row.statusTone === 'waiting' && row.statusLabel === 'Waiting');
// Q-1: the waiting-time chip turns amber, then red, past the fixed limits.
const durationClass = (tone: WaitingTone) =>
    ({
        normal: 'font-normal text-foreground',
        amber: 'bg-amber-100 font-medium text-amber-900 dark:bg-amber-950/70 dark:text-amber-200',
        red: 'bg-red-100 font-semibold text-red-800 dark:bg-red-950/70 dark:text-red-200',
    })[tone];
const rowWaitingTone = (row: PatientBoardRow) =>
    waitingTone(row.waitingMinutes);
// The time the latest triage was recorded, from the row's own timeline (only present where the zone is visible).
const triagedAt = (row: PatientBoardRow) =>
    row.details?.timeline?.find((step) => step.what === 'Triaged')?.at ?? null;
// TRI-1c: the triage zone. A readings-only triage (no approved guideline yet) shows "Triaged". The word is always
// shown, never colour alone.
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
    <div class="my-queue-board @container" data-testid="my-queue-board">
        <table class="w-full table-fixed text-left text-[13px] leading-5">
            <thead class="border-b text-xs font-medium text-muted-foreground">
                <tr>
                    <th class="w-11 px-1.5 py-2.5">
                        <span class="sr-only">Details</span>
                    </th>
                    <th class="w-[68px] px-2 py-2.5">No.</th>
                    <th class="px-2 py-2.5">Patient</th>
                    <th class="w-[118px] px-2 py-2.5">Zone</th>
                    <!-- Table rule: on a board under 1000 px the reason folds under the patient. The column collapses to
                         zero width rather than display:none, so the full-width rows below keep their seven columns. -->
                    <th
                        class="w-[200px] px-2 py-2.5 @max-[1000px]:w-0 @max-[1000px]:overflow-hidden @max-[1000px]:p-0"
                    >
                        <span class="@max-[1000px]:hidden">Reason</span>
                    </th>
                    <th class="w-[112px] px-2 py-2.5">Duration</th>
                    <th
                        class="sticky right-0 z-10 w-[240px] bg-card px-3 py-2.5 text-right"
                    >
                        <span class="sr-only">Actions</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in rows" :key="row.key">
                    <tr
                        class="group/row transition-colors"
                        :class="[
                            row.historyUrl ? 'cursor-pointer' : '',
                            // Page review 17 (owner, 7 Dec 2026): an opened row is soft grey, not blue, and keeps one
                            // colour across every cell (hover only tints closed rows).
                            openRows[row.key]
                                ? 'bg-muted'
                                : 'hover:bg-muted/20',
                            openRows[row.key] || hasNotes(row)
                                ? ''
                                : 'border-b border-border/60',
                        ]"
                        :data-history-url="row.historyUrl ?? undefined"
                        @click="openHistory($event, row)"
                    >
                        <td
                            class="px-1.5 py-1.5 align-middle"
                            data-label="Details"
                        >
                            <button
                                type="button"
                                class="grid size-11 place-items-center rounded-lg text-muted-foreground hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-8"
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
                            class="px-2 py-2.5 align-middle font-semibold whitespace-nowrap tabular-nums"
                            data-label="No."
                        >
                            {{ row.queueNumber ?? '—' }}
                        </td>
                        <td
                            class="px-2 py-2.5 align-middle"
                            data-label="Patient"
                        >
                            <div
                                class="flex min-w-0 flex-wrap items-center gap-1.5"
                            >
                                <span
                                    class="min-w-0 truncate font-medium text-foreground"
                                    :title="row.patientName"
                                    >{{ row.patientName }}</span
                                >
                                <span
                                    v-if="row.priority === 'urgent'"
                                    class="inline-flex rounded-full border border-destructive/25 bg-destructive/10 px-2 text-xs font-medium text-destructive"
                                    >Urgent</span
                                >
                                <span
                                    v-if="showStatusChip(row)"
                                    class="inline-flex items-center rounded-full border px-2 text-xs font-normal"
                                    :class="statusClass(row.statusTone)"
                                    ><span
                                        v-if="row.statusTone === 'held'"
                                        aria-hidden="true"
                                        class="mr-1.5 inline-block size-1.5 shrink-0 self-center rounded-full bg-current"
                                    />{{ row.statusLabel }}</span
                                >
                                <span
                                    v-if="row.returnedFromDispensary"
                                    class="inline-flex rounded-full border border-border bg-muted px-2 text-xs font-normal text-foreground"
                                    >Returned</span
                                >
                            </div>
                            <div
                                class="truncate text-[12px] text-muted-foreground tabular-nums"
                                :title="
                                    [row.coverageLabel, row.panelNote]
                                        .filter(Boolean)
                                        .join('\n')
                                "
                                data-testid="my-queue-payment"
                            >
                                <!-- Redesign round 2 (owner, 9 Dec 2026): the patient number shows in the opened row only. -->
                                {{ row.coverageLabel
                                }}<template v-if="showDoctor && row.doctorName">
                                    · {{ row.doctorName }}</template
                                >
                            </div>
                            <!-- Table rule: the reason under the patient while the Reason column is folded. -->
                            <div
                                class="hidden text-[12px] text-muted-foreground @max-[1000px]:block"
                                data-testid="my-queue-folded-reason"
                            >
                                <DisclosureText
                                    :text="row.visitNotes"
                                    variant="clamp-2"
                                    fallback="No reason recorded"
                                />
                            </div>
                        </td>
                        <td class="px-2 py-2.5 align-middle" data-label="Zone">
                            <span
                                v-if="row.triage?.triaged"
                                class="inline-flex items-center gap-1.5 text-[13px] font-medium whitespace-nowrap"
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
                                class="text-[12.5px] text-muted-foreground"
                                data-testid="triage-missing-chip"
                                >No triage yet</span
                            >
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td
                            class="px-2 py-2.5 align-middle @max-[1000px]:p-0"
                            data-label="Reason"
                        >
                            <div
                                class="text-[13px] text-foreground/85 @max-[1000px]:hidden"
                            >
                                <DisclosureText
                                    :text="row.visitNotes"
                                    variant="clamp-2"
                                    fallback="No reason recorded"
                                />
                            </div>
                        </td>
                        <td
                            class="px-2 py-2.5 align-middle"
                            data-label="Duration"
                        >
                            <span
                                v-if="row.durationLabel !== '—'"
                                class="inline-flex max-w-full items-center gap-1 rounded-md px-1.5 py-0.5 tabular-nums"
                                :class="durationClass(rowWaitingTone(row))"
                                :data-waiting-tone="rowWaitingTone(row)"
                            >
                                <Clock3
                                    v-if="rowWaitingTone(row) !== 'normal'"
                                    class="size-3"
                                    aria-hidden="true"
                                />
                                {{ row.durationLabel }}
                                <span
                                    v-if="
                                        waitingToneDescription(
                                            rowWaitingTone(row),
                                        )
                                    "
                                    class="sr-only"
                                    >({{
                                        waitingToneDescription(
                                            rowWaitingTone(row),
                                        )
                                    }})</span
                                >
                            </span>
                            <span
                                v-else
                                class="block text-muted-foreground tabular-nums"
                                >{{ row.completedAt ?? '—' }}</span
                            >
                        </td>
                        <td
                            class="sticky right-0 z-10 py-1.5 pr-3 pl-2 text-right align-middle"
                            :class="
                                openRows[row.key]
                                    ? 'bg-card bg-[linear-gradient(var(--muted),var(--muted))]'
                                    : 'bg-card transition-colors group-hover/row:bg-[linear-gradient(color-mix(in_srgb,var(--muted)_20%,transparent),color-mix(in_srgb,var(--muted)_20%,transparent))]'
                            "
                            data-label="Actions"
                        >
                            <div
                                class="flex min-h-11 items-center justify-end gap-1"
                            >
                                <Button
                                    v-if="actions[row.key]"
                                    type="button"
                                    size="sm"
                                    :variant="
                                        actions[row.key]!.primary
                                            ? 'default'
                                            : 'ghost'
                                    "
                                    class="h-[30px] rounded-full text-[13px] font-medium whitespace-nowrap max-lg:min-h-11"
                                    :class="
                                        actions[row.key]!.primary
                                            ? ''
                                            : 'bg-muted text-foreground hover:bg-muted/70'
                                    "
                                    :disabled="
                                        busyKey === row.key ||
                                        actions[row.key]!.disabled
                                    "
                                    :title="actions[row.key]!.title"
                                    data-testid="board-main-action"
                                    @click.stop="actions[row.key]!.run()"
                                    >{{ actions[row.key]!.label }}</Button
                                >
                                <TreatmentProgressActions
                                    v-if="branchId && row.treatmentProgress"
                                    :open="treatmentDialogKey === row.key"
                                    :progress="row.treatmentProgress"
                                    :visit-number="row.visitNumber"
                                    :branch-id="branchId"
                                    from="queue"
                                    inline="running"
                                    compact
                                    :subject="`${row.queueNumber ?? row.visitNumber} · ${row.patientName}`"
                                    @update:open="
                                        treatmentDialogKey = $event
                                            ? row.key
                                            : null
                                    "
                                />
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
                                            <Link
                                                :href="
                                                    visitHref(row.visitNumber)
                                                "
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
                                                    patientHref(
                                                        row.patientNumber,
                                                    )
                                                "
                                                >View Patient</Link
                                            >
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="row.triage"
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
                                            <Link
                                                :href="
                                                    editHref(row.visitNumber)
                                                "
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
                                            @select="
                                                openTreatmentDialog(row.key)
                                            "
                                            >Treatment
                                            progress…</DropdownMenuItem
                                        >
                                        <DropdownMenuSeparator
                                            v-if="
                                                row.can.call ||
                                                row.can.recall ||
                                                row.can.callTreatment ||
                                                row.can.openConsultation ||
                                                row.can.openDispensary ||
                                                row.can.cancel
                                            "
                                        />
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
                                            @select="
                                                $emit('openConsultation', row)
                                            "
                                            >Open Consultation</DropdownMenuItem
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
                    <!-- Safety notes stay visible under the row, never behind the chevron. -->
                    <tr
                        v-if="hasNotes(row)"
                        class="board-notes-row"
                        :class="[
                            openRows[row.key] ? 'bg-muted' : '',
                            openRows[row.key]
                                ? ''
                                : 'border-b border-border/60',
                        ]"
                    >
                        <td colspan="7" class="px-3 pt-0 pb-2.5 lg:pl-[112px]">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <!-- Q-13: the doctor's own row whose dispensary case waits for the doctor's check. -->
                                <span
                                    v-if="row.dispensaryCheckWaiting"
                                    class="flex items-start gap-1.5 rounded-md border border-warning/25 bg-warning/10 px-2 py-1 text-xs break-words text-warning-strong"
                                    data-testid="dispensary-check-waiting"
                                    ><AlertTriangle
                                        class="mt-0.5 size-3.5 shrink-0"
                                        aria-hidden="true"
                                    /><span
                                        ><span class="font-medium"
                                            >Medicine ready for your check</span
                                        >
                                        · Open the consultation to verify.</span
                                    ></span
                                >
                                <span
                                    v-if="
                                        row.callHold?.active ||
                                        row.callHold?.overridden
                                    "
                                    class="rounded-md border border-warning/25 bg-warning/10 px-2 py-1 text-xs break-words text-warning-strong"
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
                                    from="queue"
                                    @changed="$emit('readinessChanged')"
                                />
                                <div
                                    v-if="
                                        row.treatmentProgress?.state ||
                                        row.treatmentProgress?.waiting?.length
                                    "
                                    class="w-full max-w-xl"
                                >
                                    <TreatmentProgressBadge
                                        :progress="row.treatmentProgress"
                                        :minutes="row.treatmentMinutes"
                                    />
                                </div>
                            </div>
                        </td>
                    </tr>
                    <!-- The row's details, opened with the chevron. -->
                    <SlideToggle>
                        <tr
                            v-if="openRows[row.key]"
                            class="board-details-row border-b border-border/60 bg-muted"
                        >
                            <td
                                colspan="7"
                                class="px-4 pt-0.5 pb-4 lg:pl-[112px]"
                            >
                                <div class="rounded-[10px] bg-card p-3.5">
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
                                                Status
                                            </dt>
                                            <dd>{{ row.statusLabel }}</dd>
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
                                        <div>
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                Patient No.
                                            </dt>
                                            <dd
                                                class="tabular-nums"
                                                data-testid="my-queue-patient-number"
                                            >
                                                {{ row.patientNumber }}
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
                                                Payment
                                            </dt>
                                            <dd>
                                                {{ row.coverageLabel }}
                                                <span
                                                    v-if="row.panelNote"
                                                    class="block whitespace-pre-wrap text-muted-foreground"
                                                    >{{ row.panelNote }}</span
                                                >
                                            </dd>
                                        </div>
                                    </dl>
                                    <div
                                        class="mt-3 flex flex-wrap items-center gap-2"
                                    >
                                        <Button
                                            v-if="row.triage"
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            class="rounded-full bg-card hover:bg-card/70 max-lg:min-h-11"
                                            data-testid="board-details"
                                            @click="emit('showDetails', row)"
                                            >Details</Button
                                        >
                                        <Button
                                            v-else
                                            as-child
                                            size="sm"
                                            variant="ghost"
                                            class="rounded-full bg-card hover:bg-card/70 max-lg:min-h-11"
                                            data-testid="board-details"
                                            ><Link
                                                :href="
                                                    visitHref(row.visitNumber)
                                                "
                                                >Details</Link
                                            ></Button
                                        >
                                        <Button
                                            v-if="row.triageViewUrl"
                                            as-child
                                            size="sm"
                                            variant="ghost"
                                            class="rounded-full bg-card hover:bg-card/70 max-lg:min-h-11"
                                            ><Link :href="row.triageViewUrl"
                                                >View triage</Link
                                            ></Button
                                        >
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
/* Table rule: below 640 px each row is a short card inside the board's surface, no card inside the card. */
@media (width < 640px) {
    .my-queue-board table,
    .my-queue-board tbody {
        display: block;
    }
    .my-queue-board thead {
        display: none;
    }
    .my-queue-board tbody > tr {
        display: grid;
        grid-template-columns: 44px minmax(0, 1fr) auto;
        align-items: center;
        padding: 6px 4px;
    }
    .my-queue-board tbody > tr.board-notes-row,
    .my-queue-board tbody > tr.board-details-row,
    .my-queue-board tbody > tr.board-empty-row {
        display: block;
        padding-top: 0;
    }
    .my-queue-board td {
        display: block;
        min-width: 0;
        padding: 4px 6px;
        position: static;
    }
    /* Card: chevron, number and time on the first line; then the patient, the zone and the actions. */
    .my-queue-board td[data-label='Details'] {
        grid-area: 1 / 1;
    }
    .my-queue-board td[data-label='No.'] {
        grid-area: 1 / 2;
    }
    .my-queue-board td[data-label='Duration'] {
        grid-area: 1 / 3;
    }
    .my-queue-board td[data-label='Patient'] {
        grid-area: 2 / 1 / 3 / -1;
    }
    .my-queue-board td[data-label='Zone'] {
        grid-area: 3 / 1 / 4 / -1;
    }
    .my-queue-board td[data-label='Actions'] {
        grid-area: 4 / 1 / 5 / -1;
    }
    .my-queue-board td[data-label='Reason'] {
        display: none;
    }
    .my-queue-board td[data-label='Actions'] > div {
        justify-content: flex-start;
    }
}
</style>
