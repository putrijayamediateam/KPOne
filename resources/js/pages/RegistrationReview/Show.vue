<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    CircleX,
    LoaderCircle,
    Pencil,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import InputError from '@/components/InputError.vue';
import RegistrationContactFields from '@/components/patient/RegistrationContactFields.vue';
import { DateField } from '@/components/ui/date-field';
import OperationalSelect from '@/components/ui/select/OperationalSelect.vue';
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
        phone: string | null;
        samePhone: boolean;
        lastVisit: string | null;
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
    // Rebuild page 5 (owner, 22 Dec 2026): starts on "Auto (recommended)" like the prototype; the server picks.
    assigned_doctor_user_id: '' as string | number,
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
const panelOptions = computed(() =>
    props.visitOptions.panels.map((p) => ({ value: p.id, label: p.name })),
);
// The same words as the Online Check-in Requests list, so the CA sees one status name in both places.
const intakeStatus = computed(
    () =>
        ({
            pending: 'Waiting',
            under_review: 'Being checked',
            correction_required: 'Asked to correct',
            accepted: 'Accepted',
            rejected: 'Rejected',
            expired: 'Expired',
        })[props.intake.status] ?? props.intake.status.replaceAll('_', ' '),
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
// Rebuild page 5 (owner, 22 Dec 2026): both open the prototype's small form with a typed note.
const noteForm = ref<'fix' | 'reject' | null>(null);
const noteText = ref('');
const openNote = (kind: 'fix' | 'reject') => {
    noteText.value = '';
    noteForm.value = kind;
};
const sendNote = () => {
    if (!noteText.value.trim()) {
        return;
    }

    if (noteForm.value === 'fix') {
        postAction(
            `/registration-review/${props.intake.publicId}/correction-required`,
            { lock_version: props.intake.lockVersion, note: noteText.value },
        );
    } else {
        postAction(`/registration-review/${props.intake.publicId}/reject`, {
            lock_version: props.intake.lockVersion,
            category: 'other_controlled',
            note: noteText.value,
        });
    }

    noteForm.value = null;
};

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

    // The yellow "Before you accept" line says what is missing; Accept does nothing until it is gone.
    if (unsavedChanges.value || missing.value.length > 0) {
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

// Rebuild page 5 (owner, 22 Dec 2026, "sama mcm prototype"): the prototype's Registration Review pop-up. The facts show as
// small white tiles, the coverage and priority as pills, each record as a card that compares the form with the record,
// and one line says what is still missing before Accept.
const tone = {
    blue: 'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-primary/20 dark:text-primary',
    amber: 'bg-[#fff4dc] text-[#7a4f00] dark:bg-warning/20 dark:text-warning-strong',
    green: 'bg-[#e3f4e8] text-[#1d6b34] dark:bg-success/20 dark:text-success',
    red: 'bg-[#fde7e9] text-[#a3121c] dark:bg-destructive/20 dark:text-destructive',
    grey: 'bg-[#f5f5f7] text-foreground dark:bg-muted',
} as const;
const statusChip = computed(() => {
    const status = props.intake.status;

    return {
        label: intakeStatus.value,
        tone:
            status === 'pending'
                ? tone.blue
                : status === 'accepted'
                  ? tone.green
                  : status === 'rejected'
                    ? tone.red
                    : status === 'expired'
                      ? tone.grey
                      : tone.amber,
    };
});
const addressText = computed(
    () =>
        [
            correction.address_line_1,
            correction.address_line_2,
            [correction.postcode, correction.city].filter(Boolean).join(' '),
            correction.state,
        ]
            .filter(Boolean)
            .join(', ') || '—',
);
const patientFacts = computed(() => [
    { k: 'Full name', v: correction.full_name || '—' },
    { k: 'Date of birth', v: formatDate(correction.date_of_birth) },
    { k: 'Gender', v: optionLabel(sexOptions, correction.sex) },
    { k: 'Mobile phone', v: printedPhone(correction.mobile_phone) },
    { k: 'Nationality', v: countryName(correction.nationality_code) },
    {
        k: correction.identifier_type === 'passport' ? 'Passport' : 'NRIC',
        v: correction.identifier_value || '—',
    },
    ...(props.intake.collectContactDetails
        ? [
              { k: 'Email', v: correction.email || '—' },
              { k: 'Address', v: addressText.value },
          ]
        : []),
    ...(correction.submission_type === 'guardian'
        ? [
              {
                  k: 'Guardian',
                  v: `${correction.guardian_name || '—'}${props.intake.fields.guardian_relationship ? ` · ${relationshipLabels[props.intake.fields.guardian_relationship] ?? props.intake.fields.guardian_relationship}` : ''}`,
              },
              {
                  k: 'Guardian contact',
                  v: correction.guardian_contact_number || '—',
              },
          ]
        : []),
]);
const visitFacts = computed(() => [
    ...(medicineOnly.value
        ? []
        : [
              {
                  k: 'Purpose',
                  v: optionLabel(visitPurposeOptions, correction.visit_purpose),
              },
          ]),
    {
        k: medicineOnly.value ? 'Medicine needed' : 'Reason',
        v: correction.chief_complaint || '—',
    },
    ...(medicineOnly.value
        ? []
        : [{ k: 'Since', v: correction.complaint_duration || '—' }]),
    {
        k: 'Paying (patient says)',
        v: `${optionLabel(reportedCoverageOptions, correction.coverage_type)}${correction.coverage_type === 'panel' ? ` · ${panelName(correction.panel_id)}` : ''}`,
    },
    ...(correction.coverage_type === 'panel'
        ? [
              {
                  k: 'Member reference (patient says)',
                  v: correction.coverage_member_reference || '·',
              },
          ]
        : []),
]);
const startEdit = () => {
    editing.value = { patient: true, visit: true };
};
// The form against the record, as in the prototype: what is the same, what differs.
const compareRows = (candidate: Intake['duplicateCandidates'][number]) => [
    {
        k: 'Name',
        form: correction.full_name,
        rec: candidate.fullName,
        same:
            candidate.fullName.trim().toLowerCase() ===
            (correction.full_name ?? '').trim().toLowerCase(),
    },
    {
        k: correction.identifier_type === 'passport' ? 'Passport' : 'IC',
        form: correction.identifier_value,
        rec: candidate.maskedIdentifier ?? '—',
        same: candidate.exactIdentifier,
    },
    {
        k: 'Date of birth',
        form: formatDate(correction.date_of_birth),
        rec: candidate.dateOfBirth ? formatDate(candidate.dateOfBirth) : '—',
        same:
            Boolean(candidate.dateOfBirth) &&
            formatDate(candidate.dateOfBirth) ===
                formatDate(correction.date_of_birth),
    },
    {
        k: 'Phone',
        form: printedPhone(correction.mobile_phone),
        rec: candidate.phone ?? '—',
        same: candidate.samePhone,
    },
];
// The prototype names the country (Malaysia), not its code.
const countryName = (code?: string | null): string => {
    try {
        return code
            ? (new Intl.DisplayNames(['en'], { type: 'region' }).of(
                  code.toUpperCase(),
              ) ?? code)
            : '—';
    } catch {
        return code ?? '—';
    }
};
// The prototype prints numbers as 012-345 6789: the same rule as PrintedPhone on the server, for a Malaysian number.
const printedPhone = (value?: string | null): string => {
    const stored = (value ?? '').trim();
    const digits = stored.replace(/\D/g, '');

    if (!/^\+?[0-9 ().-]+$/.test(stored) || digits === '') {
        return stored || '—';
    }

    const national =
        digits.startsWith('60') && !stored.startsWith('0')
            ? `0${digits.slice(2)}`
            : !stored.startsWith('+') && digits.startsWith('0')
              ? digits
              : null;
    const patterns: [RegExp, string][] = [
        [/^(011)(\d{4})(\d{4})$/, '$1-$2 $3'],
        [/^(01[02-9])(\d{3})(\d{4})$/, '$1-$2 $3'],
        [/^(03)(\d{4})(\d{4})$/, '$1-$2 $3'],
        [/^(08[2-9])(\d{3})(\d{3})$/, '$1-$2 $3'],
        [/^(0[2-9])(\d{3})(\d{4})$/, '$1-$2 $3'],
    ];
    const hit = national && patterns.find(([re]) => re.test(national));

    return hit && national ? national.replace(hit[0], hit[1]) : stored;
};
const pickedCandidate = (patientNumber: string) =>
    acceptance.resolution === 'match' &&
    acceptance.patient_number === patientNumber;
const pickNew = () => {
    acceptance.resolution = 'create';
    acceptance.patient_number = '';
    acceptance.duplicate_override = props.intake.duplicateCandidates.length > 0;
};
const doctorOptions = computed(() => [
    { value: '', label: 'Auto (recommended)' },
    ...doctorCards.value.map((d) => ({
        value: d.value,
        label: d.note ? `${d.name} · ${d.note}` : d.name,
    })),
]);
// What is still missing before Accept, in one line (the prototype's "Before you accept: …").
const missing = computed(() => {
    const list: string[] = [];

    if (canStart.value) {
        list.push('press Start checking');
    }

    if (unsavedChanges.value) {
        list.push('save or undo your changes on the left');
    }

    if (!acceptance.coverage_type) {
        list.push('choose the verified coverage');
    } else if (acceptance.coverage_type === 'panel' && !acceptance.panel_id) {
        list.push('choose the verified Panel');
    }

    if (!acceptance.coverage_verified) {
        list.push('tick that you confirmed the coverage');
    }

    if (
        (acceptance.resolution === 'match' && !acceptance.patient_number) ||
        (acceptance.resolution === 'create' &&
            props.intake.duplicateCandidates.length > 0 &&
            !acceptance.duplicate_override)
    ) {
        list.push('choose the patient record');
    }

    if (
        props.intake.fields.submission_type === 'guardian' &&
        !acceptance.guardian_relationship
    ) {
        list.push('confirm the guardian relationship');
    }

    return list;
});
</script>

<template>
    <Head title="Registration Review" />
    <BoardDialogFrame
        :board="board"
        close-href="/registration?tab=qr-intake"
        width="1000px"
    />
    <!-- Rebuild page 5 (owner, 22 Dec 2026): the prototype's Registration Review pop-up. What the patient sent and the
         payment check on the left; the patient record and the visit on the right; one row of buttons at the bottom. -->
    <main
        class="relative flex w-full flex-col gap-3 px-5 pt-[18px] pb-5 text-[13px] text-[#1d1d1f] dark:text-foreground"
        :class="{ invisible: noteForm }"
        data-testid="intake-review"
    >
        <Link
            href="/registration?tab=qr-intake"
            aria-label="Close"
            class="absolute top-[18px] right-5 inline-flex size-[34px] items-center justify-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10"
            >×</Link
        >
        <header class="pr-12">
            <h1 class="text-[19px] font-bold">Registration Review</h1>
            <p class="text-[13px] text-muted-foreground">
                Registration · Online Check-in Requests
            </p>
        </header>
        <div class="flex flex-wrap gap-1.5" data-testid="intake-review-chips">
            <span
                class="rounded-full px-2.5 py-[3px] text-[12px] font-bold"
                :class="tone.grey"
                >{{
                    intake.submissionType === 'guardian'
                        ? 'Sent by a guardian'
                        : 'Sent by the patient'
                }}</span
            >
            <span
                v-if="medicineOnly"
                class="rounded-full bg-[#efe8fb] px-2.5 py-[3px] text-[12px] font-bold text-[#4b2a8a] dark:bg-purple-500/20 dark:text-purple-300"
                >Medicine needed</span
            >
            <span
                class="rounded-full px-2.5 py-[3px] text-[12px] font-bold"
                :class="statusChip.tone"
                >{{ statusChip.label }}</span
            >
            <span class="self-center text-[12px] text-muted-foreground"
                >sent {{ formatDateTime(intake.submittedAt)
                }}<template v-if="canMutate">
                    · waiting {{ waited }}</template
                ></span
            >
        </div>
        <div
            v-if="actionError"
            role="alert"
            class="rounded-[10px] bg-[#fde7e9] px-3 py-2 text-[13px] text-[#a3121c] dark:bg-destructive/20 dark:text-destructive"
        >
            {{ actionError }}
        </div>
        <div
            v-if="canStart"
            class="flex flex-wrap items-center gap-2.5 rounded-xl bg-[#e8f0fe] px-3 py-2.5 dark:bg-primary/15"
            data-testid="intake-review-island"
        >
            <span
                class="flex-[1_1_260px] text-[13px] text-[#1a4fa0] dark:text-primary"
                >Press Start checking first. Other CAs then see that you are
                checking this request, so two people do not accept it.</span
            >
            <button
                type="button"
                class="rounded-full bg-[#006ae0] px-4 py-2 font-bold text-white disabled:opacity-50"
                :disabled="actionProcessing"
                @click="startReview"
            >
                Start checking
            </button>
        </div>

        <div class="flex flex-wrap items-start gap-3">
            <!-- Left: what the patient sent, then the payment check -->
            <div class="flex min-w-0 flex-[1_1_380px] flex-col gap-3">
                <form
                    class="flex flex-col gap-2 rounded-[14px] bg-[#f5f5f7] p-3 dark:bg-muted/40"
                    aria-labelledby="review-patient"
                    @submit.prevent="saveCorrection"
                >
                    <div class="flex items-center justify-between">
                        <b id="review-patient">Patient information</b>
                        <button
                            v-if="canMutate && !canStart && !editing.patient"
                            type="button"
                            class="text-[13px] font-bold text-[#006ae0] dark:text-primary"
                            @click="startEdit"
                        >
                            Edit
                        </button>
                    </div>
                    <div
                        v-if="!editing.patient"
                        class="grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-2"
                    >
                        <div
                            v-for="x in patientFacts"
                            :key="x.k"
                            class="rounded-[10px] bg-white px-2.5 py-[7px] dark:bg-card"
                        >
                            <div class="text-[11px] text-muted-foreground">
                                {{ x.k }}
                            </div>
                            <div class="font-semibold break-words">
                                {{ x.v }}
                            </div>
                        </div>
                    </div>
                    <div v-if="editing.patient" class="grid gap-4">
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
                                :message="correction.errors.nationality_code"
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
                                    identityAttrs(correction.identifier_type)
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
                                    v-model="correction.guardian_contact_number"
                                    type="tel"
                                    class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11"
                                />
                            </label>
                        </template>
                    </div>
                    <div v-if="editing.visit" class="grid gap-4">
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
                                <option :value="null">Select a Panel</option>
                                <option
                                    v-for="panel in visitOptions.panels"
                                    :key="panel.id"
                                    :value="panel.id"
                                >
                                    {{ panel.name }}
                                </option>
                            </select>
                            <InputError :message="correction.errors.panel_id" />
                        </label>
                        <label
                            v-if="correction.coverage_type === 'panel'"
                            class="grid gap-1"
                            ><span class="text-[13px] font-medium"
                                >Patient-reported member reference</span
                            ><input
                                v-model="correction.coverage_member_reference"
                                maxlength="100"
                                class="h-9 rounded-[10px] border border-input bg-field-fill px-3 max-lg:h-11" />
                            <InputError
                                :message="
                                    correction.errors.coverage_member_reference
                                "
                        /></label>
                    </div>
                    <template v-if="editing.patient || editing.visit">
                        <p
                            v-if="unsavedChanges"
                            class="text-[12px] font-semibold text-[#a3121c] dark:text-destructive"
                        >
                            You have changes that are not saved.
                        </p>
                        <div class="flex justify-end gap-2">
                            <button
                                type="button"
                                class="rounded-full border border-solid border-black/15 bg-white px-3 py-[7px] text-[13px] font-semibold dark:border-white/20 dark:bg-card"
                                :disabled="correction.processing"
                                @click="undoChanges"
                            >
                                {{ unsavedChanges ? 'Undo changes' : 'Close' }}
                            </button>
                            <button
                                type="submit"
                                class="rounded-full bg-[#006ae0] px-3.5 py-[7px] font-bold text-white disabled:opacity-50"
                                :disabled="
                                    !canMutate ||
                                    correction.processing ||
                                    !unsavedChanges
                                "
                            >
                                Save corrections
                            </button>
                        </div>
                    </template>
                </form>
                <section
                    class="flex flex-col gap-2 rounded-[14px] bg-[#f5f5f7] p-3 dark:bg-muted/40"
                    aria-labelledby="review-visit"
                >
                    <b id="review-visit">Visit</b>
                    <div
                        class="grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-2"
                    >
                        <div
                            v-for="x in visitFacts"
                            :key="x.k"
                            class="rounded-[10px] bg-white px-2.5 py-[7px] dark:bg-card"
                        >
                            <div class="text-[11px] text-muted-foreground">
                                {{ x.k }}
                            </div>
                            <div
                                class="font-semibold break-words whitespace-pre-line"
                            >
                                {{ x.v }}
                            </div>
                        </div>
                    </div>
                </section>
                <p
                    v-if="medicineOnly"
                    class="rounded-[10px] bg-[#efe8fb] px-2.5 py-2 text-[13px] text-[#4b2a8a] dark:bg-purple-500/20 dark:text-purple-300"
                    data-testid="medicine-only-note"
                >
                    The patient chose "Buy medicine only". Accepting adds them
                    to the OTC waiting list with a B number.
                </p>
                <div
                    v-if="intake.fields.submission_type === 'guardian'"
                    class="rounded-[14px] bg-[#f5f5f7] p-3 dark:bg-muted/40"
                >
                    <section
                        v-if="intake.fields.submission_type === 'guardian'"
                        class="space-y-3 rounded-md border p-3 text-sm"
                    >
                        <h3 class="font-semibold">Guardian contact review</h3>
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
                            ><span>Contact decision</span>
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
                            ><span
                                >Incoming relationship (confirm before
                                saving)</span
                            >
                            <select
                                v-model="acceptance.guardian_relationship"
                                class="min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                            >
                                <option value="">Select relationship</option>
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
                </div>
                <section
                    class="flex flex-col gap-2 rounded-[14px] bg-[#f5f5f7] p-3 dark:bg-muted/40"
                    aria-labelledby="review-paying"
                >
                    <b id="review-paying">Payment check</b>
                    <div>
                        <span class="mb-1 block text-[12px] font-semibold"
                            >Verified coverage *</span
                        >
                        <div
                            role="radiogroup"
                            aria-label="Verified coverage"
                            class="flex flex-wrap gap-1.5"
                        >
                            <button
                                v-for="o in reportedCoverageOptions"
                                :key="o.value"
                                type="button"
                                role="radio"
                                :aria-checked="
                                    acceptance.coverage_type === o.value
                                "
                                class="rounded-full border border-solid px-3.5 py-[7px] text-[13px] font-semibold"
                                :class="
                                    acceptance.coverage_type === o.value
                                        ? 'border-[#006ae0] bg-[#006ae0] text-white'
                                        : 'border-black/15 bg-white text-foreground dark:border-white/20 dark:bg-card'
                                "
                                @click="acceptance.coverage_type = o.value"
                            >
                                {{ o.label }}
                            </button>
                        </div>
                        <InputError
                            :message="acceptance.errors.coverage_type"
                        />
                    </div>
                    <div
                        v-if="acceptance.coverage_type === 'panel'"
                        class="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-2"
                    >
                        <label class="grid gap-1"
                            ><span class="text-[12px] font-semibold"
                                >Verified Panel *</span
                            ><OperationalSelect
                                v-model="acceptance.panel_id"
                                :options="panelOptions"
                                label="Panel"
                                trigger-class="border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] bg-card dark:!border-white/20" /><InputError
                                :message="acceptance.errors.panel_id"
                        /></label>
                        <label class="grid gap-1"
                            ><span class="text-[12px] font-semibold"
                                >Verified member reference (if available)</span
                            ><input
                                v-model="acceptance.coverage_member_reference"
                                maxlength="100"
                                autocomplete="off"
                                class="h-10 rounded-[10px] border-[1px] border-solid border-[#c7c7cc] bg-card px-3 dark:border-white/20" /><InputError
                                :message="
                                    acceptance.errors.coverage_member_reference
                                "
                        /></label>
                    </div>
                    <button
                        type="button"
                        role="checkbox"
                        :aria-checked="acceptance.coverage_verified"
                        class="flex items-start gap-2 text-left text-[13px]"
                        @click="
                            acceptance.coverage_verified =
                                !acceptance.coverage_verified
                        "
                    >
                        <span
                            aria-hidden="true"
                            class="flex size-5 flex-none items-center justify-center !rounded-[6px] border-2 border-solid border-[#007aff] text-white"
                            :class="
                                acceptance.coverage_verified
                                    ? 'bg-[#007aff]'
                                    : 'bg-white dark:bg-transparent'
                            "
                            ><Check
                                v-if="acceptance.coverage_verified"
                                class="size-3.5"
                                stroke-width="3"
                        /></span>
                        I confirmed the coverage above. Any member reference
                        entered here has been checked.
                    </button>
                    <InputError
                        :message="acceptance.errors.coverage_verified"
                    />
                </section>
            </div>

            <!-- Right: the patient record, then the visit and queue -->
            <div class="flex min-w-0 flex-[1_1_340px] flex-col gap-3">
                <section
                    class="flex flex-col gap-2 rounded-[14px] bg-[#f5f5f7] p-3 dark:bg-muted/40"
                    aria-labelledby="review-record"
                >
                    <b id="review-record">Patient record</b>
                    <button
                        v-for="candidate in intake.duplicateCandidates"
                        :key="candidate.patientNumber"
                        type="button"
                        class="flex flex-col gap-1.5 rounded-xl border-2 border-solid bg-white p-2.5 text-left dark:bg-card"
                        :class="
                            pickedCandidate(candidate.patientNumber)
                                ? 'border-[#007aff]'
                                : 'border-transparent'
                        "
                        :aria-pressed="pickedCandidate(candidate.patientNumber)"
                        @click="selectCandidate(candidate.patientNumber)"
                    >
                        <span class="flex flex-wrap items-center gap-1.5">
                            <b class="flex-1"
                                >{{ candidate.fullName }} ·
                                {{ candidate.patientNumber }}</b
                            >
                            <span
                                v-if="candidate.exactIdentifier"
                                class="rounded-full px-2 py-0.5 text-[11px] font-bold"
                                :class="tone.green"
                                >Same IC</span
                            >
                            <span
                                v-if="pickedCandidate(candidate.patientNumber)"
                                class="rounded-full px-2 py-0.5 text-[11px] font-bold"
                                :class="tone.blue"
                                >Match</span
                            >
                        </span>
                        <span class="text-[12px] text-muted-foreground"
                            >Existing patient{{
                                candidate.lastVisit
                                    ? ` · last visit ${formatDate(candidate.lastVisit)}`
                                    : ''
                            }}</span
                        >
                        <span
                            class="grid grid-cols-[90px_1fr_1fr_60px] gap-1.5 text-[12px] text-muted-foreground"
                            ><span></span><span>Form</span><span>Record</span
                            ><span></span
                        ></span>
                        <span
                            v-for="x in compareRows(candidate)"
                            :key="x.k"
                            class="grid grid-cols-[90px_1fr_1fr_60px] gap-1.5 text-[12px]"
                            ><span class="text-muted-foreground">{{ x.k }}</span
                            ><span class="break-words">{{ x.form }}</span
                            ><span class="break-words">{{ x.rec }}</span
                            ><span
                                class="font-bold"
                                :class="
                                    x.same === null
                                        ? ''
                                        : x.same
                                          ? 'text-[#1d7a3a] dark:text-success'
                                          : 'text-[#c7141f] dark:text-destructive'
                                "
                                >{{
                                    x.same === null
                                        ? ''
                                        : x.same
                                          ? 'Same'
                                          : 'Differs'
                                }}</span
                            ></span
                        >
                    </button>
                    <button
                        type="button"
                        class="flex flex-col gap-1.5 rounded-xl border-2 border-solid bg-white p-2.5 text-left dark:bg-card"
                        :class="
                            acceptance.resolution === 'create'
                                ? 'border-[#007aff]'
                                : 'border-transparent'
                        "
                        :aria-pressed="acceptance.resolution === 'create'"
                        @click="pickNew"
                    >
                        <b>New patient</b>
                        <span class="text-[12px] text-muted-foreground">{{
                            intake.duplicateCandidates.length
                                ? 'None of the patients above is this person. Create a new patient record.'
                                : 'No soft or exact duplicate candidate was found. A new patient record is created.'
                        }}</span>
                    </button>
                    <p
                        v-if="
                            exactMatch &&
                            pickedCandidate(exactMatch.patientNumber)
                        "
                        class="rounded-lg bg-[#e8f0fe] px-2.5 py-1.5 text-[12px] text-[#1a4fa0] dark:bg-primary/15 dark:text-primary"
                    >
                        Same IC or passport as the form. Picked for you; check
                        the name and birth date before you accept.{{
                            exactMatch.samePhone
                                ? ''
                                : ' The phone differs: the record keeps its phone until you correct it on the profile.'
                        }}
                    </p>
                    <InputError
                        :message="acceptance.errors.duplicate_override"
                    />
                    <InputError :message="acceptance.errors.patient_number" />
                </section>

                <form
                    id="review-accept-form"
                    class="flex flex-col gap-2 rounded-[14px] bg-[#f5f5f7] p-3 dark:bg-muted/40"
                    aria-labelledby="review-queue"
                    @submit.prevent="accept"
                >
                    <b id="review-queue">Visit and queue</b>
                    <label v-if="!medicineOnly" class="grid gap-1"
                        ><span class="text-[12px] font-semibold">Doctor</span
                        ><OperationalSelect
                            v-model="acceptance.assigned_doctor_user_id"
                            :options="doctorOptions"
                            label="Doctor"
                            trigger-class="border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] bg-card dark:!border-white/20"
                            :invalid="
                                !!acceptance.errors.assigned_doctor_user_id
                            " /><InputError
                            :message="
                                acceptance.errors.assigned_doctor_user_id
                            "
                    /></label>
                    <div>
                        <span class="mb-1 block text-[12px] font-semibold"
                            >Priority</span
                        >
                        <div
                            role="radiogroup"
                            aria-label="Priority"
                            class="flex gap-1.5"
                        >
                            <button
                                v-for="o in priorityOptions"
                                :key="o.value"
                                type="button"
                                role="radio"
                                :aria-checked="acceptance.priority === o.value"
                                class="rounded-full border border-solid px-3.5 py-[7px] text-[13px] font-semibold"
                                :class="
                                    acceptance.priority === o.value
                                        ? 'border-[#006ae0] bg-[#006ae0] text-white'
                                        : 'border-black/15 bg-white text-foreground dark:border-white/20 dark:bg-card'
                                "
                                @click="acceptance.priority = o.value"
                            >
                                {{ o.label }}
                            </button>
                        </div>
                    </div>
                    <label
                        v-if="acceptance.errors.confirm_repeat"
                        class="flex items-start gap-2 rounded-[10px] bg-[#fff4dc] px-2.5 py-2 text-[13px] text-[#7a4f00] dark:bg-warning/20 dark:text-warning-strong"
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
                </form>
            </div>
        </div>

        <p
            v-if="canMutate && missing.length"
            role="status"
            class="rounded-[10px] bg-[#fff4dc] px-2.5 py-2 text-[13px] text-[#7a4f00] dark:bg-warning/20 dark:text-warning-strong"
            data-testid="intake-review-missing"
        >
            Before you accept: {{ missing.join(', ') }}.
        </p>
        <p class="text-[12px] text-muted-foreground">
            Nothing is created until you accept. Accepting creates or matches
            the patient, the visit and the queue entry in one step.
        </p>
        <div
            v-if="canMutate && noteForm"
            class="visible fixed inset-0 z-[70] flex items-center justify-center p-4"
            @click.self="noteForm = null"
        >
            <form
                role="dialog"
                aria-modal="true"
                aria-labelledby="review-note-title"
                class="flex w-full max-w-[600px] flex-col gap-3 rounded-[22px] bg-card p-5 shadow-xl"
                data-testid="review-note-form"
                @submit.prevent="sendNote"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <button
                            type="button"
                            class="mb-1 inline-flex items-center gap-1 text-[13px] text-muted-foreground"
                            @click="noteForm = null"
                        >
                            <ArrowLeft
                                class="size-3.5 text-[#006ae0] dark:text-primary"
                                aria-hidden="true"
                            /><b class="text-[#006ae0] dark:text-primary"
                                >Back</b
                            >
                            to Check-in review
                        </button>
                        <h2
                            id="review-note-title"
                            class="m-0 text-[19px] font-bold"
                        >
                            {{
                                noteForm === 'fix'
                                    ? 'Ask the patient to fix the form'
                                    : 'Reject this check-in'
                            }}
                        </h2>
                        <p class="m-0 text-[13px] text-muted-foreground">
                            {{ intake.fields.full_name }}
                        </p>
                    </div>
                    <button
                        type="button"
                        aria-label="Close"
                        class="flex size-[34px] items-center justify-center rounded-full bg-black/[0.06] dark:bg-white/10"
                        @click="noteForm = null"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </button>
                </div>
                <label class="grid gap-1"
                    ><span class="text-[12px] font-semibold">{{
                        noteForm === 'fix'
                            ? 'What to fix (the patient sees this) *'
                            : 'Reject reason *'
                    }}</span
                    ><textarea
                        v-model="noteText"
                        rows="3"
                        maxlength="500"
                        required
                        autofocus
                        class="rounded-[10px] border-[1px] border-solid border-[#c7c7cc] bg-card px-3 py-2 dark:border-white/20"
                    ></textarea>
                </label>
                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-full border border-solid border-black/15 bg-white px-4 py-2.5 text-[13px] font-semibold dark:border-white/20 dark:bg-card"
                        @click="noteForm = null"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="rounded-full px-[18px] py-2.5 font-bold text-white disabled:opacity-50"
                        :class="
                            noteForm === 'fix' ? 'bg-[#006ae0]' : 'bg-[#c7141f]'
                        "
                        :disabled="actionProcessing || !noteText.trim()"
                    >
                        {{
                            noteForm === 'fix'
                                ? 'Send to the patient'
                                : 'Reject'
                        }}
                    </button>
                </div>
            </form>
        </div>
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-t border-black/[0.08] pt-3 dark:border-white/10"
            data-testid="review-actions"
        >
            <div
                v-if="canMutate"
                role="group"
                aria-label="If you cannot accept"
                class="inline-flex overflow-hidden rounded-full border border-solid border-black/15 bg-white dark:border-white/20 dark:bg-card"
            >
                <button
                    type="button"
                    title="Send the form back to the patient's phone with what to fix"
                    class="inline-flex items-center gap-1.5 border-r border-solid border-black/12 px-3.5 py-2 font-semibold disabled:opacity-50 dark:border-white/15"
                    :disabled="actionProcessing"
                    @click="openNote('fix')"
                >
                    <Pencil class="size-[15px]" aria-hidden="true" />Ask patient
                    to fix
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 font-semibold text-[#a3121c] disabled:opacity-50 dark:text-destructive"
                    :disabled="actionProcessing"
                    @click="openNote('reject')"
                >
                    <CircleX class="size-[15px]" aria-hidden="true" />Reject
                </button>
            </div>
            <button
                v-if="canMutate"
                type="submit"
                form="review-accept-form"
                class="ml-auto inline-flex items-center gap-1.5 rounded-full bg-[#006ae0] px-[18px] py-2.5 font-bold text-white disabled:opacity-50"
                :disabled="acceptance.processing"
            >
                <LoaderCircle
                    v-if="acceptance.processing"
                    class="size-4 animate-spin"
                />Accept and add to queue
            </button>
        </div>
    </main>
</template>
