<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CheckCircle2,
    LoaderCircle,
    Pencil,
    ShieldAlert,
    UserCheck,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import InputError from '@/components/InputError.vue';
import RegistrationContactFields from '@/components/patient/RegistrationContactFields.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import OperationalSelect from '@/components/ui/select/OperationalSelect.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import VisitReasonPicker from '@/components/visit/VisitReasonPicker.vue';
import type { VisitReasonOption } from '@/components/visit/VisitReasonPicker.vue';
import type { GuardianInput } from '@/lib/guardian-contact';
import { dashNric, identityAttrs } from '@/lib/identity-input';
import { requestJson } from '@/lib/json-client';
import {
    formatDate,
    formatDateTime,
    formatElapsedMinutes,
} from '@/lib/presentation';
import type RegistrationBoardPage from '@/pages/Registration/Index.vue';

type Intake = {
    publicId: string;
    status: string;
    submissionType: string;
    privacyNoticeVersion: string;
    collectContactDetails: boolean;
    consentedAt: string;
    submittedAt: string;
    lockVersion: number;
    fields: {
        submission_type: string;
        full_name: string;
        date_of_birth: string;
        sex: string;
        nationality_code: string | null;
        email: string | null;
        address_line_1: string | null;
        address_line_2: string | null;
        city: string | null;
        state: string | null;
        postcode: string | null;
        country_code: string | null;
        mobile_phone: string;
        phone_country: string;
        identifier_type: string;
        identifier_value: string;
        identifier_issuing_country_code: string | null;
        guardian_name: string | null;
        guardian_relationship: string | null;
        guardian_contact_number: string | null;
        guardian_attestation: boolean;
        visit_kind?: string;
        visit_purpose: string;
        chief_complaint: string;
        complaint_duration: string | null;
        coverage_type: string;
        panel_id: number | null;
        coverage_member_reference: string | null;
        consent_confirmed: boolean;
        privacy_notice_version: string;
    };
    duplicateCandidates: Array<{
        patientNumber: string;
        fullName: string;
        dateOfBirth: string | null;
        maskedPhone: string | null;
        canWhatsapp: boolean;
        maskedIdentifier: string | null;
        exactIdentifier: boolean;
    }>;
};
const props = defineProps<{
    intake: Intake;
    /** The Registration board behind the pop-up (deferred). */
    board?: InstanceType<typeof RegistrationBoardPage>['$props'] | null;
    visitOptions: {
        branch: { id: number; name: string };
        idempotencyKey: string;
        doctors: Array<{
            id: number;
            name: string;
            free?: boolean;
            waiting?: number;
            room?: boolean;
        }>;
        panels: Array<{ id: number; name: string }>;
    };
    rejectionCategories: string[];
}>();
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patient Registration', href: '/registration' },
            {
                title: 'Online Check-in Requests',
                href: '/registration?tab=qr-intake',
            },
        ],
    },
});
const selectedReasons = ref<VisitReasonOption[]>([]);
const actionProcessing = ref(false);
const actionError = ref('');
const correction = useForm({
    ...props.intake.fields,
    lock_version: props.intake.lockVersion,
});
const acceptance = useForm({
    lock_version: props.intake.lockVersion,
    idempotency_key: props.visitOptions.idempotencyKey,
    resolution: 'match',
    guardian_choice: '',
    guardian_relationship: [
        'mother',
        'father',
        'legal_guardian',
        'other_family_member',
    ].includes(props.intake.fields.guardian_relationship ?? '')
        ? (props.intake.fields.guardian_relationship ?? '')
        : '',
    guardian_lock_version: 0,
    patient_number: '',
    duplicate_override: false,
    // With one doctor on today's list there is nothing to choose, as on Register visit.
    assigned_doctor_user_id: (props.visitOptions.doctors.length === 1
        ? props.visitOptions.doctors[0].id
        : '') as string | number,
    visit_reason_public_ids: [] as string[],
    priority: 'normal',
    coverage_type: '',
    panel_id: '' as string | number,
    coverage_member_reference: '',
    coverage_verified: false,
    confirm_repeat: false,
    status: '',
});
const matchedGuardian = ref<Omit<GuardianInput, 'retry_key'> | null>(null);
const guardianLookupBusy = ref(false);
const guardianLookupError = ref('');
let guardianLookup: AbortController | null = null;
watch(
    () => acceptance.patient_number,
    async (patientNumber) => {
        guardianLookup?.abort();
        matchedGuardian.value = null;
        acceptance.guardian_choice = '';
        acceptance.guardian_lock_version = 0;
        guardianLookupError.value = '';
        guardianLookupBusy.value = false;

        if (!patientNumber || props.intake.submissionType !== 'guardian') {
            return;
        }

        const controller = new AbortController();
        guardianLookup = controller;
        guardianLookupBusy.value = true;

        try {
            const data = await requestJson<{
                patientNumber: string;
                guardian: Omit<GuardianInput, 'retry_key'> | null;
            }>(
                `/registration-review/${props.intake.publicId}/guardian-contact?patient_number=${encodeURIComponent(patientNumber)}`,
                { signal: controller.signal },
            );

            if (
                controller.signal.aborted ||
                acceptance.patient_number !== patientNumber
            ) {
                return;
            }

            matchedGuardian.value = data.guardian;
            acceptance.guardian_lock_version = data.guardian?.lock_version ?? 0;
        } catch {
            if (!controller.signal.aborted) {
                guardianLookupError.value =
                    'Unable to load the selected guardian contact. Reload before accepting.';
            }
        } finally {
            if (!controller.signal.aborted) {
                guardianLookupBusy.value = false;
            }
        }
    },
);
watch(
    () => [props.intake.publicId, props.visitOptions.branch.id],
    () => {
        guardianLookup?.abort();
        matchedGuardian.value = null;
        guardianLookupBusy.value = false;
        acceptance.guardian_choice = '';
        acceptance.guardian_lock_version = 0;
    },
);
onBeforeUnmount(() => guardianLookup?.abort());
const guardianAcceptError = computed(() =>
    Object.entries(acceptance.errors)
        .filter(([key]) => key === 'guardian' || key.startsWith('guardian.'))
        .map(([, message]) => message)
        .join(' '),
);
const rejectionCategory = ref('insufficient_information');
const medicineOnly = computed(() => props.intake.fields.visit_kind === 'otc');
// Fixed choices for the review forms (DD-73: the shared select, not the browser's own chevron).
const sexOptions = [
    { value: 'female', label: 'Female' },
    { value: 'male', label: 'Male' },
    { value: 'indeterminate', label: 'Indeterminate' },
    { value: 'unknown', label: 'Unknown' },
];
const visitPurposeOptions = [
    { value: 'doctor_illness', label: 'See a doctor / illness' },
    { value: 'pregnancy_check', label: 'Pregnancy check' },
    { value: 'scan', label: 'Scan' },
    { value: 'vaccination', label: 'Vaccination' },
    { value: 'medical_checkup', label: 'Medical check-up' },
    { value: 'procedure', label: 'Procedure' },
    { value: 'other', label: 'Other' },
];
const reportedCoverageOptions = [
    { value: 'self_pay', label: 'Self-pay' },
    { value: 'panel', label: 'Panel' },
];
const verifiedCoverageOptions = [
    { value: '', label: 'Select after verification', disabled: true },
    ...reportedCoverageOptions,
];
const priorityOptions = [
    { value: 'normal', label: 'Normal' },
    { value: 'urgent', label: 'Urgent' },
];
// Page review 13 (owner, 7 Dec 2026): doctors as cards, as on Register visit: free, waiting or no room, never sales.
const doctorCards = computed(() =>
    props.visitOptions.doctors.map((doctor) => ({
        value: doctor.id,
        name: doctor.name,
        note:
            doctor.free === undefined
                ? ''
                : doctor.room === false
                  ? 'No room today'
                  : doctor.free
                    ? 'Free now'
                    : `${doctor.waiting ?? 0} waiting`,
        chip:
            doctor.free === undefined
                ? ''
                : doctor.room === false
                  ? 'No room'
                  : doctor.free
                    ? 'Free'
                    : 'Busy',
        tone: (doctor.room === false ? 'mute' : doctor.free ? 'ok' : 'warn') as
            'ok' | 'warn' | 'mute',
    })),
);
const chipToneClass = {
    ok: 'bg-success-wash text-success',
    warn: 'bg-warning-wash text-warning-strong',
    mute: 'bg-muted text-muted-foreground',
} as const;
const panelOptions = computed(() =>
    props.visitOptions.panels.map((p) => ({ value: p.id, label: p.name })),
);
// The same words as the Online Check-in Requests list, so the CA sees one status name in both places.
const intakeStatus = computed(
    () =>
        ({
            pending: 'New',
            under_review: 'Being checked',
            correction_required: 'Asked to fix',
            accepted: 'Accepted',
            rejected: 'Rejected',
            expired: 'Expired',
        })[props.intake.status] ?? props.intake.status.replaceAll('_', ' '),
);
// Redesign round 2 (owner, 9 Dec 2026, layout B): the island's dot, in the three tones the status chip had.
const islandDot = computed(() =>
    props.intake.status === 'accepted'
        ? 'bg-[#30d158]'
        : props.intake.status === 'rejected' ||
            props.intake.status === 'expired'
          ? 'bg-white/50'
          : 'bg-warning',
);
const optionLabel = (
    options: Array<{ value: string | number; label: string }>,
    value: unknown,
) => options.find((option) => option.value === value)?.label ?? '—';
const relationshipLabels: Record<string, string> = {
    mother: 'Mother',
    father: 'Father',
    legal_guardian: 'Legal guardian',
    other_family_member: 'Other family member',
};
const rejectionLabels: Record<string, string> = {
    duplicate_unresolved: 'Possible duplicate not resolved',
    insufficient_information: 'Not enough information',
    invalid_consent: 'Consent not valid',
    not_at_branch: 'Not at this branch',
    other_controlled: 'Other reason',
};
const rejectionOptions = computed(() =>
    props.rejectionCategories.map((category) => ({
        value: category,
        label: rejectionLabels[category] ?? category.replaceAll('_', ' '),
    })),
);
const ageYears = computed(() => {
    const born = new Date(`${props.intake.fields.date_of_birth}T00:00:00`);

    if (Number.isNaN(born.getTime())) {
        return null;
    }

    const today = new Date();
    const age =
        today.getFullYear() -
        born.getFullYear() -
        (today < new Date(today.getFullYear(), born.getMonth(), born.getDate())
            ? 1
            : 0);

    return age >= 0 && age < 130 ? age : null;
});
// The wait counts up while the page stays open.
const now = ref(Date.now());
const clock = setInterval(() => (now.value = Date.now()), 30_000);
onBeforeUnmount(() => clearInterval(clock));
const waited = computed(() => {
    const minutes =
        (now.value - new Date(props.intake.submittedAt).getTime()) / 60000;

    return Number.isFinite(minutes) && minutes >= 1
        ? formatElapsedMinutes(minutes)
        : 'under a minute';
});
const canMutate = computed(() =>
    ['pending', 'under_review', 'correction_required'].includes(
        props.intake.status,
    ),
);
const postAction = (path: string, data: Parameters<typeof router.post>[1]) => {
    actionProcessing.value = true;
    actionError.value = '';
    router.post(path, data, {
        preserveScroll: true,
        onError: () =>
            (actionError.value =
                'Action failed. Reload and review the current record.'),
        onFinish: () => (actionProcessing.value = false),
    });
};
// Start checking marks the form as Being checked (the existing review-start action), so colleagues see it is taken.
const canStart = computed(() =>
    ['pending', 'correction_required'].includes(props.intake.status),
);
const startReview = () =>
    postAction(`/registration-review/${props.intake.publicId}/start`, {
        lock_version: props.intake.lockVersion,
    });
const requireCorrection = () =>
    postAction(
        `/registration-review/${props.intake.publicId}/correction-required`,
        { lock_version: props.intake.lockVersion },
    );
const reject = () =>
    postAction(`/registration-review/${props.intake.publicId}/reject`, {
        lock_version: props.intake.lockVersion,
        category: rejectionCategory.value,
    });

// The form details show as a list; Edit opens one part at a time. Accept uses the saved form, so a change that was
// typed but not saved would be lost: Accept waits until it is saved or undone.
type FieldKey = keyof Intake['fields'];
const patientKeys: FieldKey[] = [
    'full_name',
    'date_of_birth',
    'sex',
    'mobile_phone',
    'email',
    'address_line_1',
    'address_line_2',
    'city',
    'state',
    'postcode',
    'country_code',
    'nationality_code',
    'identifier_type',
    'identifier_value',
    'guardian_name',
    'guardian_contact_number',
];
const visitKeys: FieldKey[] = [
    'visit_purpose',
    'chief_complaint',
    'complaint_duration',
    'coverage_type',
    'panel_id',
    'coverage_member_reference',
];
const editing = ref<{ patient: boolean; visit: boolean }>({
    patient: false,
    visit: false,
});
const changed = (keys: FieldKey[]) =>
    keys.some(
        (key) =>
            (correction[key] ?? null) !== (props.intake.fields[key] ?? null),
    );
const unsavedChanges = computed(
    () => changed(patientKeys) || changed(visitKeys),
);
const hasErrors = (keys: FieldKey[]) =>
    keys.some((key) => Boolean(correction.errors[key]));
watch(
    () => correction.errors,
    () => {
        editing.value.patient ||= hasErrors(patientKeys);
        editing.value.visit ||= hasErrors(visitKeys);
    },
);
const undoChanges = () => {
    for (const key of [...patientKeys, ...visitKeys]) {
        (correction as unknown as Record<string, unknown>)[key] =
            props.intake.fields[key];
    }

    correction.clearErrors();
    editing.value = { patient: false, visit: false };
};
// The server names an expired form under 'intake', a key the form itself does not have.
const acceptIntakeError = computed(
    () =>
        (acceptance.errors as Record<string, string | undefined>).intake ?? '',
);
const panelName = (id: number | string | null) =>
    props.visitOptions.panels.find((panel) => panel.id === Number(id))?.name ??
    '—';
const saveCorrection = () =>
    correction.patch(`/registration-review/${props.intake.publicId}/correct`, {
        preserveScroll: true,
        // The saved form may come back tidied (for example a capital nationality code), so take the saved values.
        onSuccess: () => {
            for (const key of [...patientKeys, ...visitKeys]) {
                (correction as unknown as Record<string, unknown>)[key] =
                    props.intake.fields[key];
            }

            editing.value = { patient: false, visit: false };
        },
    });
const accept = () => {
    if (guardianLookupBusy.value || guardianLookupError.value) {
        return;
    }

    if (unsavedChanges.value) {
        return;
    }

    acceptance.post(`/registration-review/${props.intake.publicId}/accept`, {
        preserveScroll: true,
    });
};

// With no possible match there is nothing to match, so the choice starts on a new patient.
if (props.intake.duplicateCandidates.length === 0) {
    acceptance.resolution = 'create';
}

// The same IC or passport as the form is picked for the CA to check; a soft match (name, birth date, phone) is not.
const exactMatch = props.intake.duplicateCandidates.find(
    (candidate) => candidate.exactIdentifier,
);

if (exactMatch) {
    acceptance.resolution = 'match';
    acceptance.patient_number = exactMatch.patientNumber;
}

const selectCandidate = (patientNumber: string) => {
    acceptance.resolution = 'match';
    acceptance.patient_number = patientNumber;
};
// A saved correction or a started review bumps the intake's lock version and the page re-renders in place with
// the new props. Both forms captured the version once, so keep them on the current one or the next save or
// accept is refused as stale. Only the version moves; anything the reviewer has typed is left alone.
watch(
    () => props.intake.lockVersion,
    (lockVersion) => {
        correction.lock_version = lockVersion;
        acceptance.lock_version = lockVersion;
    },
);
watch(
    () => correction.coverage_type,
    (coverageType) => {
        if (coverageType !== 'panel') {
            correction.panel_id = null;
            correction.coverage_member_reference = null;
        }
    },
);
watch(
    () => correction.panel_id,
    (panelId, previousPanelId) => {
        if (panelId !== previousPanelId) {
            correction.coverage_member_reference = null;
        }
    },
);
watch(
    () => acceptance.coverage_type,
    (coverageType) => {
        acceptance.coverage_verified = false;

        if (coverageType !== 'panel') {
            acceptance.panel_id = '';
            acceptance.coverage_member_reference = '';
        }
    },
);
watch(
    () => acceptance.panel_id,
    (panelId, previousPanelId) => {
        if (panelId !== previousPanelId) {
            acceptance.coverage_member_reference = '';
            acceptance.coverage_verified = false;
        }
    },
);
watch(
    () => acceptance.coverage_member_reference,
    () => {
        acceptance.coverage_verified = false;
    },
);
</script>

<template>
    <Head title="Registration Review" />
    <!-- Layout A (owner, 7 Dec 2026): what the patient sent on the left, read first and edited one part at a time;
         the Accept panel on the right. -->
    <BoardDialogFrame :board="board" close-href="/registration?tab=qr-intake">
        <main
            class="flex w-full flex-1 flex-col gap-5 px-4 py-6 sm:px-6 lg:px-8"
        >
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex min-w-0 items-start gap-3">
                    <BackLink
                        href="/registration?tab=qr-intake"
                        label="Registration · Online Check-in Requests"
                    />
                    <div class="min-w-0">
                        <p class="text-sm text-muted-foreground">
                            Online check-in · {{ visitOptions.branch.name }}
                        </p>
                        <h1
                            class="truncate text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
                        >
                            {{
                                intake.fields.full_name || 'Registration Review'
                            }}
                        </h1>
                        <p class="text-sm text-muted-foreground">
                            {{ ageYears ?? '—' }} years ·
                            {{ optionLabel(sexOptions, intake.fields.sex) }} ·
                            {{
                                intake.submissionType === 'guardian'
                                    ? 'Sent by a guardian'
                                    : 'Sent by the patient'
                            }}
                            · sent {{ formatDateTime(intake.submittedAt) }}
                        </p>
                    </div>
                </div>
                <!-- Owner, 9 Dec 2026: every island is dark and sits at the right end of the first row under the title. -->
                <div
                    data-testid="intake-review-island"
                    class="flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-3.5 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 max-sm:w-full max-sm:justify-between sm:min-h-11 dark:bg-[#2c2c2e]"
                    :class="canMutate ? '' : 'pr-3.5'"
                >
                    <span class="flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            :class="islandDot"
                            class="size-2 shrink-0 rounded-full"
                        ></span>
                        <span class="font-medium whitespace-nowrap">{{
                            intakeStatus
                        }}</span>
                        <span
                            v-if="canMutate"
                            class="whitespace-nowrap text-white/60"
                            >· waiting {{ waited }}</span
                        >
                    </span>
                    <Button
                        v-if="canStart"
                        type="button"
                        class="ml-1 min-h-11 rounded-full lg:min-h-9"
                        :disabled="actionProcessing"
                        @click="startReview"
                        >Start checking</Button
                    >
                    <Button
                        v-else-if="canMutate"
                        type="submit"
                        form="review-accept-form"
                        class="ml-1 min-h-11 rounded-full lg:min-h-9"
                        :disabled="acceptance.processing || unsavedChanges"
                        >Accept and add to queue</Button
                    >
                </div>
            </header>
            <div
                v-if="actionError"
                role="alert"
                class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ actionError }}
            </div>

            <div
                class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(360px,420px)]"
            >
                <!-- Left: what the patient sent -->
                <form
                    class="grid min-w-0 gap-4"
                    @submit.prevent="saveCorrection"
                >
                    <section
                        class="rounded-[14px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/10"
                        aria-labelledby="review-patient"
                    >
                        <div
                            class="mb-3 flex items-center justify-between gap-2"
                        >
                            <h2
                                id="review-patient"
                                class="text-base font-semibold"
                            >
                                Patient information
                            </h2>
                            <button
                                v-if="canMutate && !editing.patient"
                                type="button"
                                class="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                                @click="editing.patient = true"
                            >
                                <Pencil class="size-3.5" />Edit
                            </button>
                        </div>
                        <dl
                            v-if="!editing.patient"
                            class="grid grid-cols-[minmax(7rem,9rem)_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm"
                        >
                            <dt class="text-muted-foreground">Full name</dt>
                            <dd class="break-words">
                                {{ correction.full_name }}
                            </dd>
                            <dt class="text-muted-foreground">
                                {{
                                    correction.identifier_type === 'passport'
                                        ? 'Passport'
                                        : 'NRIC'
                                }}
                            </dt>
                            <dd class="break-words tabular-nums">
                                {{ correction.identifier_value }}
                            </dd>
                            <dt class="text-muted-foreground">Date of birth</dt>
                            <dd>{{ formatDate(correction.date_of_birth) }}</dd>
                            <dt class="text-muted-foreground">Gender</dt>
                            <dd>
                                {{ optionLabel(sexOptions, correction.sex) }}
                            </dd>
                            <dt class="text-muted-foreground">Mobile phone</dt>
                            <dd class="tabular-nums">
                                {{ correction.mobile_phone || '—' }}
                            </dd>
                            <dt class="text-muted-foreground">Nationality</dt>
                            <dd>{{ correction.nationality_code || '—' }}</dd>
                            <template v-if="intake.collectContactDetails">
                                <dt class="text-muted-foreground">Email</dt>
                                <dd class="break-words">
                                    {{ correction.email || '—' }}
                                </dd>
                                <dt class="text-muted-foreground">Address</dt>
                                <dd class="break-words">
                                    {{
                                        [
                                            correction.address_line_1,
                                            correction.address_line_2,
                                            [
                                                correction.postcode,
                                                correction.city,
                                            ]
                                                .filter(Boolean)
                                                .join(' '),
                                            correction.state,
                                        ]
                                            .filter(Boolean)
                                            .join(', ') || '—'
                                    }}
                                </dd>
                            </template>
                            <template
                                v-if="correction.submission_type === 'guardian'"
                            >
                                <dt class="text-muted-foreground">Guardian</dt>
                                <dd class="break-words">
                                    {{ correction.guardian_name || '—' }}
                                    <span
                                        v-if="
                                            intake.fields.guardian_relationship
                                        "
                                        class="text-muted-foreground"
                                    >
                                        ·
                                        {{
                                            relationshipLabels[
                                                intake.fields
                                                    .guardian_relationship
                                            ] ??
                                            intake.fields.guardian_relationship
                                        }}</span
                                    >
                                </dd>
                                <dt class="text-muted-foreground">
                                    Guardian contact
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        correction.guardian_contact_number ||
                                        '—'
                                    }}
                                </dd>
                            </template>
                        </dl>
                        <div v-else class="grid gap-4">
                            <label class="grid gap-1"
                                ><span class="text-[13px] font-medium"
                                    >Full name</span
                                ><input
                                    v-model="correction.full_name"
                                    class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11" /><InputError
                                    :message="correction.errors.full_name"
                            /></label>
                            <div
                                class="grid items-start gap-3 sm:grid-cols-[minmax(11rem,1fr)_minmax(9rem,1fr)]"
                            >
                                <label class="grid gap-1"
                                    ><span class="text-[13px] font-medium"
                                        >Date of birth</span
                                    ><DateField
                                        v-model="
                                            correction.date_of_birth
                                        " /><InputError
                                        :message="
                                            correction.errors.date_of_birth
                                        " /></label
                                ><label class="grid gap-1"
                                    ><span class="text-[13px] font-medium"
                                        >Gender</span
                                    ><OperationalSelect
                                        v-model="correction.sex"
                                        :options="sexOptions"
                                        label="Gender"
                                /></label>
                            </div>
                            <label class="grid gap-1"
                                ><span class="text-[13px] font-medium"
                                    >Mobile phone</span
                                ><input
                                    v-model="correction.mobile_phone"
                                    type="tel"
                                    class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11" /><InputError
                                    :message="correction.errors.mobile_phone"
                            /></label>
                            <RegistrationContactFields
                                v-if="intake.collectContactDetails"
                                :model="correction"
                                :errors="correction.errors"
                                id-prefix="correction-contact"
                            />
                            <label class="grid gap-1.5"
                                ><span class="text-[13px] font-medium"
                                    >Nationality country code</span
                                ><input
                                    v-model="correction.nationality_code"
                                    maxlength="2"
                                    placeholder="MY"
                                    class="h-9 rounded-[10px] border border-input bg-field-fill px-3 text-sm uppercase max-lg:h-11"
                                    :aria-invalid="
                                        !!correction.errors.nationality_code
                                    " /><InputError
                                    :message="
                                        correction.errors.nationality_code
                                    "
                            /></label>
                            <div
                                class="grid gap-2 sm:grid-cols-[minmax(8rem,10rem)_minmax(0,1fr)]"
                            >
                                <select
                                    v-model="correction.identifier_type"
                                    aria-label="Identifier type"
                                    class="h-9 rounded-[10px] border border-input bg-field-fill px-2 max-lg:h-11"
                                >
                                    <option value="nric">NRIC</option>
                                    <option value="passport">
                                        Passport
                                    </option></select
                                ><input
                                    v-model="correction.identifier_value"
                                    v-bind="
                                        identityAttrs(
                                            correction.identifier_type,
                                        )
                                    "
                                    aria-label="Identifier value"
                                    @blur="
                                        correction.identifier_type === 'nric' &&
                                        (correction.identifier_value = dashNric(
                                            correction.identifier_value,
                                        ))
                                    "
                                    class="h-9 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11"
                                />
                            </div>
                            <InputError
                                :message="
                                    correction.errors.identifier_value ||
                                    correction.errors.identifier_type
                                "
                            />
                            <template
                                v-if="correction.submission_type === 'guardian'"
                            >
                                <label class="grid gap-1">
                                    <span class="text-[13px] font-medium"
                                        >Guardian name</span
                                    >
                                    <input
                                        v-model="correction.guardian_name"
                                        class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11"
                                    />
                                </label>
                                <label class="grid gap-1">
                                    <span class="text-[13px] font-medium"
                                        >Guardian contact</span
                                    >
                                    <input
                                        v-model="
                                            correction.guardian_contact_number
                                        "
                                        type="tel"
                                        class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11"
                                    />
                                </label>
                            </template>
                        </div>
                    </section>

                    <section
                        class="rounded-[14px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/10"
                        aria-labelledby="review-visit"
                    >
                        <div
                            class="mb-3 flex items-center justify-between gap-2"
                        >
                            <h2
                                id="review-visit"
                                class="text-base font-semibold"
                            >
                                Visit
                            </h2>
                            <button
                                v-if="canMutate && !editing.visit"
                                type="button"
                                class="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                                @click="editing.visit = true"
                            >
                                <Pencil class="size-3.5" />Edit
                            </button>
                        </div>
                        <p
                            v-if="medicineOnly"
                            class="mb-3 rounded-md border border-border bg-muted/40 p-2 text-sm text-foreground"
                            data-testid="medicine-only-note"
                        >
                            The patient chose "Buy medicine only". Accepting
                            adds them to the OTC waiting list with a B number.
                        </p>
                        <dl
                            v-if="!editing.visit"
                            class="grid grid-cols-[minmax(7rem,9rem)_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm"
                        >
                            <template v-if="!medicineOnly">
                                <dt class="text-muted-foreground">Purpose</dt>
                                <dd>
                                    {{
                                        optionLabel(
                                            visitPurposeOptions,
                                            correction.visit_purpose,
                                        )
                                    }}
                                </dd>
                            </template>
                            <dt class="text-muted-foreground">
                                {{
                                    medicineOnly ? 'Medicine needed' : 'Reason'
                                }}
                            </dt>
                            <dd class="break-words whitespace-pre-line">
                                {{ correction.chief_complaint || '—' }}
                            </dd>
                            <template v-if="!medicineOnly">
                                <dt class="text-muted-foreground">Since</dt>
                                <dd>
                                    {{ correction.complaint_duration || '—' }}
                                </dd>
                            </template>
                            <dt class="text-muted-foreground">Paying</dt>
                            <dd>
                                {{
                                    optionLabel(
                                        reportedCoverageOptions,
                                        correction.coverage_type,
                                    )
                                }}<template
                                    v-if="correction.coverage_type === 'panel'"
                                >
                                    · {{ panelName(correction.panel_id) }}
                                    <span
                                        v-if="
                                            correction.coverage_member_reference
                                        "
                                        class="text-muted-foreground"
                                        >· member ref.
                                        {{
                                            correction.coverage_member_reference
                                        }}</span
                                    ></template
                                >
                                <span class="text-muted-foreground">
                                    (patient says, not checked yet)</span
                                >
                            </dd>
                        </dl>
                        <div v-else class="grid gap-4">
                            <label v-if="!medicineOnly" class="grid gap-1"
                                ><span class="text-[13px] font-medium"
                                    >Visit purpose</span
                                ><OperationalSelect
                                    v-model="correction.visit_purpose"
                                    :options="visitPurposeOptions"
                                    label="Visit purpose"
                            /></label>
                            <label class="grid gap-1"
                                ><span class="text-[13px] font-medium">{{
                                    medicineOnly
                                        ? 'Medicine needed (optional)'
                                        : 'Chief complaint / main reason'
                                }}</span
                                ><textarea
                                    v-model="correction.chief_complaint"
                                    rows="3"
                                    maxlength="500"
                                    class="rounded-[10px] border border-input bg-field-fill px-3 py-2"
                                ></textarea>
                            </label>
                            <label v-if="!medicineOnly" class="grid gap-1"
                                ><span class="text-[13px] font-medium"
                                    >Duration</span
                                ><input
                                    v-model="correction.complaint_duration"
                                    maxlength="120"
                                    class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11"
                            /></label>
                            <label class="grid gap-1"
                                ><span class="text-[13px] font-medium"
                                    >Patient-reported coverage</span
                                ><OperationalSelect
                                    v-model="correction.coverage_type"
                                    :options="reportedCoverageOptions"
                                    label="Patient-reported coverage" />
                                <InputError
                                    :message="correction.errors.coverage_type"
                            /></label>
                            <label
                                v-if="correction.coverage_type === 'panel'"
                                class="grid gap-1"
                                ><span class="text-[13px] font-medium"
                                    >Patient-reported Panel</span
                                ><select
                                    v-model="correction.panel_id"
                                    class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11"
                                >
                                    <option :value="null">
                                        Select a Panel
                                    </option>
                                    <option
                                        v-for="panel in visitOptions.panels"
                                        :key="panel.id"
                                        :value="panel.id"
                                    >
                                        {{ panel.name }}
                                    </option>
                                </select>
                                <InputError
                                    :message="correction.errors.panel_id"
                                />
                            </label>
                            <label
                                v-if="correction.coverage_type === 'panel'"
                                class="grid gap-1"
                                ><span class="text-[13px] font-medium"
                                    >Patient-reported member reference</span
                                ><input
                                    v-model="
                                        correction.coverage_member_reference
                                    "
                                    maxlength="100"
                                    class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11" />
                                <InputError
                                    :message="
                                        correction.errors
                                            .coverage_member_reference
                                    "
                            /></label>
                        </div>
                    </section>

                    <div
                        v-if="
                            unsavedChanges || editing.patient || editing.visit
                        "
                        class="flex flex-wrap items-center justify-end gap-2 rounded-[14px] border bg-card px-4 py-3 shadow-card"
                    >
                        <span
                            v-if="unsavedChanges"
                            class="mr-auto text-sm text-warning-strong"
                            >You have changes that are not saved.</span
                        >
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="correction.processing"
                            @click="undoChanges"
                            >{{
                                unsavedChanges ? 'Undo changes' : 'Close'
                            }}</Button
                        >
                        <Button
                            type="submit"
                            :disabled="
                                !canMutate ||
                                correction.processing ||
                                !unsavedChanges
                            "
                            >Save corrections</Button
                        >
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Consent given {{ formatDateTime(intake.consentedAt) }} ·
                        privacy notice {{ intake.privacyNoticeVersion }}.
                        Consent cannot be changed here.
                    </p>
                </form>

                <!-- Right: the Accept panel -->
                <aside
                    class="grid min-w-0 gap-4 rounded-[14px] bg-card p-4 shadow-card lg:sticky lg:top-4 dark:ring-1 dark:ring-white/10"
                    aria-label="Accept this check-in"
                >
                    <section class="grid gap-3" aria-labelledby="review-paying">
                        <div class="flex items-center gap-2">
                            <span
                                aria-hidden="true"
                                class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[12px] font-semibold text-primary"
                                >1</span
                            >
                            <h2
                                id="review-paying"
                                class="text-base font-semibold"
                            >
                                Payment check
                            </h2>
                        </div>
                        <p class="text-sm text-muted-foreground">
                            The patient said
                            {{
                                optionLabel(
                                    reportedCoverageOptions,
                                    correction.coverage_type,
                                ).toLowerCase()
                            }}. Check it and choose how they pay. Do not copy a
                            member reference you have not checked.
                        </p>
                        <label class="grid gap-1"
                            ><span class="text-[13px] font-medium"
                                >Verified coverage *</span
                            ><OperationalSelect
                                v-model="acceptance.coverage_type"
                                :options="verifiedCoverageOptions"
                                label="Verified coverage" />
                            <InputError
                                :message="acceptance.errors.coverage_type"
                        /></label>
                        <label
                            v-if="acceptance.coverage_type === 'panel'"
                            class="grid gap-1"
                            ><span class="text-[13px] font-medium"
                                >Verified Panel *</span
                            ><OperationalSelect
                                v-model="acceptance.panel_id"
                                :options="panelOptions"
                                label="Panel" /><InputError
                                :message="acceptance.errors.panel_id"
                        /></label>
                        <label
                            v-if="acceptance.coverage_type === 'panel'"
                            class="grid gap-1"
                            ><span class="text-[13px] font-medium"
                                >Verified member reference (if available)</span
                            ><input
                                v-model="acceptance.coverage_member_reference"
                                maxlength="100"
                                autocomplete="off"
                                class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11" /><InputError
                                :message="
                                    acceptance.errors.coverage_member_reference
                                "
                        /></label>
                        <label
                            class="flex items-start gap-2 rounded-lg border p-3 text-sm"
                            ><input
                                v-model="acceptance.coverage_verified"
                                type="checkbox"
                                class="mt-1"
                            /><span
                                >I confirmed the coverage above. Any member
                                reference entered here has been checked.</span
                            ></label
                        >
                        <InputError
                            :message="acceptance.errors.coverage_verified"
                        />
                    </section>

                    <section
                        class="grid gap-3 border-t pt-4"
                        aria-labelledby="review-record"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                aria-hidden="true"
                                class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[12px] font-semibold text-primary"
                                >2</span
                            >
                            <h2
                                id="review-record"
                                class="text-base font-semibold"
                            >
                                Patient record
                            </h2>
                        </div>
                        <section
                            v-if="intake.fields.submission_type === 'guardian'"
                            class="space-y-3 rounded-md border p-3 text-sm"
                        >
                            <h3 class="font-semibold">
                                Guardian contact review
                            </h3>
                            <InputError
                                :message="
                                    guardianAcceptError || guardianLookupError
                                "
                            />
                            <p v-if="guardianLookupBusy">
                                Loading the selected guardian contact…
                            </p>
                            <p class="break-words">
                                Incoming: {{ intake.fields.guardian_name }} ·
                                {{ intake.fields.guardian_relationship }} ·
                                {{ intake.fields.guardian_contact_number }}
                            </p>
                            <p v-if="matchedGuardian" class="break-words">
                                Existing: {{ matchedGuardian.full_name }} ·
                                {{ matchedGuardian.relationship }} ·
                                {{ matchedGuardian.phone }}
                            </p>
                            <label v-if="matchedGuardian" class="grid gap-2"
                                >Contact decision
                                <select
                                    v-model="acceptance.guardian_choice"
                                    class="min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                                >
                                    <option value="">Choose explicitly</option>
                                    <option value="keep">
                                        Keep the existing guardian
                                    </option>
                                    <option value="use_incoming">
                                        Use the incoming guardian
                                    </option>
                                </select>
                            </label>
                            <label class="grid gap-2"
                                >Incoming relationship (confirm before saving)
                                <select
                                    v-model="acceptance.guardian_relationship"
                                    class="min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                                >
                                    <option value="">
                                        Select relationship
                                    </option>
                                    <option value="mother">Mother</option>
                                    <option value="father">Father</option>
                                    <option value="legal_guardian">
                                        Legal guardian
                                    </option>
                                    <option value="other_family_member">
                                        Other family member
                                    </option>
                                </select>
                            </label>
                            <InputError
                                :message="
                                    acceptance.errors.guardian_choice ||
                                    acceptance.errors.guardian_relationship ||
                                    acceptance.errors.guardian_lock_version
                                "
                            />
                            <p class="text-muted-foreground">
                                Guardian details never replace the Patient's own
                                contact and are not used for WhatsApp.
                            </p>
                        </section>
                        <fieldset
                            class="grid grid-cols-2 rounded-full bg-muted p-1 text-sm"
                        >
                            <SlidingPill />
                            <legend class="sr-only">Patient record</legend>
                            <label
                                class="flex cursor-pointer items-center justify-center rounded-full px-3 py-1.5 font-medium text-muted-foreground has-[:checked]:bg-card has-[:checked]:text-foreground has-[:checked]:shadow-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                                ><input
                                    v-model="acceptance.resolution"
                                    type="radio"
                                    value="match"
                                    class="sr-only"
                                />Existing patient</label
                            ><label
                                class="flex cursor-pointer items-center justify-center rounded-full px-3 py-1.5 font-medium text-muted-foreground has-[:checked]:bg-card has-[:checked]:text-foreground has-[:checked]:shadow-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                                ><input
                                    v-model="acceptance.resolution"
                                    type="radio"
                                    value="create"
                                    class="sr-only"
                                />New patient</label
                            >
                        </fieldset>
                        <div
                            v-for="candidate in intake.duplicateCandidates"
                            :key="candidate.patientNumber"
                            class="rounded-lg border p-3 text-sm"
                            :class="
                                acceptance.resolution === 'match' &&
                                acceptance.patient_number ===
                                    candidate.patientNumber
                                    ? 'border-primary'
                                    : ''
                            "
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-semibold">
                                        {{ candidate.fullName }}
                                        <span
                                            v-if="candidate.exactIdentifier"
                                            class="ml-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary"
                                            >Same IC</span
                                        >
                                    </p>
                                    <p class="text-muted-foreground">
                                        {{ candidate.patientNumber }} ·
                                        {{
                                            candidate.dateOfBirth ||
                                            'DOB unavailable'
                                        }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ candidate.maskedIdentifier }} ·
                                        {{ candidate.maskedPhone }}
                                        <WhatsAppLink
                                            :can-whatsapp="
                                                candidate.canWhatsapp
                                            "
                                            :route-key="candidate.patientNumber"
                                        />
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    @click="
                                        selectCandidate(candidate.patientNumber)
                                    "
                                    >Match</Button
                                >
                            </div>
                        </div>
                        <p
                            v-if="exactMatch"
                            class="text-xs text-muted-foreground"
                        >
                            Same IC or passport as the form. Picked for you;
                            check the name and birth date before you accept.
                        </p>
                        <p
                            v-if="intake.duplicateCandidates.length === 0"
                            class="rounded-[10px] bg-card-quiet p-3 text-sm text-muted-foreground"
                        >
                            No soft or exact duplicate candidate was found.
                        </p>
                        <label
                            v-if="acceptance.resolution === 'match'"
                            class="grid gap-1"
                            ><span class="text-[13px] font-medium"
                                >Patient number</span
                            ><input
                                v-model="acceptance.patient_number"
                                placeholder="KP-00000000"
                                class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11" /><InputError
                                :message="acceptance.errors.patient_number"
                        /></label>
                        <label
                            v-else-if="intake.duplicateCandidates.length > 0"
                            class="flex items-start gap-2 rounded-lg border p-3 text-sm"
                            ><input
                                v-model="acceptance.duplicate_override"
                                type="checkbox"
                                class="mt-1"
                            /><span
                                >None of the patients above is this person.
                                Create a new patient record.</span
                            ></label
                        >
                        <InputError
                            :message="acceptance.errors.duplicate_override"
                        />
                    </section>

                    <form
                        id="review-accept-form"
                        class="grid gap-3 border-t pt-4"
                        aria-labelledby="review-queue"
                        @submit.prevent="accept"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                aria-hidden="true"
                                class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[12px] font-semibold text-primary"
                                >3</span
                            >
                            <h2
                                id="review-queue"
                                class="text-base font-semibold"
                            >
                                Visit and queue
                            </h2>
                        </div>
                        <div
                            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2"
                        >
                            <div
                                v-if="!medicineOnly"
                                class="grid content-start gap-1.5 sm:col-span-2 lg:col-span-1 xl:col-span-2"
                            >
                                <span
                                    id="review-doctor-label"
                                    class="text-[13px] font-medium"
                                    >Doctor</span
                                >
                                <div
                                    role="radiogroup"
                                    aria-labelledby="review-doctor-label"
                                    :aria-invalid="
                                        !!acceptance.errors
                                            .assigned_doctor_user_id
                                    "
                                    class="grid gap-1.5 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2"
                                >
                                    <button
                                        v-for="option in doctorCards"
                                        :key="option.value"
                                        type="button"
                                        role="radio"
                                        :aria-checked="
                                            acceptance.assigned_doctor_user_id ===
                                            option.value
                                        "
                                        :class="
                                            acceptance.assigned_doctor_user_id ===
                                            option.value
                                                ? 'bg-primary/8'
                                                : 'bg-card ring-1 ring-border/70 ring-inset hover:bg-muted/40'
                                        "
                                        class="flex min-h-[52px] w-full items-center gap-3 rounded-[10px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        @click="
                                            acceptance.assigned_doctor_user_id =
                                                option.value
                                        "
                                    >
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-semibold">{{
                                                option.name
                                            }}</span>
                                            <span
                                                v-if="option.note"
                                                class="text-[12.5px] text-muted-foreground"
                                                >{{ option.note }}</span
                                            >
                                        </span>
                                        <span
                                            v-if="option.chip"
                                            :class="chipToneClass[option.tone]"
                                            class="inline-flex shrink-0 items-center rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                            >{{ option.chip }}</span
                                        >
                                    </button>
                                </div>
                                <p
                                    v-if="doctorCards.length === 0"
                                    class="text-xs text-muted-foreground"
                                >
                                    No doctor is on today's list at this branch.
                                </p>
                                <InputError
                                    :message="
                                        acceptance.errors
                                            .assigned_doctor_user_id
                                    "
                                />
                            </div>
                            <label class="grid gap-1"
                                ><span class="text-[13px] font-medium"
                                    >Priority</span
                                ><OperationalSelect
                                    v-model="acceptance.priority"
                                    :options="priorityOptions"
                                    label="Priority"
                            /></label>
                        </div>
                        <div v-if="!medicineOnly">
                            <VisitReasonPicker
                                v-model="acceptance.visit_reason_public_ids"
                                v-model:selected="selectedReasons"
                                :error="
                                    acceptance.errors.visit_reason_public_ids
                                "
                            />
                        </div>
                        <label
                            v-if="acceptance.errors.confirm_repeat"
                            class="flex items-start gap-2 rounded-lg border border-warning/25 bg-warning/10 p-3 text-sm text-warning-strong"
                            ><input
                                v-model="acceptance.confirm_repeat"
                                type="checkbox"
                                class="mt-1"
                            /><span>{{
                                acceptance.errors.confirm_repeat
                            }}</span></label
                        >
                        <InputError
                            :message="
                                acceptance.errors.idempotency_key ||
                                acceptance.errors.lock_version ||
                                acceptance.errors.status ||
                                acceptIntakeError
                            "
                        />
                        <p
                            v-if="unsavedChanges"
                            role="status"
                            class="rounded-lg border border-warning/25 bg-warning/10 p-3 text-sm text-warning-strong"
                        >
                            Save or undo your changes on the left before you
                            accept.
                        </p>
                        <Button
                            class="min-h-11 rounded-full"
                            :disabled="
                                !canMutate ||
                                acceptance.processing ||
                                unsavedChanges
                            "
                            ><LoaderCircle
                                v-if="acceptance.processing"
                                class="size-4 animate-spin"
                            /><UserCheck v-else class="size-4" />Accept and add
                            to queue</Button
                        >
                        <p
                            class="flex items-center gap-1.5 text-xs text-muted-foreground"
                        >
                            <CheckCircle2 class="size-3.5 shrink-0" />Nothing is
                            created until you accept. Accepting creates or
                            matches the patient, the visit and the queue entry
                            in one step.
                        </p>
                    </form>

                    <section
                        v-if="canMutate"
                        class="grid gap-3 border-t pt-4"
                        aria-labelledby="review-alternatives"
                    >
                        <h2
                            id="review-alternatives"
                            class="text-sm font-semibold"
                        >
                            Can't accept?
                        </h2>
                        <Button
                            type="button"
                            variant="outline"
                            class="rounded-full"
                            :disabled="actionProcessing"
                            @click="requireCorrection"
                            ><ShieldAlert class="size-4" />Ask the patient to
                            fix the form</Button
                        >
                        <div
                            class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2"
                        >
                            <label class="grid gap-1"
                                ><span class="text-xs text-muted-foreground"
                                    >Reject reason</span
                                ><OperationalSelect
                                    v-model="rejectionCategory"
                                    :options="rejectionOptions"
                                    label="Reject reason"
                            /></label>
                            <Button
                                type="button"
                                variant="destructive"
                                class="rounded-full"
                                :disabled="actionProcessing"
                                @click="reject"
                                >Reject</Button
                            >
                        </div>
                    </section>
                </aside>
            </div>
        </main>
    </BoardDialogFrame>
</template>
