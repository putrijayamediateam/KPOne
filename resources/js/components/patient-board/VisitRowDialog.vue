<script setup lang="ts">
// Clinic operation build (owner, 19-20 Dec 2026, from the prototype): a board row opens this pop-up instead of showing
// buttons and a menu on the row. It holds the row's details (the old chevron details), the journey today, the not-ready
// flag and every action the row menu offered, as small icon buttons (her pick B), with the row's one main step and Close
// at the bottom. Every action calls the same route through the same event or link as before.
// Rebuild page 3 (owner, 21 Dec 2026, "same as the prototype"): the prototype's chips, tiles (✎ opens Edit visit, as the
// real app saves the whole form at once), "Journey today" with minutes, the not-ready select and its icon row.
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Eye,
    Flag,
    House,
    Info,
    Phone,
    Receipt,
    Undo2,
    UserRound,
    XCircle,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { Component } from 'vue';
import CallReadinessActions from '@/components/queue/CallReadinessActions.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { OperationalSelect } from '@/components/ui/select';
import VisitReasonPicker from '@/components/visit/VisitReasonPicker.vue';
import type { VisitReasonOption } from '@/components/visit/VisitReasonPicker.vue';
import { requestJson } from '@/lib/json-client';
import { doctorDisplayName } from '@/lib/presentation';
import type { PatientBoardRow, VisitDetail, VisitOptions } from '@/types';
import { statusChip } from './boardChips';

export type RowEvent =
    | 'sendToWaiting'
    | 'call'
    | 'recall'
    | 'callTreatment'
    | 'openConsultation'
    | 'callDispensary'
    | 'dispense'
    | 'cancel';

export type RowMainAction =
    | {
          kind: 'emit';
          label: string;
          event: RowEvent;
          disabled?: boolean;
          title?: string;
      }
    | { kind: 'link'; label: string; href: string };

const props = defineProps<{
    open: boolean;
    row: PatientBoardRow | null;
    main: RowMainAction | null;
    branchId?: number;
    from?: 'registration' | 'queue';
    busy?: boolean;
    // Owner, 19 Dec 2026: on the Consultation queue a patient past the consultation is a dead end there; only the
    // view actions stay (the rest is done from the Registration board).
    viewOnly?: boolean;
}>();
const emit = defineEmits<{
    'update:open': [value: boolean];
    action: [event: RowEvent];
    readinessChanged: [];
    // Rebuild page 3: a box or the not-ready select saved while the pop-up stays open; the board refreshes at once.
    saved: [];
}>();

const visitHref = (number: string) => `/visits/${encodeURIComponent(number)}`;
// The visit page needs visits.view.branch; a Consultation queue holder without it does not get the link.
const page = usePage();
const canViewVisit = computed(() =>
    (
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? []
    ).includes('visits.view.branch'),
);
const patientHref = (number: string) =>
    `/patients/${encodeURIComponent(number)}`;

type Item = {
    key: string;
    label: string;
    icon: Component;
    href?: string;
    event?: RowEvent;
    disabled?: boolean;
    title?: string;
    danger?: boolean;
};

const sameAsMain = (key: string) => {
    const main = props.main;

    if (!main) {
        return false;
    }

    return main.kind === 'emit'
        ? main.event === key
        : ({
              'Open dispensary': 'openDispensary',
              'Open billing': 'openBilling',
              'Open visit': 'visit',
          }[main.label] ?? '') === key;
};

const items = computed<Item[]>(() => {
    const row = props.row;

    if (!row) {
        return [];
    }

    // The prototype's order: Cancel, the queue steps, then the views.
    const act = !props.viewOnly;
    const list: Array<Item | false> = [
        act &&
            row.can.cancel && {
                key: 'cancel',
                label: 'Cancel visit',
                icon: XCircle,
                event: 'cancel',
                danger: true,
            },
        act &&
            !!row.can.sendToWaiting &&
            !sameAsMain('sendToWaiting') && {
                key: 'sendToWaiting',
                label: 'Send to Waiting',
                icon: Undo2,
                event: 'sendToWaiting',
            },
        act &&
            !!row.can.call &&
            !sameAsMain('call') && {
                key: 'call',
                label: 'Call In',
                icon: Phone,
                event: 'call',
                disabled: !!row.callHold?.active,
                title: row.callHold?.active
                    ? `Not ready to call: ${row.callHold.reason}`
                    : undefined,
            },
        act &&
            !!row.can.call &&
            !!row.callHold?.active &&
            !!row.callHold.canOverride && {
                key: 'override',
                label: 'Override flag and call',
                icon: Flag,
                event: 'call',
            },
        act &&
            !!row.can.recall && {
                key: 'recall',
                label: 'Call again',
                icon: Phone,
                event: 'recall',
            },
        act &&
            !!row.can.callTreatment && {
                key: 'callTreatment',
                label: 'Call to treatment room',
                icon: House,
                event: 'callTreatment',
            },
        act &&
            !!row.can.callDispensary &&
            !sameAsMain('callDispensary') && {
                key: 'callDispensary',
                label: 'Call to Dispensary',
                icon: Phone,
                event: 'callDispensary',
            },
        !!row.triageViewUrl && {
            key: 'triage',
            label: 'View triage',
            icon: Eye,
            href: row.triageViewUrl,
        },
        row.can.viewPatient && {
            key: 'patient',
            label: 'View Patient',
            icon: UserRound,
            href: patientHref(row.patientNumber),
        },
        canViewVisit.value &&
            !sameAsMain('visit') && {
                key: 'visit',
                label: 'Visit details',
                icon: Info,
                href: visitHref(row.visitNumber),
            },
        act &&
            !!row.historyUrl && {
                key: 'invoices',
                label: 'Invoices',
                icon: Receipt,
                href: row.historyUrl,
            },
    ];

    return list.filter((item): item is Item => !!item);
});

const close = () => emit('update:open', false);
const run = (event: RowEvent) => {
    close();
    emit('action', event);
};
const runMain = () => {
    if (props.main?.kind === 'emit' && !props.main.disabled) {
        run(props.main.event);
    }
};

type TriageZone = 'red' | 'yellow' | 'green';
const triageLabel = (zone: TriageZone | null) =>
    zone
        ? { red: 'Red zone', yellow: 'Yellow zone', green: 'Green zone' }[zone]
        : 'Triaged';
// The prototype's zone colours (zoneC): solid, white text except on yellow.
const ZONE_CHIP: Record<TriageZone, string> = {
    red: 'bg-[#c7141f] text-white',
    yellow: 'bg-[#ffb020] text-[#1d1d1f] dark:bg-amber-400',
    green: 'bg-[#34c759] text-white',
};
const GREY_CHIP =
    'bg-[#ececf0] text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300';
const coverageChip = computed(() => {
    const label = props.row?.coverageLabel ?? '';

    return label === 'Self-pay' || label === 'OTC' ? label : `Panel: ${label}`;
});
const firstReason = computed(
    () => props.row?.visitNotes?.split(/[,;·]/)[0]?.trim() || null,
);
const subline = computed(() =>
    [props.row?.patientNumber, props.row?.patientAgeSex, firstReason.value]
        .filter(Boolean)
        .join(' · '),
);
const journey = computed(() => props.row?.details?.journey ?? []);
// The prototype's Duration: minutes since registration, to the end of the journey or now.
const duration = computed(() => {
    const steps = journey.value.filter((step) => step.minutes !== null);
    const total = steps.reduce((sum, step) => sum + (step.minutes ?? 0), 0);

    if (!steps.length) {
        return props.row?.durationLabel ?? '·';
    }

    // Past an hour it reads "1 hr 5 min", as on the board.
    return total >= 60
        ? `${Math.floor(total / 60)} hr ${total % 60} min`
        : `${total} min`;
});
const canEdit = computed(() => !props.viewOnly && !!props.row?.can.update);
// Rebuild page 3 (owner, 22 Dec 2026, "buat semua"): ✎ changes one box right here, as in the prototype. It loads the
// visit's editable values once and saves through the same Edit visit update (lock version, audit), back to the board.
type QuickEdit = { visit: VisitDetail; options: VisitOptions };
type Editing = {
    key: string;
    val: string;
    ref: string;
    reasons: string[];
    selected: VisitReasonOption[];
    err: string;
};
const quick = ref<QuickEdit | null>(null);
const editing = ref<Editing | null>(null);
const saving = ref(false);
watch(
    () => [props.row?.visitNumber, props.open],
    () => {
        quick.value = null;
        editing.value = null;
    },
);
const editOptions = computed<Array<{ value: string; label: string }>>(() => {
    const q = quick.value;
    const key = editing.value?.key;

    if (!q || !key) {
        return [];
    }

    if (key === 'Visit type') {
        return [
            { value: 'consultation', label: 'Consultation' },
            { value: 'otc', label: 'Medicine only (OTC)' },
        ];
    }

    if (key === 'Coverage') {
        return [
            { value: 'self_pay', label: 'Self-pay' },
            ...q.options.panels.map((panel) => ({
                value: String(panel.id),
                label: `Panel · ${panel.name}`,
            })),
        ];
    }

    if (key === 'Doctor and room') {
        const doctors = [...q.options.doctors];

        if (
            q.visit.doctor &&
            !doctors.some((d) => d.id === q.visit.doctor?.id)
        ) {
            doctors.push(q.visit.doctor);
        }

        return doctors.map((doctor) => ({
            value: String(doctor.id),
            label: doctorDisplayName(doctor.name) ?? doctor.name,
        }));
    }

    return [];
});
const startEdit = async (key: string) => {
    const row = props.row;

    if (!row || saving.value) {
        return;
    }

    try {
        quick.value ??= await requestJson<QuickEdit>(
            `${visitHref(row.visitNumber)}/quick-edit`,
        );
    } catch {
        editing.value = {
            key,
            val: '',
            ref: '',
            reasons: [],
            selected: [],
            err: 'This visit cannot be changed now. Reload the page.',
        };

        return;
    }

    const v = quick.value.visit;
    editing.value = {
        key,
        val:
            {
                'Visit type': v.visitType,
                Coverage:
                    v.coverage.type === 'panel'
                        ? String(v.coverage.panelId ?? '')
                        : 'self_pay',
                'Doctor and room': String(v.doctor?.id ?? ''),
                'Visit notes': v.visitNote ?? '',
            }[key] ?? '',
        ref: v.coverage.memberReference ?? '',
        reasons: v.visitReasons.structured.map((reason) => reason.publicId),
        selected: v.visitReasons.structured.map((reason) => ({
            publicId: reason.publicId,
            name: reason.label,
        })),
        err: '',
    };
};
const saveEdit = () => {
    const q = quick.value;
    const e = editing.value;
    const row = props.row;

    if (!q || !e || !row || saving.value) {
        return;
    }

    const v = q.visit;
    const coverageType =
        e.key === 'Coverage'
            ? e.val === 'self_pay'
                ? 'self_pay'
                : 'panel'
            : v.coverage.type;
    const panelId =
        e.key === 'Coverage'
            ? e.val === 'self_pay'
                ? ''
                : Number(e.val)
            : (v.coverage.panelId ?? '');
    const reference =
        e.key === 'Coverage'
            ? e.ref.trim()
            : (v.coverage.memberReference ?? '');

    if (coverageType === 'panel' && e.key === 'Coverage' && !reference) {
        e.err = 'Type the member or staff reference first.';

        return;
    }

    const panelChanged =
        coverageType !== v.coverage.type ||
        panelId !== (v.coverage.panelId ?? '');
    saving.value = true;
    router.patch(
        visitHref(row.visitNumber),
        {
            expected_branch_id: props.branchId ?? 0,
            lock_version: v.lockVersion,
            queue_lock_version: v.queue?.lockVersion ?? null,
            visit_type: e.key === 'Visit type' ? e.val : v.visitType,
            assigned_doctor_user_id:
                e.key === 'Doctor and room'
                    ? Number(e.val) || ''
                    : (v.doctor?.id ?? ''),
            ...(v.visitReasons.structured.length
                ? {
                      visit_reason_public_ids:
                          e.key === 'Visit reasons'
                              ? e.reasons
                              : v.visitReasons.structured.map(
                                    (reason) => reason.publicId,
                                ),
                  }
                : {}),
            priority: v.priority,
            coverage_type: coverageType,
            panel_id: coverageType === 'panel' ? panelId : '',
            coverage_member_reference:
                coverageType === 'panel' ? reference : '',
            coverage_panel_note: panelChanged
                ? ''
                : (v.coverage.panelNote ?? ''),
            panel_note_panel_id: coverageType === 'panel' ? panelId : '',
            panel_note_idempotency_key: crypto.randomUUID(),
            ...(e.key === 'Visit notes' ? { visit_note: e.val } : {}),
            from: props.from === 'queue' ? 'queue' : 'board',
            board_tab:
                new URLSearchParams(window.location.search).get('tab') ?? '',
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                if (editing.value) {
                    editing.value.err =
                        Object.values(errors)[0] ?? 'The change was not saved.';
                }
            },
            onSuccess: () => {
                editing.value = null;
                quick.value = null;
                emit('saved');
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
};
const tiles = computed(() => {
    const row = props.row;

    if (!row) {
        return [];
    }

    const panel =
        row.coverageLabel !== 'Self-pay' && row.coverageLabel !== 'OTC';

    return [
        { k: 'Arrived', v: row.arrivedTime, pen: false },
        { k: 'Duration', v: duration.value, pen: false },
        {
            k: 'Visit type',
            v: row.visitType === 'otc' ? 'Medicine only (OTC)' : 'Consultation',
            pen: true,
        },
        {
            k: 'Coverage',
            v: panel
                ? [
                      row.coverageLabel,
                      row.details?.memberReference,
                      row.panelNote,
                  ]
                      .filter(Boolean)
                      .join(' · ')
                : 'Self-pay',
            pen: true,
        },
        {
            k: 'Doctor and room',
            v: [doctorDisplayName(row.doctorName) || 'Auto', row.callRoom]
                .filter(Boolean)
                .join(' · '),
            pen: row.statusTone === 'waiting' || row.statusLabel === 'Triage',
        },
        { k: 'Visit reasons', v: row.visitNotes || '·', pen: true },
        { k: 'Visit notes', v: row.visitNote || '·', pen: true },
        { k: 'Phone', v: row.details?.phone ?? 'Not recorded', pen: false },
    ];
});
const notReadyLine = computed(() => {
    const hold = props.row?.callHold;

    if (!hold?.active && !hold?.overridden) {
        return null;
    }

    return hold.active
        ? `Not ready to call: ${hold.reason}. The doctor's Call next skips this patient.`
        : `Overridden by doctor: ${hold.reason}`;
});
const showMain = computed(
    () => !!props.main && !(props.viewOnly && props.main.kind === 'emit'),
);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            v-if="row"
            :show-close-button="false"
            class="flex max-h-[calc(100vh-40px)] w-[min(640px,calc(100vw-24px))] max-w-none flex-col gap-0 overflow-hidden rounded-[22px] border-0 p-0 text-[14px] leading-[1.45] shadow-[0_18px_50px_rgba(0,0,0,0.18),0_1px_2px_rgba(0,0,0,0.06)] sm:max-w-none"
            data-testid="visit-row-dialog"
            @open-auto-focus.prevent
        >
            <DialogHeader
                class="flex-row items-start justify-between gap-2.5 px-5 pt-[18px] pb-2.5 text-left"
            >
                <div class="min-w-0">
                    <DialogTitle class="text-[19px] font-bold">
                        {{ row.queueNumber ?? '—' }} · {{ row.patientName }}
                    </DialogTitle>
                    <DialogDescription
                        class="flex flex-wrap items-center gap-2 text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                    >
                        <span>{{ subline }}</span>
                    </DialogDescription>
                </div>
                <button
                    type="button"
                    aria-label="Close"
                    class="grid size-[34px] shrink-0 place-items-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10"
                    @click="close"
                >
                    ×
                </button>
            </DialogHeader>

            <div class="flex flex-col gap-3 overflow-y-auto px-5 pt-1.5 pb-4">
                <div class="flex flex-wrap gap-1.5">
                    <span
                        class="rounded-full px-2.5 py-[3px] text-[12px] font-bold"
                        :class="statusChip(row)"
                        >{{ row.statusLabel }}</span
                    >
                    <span
                        class="rounded-full px-2.5 py-[3px] text-[12px] font-bold"
                        :class="GREY_CHIP"
                        >{{ coverageChip }}</span
                    >
                    <span
                        v-if="row.doctorName"
                        class="rounded-full px-2.5 py-[3px] text-[12px] font-bold"
                        :class="GREY_CHIP"
                        >{{ doctorDisplayName(row.doctorName) }}</span
                    >
                    <span
                        v-if="row.priority === 'urgent'"
                        class="rounded-full bg-[#c7141f] px-2.5 py-[3px] text-[12px] font-bold text-white"
                        >Urgent</span
                    >
                    <span
                        v-if="row.triage?.triaged"
                        class="rounded-full px-2.5 py-[3px] text-[12px] font-bold"
                        :class="
                            row.triage.zone
                                ? ZONE_CHIP[row.triage.zone]
                                : GREY_CHIP
                        "
                        >{{ triageLabel(row.triage.zone) }}</span
                    >
                    <span
                        v-if="row.returnedFromDispensary"
                        class="rounded-full px-2.5 py-[3px] text-[12px] font-bold"
                        :class="GREY_CHIP"
                        >Returned</span
                    >
                </div>

                <dl
                    class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-2"
                >
                    <div
                        v-for="tile in tiles"
                        :key="tile.k"
                        class="rounded-xl border px-2.5 py-2"
                        :class="
                            editing?.key === tile.k
                                ? 'border-[#007aff] bg-card'
                                : 'border-transparent bg-[#f5f5f7] dark:bg-white/5'
                        "
                    >
                        <div class="flex items-center gap-1">
                            <dt
                                class="flex-1 text-[12px] text-[#6e6e73] dark:text-muted-foreground"
                            >
                                {{ tile.k }}
                            </dt>
                            <button
                                v-if="
                                    tile.pen &&
                                    canEdit &&
                                    editing?.key !== tile.k
                                "
                                type="button"
                                :aria-label="`Change ${tile.k}`"
                                :title="`Change ${tile.k}`"
                                class="grid size-6 place-items-center rounded-full border border-black/[0.12] bg-white text-[13px] leading-none text-[#006ae0] dark:border-white/20 dark:bg-card"
                                @click="startEdit(tile.k)"
                            >
                                ✎
                            </button>
                        </div>
                        <dd
                            v-if="editing?.key === tile.k"
                            class="mt-1 flex flex-col gap-1.5"
                        >
                            <OperationalSelect
                                v-if="editOptions.length"
                                v-model="editing.val"
                                :label="tile.k"
                                :options="editOptions"
                                trigger-class="border-0 !h-[34px] !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] bg-card dark:!border-white/20"
                            />
                            <VisitReasonPicker
                                v-else-if="tile.k === 'Visit reasons'"
                                v-model="editing.reasons"
                                v-model:selected="editing.selected"
                            />
                            <input
                                v-else-if="quick"
                                v-model="editing.val"
                                :aria-label="tile.k"
                                maxlength="500"
                                class="h-[34px] w-full rounded-[10px] border-[1px] border-solid border-[#c7c7cc] bg-card px-3 dark:border-white/20"
                            />
                            <input
                                v-if="
                                    tile.k === 'Coverage' &&
                                    editing.val !== 'self_pay'
                                "
                                v-model="editing.ref"
                                placeholder="Member or staff reference"
                                aria-label="Member or staff reference"
                                maxlength="100"
                                class="h-[34px] w-full rounded-[10px] border-[1px] border-solid border-[#c7c7cc] bg-card px-3 dark:border-white/20"
                            />
                            <span
                                v-if="editing.err"
                                role="alert"
                                class="text-[12px] text-[#a3121c] dark:text-red-300"
                                >{{ editing.err }}</span
                            >
                            <span class="flex gap-1.5">
                                <button
                                    type="button"
                                    class="flex-1 rounded-full bg-[#006ae0] px-2.5 py-1.5 text-[13px] font-semibold text-white disabled:opacity-45"
                                    :disabled="saving || !quick"
                                    @click="saveEdit"
                                >
                                    ✓ Save
                                </button>
                                <button
                                    type="button"
                                    aria-label="Cancel"
                                    class="rounded-full border border-black/15 bg-white px-3 py-1.5 text-[13px] dark:border-white/20 dark:bg-card"
                                    @click="editing = null"
                                >
                                    ✕
                                </button>
                            </span>
                        </dd>
                        <dd
                            v-else
                            class="text-[13px] font-semibold break-words"
                            :class="{ 'cursor-pointer': tile.pen && canEdit }"
                            @click="tile.pen && canEdit && startEdit(tile.k)"
                        >
                            {{ tile.v }}
                        </dd>
                    </div>
                </dl>

                <div v-if="journey.length">
                    <span
                        class="mb-1 block text-[12px] font-semibold text-[#3a3a3c] dark:text-foreground/80"
                        >Journey today</span
                    >
                    <ol>
                        <li
                            v-for="step in journey"
                            :key="step.what"
                            class="flex items-center gap-2.5 py-1.5"
                        >
                            <span
                                class="size-3.5 shrink-0 rounded-full"
                                :class="
                                    step.at
                                        ? 'bg-[#007aff]'
                                        : 'bg-[#d1d1d6] dark:bg-white/20'
                                "
                                aria-hidden="true"
                            ></span>
                            <span
                                class="flex-1"
                                :class="
                                    step.at
                                        ? 'font-semibold'
                                        : 'text-[#6e6e73] dark:text-muted-foreground'
                                "
                                >{{ step.what }}</span
                            >
                            <span
                                class="text-[13px] text-[#6e6e73] tabular-nums dark:text-muted-foreground"
                                >{{ step.at }}</span
                            >
                            <span
                                class="w-[70px] text-right text-[12px] font-bold tabular-nums"
                                :class="
                                    (step.minutes ?? 0) > 20
                                        ? 'text-[#c7141f]'
                                        : 'text-[#6e6e73] dark:text-muted-foreground'
                                "
                                >{{
                                    step.minutes !== null
                                        ? `${step.minutes} min`
                                        : ''
                                }}</span
                            >
                        </li>
                    </ol>
                </div>

                <div
                    v-if="!viewOnly && notReadyLine"
                    class="rounded-[10px] bg-[#fde7e9] px-2.5 py-2 text-[13px] font-semibold break-words text-[#a3121c] dark:bg-red-500/15 dark:text-red-300"
                >
                    {{ notReadyLine }}
                </div>
                <CallReadinessActions
                    v-if="!viewOnly && branchId"
                    :row="row"
                    :branch-id="branchId"
                    :from="from ?? 'queue'"
                    variant="select"
                    @changed="emit('saved')"
                />

                <!-- Her pick B (20 Dec 2026): every other action is a small icon with its name, always visible. -->
                <div
                    v-if="items.length"
                    class="flex flex-wrap gap-x-0.5 gap-y-1 border-t border-black/[0.07] pt-2.5 dark:border-white/10"
                    data-testid="visit-row-actions"
                >
                    <template v-for="item in items" :key="item.key">
                        <Link
                            v-if="item.href"
                            :href="item.href"
                            :title="item.label"
                            class="flex w-[72px] flex-col items-center gap-1 rounded-xl text-center text-[12px] leading-[1.25] font-semibold text-[#3a3a3c] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:text-foreground/80"
                            ><span
                                class="grid size-10 place-items-center rounded-xl bg-[#f5f5f7] text-[#1d1d1f] dark:bg-white/10 dark:text-foreground"
                                ><component
                                    :is="item.icon"
                                    class="size-[18px]"
                                    aria-hidden="true" /></span
                            >{{ item.label }}</Link
                        >
                        <button
                            v-else
                            type="button"
                            :disabled="item.disabled || busy"
                            :title="item.title ?? item.label"
                            class="flex w-[72px] flex-col items-center gap-1 rounded-xl text-center text-[12px] leading-[1.25] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-45"
                            :class="
                                item.danger
                                    ? 'text-[#a3121c] dark:text-red-300'
                                    : 'text-[#3a3a3c] dark:text-foreground/80'
                            "
                            :data-action="item.key"
                            @click="item.event && run(item.event)"
                        >
                            <span
                                class="grid size-10 place-items-center rounded-xl"
                                :class="
                                    item.danger
                                        ? 'bg-[#fde7e9] text-[#a3121c] dark:bg-red-500/15 dark:text-red-300'
                                        : 'bg-[#f5f5f7] text-[#1d1d1f] dark:bg-white/10 dark:text-foreground'
                                "
                                ><component
                                    :is="item.icon"
                                    class="size-[18px]"
                                    aria-hidden="true"
                            /></span>
                            {{ item.label }}
                        </button>
                    </template>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <template v-if="showMain && main">
                        <Link
                            v-if="main.kind === 'link'"
                            :href="main.href"
                            class="rounded-full border border-[#006ae0] bg-[#006ae0] px-4 py-2.5 font-bold text-white"
                            >{{ main.label }}</Link
                        >
                        <button
                            v-else
                            type="button"
                            class="rounded-full border border-[#006ae0] bg-[#006ae0] px-4 py-2.5 font-bold text-white disabled:opacity-45"
                            :disabled="busy || main.disabled"
                            :title="main.title"
                            :data-main-action="row.visitNumber"
                            @click="runMain"
                        >
                            {{ main.label }}
                        </button>
                    </template>
                    <button
                        type="button"
                        class="rounded-full border border-black/15 bg-white px-4 py-2.5 font-bold text-[#1d1d1f] dark:border-white/20 dark:bg-card dark:text-foreground"
                        @click="close"
                    >
                        Close
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
