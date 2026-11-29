<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Check, LoaderCircle, Search, UserPlus, X } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import AdultConfirmation from '@/components/patient/AdultConfirmation.vue';
import FamilyPanel from '@/components/patient/FamilyPanel.vue';
import GuardianFields from '@/components/patient/GuardianFields.vue';
import MergedFromNote from '@/components/patient/MergedFromNote.vue';
import PhoneInput from '@/components/patient/PhoneInput.vue';
import RegistrationContactFields from '@/components/patient/RegistrationContactFields.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { OperationalSelect } from '@/components/ui/select';
import VisitReasonPicker from '@/components/visit/VisitReasonPicker.vue';
import type { VisitReasonOption } from '@/components/visit/VisitReasonPicker.vue';
import type { GuardianInput } from '@/lib/guardian-contact';
import { knownMinor } from '@/lib/guardian-contact';
import {
    phoneError,
    identityError,
    focusInvalidField,
} from '@/lib/patient-registration';
import { formatDate } from '@/lib/presentation';
import type { PatientRegistrationSummary, VisitOptions } from '@/types';
import type { RegistrationRequirements } from '@/types/registration-settings';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Registration', href: '/registration' },
            { title: 'Register visit', href: '/registration/create' },
        ],
    },
});
const props = defineProps<{
    options: VisitOptions & { idempotencyKey: string };
    recentPatients: PatientRegistrationSummary[];
    requirements: RegistrationRequirements;
    guardianToday?: string;
}>();
const identityTypeOptions = [
    { value: 'nric', label: 'Malaysian IC' },
    { value: 'passport', label: 'Passport' },
];
const genderOptions = [
    { value: 'unknown', label: 'Unknown' },
    { value: 'female', label: 'Female' },
    { value: 'male', label: 'Male' },
    { value: 'indeterminate', label: 'Indeterminate' },
];
// AUTO-1: when the Director switched automatic assignment on and today's roster is published, a blank doctor means
// "Auto". Only doctors on today's roster are listed, each marked free or busy; sales and targets are never shown.
const autoAssign = computed(() => props.options.autoAssign?.available === true);
// Auto has nobody to choose when no doctor on today's roster has a room (or the roster has no doctors).
const autoCannotChoose = computed(
    () =>
        autoAssign.value &&
        !props.options.doctors.some((doctor) => doctor.room !== false),
);
const overrideReasonOptions = [
    { value: '', label: 'Choose a reason' },
    { value: 'patient_requested', label: 'Patient asked for this doctor' },
    { value: 'continuity', label: 'Patient was seen by this doctor before' },
    {
        value: 'recommended_unavailable',
        label: 'Recommended doctor is not available',
    },
    { value: 'other', label: 'Other' },
];
// AUTO-1: the doctor Auto would pick now (name only). The "Why not Auto?" reason is asked only when the doctor chosen by
// hand is a different one.
const recommended = ref<{ id: number; name: string } | null>(null);
const loadRecommended = async () => {
    if (!autoAssign.value) {
        return;
    }

    try {
        const response = await fetch(
            `/registration/recommended-doctor?patient_number=${encodeURIComponent(form.patient_number)}`,
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            },
        );
        recommended.value = response.ok
            ? ((await response.json()).doctor ?? null)
            : null;
    } catch {
        recommended.value = null;
    }
};
const showReason = computed(
    () =>
        autoAssign.value &&
        form.visit_type === 'consultation' &&
        ((form.assigned_doctor_user_id !== '' &&
            form.assigned_doctor_user_id !== recommended.value?.id) ||
            !!form.errors.doctor_override_reason),
);
const selectedDoctorHasNoRoom = computed(
    () =>
        autoAssign.value &&
        props.options.doctors.some(
            (doctor) =>
                doctor.id === form.assigned_doctor_user_id &&
                doctor.room === false,
        ),
);
// What Auto does, said plainly; and why it is off when the Director switched it on but today's roster is not published.
const autoNotice = computed(() => {
    if (
        !autoAssign.value &&
        props.options.autoAssign?.enabled &&
        form.assigned_doctor_user_id === ''
    ) {
        return "Automatic assignment is on, but today's roster is not published, so choose a doctor yourself.";
    }

    if (!autoAssign.value || form.assigned_doctor_user_id !== '') {
        return '';
    }

    if (autoCannotChoose.value) {
        return "Auto cannot choose a doctor right now (no doctor on today's roster has a room). Choose one yourself.";
    }

    return "Auto picks the next free doctor on today's roster. If every doctor is busy it picks one of them, and the visit waits its turn.";
});
const doctorOptions = computed(() => [
    {
        value: '',
        label: autoAssign.value
            ? autoCannotChoose.value
                ? 'Auto (no doctor available now)'
                : 'Auto (recommended)'
            : 'No doctor',
    },
    ...props.options.doctors.map((doctor) => ({
        value: doctor.id,
        label: autoAssign.value
            ? `${doctor.name} · ${
                  doctor.room === false
                      ? 'No room today'
                      : doctor.free
                        ? 'Free'
                        : `Busy, ${doctor.waiting ?? 0} waiting`
              }`
            : doctor.name,
    })),
]);
const panelOptions = computed(() => [
    { value: '', label: 'Select Panel' },
    ...props.options.panels.map((panel) => ({
        value: panel.id,
        label: panel.name,
    })),
]);
const patientQuery = ref('');
const patientResults = ref<PatientRegistrationSummary[]>([
    ...props.recentPatients,
]);
const activeResultIndex = ref(props.recentPatients.length ? 0 : -1);
const patientSearchError = ref('');
const searching = ref(false);
const selectedPatient = ref<PatientRegistrationSummary | null>(null);
const quickMode = ref(false);
const quickIdentifierType = ref<'nric' | 'passport'>('nric');
const quickIdentifierValue = ref('');
const quickIssuer = ref('MY');
type QuickPatientInput = {
    adult_confirmed: boolean;
    adult_confirmation_key: string;
    guardian?: GuardianInput | null;
    full_name: string;
    date_of_birth: string;
    nationality_code: string;
    email: string;
    address_line_1: string;
    address_line_2: string;
    city: string;
    state: string;
    postcode: string;
    country_code: string;
    sex: string;
    mobile_phone: string;
    phone_country: string;
    duplicate_override: boolean;
    identifiers: Array<{
        identifier_type: 'nric' | 'passport';
        issuing_country_code: string;
        value: string;
    }>;
};
type RegistrationForm = {
    idempotency_key: string;
    expected_branch_id: number;
    patient_number: string;
    quick_patient: QuickPatientInput | null;
    visit_type: 'consultation' | 'otc';
    assigned_doctor_user_id: number | '';
    doctor_override_reason: string;
    visit_reason_public_ids: string[];
    coverage_type: 'self_pay' | 'panel';
    panel_id: number | '';
    coverage_member_reference: string;
    coverage_panel_note: string;
    panel_note_panel_id: number | '';
    priority: 'normal' | 'urgent';
    confirm_repeat: boolean;
};
const form = useForm<RegistrationForm>({
    idempotency_key: props.options.idempotencyKey,
    expected_branch_id: props.options.branch.id,
    patient_number: '',
    quick_patient: null,
    visit_type: 'consultation' as 'consultation' | 'otc',
    assigned_doctor_user_id:
        props.options.autoAssign?.available !== true &&
        props.options.doctors.length === 1
            ? props.options.doctors[0].id
            : '',
    doctor_override_reason: '',
    visit_reason_public_ids: [],
    coverage_type: 'self_pay' as 'self_pay' | 'panel',
    panel_id: '',
    coverage_member_reference: '',
    coverage_panel_note: '',
    panel_note_panel_id: '' as number | '',
    priority: 'normal' as 'normal' | 'urgent',
    confirm_repeat: false,
});
watch(() => form.patient_number, loadRecommended);
const dialog = ref<HTMLElement | null>(null);
// Dialog behaviour: Escape closes to Registration; Tab stays inside the dialog.
const dialogKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
        router.visit('/registration');

        return;
    }

    if (event.key !== 'Tab' || !dialog.value) {
        return;
    }

    const items = Array.from(
        dialog.value.querySelectorAll<HTMLElement>(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
    ).filter((element) => element.offsetParent !== null);

    if (items.length === 0) {
        return;
    }

    const first = items[0];
    const last = items[items.length - 1];

    if (!dialog.value.contains(document.activeElement)) {
        event.preventDefault();
        first.focus();
    } else if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
};
onMounted(() => {
    loadRecommended();
    window.addEventListener('keydown', dialogKeydown);
});
onBeforeUnmount(() => window.removeEventListener('keydown', dialogKeydown));
const quick = ref({
    adult_confirmed: false,
    adult_confirmation_key: crypto.randomUUID(),
    guardian: null as GuardianInput | null,
    full_name: '',
    date_of_birth: '',
    nationality_code: '',
    email: '',
    address_line_1: '',
    address_line_2: '',
    city: '',
    state: '',
    postcode: '',
    country_code: 'MY',
    sex: 'unknown',
    mobile_phone: '',
    phone_country: 'MY',
    duplicate_override: false,
});
const contactErrors = computed(() =>
    Object.fromEntries(
        Object.entries(form.errors)
            .filter(([key]) => key.startsWith('quick_patient.'))
            .map(([key, value]) => [key.slice('quick_patient.'.length), value]),
    ),
);
const selectedVisitReasons = ref<VisitReasonOption[]>([]);
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
let patientSearchTimer: ReturnType<typeof setTimeout> | undefined;
let patientSearchController: AbortController | undefined;
const showingRecent = computed(() => patientQuery.value.trim() === '');
const patientSearchType = (query: string) => {
    const trimmed = query.trim();
    const compact = trimmed.replace(/[\s-]/g, '');

    if (trimmed.toUpperCase().startsWith('KP-')) {
        return 'patient_number';
    }

    if (/^\d{12}$/.test(compact)) {
        return 'nric';
    }

    if (/^\+?[()\d][()\d\s-]{6,}$/.test(trimmed)) {
        return 'phone';
    }

    return 'name';
};
const searchPatients = async () => {
    const query = patientQuery.value.trim();

    if (query.length < 3) {
        patientResults.value = query === '' ? [...props.recentPatients] : [];
        activeResultIndex.value = patientResults.value.length ? 0 : -1;

        return;
    }

    searching.value = true;
    patientSearchError.value = '';
    patientSearchController?.abort();
    const controller = new AbortController();
    patientSearchController = controller;

    try {
        const response = await fetch('/patients/search', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            signal: controller.signal,
            body: JSON.stringify({
                query,
                search_type: patientSearchType(query),
            }),
        });
        const payload = await response.json();

        if (!response.ok) {
            patientSearchError.value =
                payload.message ?? 'Patient search could not be completed.';

            return;
        }

        patientResults.value = payload.data;
        activeResultIndex.value = patientResults.value.length ? 0 : -1;
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        patientSearchError.value = 'Patient search could not be completed.';
    } finally {
        if (patientSearchController === controller) {
            searching.value = false;
            patientSearchController = undefined;
        }
    }
};
watch(patientQuery, (query) => {
    if (patientSearchTimer) {
        clearTimeout(patientSearchTimer);
    }

    patientSearchController?.abort();
    patientSearchController = undefined;
    searching.value = false;

    patientSearchError.value = '';
    const trimmed = query.trim();

    if (trimmed === '') {
        patientResults.value = [...props.recentPatients];
        activeResultIndex.value = patientResults.value.length ? 0 : -1;

        return;
    }

    patientResults.value = [];
    activeResultIndex.value = -1;

    if (trimmed.length >= 3) {
        patientSearchTimer = setTimeout(searchPatients, 150);
    }
});
watch(
    () => form.panel_id,
    (panelId) => {
        form.coverage_panel_note = '';
        form.panel_note_panel_id = panelId;
    },
);
watch(
    () => form.coverage_type,
    (coverage) => {
        if (coverage === 'self_pay') {
            form.panel_id = '';
            form.coverage_member_reference = '';
            form.coverage_panel_note = '';
            form.panel_note_panel_id = '';
        }
    },
);
onBeforeUnmount(() => {
    if (patientSearchTimer) {
        clearTimeout(patientSearchTimer);
    }

    patientSearchController?.abort();
});
const handlePatientSearchKeydown = (event: KeyboardEvent) => {
    if (!patientResults.value.length) {
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        activeResultIndex.value = Math.min(
            activeResultIndex.value + 1,
            patientResults.value.length - 1,
        );
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        activeResultIndex.value = Math.max(activeResultIndex.value - 1, 0);
    } else if (event.key === 'Enter' && activeResultIndex.value >= 0) {
        event.preventDefault();
        selectPatient(patientResults.value[activeResultIndex.value]);
    }
};
const selectPatient = (patient: PatientRegistrationSummary) => {
    selectedPatient.value = patient;
    form.patient_number = patient.patientNumber;
    quickMode.value = false;
    form.quick_patient = null;
    form.clearErrors('patient_number', 'quick_patient');
};
const changePatient = () => {
    selectedPatient.value = null;
    form.patient_number = '';
    quickMode.value = false;
    form.quick_patient = null;
    patientQuery.value = '';
    patientResults.value = [...props.recentPatients];
    activeResultIndex.value = patientResults.value.length ? 0 : -1;
    nextTick(() =>
        document.querySelector<HTMLInputElement>('#patient-search')?.focus(),
    );
};
const startQuickCreate = () => {
    selectedPatient.value = null;
    form.patient_number = '';
    quickMode.value = true;
    form.clearErrors('patient_number', 'quick_patient');
    nextTick(() =>
        document
            .querySelector<HTMLInputElement>('#quick-patient-name')
            ?.focus(),
    );
};
const visitReady = computed(
    () => selectedPatient.value !== null || quickMode.value,
);
const dialogDateLabel = new Date().toLocaleDateString('en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
});
const patientSummaryName = computed(
    () =>
        selectedPatient.value?.fullName ||
        quick.value.full_name.trim() ||
        'New Patient',
);
const submit = () => {
    form.clearErrors();

    if (quickMode.value) {
        const missingName = !quick.value.full_name.trim();

        if (missingName) {
            form.setError(
                'quick_patient.full_name',
                'Please enter the Patient name.',
            );
        }

        const phone = phoneError(
            quick.value.mobile_phone,
            quick.value.phone_country,
            !knownMinor(quick.value.date_of_birth, props.guardianToday),
        );
        const identity = identityError(
            quickIdentifierType.value,
            quickIdentifierValue.value,
            quickIssuer.value,
        );

        if (phone) {
            form.setError('quick_patient.mobile_phone', phone);
        }

        if (identity) {
            form.setError('quick_patient.identifiers', identity);
        }

        if (missingName || phone || identity) {
            return focusInvalidField();
        }

        form.quick_patient = {
            ...quick.value,
            identifiers: quickIdentifierValue.value.trim()
                ? [
                      {
                          identifier_type: quickIdentifierType.value,
                          issuing_country_code:
                              quickIdentifierType.value === 'nric'
                                  ? 'MY'
                                  : quickIssuer.value,
                          value: quickIdentifierValue.value,
                      },
                  ]
                : [],
        };
        form.patient_number = '';
    }

    form.post('/registration', {
        preserveState: true,
        onError: focusInvalidField,
    });
};
const errorFor = (key: string) => (form.errors as Record<string, string>)[key];
// CL3: the "4. Check and register" summary, read from the form and the page's own options only.
const checkSummary = computed(() => {
    // The doctor's name only (not the live free or busy note). A blank doctor is Auto only for a consultation when Auto
    // is available; the server never runs Auto for OTC.
    const doctor = props.options.doctors.find(
        (option) => option.id === form.assigned_doctor_user_id,
    );
    const doctorLabel = doctor
        ? doctor.name
        : autoAssign.value && form.visit_type === 'consultation'
          ? 'Auto'
          : 'No doctor';
    const panel = panelOptions.value.find(
        (option) => option.value === form.panel_id,
    );

    return [
        { label: 'Patient', value: patientSummaryName.value },
        {
            label: 'Visit type',
            value: form.visit_type === 'consultation' ? 'Consultation' : 'OTC',
        },
        { label: 'Doctor', value: doctorLabel },
        {
            label: 'Visit Reason',
            value:
                selectedVisitReasons.value
                    .map((reason) => reason.name)
                    .join(', ') || '—',
        },
        {
            label: 'Urgency',
            value: form.priority === 'urgent' ? 'Urgent' : 'Normal',
        },
        {
            label: 'Coverage',
            value:
                form.coverage_type === 'panel'
                    ? panel && panel.value !== ''
                        ? panel.label
                        : 'Panel'
                    : 'Self-pay',
        },
    ];
});
</script>

<template>
    <Head title="Register visit" />
    <!-- Clean Look port (demo RegisterVisit): a dialog-style card over a dimmed page; Close and Cancel go back to Registration. -->
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        ref="dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="register-visit-title"
        class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-72px)] w-[min(760px,calc(100%-32px))] flex-col gap-4 overflow-y-auto rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-6 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4"
    >
        <header class="flex items-start gap-3">
            <div class="flex min-w-0 flex-col gap-1">
                <h1
                    id="register-visit-title"
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Register visit
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    {{ options.branch.name }} · {{ dialogDateLabel }} · search
                    first, then register
                </p>
            </div>
            <Link
                href="/registration"
                aria-label="Close"
                class="ml-auto flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                ><X class="size-4"
            /></Link>
        </header>

        <section
            class="overflow-hidden rounded-[14px] border bg-card shadow-card"
        >
            <div class="flex items-center justify-between px-4 pt-4 pb-2">
                <div>
                    <h2 class="font-semibold">1. Patient</h2>
                    <p class="text-xs text-muted-foreground">
                        Select an existing Patient or create a new one quickly.
                    </p>
                </div>
                <Button
                    v-if="visitReady"
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="changePatient"
                    >Change patient</Button
                >
            </div>
            <div
                v-if="selectedPatient"
                class="mx-4 mb-4 flex items-center gap-3 rounded-md border border-success/25 bg-success-wash px-3 py-3"
            >
                <div class="rounded-full bg-card p-2 text-success">
                    <Check class="size-4" />
                </div>
                <div class="min-w-0">
                    <div class="font-medium text-foreground">
                        {{ selectedPatient.fullName }}
                    </div>
                    <div class="font-mono text-xs text-muted-foreground">
                        {{ selectedPatient.patientNumber }} ·
                        {{
                            selectedPatient.dateOfBirth
                                ? formatDate(selectedPatient.dateOfBirth)
                                : 'DOB not recorded'
                        }}
                    </div>
                    <div class="mt-0.5 text-xs text-muted-foreground">
                        {{
                            selectedPatient.identifier?.maskedValue ??
                            selectedPatient.maskedPhone ??
                            'No identifier recorded'
                        }}
                        <WhatsAppLink
                            v-if="!selectedPatient.identifier"
                            :can-whatsapp="selectedPatient.canWhatsapp"
                            :route-key="selectedPatient.patientNumber"
                        />
                    </div>
                </div>
            </div>
            <div v-else-if="!quickMode" class="space-y-3 px-4 pb-4">
                <p
                    id="patient-search-help"
                    class="text-sm text-muted-foreground"
                >
                    Search for the patient first. Quick create appears when no
                    match is found.
                </p>
                <form class="relative" @submit.prevent="searchPatients">
                    <label class="relative block"
                        ><Search
                            class="absolute top-3 left-3 size-4 text-muted-foreground" /><input
                            id="patient-search"
                            aria-describedby="patient-search-help"
                            v-model="patientQuery"
                            autofocus
                            autocomplete="off"
                            aria-controls="patient-results"
                            aria-label="Search Patient"
                            class="h-9 w-full rounded-[10px] border border-input bg-field-fill pr-10 pl-9 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:h-11"
                            placeholder="Name / NRIC / Phone / Patient No."
                            @keydown="handlePatientSearchKeydown" /></label
                    ><LoaderCircle
                        v-if="searching"
                        class="absolute top-3 right-3 size-4 animate-spin text-muted-foreground"
                    />
                </form>
                <InputError
                    :message="patientSearchError || errorFor('patient_number')"
                />
                <div class="flex items-center justify-between pt-1">
                    <p
                        id="patient-results-heading"
                        class="text-xs font-semibold text-muted-foreground"
                    >
                        {{
                            showingRecent ? 'Recent patients' : 'Search results'
                        }}
                    </p>
                    <span class="text-xs text-muted-foreground">
                        {{ patientResults.length }} shown
                    </span>
                </div>
                <div
                    id="patient-results"
                    v-if="patientResults.length"
                    role="listbox"
                    aria-labelledby="patient-results-heading"
                >
                    <div
                        v-for="(patient, index) in patientResults"
                        :key="patient.patientNumber"
                        class="flex items-center"
                    >
                        <button
                            type="button"
                            role="option"
                            :aria-selected="activeResultIndex === index"
                            :class="
                                activeResultIndex === index
                                    ? 'bg-primary/8 dark:bg-primary/16'
                                    : 'hover:bg-muted/35'
                            "
                            class="flex w-full items-center justify-between gap-4 border-b border-border/50 px-3 py-2.5 text-left last:border-0"
                            @mouseenter="activeResultIndex = index"
                            @click="selectPatient(patient)"
                        >
                            <span class="min-w-0">
                                <span class="block truncate font-medium">{{
                                    patient.fullName
                                }}</span>
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ patient.patientNumber }}</span
                                >
                                <MergedFromNote
                                    :numbers="patient.mergedFrom ?? []"
                                />
                            </span>
                            <span
                                class="shrink-0 text-right text-xs text-muted-foreground"
                            >
                                <span class="block">{{
                                    patient.dateOfBirth
                                        ? formatDate(patient.dateOfBirth)
                                        : 'DOB unknown'
                                }}</span>
                                <span>{{
                                    patient.identifier?.maskedValue ??
                                    patient.maskedPhone ??
                                    'No identifier'
                                }}</span>
                            </span>
                        </button>
                        <WhatsAppLink
                            v-if="!patient.identifier"
                            :can-whatsapp="patient.canWhatsapp"
                            :route-key="patient.patientNumber"
                        />
                    </div>
                </div>
                <div
                    v-if="
                        !searching &&
                        patientResults.length === 0 &&
                        patientQuery.trim().length > 0
                    "
                    class="flex items-center justify-between rounded-md bg-muted/35 p-3 text-sm"
                >
                    <span>{{
                        patientQuery.trim().length < 3
                            ? 'Enter at least 3 characters.'
                            : 'No matching Patient found.'
                    }}</span
                    ><Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="startQuickCreate"
                        ><UserPlus class="size-4" /> Quick create</Button
                    >
                </div>
                <div
                    v-else-if="showingRecent && !patientResults.length"
                    class="flex items-center justify-between rounded-md bg-muted/35 p-3 text-sm"
                >
                    <span>No Patients yet.</span>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="startQuickCreate"
                    >
                        <UserPlus class="size-4" /> Quick create
                    </Button>
                </div>
            </div>
            <div v-else class="grid gap-3 p-4 md:grid-cols-2">
                <label class="grid gap-1 md:col-span-2"
                    ><span class="text-sm font-medium">Name</span
                    ><input
                        id="quick-patient-name"
                        :aria-invalid="!!errorFor('quick_patient.full_name')"
                        aria-describedby="quick-name-error"
                        v-model="quick.full_name"
                        autocomplete="off"
                        class="h-9 rounded-[10px] border border-input bg-field-fill px-3 text-sm max-lg:h-11" /><InputError
                        id="quick-name-error"
                        :message="errorFor('quick_patient.full_name')"
                /></label>
                <label class="grid gap-1"
                    ><span class="text-sm font-medium"
                        >Identity document *</span
                    >
                    <div class="flex flex-col gap-2 sm:flex-row sm:gap-0">
                        <OperationalSelect
                            v-model="quickIdentifierType"
                            label="Identification type"
                            :options="identityTypeOptions"
                            trigger-class="h-10 w-full max-lg:min-h-11 sm:w-40 sm:rounded-r-none"
                        /><input
                            v-model="quickIdentifierValue"
                            aria-label="IC or Passport number"
                            :aria-invalid="
                                !!(
                                    errorFor('quick_patient.identifiers') ||
                                    errorFor(
                                        'quick_patient.identifiers.0.value',
                                    )
                                )
                            "
                            aria-describedby="quick-identity-error"
                            autocomplete="off"
                            class="h-9 w-full min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-sm max-lg:h-11 sm:flex-1 sm:rounded-l-none sm:border-l-0"
                        />
                    </div>
                    <InputError
                        id="quick-identity-error"
                        :message="
                            errorFor('quick_patient.identifiers') ||
                            errorFor('quick_patient.identifiers.0.value') ||
                            errorFor(
                                'quick_patient.identifiers.0.issuing_country_code',
                            )
                        "
                /></label>
                <label
                    v-if="quickIdentifierType === 'passport'"
                    class="grid gap-1"
                    ><span class="text-sm font-medium">Passport issuer *</span
                    ><input
                        v-model="quickIssuer"
                        :aria-invalid="
                            !!errorFor(
                                'quick_patient.identifiers.0.issuing_country_code',
                            )
                        "
                        aria-describedby="quick-identity-error"
                        maxlength="2"
                        class="h-9 rounded-[10px] border border-input bg-field-fill px-3 text-sm uppercase max-lg:h-11" /></label
                ><span v-else />
                <PhoneInput
                    id="quick-phone"
                    v-model="quick.mobile_phone"
                    v-model:country="quick.phone_country"
                    :required="!knownMinor(quick.date_of_birth, guardianToday)"
                    :error="
                        errorFor('quick_patient.mobile_phone') ||
                        errorFor('quick_patient.phone_country')
                    "
                />
                <label class="grid gap-1"
                    ><span class="text-sm font-medium">{{
                        requirements.requireDateOfBirth
                            ? 'DOB *'
                            : 'DOB (optional)'
                    }}</span
                    ><DateField
                        v-model="quick.date_of_birth"
                        :required="requirements.requireDateOfBirth"
                        :aria-invalid="
                            !!errorFor('quick_patient.date_of_birth')
                        " /><InputError
                        :message="errorFor('quick_patient.date_of_birth')"
                /></label>
                <AdultConfirmation
                    v-if="
                        !quick.date_of_birth && !requirements.requireDateOfBirth
                    "
                    v-model="quick.adult_confirmed"
                    :error="
                        errorFor('quick_patient.adult_confirmed') ||
                        errorFor('quick_patient.adult_confirmation_key')
                    "
                />
                <label class="grid gap-1" for="quick-nationality"
                    ><span class="text-sm font-medium"
                        >Nationality country code{{
                            requirements.requireNationality
                                ? ' *'
                                : ' (optional)'
                        }}</span
                    ><input
                        id="quick-nationality"
                        v-model="quick.nationality_code"
                        :required="requirements.requireNationality"
                        :aria-invalid="
                            !!errorFor('quick_patient.nationality_code')
                        "
                        maxlength="2"
                        placeholder="MY"
                        class="h-9 rounded-[10px] border border-input bg-field-fill px-3 text-sm uppercase max-lg:h-11" /><InputError
                        :message="errorFor('quick_patient.nationality_code')"
                /></label>
                <label class="grid gap-1" for="quick-gender"
                    ><span class="text-sm font-medium">Gender</span
                    ><OperationalSelect
                        trigger-class="max-lg:min-h-11"
                        id="quick-gender"
                        v-model="quick.sex"
                        label="Gender"
                        :invalid="!!errorFor('quick_patient.sex')"
                        :options="genderOptions"
                /></label>
                <GuardianFields
                    v-model="quick.guardian"
                    :dob="quick.date_of_birth"
                    :today="guardianToday"
                    new-patient
                    :errors="contactErrors"
                />
                <RegistrationContactFields
                    class="md:col-span-2"
                    :model="quick"
                    :require-email="requirements.requireEmail"
                    :require-address="requirements.requireAddress"
                    :errors="contactErrors"
                    id-prefix="quick-contact"
                />
                <label
                    v-if="errorFor('quick_patient.duplicate_override')"
                    class="flex items-start gap-2 rounded-md border border-warning/25 bg-warning/10 p-3 text-sm text-warning-strong md:col-span-2"
                    ><input
                        v-model="quick.duplicate_override"
                        type="checkbox"
                        class="mt-1"
                    /><span
                        >{{
                            errorFor('quick_patient.duplicate_override')
                        }}
                        Confirm only after review.</span
                    ></label
                >
            </div>
            <FamilyPanel
                v-if="selectedPatient"
                :patient-number="selectedPatient.patientNumber"
                :patient-name="selectedPatient.fullName"
                :branch-id="options.branch.id"
            />
        </section>

        <!-- Small screens reserve a row above the fields for the sticky action. -->
        <form
            v-if="visitReady"
            class="space-y-3 max-lg:flex max-lg:flex-col max-lg:gap-3 max-lg:space-y-0"
            @submit.prevent="submit"
        >
            <section class="rounded-[14px] border bg-card shadow-card">
                <div class="px-4 pt-4 pb-2">
                    <h2 class="font-semibold">2. Visit</h2>
                    <p class="text-xs text-muted-foreground">
                        Consultation / OTC · Doctor · Reason · Urgency
                    </p>
                </div>
                <div class="grid gap-4 px-4 pb-4 md:grid-cols-2">
                    <fieldset
                        class="grid content-start gap-1 md:justify-self-start"
                    >
                        <legend class="mb-1 text-sm font-medium">
                            Visit type
                        </legend>
                        <div
                            class="grid w-full grid-cols-2 gap-1 rounded-md bg-muted/70 p-1 sm:w-72"
                        >
                            <button
                                type="button"
                                :aria-pressed="
                                    form.visit_type === 'consultation'
                                "
                                :class="
                                    form.visit_type === 'consultation'
                                        ? 'bg-background text-foreground shadow-sm ring-1 ring-foreground/20 dark:ring-0'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                class="min-h-10 rounded-sm px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11"
                                @click="form.visit_type = 'consultation'"
                            >
                                Consultation
                            </button>
                            <button
                                type="button"
                                :aria-pressed="form.visit_type === 'otc'"
                                :class="
                                    form.visit_type === 'otc'
                                        ? 'bg-background text-foreground shadow-sm ring-1 ring-foreground/20 dark:ring-0'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                class="min-h-10 rounded-sm px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11"
                                @click="form.visit_type = 'otc'"
                            >
                                OTC
                            </button>
                        </div>
                    </fieldset>
                    <div class="grid content-start gap-3">
                        <label class="grid gap-1" for="assigned-doctor"
                            ><span class="text-sm font-medium"
                                >Doctor
                                <span
                                    v-if="form.visit_type === 'otc'"
                                    class="font-normal text-muted-foreground"
                                    >(optional)</span
                                ></span
                            ><OperationalSelect
                                trigger-class="max-lg:min-h-11"
                                id="assigned-doctor"
                                v-model="form.assigned_doctor_user_id"
                                label="Doctor"
                                :invalid="!!form.errors.assigned_doctor_user_id"
                                :options="doctorOptions" /><InputError
                                :message="errorFor('assigned_doctor_user_id')"
                        /></label>
                        <p
                            v-if="
                                autoNotice && form.visit_type === 'consultation'
                            "
                            class="text-xs text-muted-foreground"
                        >
                            {{ autoNotice }}
                        </p>
                        <p
                            v-if="selectedDoctorHasNoRoom"
                            class="text-xs text-muted-foreground"
                        >
                            This doctor has no room today, so they cannot call
                            the patient until they choose one.
                        </p>
                        <div
                            v-if="showReason"
                            class="grid gap-1"
                            role="group"
                            aria-labelledby="doctor-override-label"
                        >
                            <span
                                id="doctor-override-label"
                                class="text-sm font-medium"
                                >Why not Auto?</span
                            >
                            <p
                                v-if="!form.errors.doctor_override_reason"
                                id="doctor-override-help"
                                class="text-xs text-muted-foreground"
                            >
                                <template v-if="recommended"
                                    >Auto would pick {{ recommended.name }}.
                                </template>
                                Pick a reason to continue.
                            </p>
                            <OperationalSelect
                                trigger-class="max-lg:min-h-11"
                                id="doctor-override-reason"
                                v-model="form.doctor_override_reason"
                                label="Why not Auto?"
                                :invalid="!!form.errors.doctor_override_reason"
                                :options="overrideReasonOptions"
                            />
                            <InputError
                                :message="errorFor('doctor_override_reason')"
                            />
                        </div>
                    </div>
                    <div class="grid gap-1 md:col-span-2">
                        <span class="text-sm font-medium"
                            >Visit Reason
                            <span
                                v-if="form.visit_type === 'otc'"
                                class="font-normal text-muted-foreground"
                                >(optional)</span
                            ></span
                        >
                        <VisitReasonPicker
                            v-model="form.visit_reason_public_ids"
                            v-model:selected="selectedVisitReasons"
                            :error="errorFor('visit_reason_public_ids')"
                        />
                    </div>
                    <fieldset class="grid gap-1">
                        <legend class="mb-1 text-sm font-medium">
                            Urgency
                        </legend>
                        <div
                            class="grid grid-cols-2 gap-1 rounded-md bg-muted/70 p-1"
                        >
                            <button
                                type="button"
                                :aria-pressed="form.priority === 'normal'"
                                :class="
                                    form.priority === 'normal'
                                        ? 'bg-background text-foreground shadow-sm ring-1 ring-foreground/20 dark:ring-0'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                class="h-9 rounded-sm px-3 text-sm font-medium transition-colors max-lg:h-11"
                                @click="form.priority = 'normal'"
                            >
                                Normal
                            </button>
                            <button
                                type="button"
                                :aria-pressed="form.priority === 'urgent'"
                                :class="
                                    form.priority === 'urgent'
                                        ? 'bg-warning/10 text-warning-strong ring-1 ring-warning/30'
                                        : 'text-muted-foreground hover:text-warning-strong'
                                "
                                class="h-9 rounded-sm px-3 text-sm font-semibold transition-colors max-lg:h-11"
                                @click="form.priority = 'urgent'"
                            >
                                Urgent
                            </button>
                        </div>
                    </fieldset>
                </div>
            </section>

            <!-- CL3 (demo Register visit): 3. Who pays. The same Coverage toggle and Panel fields, in their own section. -->
            <section class="rounded-[14px] border bg-card shadow-card">
                <div class="px-4 pt-4 pb-2">
                    <h2 class="font-semibold">3. Who pays</h2>
                </div>
                <div class="grid gap-4 px-4 pb-4 md:grid-cols-2">
                    <fieldset class="grid gap-1">
                        <legend class="mb-1 text-sm font-medium">
                            Coverage
                        </legend>
                        <div
                            class="grid grid-cols-2 gap-1 rounded-md bg-muted/70 p-1"
                        >
                            <button
                                type="button"
                                :aria-pressed="
                                    form.coverage_type === 'self_pay'
                                "
                                :class="
                                    form.coverage_type === 'self_pay'
                                        ? 'bg-background text-foreground shadow-sm ring-1 ring-foreground/20 dark:ring-0'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                class="h-9 rounded-sm px-3 text-sm font-medium transition-colors max-lg:h-11"
                                @click="form.coverage_type = 'self_pay'"
                            >
                                Self-pay
                            </button>
                            <button
                                type="button"
                                :aria-pressed="form.coverage_type === 'panel'"
                                :class="
                                    form.coverage_type === 'panel'
                                        ? 'bg-background text-foreground shadow-sm ring-1 ring-foreground/20 dark:ring-0'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                class="h-9 rounded-sm px-3 text-sm font-medium transition-colors max-lg:h-11"
                                @click="form.coverage_type = 'panel'"
                            >
                                Panel
                            </button>
                        </div>
                    </fieldset>
                    <div
                        v-if="form.coverage_type === 'panel'"
                        class="grid gap-4 md:col-span-2 md:grid-cols-2 md:items-start"
                    >
                        <label
                            class="grid min-w-0 content-start gap-1"
                            for="panel-id"
                            ><span class="text-sm font-medium">Panel</span
                            ><OperationalSelect
                                id="panel-id"
                                v-model="form.panel_id"
                                label="Panel"
                                :invalid="!!form.errors.panel_id"
                                :options="panelOptions"
                                trigger-class="h-10 max-lg:min-h-11" /><InputError
                                :message="errorFor('panel_id')"
                        /></label>
                        <label
                            class="grid min-w-0 content-start gap-1"
                            for="coverage-member-reference"
                            ><span class="text-sm font-medium"
                                >Member/staff reference (optional)</span
                            ><input
                                id="coverage-member-reference"
                                v-model="form.coverage_member_reference"
                                :aria-invalid="
                                    !!form.errors.coverage_member_reference
                                "
                                autocomplete="off"
                                class="h-9 w-full rounded-[10px] border border-input bg-field-fill px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:h-11" /><InputError
                                :message="
                                    errorFor('coverage_member_reference')
                                "
                        /></label>
                        <label
                            class="grid gap-1 md:col-span-2"
                            for="coverage-panel-note"
                        >
                            <span class="text-sm font-medium"
                                >Panel note (optional)</span
                            >
                            <textarea
                                id="coverage-panel-note"
                                aria-label="Panel note (optional)"
                                aria-describedby="coverage-panel-note-count"
                                v-model="form.coverage_panel_note"
                                rows="2"
                                maxlength="500"
                                class="w-full resize-y rounded-[10px] border border-input bg-field-fill px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                data-testid="registration-panel-note"
                            />
                            <span
                                id="coverage-panel-note-count"
                                class="text-xs text-muted-foreground"
                                >{{ form.coverage_panel_note.length }} /
                                500</span
                            >
                            <InputError
                                :message="
                                    errorFor('coverage_panel_note') ||
                                    errorFor('panel_note_idempotency_key')
                                "
                            />
                        </label>
                    </div>
                </div>
            </section>

            <!-- CL3: 4. Check and register. A read-only summary of what will be saved, from the form itself. -->
            <section
                class="rounded-[14px] border bg-card shadow-card"
                aria-labelledby="register-check-heading"
            >
                <div class="px-4 pt-4 pb-2">
                    <h2 id="register-check-heading" class="font-semibold">
                        4. Check and register
                    </h2>
                </div>
                <dl
                    class="grid gap-x-6 gap-y-2 px-4 pb-4 text-sm sm:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]"
                >
                    <div v-for="item in checkSummary" :key="item.label">
                        <dt class="text-xs text-muted-foreground">
                            {{ item.label }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ item.value }}
                        </dd>
                    </div>
                </dl>
            </section>
            <label
                v-if="errorFor('confirm_repeat')"
                class="flex items-start gap-3 rounded-lg border border-warning/25 bg-warning/10 p-4 text-sm text-warning-strong"
                ><input
                    v-model="form.confirm_repeat"
                    type="checkbox"
                    class="mt-1"
                /><span
                    ><strong>Repeat Visit warning:</strong>
                    {{ errorFor('confirm_repeat') }}</span
                ></label
            >
            <InputError
                :message="
                    errorFor('expected_branch_id') || errorFor('quick_patient')
                "
            />
            <div
                class="sticky bottom-0 z-10 flex items-center justify-end gap-3 bg-card/95 py-2 max-lg:top-0 max-lg:bottom-auto max-lg:order-first"
            >
                <Button
                    as-child
                    variant="ghost"
                    size="lg"
                    class="ml-auto rounded-full bg-muted hover:bg-muted/70"
                    ><Link href="/registration">Cancel</Link></Button
                >
                <Button
                    type="submit"
                    size="lg"
                    class="min-w-40"
                    :disabled="form.processing"
                >
                    <LoaderCircle
                        v-if="form.processing"
                        class="size-4 animate-spin"
                    />
                    {{ form.processing ? 'Registering…' : 'Register visit' }}
                </Button>
            </div>
        </form>
    </main>
</template>
