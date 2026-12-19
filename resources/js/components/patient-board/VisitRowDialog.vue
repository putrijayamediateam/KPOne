<script setup lang="ts">
// Clinic operation build (owner, 19-20 Dec 2026, from the prototype): a board row opens this pop-up instead of showing
// buttons and a menu on the row. It holds the row's details (the old chevron details), the journey today, the not-ready
// flag and every action the row menu offered, as small icon buttons (her pick B), with the row's one main step and Close
// at the bottom. Every action calls the same route through the same event or link as before.
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    BellRing,
    ClipboardList,
    FileText,
    HeartPulse,
    Megaphone,
    Pencil,
    Pill,
    Receipt,
    RotateCcw,
    Stethoscope,
    Syringe,
    UserRound,
    XCircle,
} from '@lucide/vue';
import { computed } from 'vue';
import type { Component } from 'vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import CallReadinessActions from '@/components/queue/CallReadinessActions.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { DisclosureText } from '@/components/ui/disclosure';
import { doctorDisplayName } from '@/lib/presentation';
import type { PatientBoardRow } from '@/types';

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

    const list: Array<Item | false> = [
        row.can.viewPatient && {
            key: 'patient',
            label: 'View Patient',
            icon: UserRound,
            href: patientHref(row.patientNumber),
        },
        !!row.triageViewUrl && {
            key: 'triage',
            label: 'View triage',
            icon: HeartPulse,
            href: row.triageViewUrl,
        },
        canViewVisit.value &&
            !sameAsMain('visit') && {
                key: 'visit',
                label: 'Visit details',
                icon: ClipboardList,
                href: visitHref(row.visitNumber),
            },
    ];

    if (!props.viewOnly) {
        list.push(
            !!row.can.update && {
                key: 'edit',
                label: 'Edit visit',
                icon: Pencil,
                href: `${visitHref(row.visitNumber)}/edit`,
            },
            !!row.can.sendToWaiting &&
                !sameAsMain('sendToWaiting') && {
                    key: 'sendToWaiting',
                    label: 'Send to Waiting',
                    icon: ArrowRightLeft,
                    event: 'sendToWaiting',
                },
            !!row.can.call &&
                !sameAsMain('call') && {
                    key: 'call',
                    label: 'Call In',
                    icon: Megaphone,
                    event: 'call',
                    disabled: !!row.callHold?.active,
                    title: row.callHold?.active
                        ? `Not ready to call: ${row.callHold.reason}`
                        : undefined,
                },
            !!row.can.call &&
                !!row.callHold?.active &&
                !!row.callHold.canOverride && {
                    key: 'override',
                    label: 'Override flag and call',
                    icon: BellRing,
                    event: 'call',
                },
            !!row.can.recall && {
                key: 'recall',
                label: 'Call again',
                icon: RotateCcw,
                event: 'recall',
            },
            !!row.can.callTreatment && {
                key: 'callTreatment',
                label: 'Call to treatment room',
                icon: Syringe,
                event: 'callTreatment',
            },
            !!row.can.openConsultation &&
                !sameAsMain('openConsultation') && {
                    key: 'openConsultation',
                    label: 'Open Consultation',
                    icon: Stethoscope,
                    event: 'openConsultation',
                },
            !!row.can.callDispensary &&
                !sameAsMain('callDispensary') && {
                    key: 'callDispensary',
                    label: 'Call to Dispensary',
                    icon: Megaphone,
                    event: 'callDispensary',
                },
            !!row.can.dispense &&
                !sameAsMain('dispense') && {
                    key: 'dispense',
                    label: 'Dispense',
                    icon: Pill,
                    event: 'dispense',
                },
            !!row.can.openDispensary &&
                !!row.dispensaryUrl &&
                !sameAsMain('openDispensary') && {
                    key: 'openDispensary',
                    label: 'Open Dispensary',
                    icon: Pill,
                    href: row.dispensaryUrl,
                },
            !!row.historyUrl && {
                key: 'invoices',
                label: 'Invoices',
                icon: FileText,
                href: row.historyUrl,
            },
            !!row.can.openBilling &&
                !!row.billingUrl &&
                !sameAsMain('openBilling') && {
                    key: 'openBilling',
                    label: 'Open Billing',
                    icon: Receipt,
                    href: row.billingUrl,
                },
            row.can.cancel && {
                key: 'cancel',
                label: 'Cancel Visit',
                icon: XCircle,
                event: 'cancel',
                danger: true,
            },
        );
    }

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
const triagedAt = computed(
    () =>
        props.row?.details?.timeline?.find((step) => step.what === 'Triaged')
            ?.at ?? null,
);
const statusWord = computed(() =>
    props.row?.statusLabel === 'Serving Now'
        ? 'Serving now'
        : (props.row?.statusLabel ?? ''),
);
const showMain = computed(
    () => !!props.main && !(props.viewOnly && props.main.kind === 'emit'),
);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent
            v-if="row"
            class="max-h-[calc(100vh-40px)] w-[min(720px,calc(100vw-24px))] max-w-none overflow-y-auto rounded-[22px] p-0 sm:max-w-none"
            data-testid="visit-row-dialog"
            @open-auto-focus.prevent
        >
            <DialogHeader class="px-5 pt-5">
                <DialogTitle class="text-[19px]">
                    {{ row.queueNumber ?? '—' }} · {{ row.patientName }}
                </DialogTitle>
                <DialogDescription class="flex flex-wrap items-center gap-2">
                    <span class="tabular-nums"
                        >{{ row.patientNumber }} · {{ row.visitNumber }}</span
                    >
                    <WhatsAppLink
                        :can-whatsapp="row.canWhatsapp"
                        :route-key="row.visitNumber"
                        context="visit"
                        compact
                    />
                </DialogDescription>
            </DialogHeader>

            <div class="flex flex-col gap-3 px-5 pb-2">
                <div class="flex flex-wrap gap-1.5">
                    <span
                        class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold"
                        >{{ statusWord }}</span
                    >
                    <span
                        v-if="row.priority === 'urgent'"
                        class="rounded-full bg-destructive/10 px-2.5 py-0.5 text-xs font-semibold text-destructive"
                        >Urgent</span
                    >
                    <span
                        v-if="row.callHold?.active"
                        class="rounded-full bg-warning/10 px-2.5 py-0.5 text-xs font-semibold text-warning-strong"
                        >Not ready to call</span
                    >
                    <span
                        v-if="row.triage?.triaged"
                        class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold"
                        >{{ triageLabel(row.triage.zone) }}</span
                    >
                    <span
                        v-else-if="row.triage && !row.triage.triaged"
                        class="rounded-full border border-dashed px-2.5 py-0.5 text-xs text-muted-foreground"
                        >No triage yet</span
                    >
                    <span
                        v-if="row.returnedFromDispensary"
                        class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold"
                        >Returned</span
                    >
                </div>

                <dl
                    class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-2 text-[13px]"
                >
                    <div class="rounded-xl bg-muted/60 px-2.5 py-2">
                        <dt class="text-[11px] text-muted-foreground">
                            Coverage
                        </dt>
                        <dd class="font-medium">
                            {{ row.coverageLabel }}
                            <template v-if="row.details?.memberReference">
                                · {{ row.details.memberReference }}</template
                            >
                            <span
                                v-if="row.panelNote"
                                class="block text-xs font-normal text-muted-foreground"
                                >{{ row.panelNote }}</span
                            >
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/60 px-2.5 py-2">
                        <dt class="text-[11px] text-muted-foreground">
                            Doctor and room
                        </dt>
                        <dd class="font-medium">
                            {{ doctorDisplayName(row.doctorName) }}
                            <template v-if="row.callRoom">
                                · {{ row.callRoom }}</template
                            >
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/60 px-2.5 py-2">
                        <dt class="text-[11px] text-muted-foreground">
                            Arrived
                        </dt>
                        <dd class="font-medium tabular-nums">
                            {{ row.arrivedDate }} · {{ row.arrivedTime }}
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/60 px-2.5 py-2">
                        <dt class="text-[11px] text-muted-foreground">
                            Duration
                        </dt>
                        <dd class="font-medium tabular-nums">
                            {{ row.durationLabel }}
                        </dd>
                    </div>
                    <div
                        v-if="row.completedAt"
                        class="rounded-xl bg-muted/60 px-2.5 py-2"
                    >
                        <dt class="text-[11px] text-muted-foreground">
                            Completed
                        </dt>
                        <dd class="font-medium tabular-nums">
                            {{ row.completedAt }}
                        </dd>
                    </div>
                    <div
                        v-if="row.triage?.triaged"
                        class="rounded-xl bg-muted/60 px-2.5 py-2"
                    >
                        <dt class="text-[11px] text-muted-foreground">
                            Triage
                        </dt>
                        <dd class="font-medium">
                            {{ triageLabel(row.triage.zone) }}
                            <template v-if="triagedAt">
                                · {{ triagedAt }}</template
                            >
                        </dd>
                    </div>
                    <div class="rounded-xl bg-muted/60 px-2.5 py-2">
                        <dt class="text-[11px] text-muted-foreground">Phone</dt>
                        <dd class="font-medium tabular-nums">
                            {{ row.details?.phone ?? 'Not recorded' }}
                        </dd>
                    </div>
                    <div
                        class="col-span-full rounded-xl bg-muted/60 px-2.5 py-2"
                    >
                        <dt class="text-[11px] text-muted-foreground">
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
                </dl>

                <div v-if="row.details?.timeline?.length">
                    <div class="mb-1 text-xs font-medium text-muted-foreground">
                        Journey today
                    </div>
                    <ol class="flex flex-col gap-1 text-[13px]">
                        <li
                            v-for="step in row.details.timeline"
                            :key="step.at + step.what"
                            class="flex items-center gap-2"
                        >
                            <span
                                class="size-2.5 shrink-0 rounded-full bg-primary/70"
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
                    v-if="
                        !viewOnly &&
                        (row.callHold?.active ||
                            row.callHold?.overridden ||
                            branchId)
                    "
                    class="flex flex-wrap items-center gap-2"
                >
                    <span
                        v-if="row.callHold?.active || row.callHold?.overridden"
                        class="block w-full rounded-[10px] bg-destructive/10 p-2 text-[13px] font-semibold break-words text-destructive"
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
                        @changed="emit('readinessChanged')"
                    />
                </div>

                <!-- Her pick B (20 Dec 2026): every other action is a small icon with its name, always visible. -->
                <div
                    v-if="items.length"
                    class="flex flex-wrap gap-x-0.5 gap-y-2 border-t pt-3"
                    data-testid="visit-row-actions"
                >
                    <template v-for="item in items" :key="item.key">
                        <Link
                            v-if="item.href"
                            :href="item.href"
                            class="flex w-[76px] flex-col items-center gap-1 rounded-xl py-1 text-center text-[11px] leading-tight font-semibold text-foreground hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            ><span
                                class="grid size-10 place-items-center rounded-xl bg-muted"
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
                            :title="item.title"
                            class="flex w-[76px] flex-col items-center gap-1 rounded-xl py-1 text-center text-[11px] leading-tight font-semibold hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-45"
                            :class="
                                item.danger
                                    ? 'text-destructive'
                                    : 'text-foreground'
                            "
                            :data-action="item.key"
                            @click="item.event && run(item.event)"
                        >
                            <span
                                class="grid size-10 place-items-center rounded-xl"
                                :class="
                                    item.danger
                                        ? 'bg-destructive/10'
                                        : 'bg-muted'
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
            </div>

            <DialogFooter class="border-t px-5 py-4 sm:justify-end">
                <Button variant="outline" class="rounded-full" @click="close"
                    >Close</Button
                >
                <template v-if="showMain && main">
                    <Button
                        v-if="main.kind === 'link'"
                        as-child
                        class="rounded-full"
                        ><Link :href="main.href">{{ main.label }}</Link></Button
                    >
                    <Button
                        v-else
                        class="rounded-full"
                        :disabled="busy || main.disabled"
                        :title="main.title"
                        :data-main-action="row.visitNumber"
                        @click="runMain"
                        >{{ main.label }}</Button
                    >
                </template>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
