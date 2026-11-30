<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Ban, ListOrdered } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';
import { formatDate, formatDateTime } from '@/lib/presentation';
import { queuePresentationLabel } from '@/lib/r1c2-presentation';
import type { BranchContext, VisitDetail } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patient Registration', href: '/registration' }],
    },
});
const props = defineProps<{
    visit: VisitDetail;
    attendanceCopies: { id: number; number: string }[];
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
    <Head :title="visit.visitNumber" />
    <main
        class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4 md:p-6"
    >
        <BackLink href="/registration" label="Registration" />
        <!-- Clean Look port (demo VisitDetails): title row, a blue visit banner, then the cards. -->
        <div class="flex flex-wrap items-center gap-3">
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
                    v-if="visit.can.update"
                    :variant="visit.can.sendToWaiting ? 'outline' : 'default'"
                    as-child
                    class="rounded-full"
                    ><Link :href="`/visits/${visit.visitNumber}/edit`"
                        >Edit</Link
                    ></Button
                ><Button
                    v-if="canCreate"
                    variant="outline"
                    as-child
                    class="rounded-full"
                    ><Link href="/registration/create"
                        >Register another Patient</Link
                    ></Button
                >
                <Button
                    v-if="visit.can.sendToWaiting"
                    class="rounded-full"
                    :disabled="queueForm.processing"
                    @click="sendToWaiting"
                >
                    <ListOrdered class="size-4" />
                    {{ queueForm.processing ? 'Sending…' : 'Send to Waiting' }}
                </Button>
            </div>
        </div>
        <section
            class="flex flex-wrap items-center justify-between gap-4 rounded-[20px] bg-gradient-to-br from-[#0a84ff] to-[#0050c8] px-6 py-5 text-white"
            data-testid="visit-banner"
        >
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <p
                        class="font-mono text-[26px] font-bold tracking-tight whitespace-nowrap"
                    >
                        {{ visit.visitNumber }}
                    </p>
                    <StatusBadge :status="visit.status" /><span
                        v-if="visit.priority === 'urgent'"
                        class="inline-flex min-h-5 items-center rounded-lg bg-white px-2 py-0.5 text-[12.5px] font-semibold whitespace-nowrap text-destructive"
                        ><span
                            class="mr-1.5 size-1.5 rounded-full bg-current"
                            aria-hidden="true"
                        ></span
                        >Urgent</span
                    >
                </div>
                <p class="mt-1 text-[13px] text-white/90">
                    {{ visit.branch.name }} · registered
                    {{
                        formatDateTime(
                            visit.registeredAt,
                            visit.branch.timezone,
                        )
                    }}
                </p>
            </div>
            <div v-if="visit.queue" class="text-right">
                <p class="text-[12.5px] text-white/90">Consultation queue</p>
                <p class="font-mono text-[32px] leading-none font-bold">
                    {{ visit.queue.queueNumber }}
                </p>
            </div>
        </section>
        <!-- CL3 (demo Visit details): the visit in the main column; documents and Cancel Visit beside it. -->
        <div class="flex flex-wrap items-start gap-4">
            <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
                <section class="grid gap-4 md:grid-cols-3">
                    <div
                        class="rounded-[14px] border bg-card p-4 shadow-card md:col-span-2"
                    >
                        <div
                            class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            Patient
                        </div>
                        <div class="mt-2 text-lg font-semibold">
                            {{ visit.patient.fullName }}
                        </div>
                        <div class="font-mono text-sm text-muted-foreground">
                            {{ visit.patient.patientNumber }}
                        </div>
                        <div class="mt-2 text-sm">
                            {{
                                visit.patient.dateOfBirth
                                    ? formatDate(visit.patient.dateOfBirth)
                                    : 'DOB not recorded'
                            }}
                            ·
                            {{ sexLabel(visit.patient.sex) }}
                        </div>
                    </div>
                    <div class="rounded-[14px] border bg-card p-4 shadow-card">
                        <div
                            class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            Visit
                        </div>
                        <dl class="mt-2 space-y-2 text-sm">
                            <div class="flex justify-between gap-3">
                                <dt>Type</dt>
                                <dd
                                    class="min-w-0 font-medium break-words capitalize"
                                >
                                    {{ visit.visitType }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt>Doctor</dt>
                                <dd
                                    class="min-w-0 text-right font-medium break-words"
                                >
                                    {{ visit.doctor?.name ?? 'None' }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt>Coverage</dt>
                                <dd
                                    class="min-w-0 text-right font-medium break-words"
                                >
                                    {{ visit.coverage.panelName ?? 'Self-pay' }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>
                <section
                    v-if="visit.queue"
                    class="flex items-center justify-between rounded-[14px] border bg-card p-4 shadow-card"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-10 items-center justify-center rounded-[10px] bg-muted"
                            ><ListOrdered class="size-5 text-muted-foreground"
                        /></span>
                        <div>
                            <div
                                class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                            >
                                Consultation Queue
                            </div>
                            <div class="font-mono text-2xl font-bold">
                                {{ visit.queue.queueNumber }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ formatDate(visit.queue.operationalDate) }} ·
                                <StatusBadge
                                    :status="visit.queue.status"
                                    :label="
                                        queuePresentationLabel({
                                            status: visit.queue.status,
                                            visitStatus: visit.status,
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
                <section class="rounded-lg border bg-card p-4 shadow-card">
                    <h2 class="font-semibold">Visit Reason</h2>
                    <template v-if="visit.visitReasons.primary">
                        <p class="mt-2 text-sm">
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
                            {{ visit.visitReasons.additional.join(' · ') }}
                        </p>
                    </template>
                    <p
                        v-else
                        class="mt-2 text-sm break-words whitespace-pre-wrap"
                    >
                        {{ visit.visitReasons.legacy ?? 'Not recorded.' }}
                    </p>
                </section>
                <!-- The Director's read-only consultation, in its own card beside the Dispensary one. A plain link, so nothing
                     prefetches it; every open is recorded. -->
                <section
                    v-if="visit.consultationReview"
                    class="rounded-lg border bg-card p-4"
                    aria-labelledby="consultation-review-heading"
                    data-testid="consultation-review-card"
                >
                    <h2 id="consultation-review-heading" class="font-semibold">
                        Consultation
                    </h2>
                    <p class="mt-2 flex items-center gap-2 text-sm">
                        <span
                            class="size-2 rounded-full bg-foreground/60"
                            aria-hidden="true"
                        />
                        {{
                            visit.consultationReview.status === 'in_progress'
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
                    <h2 id="dispensary-review-heading" class="font-semibold">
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
                    <h2 class="font-semibold">Provisional Panel coverage</h2>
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
                    class="flex flex-col gap-2 rounded-lg border bg-card p-4"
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
                            >Attendance confirmation — {{ copy.number }} — Open
                            COPY / print</a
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
                            No medical certificate: this visit was cancelled.
                        </p>
                        <p
                            v-else
                            class="text-sm text-muted-foreground"
                            data-testid="mc-unavailable"
                        >
                            Medical certificates are available after the doctor
                            starts the consultation.
                        </p>
                    </template>
                </section>
                <section
                    v-if="visit.can.cancel"
                    class="rounded-lg border border-destructive/25 bg-card"
                >
                    <button
                        type="button"
                        class="grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-3 p-4 text-left"
                        @click="cancelling = !cancelling"
                    >
                        <span
                            ><span class="font-semibold text-destructive"
                                >Cancel Visit</span
                            ><span class="block text-xs text-muted-foreground"
                                >Cancellation is final. A cancelled Visit cannot
                                be edited or reopened.</span
                            ></span
                        ><Ban class="size-4 shrink-0 text-destructive" />
                    </button>
                    <form
                        v-if="cancelling"
                        class="space-y-3 border-t p-4"
                        @submit.prevent="submitCancel"
                    >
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
</template>
