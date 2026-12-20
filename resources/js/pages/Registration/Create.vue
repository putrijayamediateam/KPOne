<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Check,
    ChevronDown,
    History,
    LoaderCircle,
    Search,
    UserPlus,
    X,
} from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import FamilyPanel from '@/components/patient/FamilyPanel.vue';
import MergedFromNote from '@/components/patient/MergedFromNote.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { Button } from '@/components/ui/button';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import VisitReasonPicker from '@/components/visit/VisitReasonPicker.vue';
import type { VisitReasonOption } from '@/components/visit/VisitReasonPicker.vue';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { focusInvalidField } from '@/lib/patient-registration';
import type PatientProfilePage from '@/pages/Patient/Show.vue';
import type RegistrationBoardPage from '@/pages/Registration/Index.vue';
import type { PatientRegistrationSummary, VisitOptions } from '@/types';
import type { RegistrationRequirements } from '@/types/registration-settings';

// Lazy: a page imported statically by another page loses its own Vite manifest entry, so a full load of it fails.
const RegistrationBoard = defineAsyncComponent(
    () => import('@/pages/Registration/Index.vue'),
);
const PatientProfile = defineAsyncComponent(
    () => import('@/pages/Patient/Show.vue'),
);

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patient Registration', href: '/registration' },
            { title: 'Register visit', href: '/registration/create' },
        ],
    },
});
const props = defineProps<{
    options: VisitOptions & { idempotencyKey: string };
    recentPatients: PatientRegistrationSummary[];
    requirements: RegistrationRequirements;
    guardianToday?: string;
    canMarkNotReady?: boolean;
    /** The Registration board behind the dialog (deferred; drawn blurred and inert). */
    board?: InstanceType<typeof RegistrationBoardPage>['$props'] | null;
    /** Opened from a Patient profile: that profile behind the dialog instead of the board (deferred). */
    profile?: InstanceType<typeof PatientProfilePage>['$props'] | null;
}>();
// Page review (owner, 4 Dec 2026): opened from a Patient profile, the popup stays over that profile; Close, Cancel and
// Escape go back to it, and saving returns to it.
const openedFrom = new URLSearchParams(window.location.search);
const fromPatient =
    openedFrom.get('from') === 'patient' ? openedFrom.get('patient') : null;
const closeHref = fromPatient
    ? '/patients/' + encodeURIComponent(fromPatient)
    : '/registration';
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
// Page review (owner, 6 Dec 2026): a consultation needs a doctor when Auto is off, so "No doctor" is offered only for
// OTC then; each doctor says free, waiting or no room whenever the server sends it, Auto on or off.
const doctorCards = computed(() =>
    [
        {
            value: '' as number | '',
            name: autoAssign.value ? 'Auto' : 'No doctor',
            note: autoAssign.value
                ? autoCannotChoose.value
                    ? 'No doctor available now'
                    : "KPJaya picks a doctor on today's roster"
                : '',
            chip:
                autoAssign.value && !autoCannotChoose.value
                    ? 'Recommended'
                    : '',
            tone: 'ok' as const,
        },
        ...props.options.doctors.map((doctor) => ({
            value: doctor.id as number | '',
            name: doctor.name,
            note:
                doctor.free !== undefined
                    ? doctor.room === false
                        ? 'No room today'
                        : doctor.free
                          ? 'Free now'
                          : `${doctor.waiting ?? 0} waiting`
                    : '',
            chip:
                doctor.free !== undefined
                    ? doctor.room === false
                        ? 'No room'
                        : doctor.free
                          ? 'Free'
                          : 'Busy'
                    : '',
            tone: (doctor.room === false
                ? 'mute'
                : doctor.free
                  ? 'ok'
                  : 'warn') as 'ok' | 'warn' | 'mute',
        })),
    ].filter(
        (option) =>
            option.value !== '' ||
            autoAssign.value ||
            form.visit_type === 'otc',
    ),
);
const chipToneClass = {
    ok: 'bg-success-wash text-success',
    warn: 'bg-warning-wash text-warning-strong',
    mute: 'bg-muted text-muted-foreground',
} as const;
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
type RegistrationForm = {
    idempotency_key: string;
    expected_branch_id: number;
    patient_number: string;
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
    not_ready: boolean;
};
const form = useForm<RegistrationForm>({
    idempotency_key: props.options.idempotencyKey,
    expected_branch_id: props.options.branch.id,
    patient_number: '',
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
    not_ready: false,
});
watch(() => form.patient_number, loadRecommended);
useLeaveGuard(form);
const dialog = ref<HTMLElement | null>(null);
// Dialog behaviour: Escape closes to Registration; Tab stays inside the dialog.
const dialogKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
        router.visit(closeHref);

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

    // Create patient (opened from here) returns with ?patient=KP-…, so the new patient is picked straight away.
    const returned = new URLSearchParams(window.location.search).get('patient');

    if (returned) {
        // The search watcher runs the lookup; pick the patient when its row comes back, once.
        const stop = watch(patientResults, (results) => {
            const match = results.find(
                (patient) => patient.patientNumber === returned,
            );

            if (match) {
                selectPatient(match);
            }

            if (match || patientQuery.value !== returned) {
                stop();
            }
        });
        patientQuery.value = returned;
    }
});
onBeforeUnmount(() => window.removeEventListener('keydown', dialogKeydown));
const selectedVisitReasons = ref<VisitReasonOption[]>([]);
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
let patientSearchTimer: ReturnType<typeof setTimeout> | undefined;
let patientSearchController: AbortController | undefined;
const showingRecent = computed(() => patientQuery.value.trim() === '');
// Page review (owner, 4 Dec 2026): a short recent list reads faster; "Show all" opens the rest.
const showAllRecent = ref(false);
const visibleResults = computed(() =>
    showingRecent.value && !showAllRecent.value
        ? patientResults.value.slice(0, 5)
        : patientResults.value,
);
// Create patient fills in what was typed here (a name, an IC or a phone number).
const createPatientHref = computed(() => {
    const query = patientQuery.value.trim();

    return `/patients/create?then=register${query ? `&q=${encodeURIComponent(query)}` : ''}`;
});
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(
            (word) =>
                word &&
                ![
                    'bin',
                    'binti',
                    'bt',
                    'a/l',
                    'a/p',
                    's/o',
                    'd/o',
                    '@',
                ].includes(word.toLowerCase()),
        )
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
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
    if (!visibleResults.value.length) {
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        activeResultIndex.value = Math.min(
            activeResultIndex.value + 1,
            visibleResults.value.length - 1,
        );
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        activeResultIndex.value = Math.max(activeResultIndex.value - 1, 0);
    } else if (event.key === 'Enter' && activeResultIndex.value >= 0) {
        event.preventDefault();
        selectPatient(visibleResults.value[activeResultIndex.value]);
    }
};
const selectPatient = (patient: PatientRegistrationSummary) => {
    selectedPatient.value = patient;
    form.patient_number = patient.patientNumber;
    form.clearErrors('patient_number');
};
const changePatient = () => {
    selectedPatient.value = null;
    form.patient_number = '';
    patientQuery.value = '';
    patientResults.value = [...props.recentPatients];
    showAllRecent.value = false;
    activeResultIndex.value = patientResults.value.length ? 0 : -1;
    nextTick(() =>
        document.querySelector<HTMLInputElement>('#patient-search')?.focus(),
    );
};
// Page review (owner, 6 Dec 2026): "Last visit 2 Oct" beside a search result, at this branch, in the branch's time.
const shortDate = (iso: string): string => {
    const at = new Date(iso);
    const timeZone = props.options.branch.timezone;
    const year = (date: Date) =>
        date.toLocaleDateString('en-GB', { year: 'numeric', timeZone });

    return at.toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        ...(year(at) === year(new Date()) ? {} : { year: 'numeric' }),
        timeZone,
    });
};
const lastVisitLabel = (patient: PatientRegistrationSummary): string =>
    patient.lastVisitAt ? 'Last visit ' + shortDate(patient.lastVisitAt) : '';

// Page review (owner, 7 Dec 2026, layout B): the chosen patient's previous visits at this branch, beside the form.
type PreviousVisit = {
    visitNumber: string;
    registeredAt: string;
    visitType: string;
    status: string;
    coverage: string;
    reason: string | null;
    doctor: string | null;
};
const previousVisits = ref<{ count: number; visits: PreviousVisit[] } | null>(
    null,
);
const historyOpen = ref(false);
let historyController: AbortController | null = null;
const loadPreviousVisits = async (patientNumber: string) => {
    historyController?.abort();
    historyController = null;
    previousVisits.value = null;
    historyOpen.value = false;

    if (patientNumber === '') {
        return;
    }

    const controller = new AbortController();
    historyController = controller;

    try {
        const response = await fetch(
            `/registration/previous-visits?patient_number=${encodeURIComponent(patientNumber)}`,
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            },
        );

        if (controller === historyController && response.ok) {
            previousVisits.value = await response.json();
        }
    } catch {
        // Aborted or offline: the pane shows no history; registering still works.
    }
};
watch(() => form.patient_number, loadPreviousVisits, { immediate: true });
const branchDay = (date: Date) =>
    Date.parse(
        date.toLocaleDateString('en-CA', {
            timeZone: props.options.branch.timezone,
        }),
    );
const lastKeptVisitAt = computed(
    () =>
        previousVisits.value?.visits.find(
            (visit) => visit.status !== 'cancelled',
        )?.registeredAt ??
        selectedPatient.value?.lastVisitAt ??
        null,
);
const sinceLastVisit = computed(() => {
    if (!lastKeptVisitAt.value) {
        return '—';
    }

    const days = Math.round(
        (branchDay(new Date()) - branchDay(new Date(lastKeptVisitAt.value))) /
            86_400_000,
    );

    return days <= 0 ? 'Today' : days === 1 ? '1 day' : `${days} days`;
});
const historyLine = computed(() => {
    const count = previousVisits.value?.count ?? 0;

    return count === 0 || !lastKeptVisitAt.value
        ? 'First visit here'
        : `${count} ${count === 1 ? 'visit' : 'visits'} · last ${shortDate(lastKeptVisitAt.value)}`;
});
const visitTitle = (visit: PreviousVisit): string =>
    visit.visitType === 'otc'
        ? ['OTC', visit.reason].filter(Boolean).join(' · ')
        : (visit.reason ?? 'Consultation');
const visitLine = (visit: PreviousVisit): string =>
    [
        visit.doctor ?? 'No doctor',
        visit.coverage === 'panel' ? 'Panel' : 'Self-pay',
    ].join(' · ');
const visitStatus = (visit: PreviousVisit) =>
    visit.status === 'completed'
        ? { label: 'Completed', tone: 'bg-success/12 text-success' }
        : visit.status === 'cancelled'
          ? { label: 'Cancelled', tone: 'bg-muted text-muted-foreground' }
          : { label: 'Open', tone: 'bg-primary/10 text-primary' };
// Demo row line: KP number · masked IC or phone · age and sex.
const patientLine = (patient: PatientRegistrationSummary): string => {
    const born = patient.dateOfBirth ? new Date(patient.dateOfBirth) : null;
    const today = new Date();
    const age = born
        ? today.getFullYear() -
          born.getFullYear() -
          (today <
          new Date(today.getFullYear(), born.getMonth(), born.getDate())
              ? 1
              : 0)
        : null;
    const sex = patient.sex
        ? patient.sex[0].toUpperCase() + patient.sex.slice(1)
        : '';

    return [
        patient.patientNumber,
        patient.identifier?.maskedValue ??
            patient.maskedPhone ??
            'No identifier',
        [age === null ? 'DOB unknown' : `${age} y`, sex]
            .filter(Boolean)
            .join(' · '),
    ].join(' · ');
};
// Clean Look demo controls: choice pills (they slide, SlidingPill) and tick rows (KPJaya's own words).
const choiceClass = (on: boolean) =>
    `inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8${on ? ' text-foreground' : ''}`;
const priorityOptions = [
    { value: 'normal', label: 'Normal' },
    { value: 'urgent', label: 'Urgent' },
] as const;
const checkRowClass =
    'flex min-h-11 w-full items-center gap-3 rounded-[10px] bg-muted/60 px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const tickClass = (on: boolean) =>
    `flex size-[22px] shrink-0 items-center justify-center rounded-[7px] ${on ? 'bg-primary text-primary-foreground' : 'bg-card text-transparent ring-[1.5px] ring-border ring-inset'}`;
watch(
    () => form.visit_type,
    (type) => {
        if (type !== 'consultation') {
            form.not_ready = false;
        }
    },
);
const visitReady = computed(() => selectedPatient.value !== null);
const dialogDateLabel = new Date().toLocaleDateString('en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
});
const patientSummaryName = computed(
    () => selectedPatient.value?.fullName || 'New Patient',
);
const submit = () => {
    form.clearErrors();

    form.transform((data) =>
        fromPatient ? { ...data, return_to_patient: true } : data,
    );
    form.post('/registration', {
        preserveState: true,
        onError: focusInvalidField,
    });
};
const errorFor = (key: string) => (form.errors as Record<string, string>)[key];
// CL3: the summary of what will be saved (layout B: one footer line), read from the form and the page's own options only.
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
          : form.visit_type === 'consultation'
            ? 'Doctor not chosen'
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
// Layout B: one line in the footer instead of the old "Check and register" list; the patient is on the left.
const footerSummary = computed(() =>
    checkSummary.value
        .filter((item) => !['Patient', 'Urgency'].includes(item.label))
        .map((item) => item.value)
        .filter((value) => value !== '—')
        .join(' · '),
);
</script>

<template>
    <Head title="Register visit" />
    <!-- Clean Look port (demo RegisterVisit): the dialog over the Registration board, blurred, inert and dimmed; Close and Cancel go back to Registration. -->
    <div class="relative min-h-svh">
        <div
            v-if="board"
            aria-hidden="true"
            inert
            class="pointer-events-none absolute inset-0 overflow-hidden blur-[2px] select-none"
        >
            <RegistrationBoard v-bind="board" backdrop />
        </div>
        <div
            v-else-if="profile"
            aria-hidden="true"
            inert
            class="pointer-events-none absolute inset-0 overflow-hidden blur-[2px] select-none"
        >
            <PatientProfile v-bind="profile" backdrop />
        </div>
        <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
        <main
            ref="dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="register-visit-title"
            :class="
                visitReady
                    ? 'w-[min(1080px,calc(100%-32px))]'
                    : 'w-[min(760px,calc(100%-32px))]'
            "
            class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-80px)] flex-col gap-4 overflow-hidden rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-6 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4"
        >
            <header class="flex shrink-0 items-start gap-3">
                <div class="flex min-w-0 flex-col gap-1">
                    <h1
                        id="register-visit-title"
                        class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                    >
                        Register visit
                    </h1>
                    <p class="text-[13px] text-muted-foreground">
                        {{ options.branch.name }} · {{ dialogDateLabel }} ·
                        search first, then register
                    </p>
                </div>
                <Link
                    :href="closeHref"
                    aria-label="Close"
                    class="ml-auto flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                    ><X class="size-4"
                /></Link>
            </header>

            <div
                :class="{
                    'lg:grid lg:grid-cols-[260px_minmax(0,1fr)] lg:items-start':
                        visitReady,
                }"
                class="-m-1 flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-1"
            >
                <section
                    v-if="!selectedPatient"
                    class="shrink-0 overflow-hidden rounded-[14px] bg-card shadow-card"
                >
                    <div
                        class="flex flex-wrap items-center gap-2.5 px-5 pt-[18px] pb-3"
                    >
                        <h2 class="text-[15px] font-semibold">1. Patient</h2>
                        <!-- Owner, 4 Dec 2026: the demo's Find / New switch; New patient opens the full Create patient form and comes back here. -->
                        <div
                            role="group"
                            aria-label="Patient"
                            class="ml-auto inline-flex gap-0.5 rounded-full bg-muted p-[3px]"
                        >
                            <SlidingPill />
                            <span
                                aria-current="true"
                                class="inline-flex min-h-8 items-center rounded-full bg-card px-3.5 text-[12.5px] font-semibold text-foreground shadow-sm"
                                >Find patient</span
                            >
                            <Link
                                :href="createPatientHref"
                                class="inline-flex min-h-8 items-center rounded-full px-3.5 text-[12.5px] font-medium text-muted-foreground hover:text-foreground max-lg:min-h-11"
                                >New patient</Link
                            >
                        </div>
                    </div>
                    <div class="flex flex-col gap-2.5 px-5 pb-[18px]">
                        <form class="relative" @submit.prevent="searchPatients">
                            <label class="grid gap-1.5" for="patient-search"
                                ><span class="sr-only">Find the patient</span
                                ><span class="relative block"
                                    ><Search
                                        class="pointer-events-none absolute top-1/2 left-4 size-[18px] -translate-y-1/2 text-muted-foreground" /><input
                                        id="patient-search"
                                        aria-describedby="patient-search-help"
                                        v-model="patientQuery"
                                        autofocus
                                        autocomplete="off"
                                        aria-controls="patient-results"
                                        aria-label="Search Patient"
                                        class="h-12 w-full rounded-[14px] border border-transparent bg-background pr-11 pl-11 text-[15px] transition-colors placeholder:text-muted-foreground hover:border-border focus-visible:border-ring focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none"
                                        placeholder="Name, IC, phone or KP number"
                                        @keydown="
                                            handlePatientSearchKeydown
                                        " /><LoaderCircle
                                        v-if="searching"
                                        class="absolute top-1/2 right-4 size-[18px] -translate-y-1/2 animate-spin text-muted-foreground" /></span
                            ></label>
                        </form>
                        <p
                            id="patient-search-help"
                            class="px-1 text-[12px] text-muted-foreground"
                        >
                            Search for the patient first. If there is no match,
                            create the patient, then come back here to register
                            the visit.
                        </p>
                        <div
                            v-if="patientResults.length"
                            class="mt-1 flex items-center gap-2 px-1"
                        >
                            <p
                                id="patient-results-heading"
                                class="text-[12px] font-semibold tracking-[0.04em] text-muted-foreground uppercase"
                            >
                                {{
                                    showingRecent
                                        ? 'Recent patients'
                                        : 'Search results'
                                }}
                                · {{ patientResults.length }} shown
                            </p>
                        </div>
                        <InputError
                            :message="
                                patientSearchError || errorFor('patient_number')
                            "
                        />
                        <div
                            id="patient-results"
                            v-if="patientResults.length"
                            role="listbox"
                            aria-labelledby="patient-results-heading"
                            class="flex flex-col gap-0.5"
                        >
                            <div
                                v-for="(patient, index) in visibleResults"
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
                                    class="group flex min-h-14 w-full items-center gap-3 rounded-[12px] px-2.5 py-2 text-left transition-colors"
                                    @mouseenter="activeResultIndex = index"
                                    @click="selectPatient(patient)"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[12.5px] font-semibold text-primary"
                                        >{{ initials(patient.fullName) }}</span
                                    >
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate font-medium"
                                            >{{ patient.fullName }}</span
                                        >
                                        <span
                                            class="text-[12.5px] text-muted-foreground"
                                            >{{ patientLine(patient) }}</span
                                        >
                                        <MergedFromNote
                                            :numbers="patient.mergedFrom ?? []"
                                        />
                                    </span>
                                    <span
                                        v-if="patient.lastVisitAt"
                                        class="hidden shrink-0 text-[12.5px] text-muted-foreground sm:inline"
                                        >{{ lastVisitLabel(patient) }}</span
                                    >
                                    <span
                                        class="inline-flex h-8 shrink-0 items-center rounded-full bg-primary/10 px-3.5 text-[12.5px] font-semibold text-primary group-hover:bg-primary group-hover:text-primary-foreground"
                                        >Choose</span
                                    >
                                </button>
                                <WhatsAppLink
                                    v-if="!patient.identifier"
                                    :can-whatsapp="patient.canWhatsapp"
                                    :route-key="patient.patientNumber"
                                />
                            </div>
                        </div>
                        <p
                            v-if="
                                !searching &&
                                patientResults.length === 0 &&
                                patientQuery.trim().length > 0
                            "
                            class="text-sm text-muted-foreground"
                        >
                            {{
                                patientQuery.trim().length < 3
                                    ? 'Enter at least 3 characters.'
                                    : 'No matching Patient found.'
                            }}
                        </p>
                        <p
                            v-else-if="showingRecent && !patientResults.length"
                            class="text-sm text-muted-foreground"
                        >
                            No Patients yet.
                        </p>
                        <button
                            v-if="
                                showingRecent &&
                                !showAllRecent &&
                                patientResults.length > visibleResults.length
                            "
                            type="button"
                            class="inline-flex min-h-9 items-center self-start rounded-full px-3 text-[13px] font-medium text-primary hover:bg-primary/8 max-lg:min-h-11"
                            @click="showAllRecent = true"
                        >
                            Show all {{ patientResults.length }} recent patients
                        </button>
                        <Link
                            :href="createPatientHref"
                            class="mt-1 flex min-h-12 items-center justify-center gap-2 rounded-[14px] border border-dashed border-primary/35 text-[14px] font-semibold text-primary transition-colors hover:border-primary hover:bg-primary/6"
                            ><UserPlus class="size-[18px]" />
                            {{
                                patientQuery.trim()
                                    ? `Not found? Create “${patientQuery.trim()}” as a new patient`
                                    : 'Not found? Create a new patient'
                            }}</Link
                        >
                    </div>
                </section>
                <!-- Page review (owner, 7 Dec 2026): layout B, the chosen patient and their previous visits on the left. -->
                <aside
                    v-else
                    aria-label="Chosen patient"
                    class="flex flex-col gap-3 lg:sticky lg:top-0"
                >
                    <div
                        class="rounded-[14px] bg-primary/6 px-3.5 py-3 dark:bg-primary/12"
                    >
                        <div
                            class="flex items-center gap-3 lg:flex-col lg:py-2 lg:text-center"
                        >
                            <span
                                aria-hidden="true"
                                class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary text-[13px] font-semibold text-primary-foreground max-sm:hidden lg:size-14 lg:text-base"
                                >{{ initials(selectedPatient.fullName) }}</span
                            >
                            <div class="min-w-0 flex-1">
                                <div
                                    class="font-semibold text-foreground lg:text-[16px]"
                                >
                                    {{ selectedPatient.fullName }}
                                </div>
                                <div
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    {{ patientLine(selectedPatient) }}
                                    <WhatsAppLink
                                        v-if="!selectedPatient.identifier"
                                        :can-whatsapp="
                                            selectedPatient.canWhatsapp
                                        "
                                        :route-key="
                                            selectedPatient.patientNumber
                                        "
                                    />
                                </div>
                            </div>
                            <div
                                v-if="previousVisits"
                                data-testid="register-visit-patient-counts"
                                class="grid w-full grid-cols-2 gap-2 max-lg:hidden"
                            >
                                <p class="rounded-[10px] bg-card/80 px-2 py-2">
                                    <span
                                        class="block text-[16px] font-semibold"
                                        >{{ previousVisits.count }}</span
                                    ><span
                                        class="text-[12px] text-muted-foreground"
                                        >{{
                                            previousVisits.count === 1
                                                ? 'visit here'
                                                : 'visits here'
                                        }}</span
                                    >
                                </p>
                                <p class="rounded-[10px] bg-card/80 px-2 py-2">
                                    <span
                                        class="block text-[16px] font-semibold"
                                        >{{ sinceLastVisit }}</span
                                    ><span
                                        class="text-[12px] text-muted-foreground"
                                        >since last</span
                                    >
                                </p>
                            </div>
                            <button
                                type="button"
                                class="min-h-9 shrink-0 rounded-full bg-card px-4 text-[13px] font-semibold text-primary shadow-sm hover:bg-card/80 max-lg:min-h-11 max-sm:px-3"
                                @click="changePatient"
                            >
                                Change
                            </button>
                        </div>
                    </div>
                    <section
                        v-if="previousVisits"
                        aria-labelledby="previous-visits-heading"
                        data-testid="register-visit-previous-visits"
                        class="rounded-[14px] bg-card px-4 py-3.5 shadow-card"
                    >
                        <div class="flex flex-wrap items-center gap-x-2">
                            <History
                                aria-hidden="true"
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                            <h3
                                id="previous-visits-heading"
                                class="text-[13.5px] font-semibold"
                            >
                                Previous visits here
                            </h3>
                            <button
                                v-if="previousVisits.visits.length"
                                type="button"
                                class="flex min-h-11 min-w-0 basis-full items-center justify-between gap-1 text-[13px] text-muted-foreground lg:hidden"
                                :aria-expanded="historyOpen"
                                aria-controls="previous-visits-list"
                                @click="historyOpen = !historyOpen"
                            >
                                <span class="truncate">{{ historyLine }}</span>
                                <ChevronDown
                                    aria-hidden="true"
                                    :class="{ 'rotate-180': historyOpen }"
                                    class="size-4 shrink-0 transition-transform"
                                />
                            </button>
                        </div>
                        <p
                            v-if="!previousVisits.visits.length"
                            class="mt-1.5 text-[12.5px] text-muted-foreground"
                        >
                            No visits at this branch yet.
                        </p>
                        <ol
                            v-else
                            id="previous-visits-list"
                            :class="{ 'max-lg:hidden': !historyOpen }"
                            class="mt-3 ml-1 flex flex-col gap-3 border-l-2 border-border pl-3.5"
                        >
                            <li
                                v-for="visit in previousVisits.visits"
                                :key="visit.visitNumber"
                                class="relative text-[13px]"
                            >
                                <span
                                    aria-hidden="true"
                                    :class="
                                        visit.status === 'cancelled'
                                            ? 'bg-muted-foreground/40'
                                            : 'bg-primary'
                                    "
                                    class="absolute top-1.5 -left-[19px] size-2 rounded-full"
                                ></span>
                                <div
                                    class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5"
                                >
                                    <span class="font-semibold">{{
                                        shortDate(visit.registeredAt)
                                    }}</span>
                                    <span
                                        :class="{
                                            'text-muted-foreground line-through':
                                                visit.status === 'cancelled',
                                        }"
                                        class="min-w-0 break-words"
                                        >· {{ visitTitle(visit) }}</span
                                    >
                                    <span
                                        :class="visitStatus(visit).tone"
                                        class="rounded-full px-1.5 text-xs font-semibold"
                                        >{{ visitStatus(visit).label }}</span
                                    >
                                </div>
                                <div class="text-[12px] text-muted-foreground">
                                    {{ visitLine(visit) }}
                                </div>
                            </li>
                        </ol>
                        <Link
                            v-if="previousVisits.visits.length >= 4"
                            :class="{ 'max-lg:hidden': !historyOpen }"
                            :href="`/patients/${encodeURIComponent(selectedPatient.patientNumber)}`"
                            class="mt-3 inline-flex min-h-9 items-center text-[12.5px] font-semibold text-primary hover:underline max-lg:min-h-11"
                            >See all on the profile ›</Link
                        >
                    </section>
                    <FamilyPanel
                        v-if="selectedPatient"
                        :patient-number="selectedPatient.patientNumber"
                        :patient-name="selectedPatient.fullName"
                        :branch-id="options.branch.id"
                    />
                </aside>

                <form
                    v-if="visitReady"
                    id="register-visit-form"
                    class="flex shrink-0 flex-col gap-4"
                    @submit.prevent="submit"
                >
                    <section class="rounded-[14px] bg-card shadow-card">
                        <div class="px-5 pt-[18px] pb-3">
                            <h2 class="text-[15px] font-semibold">Visit</h2>
                        </div>
                        <div
                            class="grid gap-[14px] px-5 pb-[18px] md:grid-cols-2"
                        >
                            <fieldset class="grid content-start gap-1.5">
                                <legend
                                    class="mb-1.5 text-[13px] text-foreground/80"
                                >
                                    Visit type
                                </legend>
                                <div
                                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 justify-self-start rounded-full bg-muted p-1"
                                >
                                    <SlidingPill />
                                    <button
                                        type="button"
                                        :aria-pressed="
                                            form.visit_type === 'consultation'
                                        "
                                        :class="
                                            choiceClass(
                                                form.visit_type ===
                                                    'consultation',
                                            )
                                        "
                                        @click="
                                            form.visit_type = 'consultation'
                                        "
                                    >
                                        Consultation
                                    </button>
                                    <button
                                        type="button"
                                        :aria-pressed="
                                            form.visit_type === 'otc'
                                        "
                                        :class="
                                            choiceClass(
                                                form.visit_type === 'otc',
                                            )
                                        "
                                        @click="form.visit_type = 'otc'"
                                    >
                                        OTC
                                    </button>
                                </div>
                            </fieldset>
                            <!-- Redesign round 2 (owner, 9 Dec 2026, layout B): Urgent is a pill beside the visit type, as on Edit visit. -->
                            <fieldset class="grid content-start gap-1.5">
                                <legend
                                    class="mb-1.5 text-[13px] text-foreground/80"
                                >
                                    Priority
                                </legend>
                                <div
                                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 justify-self-start rounded-full bg-muted p-1"
                                >
                                    <SlidingPill />
                                    <button
                                        v-for="option in priorityOptions"
                                        :key="option.value"
                                        type="button"
                                        :aria-pressed="
                                            form.priority === option.value
                                        "
                                        :class="
                                            choiceClass(
                                                form.priority === option.value,
                                            )
                                        "
                                        @click="form.priority = option.value"
                                    >
                                        {{ option.label }}
                                    </button>
                                </div>
                            </fieldset>
                            <div class="grid gap-1.5 md:col-span-2">
                                <span class="text-[13px] text-foreground/80"
                                    >Visit Reason · up to 5, the first is the
                                    main one
                                    <span
                                        v-if="form.visit_type === 'otc'"
                                        class="text-muted-foreground"
                                        >(optional)</span
                                    ></span
                                >
                                <VisitReasonPicker
                                    chips
                                    :chip-limit="4"
                                    v-model="form.visit_reason_public_ids"
                                    v-model:selected="selectedVisitReasons"
                                    :error="errorFor('visit_reason_public_ids')"
                                />
                            </div>
                            <div class="grid content-start gap-2 md:col-span-2">
                                <span
                                    id="assigned-doctor-label"
                                    class="text-[13px] text-foreground/80"
                                    >Doctor
                                    <span
                                        v-if="form.visit_type === 'otc'"
                                        class="text-muted-foreground"
                                        >(optional)</span
                                    ></span
                                >
                                <!-- Clean Look demo: doctors as cards (name, today's note, a chip); the same field and choices as before. -->
                                <div
                                    id="assigned-doctor"
                                    role="radiogroup"
                                    aria-labelledby="assigned-doctor-label"
                                    :aria-invalid="
                                        !!form.errors.assigned_doctor_user_id
                                    "
                                    class="grid gap-1.5 sm:grid-cols-2"
                                >
                                    <button
                                        v-for="option in doctorCards"
                                        :key="String(option.value)"
                                        type="button"
                                        role="radio"
                                        :aria-checked="
                                            form.assigned_doctor_user_id ===
                                            option.value
                                        "
                                        :class="
                                            form.assigned_doctor_user_id ===
                                            option.value
                                                ? 'bg-primary/8'
                                                : 'bg-card ring-1 ring-border/70 ring-inset hover:bg-muted/40'
                                        "
                                        class="flex min-h-[52px] w-full items-center gap-3 rounded-[10px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        @click="
                                            form.assigned_doctor_user_id =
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
                                <InputError
                                    :message="
                                        errorFor('assigned_doctor_user_id')
                                    "
                                />
                                <p
                                    v-if="
                                        autoNotice &&
                                        form.visit_type === 'consultation'
                                    "
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ autoNotice }}
                                </p>
                                <p
                                    v-if="selectedDoctorHasNoRoom"
                                    class="text-xs text-muted-foreground"
                                >
                                    This doctor has no room today, so they
                                    cannot call the patient until they choose
                                    one.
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
                                        >Reason for choosing a doctor</span
                                    >
                                    <p
                                        v-if="
                                            !form.errors.doctor_override_reason
                                        "
                                        id="doctor-override-help"
                                        class="text-xs text-muted-foreground"
                                    >
                                        <template v-if="recommended"
                                            >Auto would pick
                                            {{ recommended.name }}.
                                        </template>
                                        Pick a reason to continue.
                                    </p>
                                    <OperationalSelect
                                        trigger-class="max-lg:min-h-11"
                                        id="doctor-override-reason"
                                        v-model="form.doctor_override_reason"
                                        label="Reason for choosing a doctor"
                                        :invalid="
                                            !!form.errors.doctor_override_reason
                                        "
                                        :options="overrideReasonOptions"
                                    />
                                    <InputError
                                        :message="
                                            errorFor('doctor_override_reason')
                                        "
                                    />
                                </div>
                            </div>
                            <fieldset class="grid content-start gap-1.5">
                                <legend
                                    class="mb-1.5 text-[13px] text-foreground/80"
                                >
                                    Coverage
                                </legend>
                                <div
                                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 justify-self-start rounded-full bg-muted p-1"
                                >
                                    <SlidingPill />
                                    <button
                                        type="button"
                                        :aria-pressed="
                                            form.coverage_type === 'self_pay'
                                        "
                                        :class="
                                            choiceClass(
                                                form.coverage_type ===
                                                    'self_pay',
                                            )
                                        "
                                        @click="form.coverage_type = 'self_pay'"
                                    >
                                        Self-pay
                                    </button>
                                    <button
                                        type="button"
                                        :aria-pressed="
                                            form.coverage_type === 'panel'
                                        "
                                        :class="
                                            choiceClass(
                                                form.coverage_type === 'panel',
                                            )
                                        "
                                        @click="form.coverage_type = 'panel'"
                                    >
                                        Panel
                                    </button>
                                </div>
                                <p
                                    v-if="form.coverage_type === 'self_pay'"
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    The patient pays at the counter after the
                                    visit.
                                </p>
                            </fieldset>
                            <div class="grid content-end gap-1.5">
                                <button
                                    v-if="
                                        canMarkNotReady &&
                                        form.visit_type === 'consultation'
                                    "
                                    type="button"
                                    role="checkbox"
                                    :aria-checked="form.not_ready"
                                    :class="checkRowClass"
                                    class="self-end"
                                    @click="form.not_ready = !form.not_ready"
                                >
                                    <span
                                        aria-hidden="true"
                                        :class="tickClass(form.not_ready)"
                                        ><Check class="size-3.5"
                                    /></span>
                                    <span class="flex-1 text-[13px]"
                                        >Not ready to call yet (e.g. waiting for
                                        Panel)</span
                                    >
                                </button>
                                <InputError :message="errorFor('not_ready')" />
                            </div>
                            <div
                                v-if="form.coverage_type === 'panel'"
                                class="grid gap-4 md:col-span-2 md:grid-cols-2 md:items-start"
                            >
                                <label
                                    class="grid min-w-0 content-start gap-1"
                                    for="panel-id"
                                    ><span
                                        class="text-[13px] text-foreground/80"
                                        >Panel</span
                                    ><OperationalSelect
                                        id="panel-id"
                                        v-model="form.panel_id"
                                        label="Panel"
                                        :invalid="!!form.errors.panel_id"
                                        :options="panelOptions"
                                        trigger-class="h-10 max-lg:min-h-11" /><span
                                        class="text-xs text-muted-foreground"
                                        >Active Panels only</span
                                    ><InputError
                                        :message="errorFor('panel_id')"
                                /></label>
                                <label
                                    class="grid min-w-0 content-start gap-1"
                                    for="coverage-member-reference"
                                    ><span
                                        class="text-[13px] text-foreground/80"
                                        >Member/staff reference (optional)</span
                                    ><input
                                        id="coverage-member-reference"
                                        v-model="form.coverage_member_reference"
                                        :aria-invalid="
                                            !!form.errors
                                                .coverage_member_reference
                                        "
                                        autocomplete="off"
                                        class="h-10 w-full rounded-[9px] border border-input bg-card px-3 text-[13.5px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:h-11" /><span
                                        class="text-xs text-muted-foreground"
                                        >Typed from the patient's Panel
                                        card</span
                                    ><InputError
                                        :message="
                                            errorFor(
                                                'coverage_member_reference',
                                            )
                                        "
                                /></label>
                                <label
                                    class="grid gap-1 md:col-span-2"
                                    for="coverage-panel-note"
                                >
                                    <span class="text-[13px] text-foreground/80"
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
                                            errorFor(
                                                'panel_note_idempotency_key',
                                            )
                                        "
                                    />
                                </label>
                            </div>
                        </div>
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
                    <InputError :message="errorFor('expected_branch_id')" />
                </form>
            </div>
            <div
                :class="{ 'border-t border-border/70 pt-3': visitReady }"
                class="flex shrink-0 flex-wrap items-center justify-end gap-2 pt-1"
            >
                <Button
                    as-child
                    variant="ghost"
                    size="lg"
                    class="ml-auto min-h-11 rounded-full bg-muted px-[18px] hover:bg-muted/70"
                    ><Link :href="closeHref">Cancel</Link></Button
                >
                <!-- Redesign round 2 (owner, 9 Dec 2026, layout B): what will be saved, in the dark island with Register visit. -->
                <div
                    :class="
                        visitReady
                            ? 'rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-4 text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 dark:bg-[#2c2c2e]'
                            : ''
                    "
                    class="flex max-w-full min-w-0 items-center gap-3 max-sm:w-full max-sm:justify-between"
                >
                    <div
                        v-if="visitReady"
                        data-testid="register-visit-summary"
                        class="min-w-0"
                    >
                        <p class="truncate text-[13px] font-medium">
                            {{ footerSummary
                            }}<template v-if="form.priority === 'urgent'">
                                · Urgent</template
                            ><template
                                v-if="
                                    form.not_ready &&
                                    form.visit_type === 'consultation'
                                "
                            >
                                · Not ready to call</template
                            >
                        </p>
                    </div>
                    <Button
                        type="submit"
                        form="register-visit-form"
                        size="lg"
                        class="min-h-11 min-w-40 rounded-full px-5 font-semibold lg:min-h-9"
                        :disabled="form.processing || !visitReady"
                    >
                        <LoaderCircle
                            v-if="form.processing"
                            class="size-4 animate-spin"
                        />
                        {{
                            form.processing ? 'Registering…' : 'Register visit'
                        }}
                    </Button>
                </div>
            </div>
        </main>
    </div>
</template>
