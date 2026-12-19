<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Ban, ListOrdered } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { formatDate, formatDateTime } from '@/lib/presentation';
import { queuePresentationLabel } from '@/lib/r1c2-presentation';
import type RegistrationBoardPage from '@/pages/Registration/Index.vue';
import type { BranchContext, VisitDetail } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patient Registration', href: '/registration' }],
    },
});
const props = defineProps<{
    visit: VisitDetail;
    attendanceCopies: { id: number; number: string }[];
    /** Page review (7 Dec 2026): drawn blurred and inert behind Edit visit, without its own page title. */
    backdrop?: boolean;
    /** The Registration board behind the pop-up (deferred). */
    board?: InstanceType<typeof RegistrationBoardPage>['$props'] | null;
}>();

// CL3 follow-up (Daniel): the same labels as the patient form, never the raw stored value.
const sexLabels: Record<string, string> = {
    female: 'Female',
    male: 'Male',
    indeterminate: 'Indeterminate',
    unknown: 'Unknown',
};
const sexLabel = (sex: string) => sexLabels[sex] ?? sex;
const page = usePage<{
    branchContext: BranchContext;
    auth: { permissions: string[] };
}>();
const attendanceBranchChanged = ref(false);
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        attendanceBranchChanged.value = true;
    },
);
const canCreate = computed(() =>
    page.props.auth.permissions.includes('visits.create.branch'),
);
// UX-2 (S1-005): the MC page needs the doctor's consultation record. Offer the link only
// once the server says that record exists; otherwise say why there is none instead of
// linking to a 404.
const canViewMedicalCertificates = computed(
    () =>
        page.props.auth.permissions.includes(
            'medical_certificates.view.branch',
        ) && props.visit.visitType === 'consultation',
);
// CL3: the Documents card shows only when it has something to show (the same rules as the links inside it).
const showDocuments = computed(
    () =>
        canViewMedicalCertificates.value ||
        (!attendanceBranchChanged.value &&
            (props.attendanceCopies?.length ?? 0) > 0 &&
            page.props.auth.permissions.includes(
                'attendance_documents.view.branch',
            ) &&
            page.props.auth.permissions.includes(
                'attendance_documents.print.branch',
            )),
);
const cancelling = ref(false);
const cancelForm = useForm({
    expected_branch_id: page.props.branchContext?.active?.id ?? 0,
    lock_version: props.visit.lockVersion,
    queue_lock_version: props.visit.queue?.lockVersion ?? null,
    cancellation_reason: '',
});
const queueForm = useForm({
    from: 'registration',
    expected_branch_id: page.props.branchContext?.active?.id ?? 0,
    visit_lock_version: props.visit.lockVersion,
});
const sendToWaiting = () => {
    queueForm.post(`/visits/${props.visit.visitNumber}/queue`);
};
const queueError = (key: string) =>
    (queueForm.errors as Record<string, string>)[key];
const cancelError = (key: string) =>
    (cancelForm.errors as Record<string, string>)[key];
const submitCancel = () => {
    cancelForm.patch(`/visits/${props.visit.visitNumber}/cancel`, {
        preserveState: true,
    });
};

// Page review (owner, 7 Dec 2026): layout B. The patient leads the page and a journey line shows where the visit is
// now, from the visit and queue status the page already has (only the registered and queued times are known here).
const initials = computed(() =>
    props.visit.patient.fullName
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join(''),
);
const ageYears = computed(() => {
    const born = props.visit.patient.dateOfBirth
        ? new Date(props.visit.patient.dateOfBirth)
        : null;

    if (!born) {
        return null;
    }

    const today = new Date();

    return (
        today.getFullYear() -
        born.getFullYear() -
        (today < new Date(today.getFullYear(), born.getMonth(), born.getDate())
            ? 1
            : 0)
    );
});
const timeOf = (iso?: string | null) =>
    iso
        ? new Date(iso).toLocaleTimeString('en-US', {
              hour: 'numeric',
              minute: '2-digit',
              timeZone: props.visit.branch.timezone,
          })
        : '';
type JourneyState = 'done' | 'now' | 'next' | 'stopped';
const journey = computed(() => {
    const visit = props.visit;
    const queue = visit.queue;
    const coverage = visit.coverage.panelName ?? 'Self-pay';
    const registered = {
        key: 'registered',
        label: 'Registered',
        detail: timeOf(visit.registeredAt),
    };
    const waiting = {
        key: 'waiting',
        label: 'Waiting',
        detail: queue ? queue.queueNumber : 'Not in the queue yet',
    };

    if (visit.status === 'cancelled') {
        return [
            { ...registered, state: 'done' as JourneyState },
            ...(queue ? [{ ...waiting, state: 'done' as JourneyState }] : []),
            {
                key: 'cancelled',
                label: 'Cancelled',
                detail: timeOf(visit.cancelledAt),
                state: 'stopped' as JourneyState,
            },
        ];
    }

    const steps =
        visit.visitType === 'otc'
            ? [
                  registered,
                  { key: 'dispensary', label: 'Dispensary', detail: 'OTC' },
                  { key: 'completed', label: 'Completed', detail: '' },
              ]
            : [
                  registered,
                  waiting,
                  {
                      key: 'doctor',
                      label: 'With doctor',
                      detail: visit.doctor?.name ?? 'Any doctor',
                  },
                  {
                      key: 'billing',
                      label: 'Billing',
                      detail:
                          queue?.removalReason === 'sent_to_dispensary'
                              ? 'At dispensary'
                              : coverage,
                  },
                  { key: 'completed', label: 'Completed', detail: '' },
              ];
    const last = steps.length - 1;
    const at =
        visit.status === 'completed'
            ? last
            : visit.visitType === 'otc'
              ? 1
              : !queue
                ? 0
                : queue.status === 'waiting'
                  ? 1
                  : queue.status === 'serving'
                    ? 2
                    : 3;

    return steps.map((step, index) => ({
        ...step,
        state: (index < at || (index === at && visit.status === 'completed')
            ? 'done'
            : index === at
              ? 'now'
              : 'next') as JourneyState,
    }));
});
// Redesign round 2 (owner, 9 Dec 2026, layout B): the visit's island says where the visit is now and, while it is open,
// how long the patient has been in the clinic (from the registered time the page already has; no new server data).
const islandStepLabel: Record<string, string> = {
    registered: 'Registered',
    waiting: 'Waiting',
    doctor: 'With the doctor',
    billing: 'At billing',
    dispensary: 'At dispensary',
    completed: 'Completed',
    cancelled: 'Cancelled',
};
const islandStep = computed(() => {
    if (props.visit.status === 'completed') {
        return 'Completed';
    }

    const now = journey.value.find(
        (step) => step.state === 'now' || step.state === 'stopped',
    );

    return now ? (islandStepLabel[now.key] ?? now.label) : 'Registered';
});
const visitOpen = computed(
    () => !['completed', 'cancelled'].includes(props.visit.status),
);
const nowTick = ref(Date.now());
let tickTimer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    // Only an open visit counts up; a closed one needs no timer.
    if (!visitOpen.value) {
        return;
    }

    tickTimer = setInterval(() => (nowTick.value = Date.now()), 60_000);
});
onBeforeUnmount(() => clearInterval(tickTimer));
const timeInClinic = computed(() => {
    if (!visitOpen.value || !props.visit.registeredAt) {
        return '';
    }

    const minutes = Math.max(
        0,
        Math.floor(
            (nowTick.value - new Date(props.visit.registeredAt).getTime()) /
                60_000,
        ),
    );

    if (minutes < 60) {
        return `${minutes} min`;
    }

    const hours = Math.floor(minutes / 60);

    return hours < 24
        ? `${hours} h ${minutes % 60} m`
        : `${Math.floor(hours / 24)} d ${hours % 24} h`;
});
const journeyDotClass: Record<JourneyState, string> = {
    done: 'bg-primary text-primary-foreground',
    now: 'bg-card ring-2 ring-primary ring-inset',
    next: 'bg-card ring-1 ring-border ring-inset',
    stopped: 'bg-destructive text-white',
};
const consultationLabel = computed(() => {
    const queue = props.visit.queue;

    if (
        props.visit.status === 'completed' ||
        (props.visit.hasConsultation && queue?.status === 'removed')
    ) {
        return { text: 'Done', tone: 'bg-success/12 text-success' };
    }

    return props.visit.hasConsultation || queue?.status === 'serving'
        ? { text: 'With the doctor', tone: 'bg-primary/10 text-primary' }
        : { text: 'Not started', tone: 'bg-muted text-muted-foreground' };
});
const showConsultationStep = computed(
    () =>
        props.visit.visitType === 'consultation' &&
        props.visit.status !== 'cancelled',
);
// Quick reasons fill the box; the reason stays free text (the server rule is unchanged).
const quickCancelReasons = [
    'Patient left before consultation',
    'Registered twice',
    'Wrong branch',
];

// DSP-25: the case status in words on the Director's Dispensary card.
const dispensaryStatusLabel: Record<string, string> = {
    pending: 'Waiting to start',
    dispensing: 'Dispensing',
    returned_to_doctor: 'Returned to doctor',
    awaiting_doctor_check: "Waiting for doctor's check",
    completed: 'Completed',
};
</script>

<template>
    <Head v-if="!backdrop" :title="visit.visitNumber" />
    <BoardDialogFrame
        :board="board"
        :bare="backdrop"
        close-href="/registration"
        width="980px"
    >
        <main class="flex w-full flex-1 flex-col gap-4 p-4 md:p-6">
            <!-- Clean Look port (demo VisitDetails): title row, a blue visit banner, then the cards. -->
            <div class="flex flex-wrap items-center gap-3">
                <BackLink href="/registration" label="Registration" />
                <h1
                    class="text-[26px] font-semibold tracking-[-0.02em] text-foreground"
                >
                    Visit details
                </h1>
                <span class="text-[13px] text-muted-foreground"
                    >Front desk · Registration · {{ visit.visitNumber }}</span
                >
                <div
                    class="flex w-full flex-wrap items-center gap-2 sm:ml-auto sm:w-auto"
                >
                    <Button
                        v-if="visit.can.triage"
                        variant="outline"
                        as-child
                        class="rounded-full"
                        ><Link :href="`/visits/${visit.visitNumber}/triage`"
                            >Triage</Link
                        ></Button
                    ><Button
                        v-if="canCreate"
                        variant="outline"
                        as-child
                        class="rounded-full"
                        ><Link href="/registration/create"
                            >Register another patient</Link
                        ></Button
                    >
                    <Button
                        v-if="visit.can.sendToWaiting"
                        class="rounded-full"
                        :disabled="queueForm.processing"
                        @click="sendToWaiting"
                    >
                        <ListOrdered class="size-4" />
                        {{
                            queueForm.processing
                                ? 'Sending…'
                                : 'Send to Waiting'
                        }}
                    </Button>
                    <!-- Owner, 9 Dec 2026: every island is dark and sits at the right end of the first row under the title. -->
                    <div
                        data-testid="visit-island"
                        class="flex min-h-11 max-w-full items-center gap-2 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-3.5 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 dark:bg-[#2c2c2e]"
                        :class="visit.can.update ? '' : 'pr-3.5'"
                    >
                        <span
                            aria-hidden="true"
                            :class="
                                visit.status === 'cancelled'
                                    ? 'bg-destructive'
                                    : visitOpen
                                      ? 'bg-[#30d158]'
                                      : 'bg-white/50'
                            "
                            class="size-2 shrink-0 rounded-full"
                        ></span>
                        <span class="font-medium whitespace-nowrap"
                            ><template v-if="visit.queue"
                                >{{ visit.queue.queueNumber }} · </template
                            >{{ islandStep }}</span
                        >
                        <span
                            v-if="timeInClinic"
                            class="whitespace-nowrap text-white/60"
                            >· {{ timeInClinic }} in clinic</span
                        >
                        <Button
                            v-if="visit.can.update"
                            :variant="
                                visit.can.sendToWaiting
                                    ? 'secondary'
                                    : 'default'
                            "
                            as-child
                            class="ml-1 min-h-11 rounded-full lg:min-h-9"
                            ><Link :href="`/visits/${visit.visitNumber}/edit`"
                                >Edit</Link
                            ></Button
                        >
                    </div>
                </div>
            </div>
            <!-- Page review (owner, 7 Dec 2026): layout B, the patient first and the visit's journey under it. -->
            <section
                class="rounded-[20px] border bg-card p-5 shadow-card max-sm:p-4"
                data-testid="visit-banner"
            >
                <div class="flex items-center gap-3">
                    <span
                        aria-hidden="true"
                        class="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary text-[15px] font-semibold text-primary-foreground max-sm:size-10 max-sm:text-[13px]"
                        >{{ initials }}</span
                    >
                    <div class="min-w-0 flex-1">
                        <Link
                            v-if="visit.can.viewPatient"
                            :href="`/patients/${encodeURIComponent(visit.patient.patientNumber)}`"
                            class="text-lg font-semibold break-words text-foreground hover:underline"
                            >{{ visit.patient.fullName }}
                            <span class="text-primary" aria-hidden="true"
                                >›</span
                            ></Link
                        >
                        <p v-else class="text-lg font-semibold break-words">
                            {{ visit.patient.fullName }}
                        </p>
                        <p class="text-[13px] text-muted-foreground">
                            <span class="font-mono">{{
                                visit.patient.patientNumber
                            }}</span>
                            ·
                            {{
                                visit.patient.dateOfBirth
                                    ? formatDate(visit.patient.dateOfBirth)
                                    : 'DOB not recorded'
                            }}<template v-if="ageYears !== null">
                                ({{ ageYears }} y)</template
                            >
                            · {{ sexLabel(visit.patient.sex) }}
                        </p>
                    </div>
                </div>
                <div
                    class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-muted-foreground"
                >
                    <p
                        class="font-mono text-[13px] font-semibold whitespace-nowrap text-foreground"
                    >
                        {{ visit.visitNumber }}
                    </p>
                    <span
                        v-if="visit.priority === 'urgent'"
                        class="inline-flex min-h-5 items-center rounded-lg bg-destructive/10 px-2 py-0.5 text-[12.5px] font-semibold whitespace-nowrap text-destructive"
                        ><span
                            class="mr-1.5 size-1.5 rounded-full bg-current"
                            aria-hidden="true"
                        ></span
                        >Urgent</span
                    >
                    <span
                        >{{ visit.branch.name }} · registered
                        {{
                            formatDateTime(
                                visit.registeredAt,
                                visit.branch.timezone,
                            )
                        }}</span
                    >
                </div>
                <ol
                    aria-label="Where this visit is"
                    data-testid="visit-journey"
                    class="mt-5 grid gap-3 sm:flex sm:gap-0"
                >
                    <li
                        v-for="(step, index) in journey"
                        :key="step.key"
                        :aria-current="
                            step.state === 'now' ? 'step' : undefined
                        "
                        class="relative flex items-center gap-3 sm:flex-1 sm:flex-col sm:gap-1.5 sm:text-center"
                    >
                        <span
                            v-if="index < journey.length - 1"
                            aria-hidden="true"
                            :class="
                                step.state === 'done'
                                    ? 'bg-primary'
                                    : 'bg-border'
                            "
                            class="absolute top-6 left-[11px] h-[calc(100%-12px)] w-0.5 sm:top-[11px] sm:left-1/2 sm:h-0.5 sm:w-full"
                        ></span>
                        <span
                            aria-hidden="true"
                            :class="journeyDotClass[step.state]"
                            class="relative flex size-6 shrink-0 items-center justify-center rounded-full text-[12px] font-bold"
                            >{{
                                step.state === 'done'
                                    ? '✓'
                                    : step.state === 'stopped'
                                      ? '✕'
                                      : ''
                            }}</span
                        >
                        <span class="min-w-0">
                            <span
                                :class="
                                    step.state === 'now'
                                        ? 'font-semibold text-foreground'
                                        : step.state === 'next'
                                          ? 'text-muted-foreground'
                                          : step.state === 'stopped'
                                            ? 'font-semibold text-destructive'
                                            : 'text-foreground'
                                "
                                class="block text-[13px]"
                                >{{ step.label }}</span
                            >
                            <span
                                v-if="step.detail"
                                class="block text-[12px] break-words text-muted-foreground"
                                >{{ step.detail }}</span
                            >
                        </span>
                    </li>
                </ol>
            </section>
            <!-- CL3 (demo Visit details): the visit in the main column; documents and Cancel Visit beside it. -->
            <div class="flex flex-wrap items-start gap-4">
                <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
                    <section
                        class="rounded-[14px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/10"
                        data-testid="visit-details-card"
                    >
                        <h2 class="sr-only">Visit</h2>
                        <dl class="grid gap-3 text-sm sm:grid-cols-3">
                            <div class="min-w-0">
                                <dt class="text-[12.5px] text-muted-foreground">
                                    Type
                                </dt>
                                <dd class="mt-0.5 font-medium break-words">
                                    {{
                                        visit.visitType === 'otc'
                                            ? 'OTC'
                                            : 'Consultation'
                                    }}
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-[12.5px] text-muted-foreground">
                                    Doctor
                                </dt>
                                <dd class="mt-0.5 font-medium break-words">
                                    {{ visit.doctor?.name ?? 'No doctor' }}
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-[12.5px] text-muted-foreground">
                                    Coverage
                                </dt>
                                <dd class="mt-0.5 font-medium break-words">
                                    {{ visit.coverage.panelName ?? 'Self-pay' }}
                                </dd>
                            </div>
                        </dl>
                        <div class="mt-3 border-t border-border/70 pt-3">
                            <h2 class="font-semibold">Visit Reason</h2>
                            <template v-if="visit.visitReasons.primary">
                                <p class="mt-0.5 text-sm">
                                    <span class="font-medium">Primary:</span>
                                    {{ visit.visitReasons.primary }}
                                </p>
                                <p
                                    v-if="visit.visitReasons.additional.length"
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    <span class="font-medium text-foreground"
                                        >Additional:</span
                                    >
                                    {{
                                        visit.visitReasons.additional.join(
                                            ' · ',
                                        )
                                    }}
                                </p>
                            </template>
                            <p
                                v-else
                                class="mt-0.5 text-sm break-words whitespace-pre-wrap"
                            >
                                {{
                                    visit.visitReasons.legacy ?? 'Not recorded.'
                                }}
                            </p>
                        </div>
                    </section>
                    <section
                        v-if="visit.queue"
                        class="flex items-center justify-between rounded-[14px] border bg-card p-4 shadow-card"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="flex size-10 items-center justify-center rounded-[10px] bg-muted"
                                ><ListOrdered
                                    class="size-5 text-muted-foreground"
                            /></span>
                            <div>
                                <div
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    Consultation queue
                                </div>
                                <div class="font-mono text-2xl font-bold">
                                    {{ visit.queue.queueNumber }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{
                                        formatDate(visit.queue.operationalDate)
                                    }}
                                    ·
                                    <StatusBadge
                                        :status="visit.queue.status"
                                        :label="
                                            queuePresentationLabel({
                                                status: visit.queue.status,
                                                visitStatus: visit.status,
                                                removalReason:
                                                    visit.queue.removalReason,
                                            })
                                        "
                                    />
                                </div>
                            </div>
                        </div>
                        <Button variant="outline" as-child class="rounded-full"
                            ><Link href="/queue">Open Queue</Link></Button
                        >
                    </section>
                    <InputError
                        :message="
                            queueError('visit_lock_version') ||
                            queueError('expected_branch_id') ||
                            queueError('queue')
                        "
                    />
                    <!-- The Director's read-only consultation, in its own card beside the Dispensary one. A plain link, so nothing
                     prefetches it; every open is recorded. -->
                    <section
                        v-if="visit.consultationReview"
                        class="rounded-lg border bg-card p-4"
                        aria-labelledby="consultation-review-heading"
                        data-testid="consultation-review-card"
                    >
                        <h2
                            id="consultation-review-heading"
                            class="font-semibold"
                        >
                            Consultation
                        </h2>
                        <p class="mt-2 flex items-center gap-2 text-sm">
                            <span
                                class="size-2 rounded-full bg-foreground/60"
                                aria-hidden="true"
                            />
                            {{
                                visit.consultationReview.status ===
                                'in_progress'
                                    ? 'In progress'
                                    : visit.consultationReview.status
                            }}
                        </p>
                        <a
                            :href="visit.consultationReview.url"
                            class="mt-3 inline-flex h-11 items-center justify-center rounded-md border border-border bg-card px-4 text-sm font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-9"
                            data-testid="consultation-review-link"
                            >Open consultation (read only)</a
                        >
                    </section>
                    <!-- DSP-25 (Daniel): the Director's read-only dispensary case, in its own card under Visit Reason. A plain link, so
                     nothing prefetches it; every open is recorded. -->
                    <section
                        v-if="visit.dispensaryReview"
                        class="rounded-lg border bg-card p-4"
                        aria-labelledby="dispensary-review-heading"
                        data-testid="dispensary-review-card"
                    >
                        <h2
                            id="dispensary-review-heading"
                            class="font-semibold"
                        >
                            Dispensary
                        </h2>
                        <!-- prettier-ignore -->
                        <p class="mt-2 flex items-center gap-2 text-sm">
                        <span class="size-2 rounded-full bg-foreground/60" aria-hidden="true" />
                        {{ dispensaryStatusLabel[visit.dispensaryReview.status] ?? visit.dispensaryReview.status }}
                    </p>
                        <a
                            :href="visit.dispensaryReview.url"
                            class="mt-3 inline-flex h-11 items-center justify-center rounded-md border border-border bg-card px-4 text-sm font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-9"
                            data-testid="dispensary-review-link"
                            >Open dispensary case (read only)</a
                        >
                    </section>
                    <section
                        v-if="visit.coverage.type === 'panel'"
                        class="rounded-lg border bg-card p-4"
                    >
                        <h2 class="font-semibold">
                            Provisional Panel coverage
                        </h2>
                        <p class="mt-2 text-sm break-words">
                            {{ visit.coverage.panelName }}
                        </p>
                        <p
                            v-if="visit.coverage.memberReference"
                            class="text-sm break-words text-muted-foreground"
                        >
                            Reference: {{ visit.coverage.memberReference }}
                        </p>
                    </section>
                    <section
                        v-if="visit.status === 'cancelled'"
                        class="rounded-lg border border-muted bg-muted/20 p-4"
                    >
                        <h2 class="font-semibold">Cancelled</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                formatDateTime(
                                    visit.cancelledAt,
                                    visit.branch.timezone,
                                )
                            }}
                        </p>
                        <p class="mt-2 text-sm break-words whitespace-pre-wrap">
                            {{ visit.cancellationReason }}
                        </p>
                    </section>
                </div>
                <aside
                    aria-label="Documents and actions"
                    class="flex w-full min-w-0 flex-[1_1_280px] flex-col gap-4 lg:max-w-[320px]"
                >
                    <section
                        v-if="showDocuments"
                        class="flex flex-col gap-2 rounded-[14px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/10"
                        aria-labelledby="visit-documents-heading"
                    >
                        <h2 id="visit-documents-heading" class="font-semibold">
                            Documents
                        </h2>
                        <template
                            v-if="
                                !attendanceBranchChanged &&
                                page.props.auth.permissions.includes(
                                    'attendance_documents.view.branch',
                                ) &&
                                page.props.auth.permissions.includes(
                                    'attendance_documents.print.branch',
                                )
                            "
                        >
                            <a
                                v-for="copy in attendanceCopies"
                                :key="copy.id"
                                :href="`/visits/${visit.visitNumber}/attendance/${copy.id}`"
                                target="_blank"
                                rel="noopener"
                                class="block rounded-md border px-3 py-2 text-sm underline"
                                >Time slip — {{ copy.number }} — Open COPY /
                                print</a
                            >
                        </template>
                        <template v-if="canViewMedicalCertificates">
                            <Link
                                v-if="visit.hasConsultation"
                                :href="`/visits/${visit.visitNumber}/medical-certificates`"
                                class="text-sm underline"
                                >Medical certificates</Link
                            >
                            <p
                                v-else-if="visit.status === 'cancelled'"
                                class="text-sm text-muted-foreground"
                                data-testid="mc-unavailable"
                            >
                                No medical certificate: this visit was
                                cancelled.
                            </p>
                            <p
                                v-else
                                class="text-sm text-muted-foreground"
                                data-testid="mc-unavailable"
                            >
                                Medical certificates are available after the
                                doctor starts the consultation.
                            </p>
                        </template>
                    </section>
                    <section
                        v-if="
                            showConsultationStep ||
                            visit.can.openBilling ||
                            visit.can.history
                        "
                        class="flex flex-col rounded-[14px] bg-card px-4 pt-4 pb-1 shadow-card dark:ring-1 dark:ring-white/10"
                        aria-labelledby="visit-next-heading"
                        data-testid="visit-next"
                    >
                        <h2 id="visit-next-heading" class="mb-1 font-semibold">
                            Next for this visit
                        </h2>
                        <div
                            v-if="showConsultationStep"
                            class="flex min-h-11 items-center justify-between gap-3 border-b text-sm last:border-b-0"
                        >
                            <span>Consultation</span
                            ><span
                                :class="consultationLabel.tone"
                                class="rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap"
                                >{{ consultationLabel.text }}</span
                            >
                        </div>
                        <Link
                            v-if="visit.can.openBilling"
                            :href="`/visits/${visit.visitNumber}/billing`"
                            class="flex min-h-11 items-center justify-between gap-3 border-b text-sm last:border-b-0 hover:text-primary"
                            >Billing<span
                                aria-hidden="true"
                                class="text-muted-foreground"
                                >›</span
                            ></Link
                        >
                        <Link
                            v-if="visit.can.history"
                            :href="`/visits/${visit.visitNumber}/history`"
                            class="flex min-h-11 items-center justify-between gap-3 border-b text-sm last:border-b-0 hover:text-primary"
                            >Visit history<span
                                aria-hidden="true"
                                class="text-muted-foreground"
                                >›</span
                            ></Link
                        >
                    </section>
                    <section
                        v-if="visit.can.cancel"
                        class="rounded-[14px] bg-card shadow-card dark:ring-1 dark:ring-white/10"
                    >
                        <button
                            type="button"
                            :aria-expanded="cancelling"
                            class="grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-3 p-4 text-left"
                            @click="cancelling = !cancelling"
                        >
                            <span class="text-sm font-medium text-destructive"
                                >Cancel Visit</span
                            ><Ban class="size-4 shrink-0 text-destructive" />
                        </button>
                        <form
                            v-if="cancelling"
                            class="space-y-3 border-t p-4"
                            @submit.prevent="submitCancel"
                        >
                            <p class="text-xs text-muted-foreground">
                                Cancellation is final. A cancelled Visit cannot
                                be edited or reopened.
                            </p>
                            <div
                                role="group"
                                aria-label="Quick reasons"
                                class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                            >
                                <SlidingPill />
                                <button
                                    v-for="reason in quickCancelReasons"
                                    :key="reason"
                                    type="button"
                                    :aria-pressed="
                                        cancelForm.cancellation_reason ===
                                        reason
                                    "
                                    :class="
                                        cancelForm.cancellation_reason ===
                                        reason
                                            ? 'text-foreground'
                                            : ''
                                    "
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                                    @click="
                                        cancelForm.cancellation_reason = reason
                                    "
                                >
                                    {{ reason }}
                                </button>
                            </div>
                            <textarea
                                v-model="cancelForm.cancellation_reason"
                                aria-label="Cancellation reason"
                                maxlength="500"
                                rows="3"
                                autocomplete="off"
                                class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                placeholder="Cancellation reason"
                            /><InputError
                                :message="
                                    cancelError('cancellation_reason') ||
                                    cancelError('expected_branch_id') ||
                                    cancelError('lock_version') ||
                                    cancelError('queue_lock_version') ||
                                    cancelError('queue')
                                "
                            />
                            <div class="flex justify-end">
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    :disabled="cancelForm.processing"
                                    >Confirm cancellation</Button
                                >
                            </div>
                        </form>
                    </section>
                </aside>
            </div>
        </main>
    </BoardDialogFrame>
</template>
