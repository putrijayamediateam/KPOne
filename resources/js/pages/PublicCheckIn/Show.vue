<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Camera,
    Check,
    CheckCircle2,
    ClipboardList,
    Clock3,
    IdCard,
    LoaderCircle,
    Pencil,
    Pill,
    Plus,
    QrCode,
    ShieldCheck,
    Stethoscope,
    Ticket,
    UserCheck,
    UserRound,
    UsersRound,
    Wallet,
} from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import RegistrationContactFields from '@/components/patient/RegistrationContactFields.vue';
import { DateField } from '@/components/ui/date-field';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { knownMinor } from '@/lib/guardian-contact';
import { nricDetails } from '@/lib/patient-registration';
import {
    SESSION_WARNING_SECONDS,
    PURPOSE_LABELS,
    formatCountdown,
    localToday,
    intakeSubmission,
    reviewRows,
    secondsRemaining,
    validateIntakeStep,
} from '@/lib/public-intake-form';
import type { RegistrationRequirements } from '@/types/registration-settings';

const props = defineProps<{
    clinicName: string;
    branch: { name: string } | null;
    intakeSession: { expiresAt: string } | null;
    panelOptions: Array<{ id: number; name: string }>;
    statusAvailable: boolean;
    privacyNoticeVersion: string;
    minorAge: number;
    registrationRequirements: RegistrationRequirements | null;
    collectContactDetails: boolean;
}>();
declare global {
    interface Window {
        __KPOnePublicIntakeExchangeToken?: string;
        __KPOnePublicIntakeExchangeAttempted?: boolean;
    }
}
type IntakeSession = { expiresAt: string };

// UI-P1-1 (audit F-04): the under-18 phone label uses the same phone-local date as the form's own check, not the
// UTC date, which is still yesterday between 00:00 and 08:00 Malaysian time.
const todayText = computed(() =>
    localToday(new Date()).toISOString().slice(0, 10),
);
const step = ref(0);
const loading = ref(!props.intakeSession);
const submitting = ref(false);
const session = ref<IntakeSession | null>(props.intakeSession);
const branch = ref<{ name: string } | null>(props.branch);
const panelOptions = ref(props.panelOptions);
const requirements = ref(props.registrationRequirements);
const collectContactDetails = ref(props.collectContactDetails);
const privacyVersion = ref(props.privacyNoticeVersion);
const errors = ref<Record<string, string[]>>({});
const generalError = ref('');
const form = reactive({
    submission_type: 'patient',
    full_name: '',
    date_of_birth: '',
    sex: '',
    nationality_code: 'MY',
    email: '',
    address_line_1: '',
    address_line_2: '',
    city: '',
    state: '',
    postcode: '',
    country_code: 'MY',
    mobile_phone: '',
    phone_country: 'MY',
    identifier_type: 'nric',
    identifier_value: '',
    identifier_issuing_country_code: 'MY',
    visit_kind: 'consultation',
    visit_purpose: '',
    chief_complaint: '',
    complaint_duration: '',
    coverage_type: '',
    panel_id: '' as string | number,
    coverage_member_reference: '',
    guardian_name: '',
    guardian_relationship: '',
    guardian_contact_number: '',
    guardian_attestation: false,
    consent_confirmed: false,
    privacy_notice_version: props.privacyNoticeVersion,
});
const csrfToken = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
const branchName = computed(() => branch.value?.name ?? 'Klinik Putrijaya');
const errorFor = (field: string) => errors.value[field]?.[0] ?? '';
const validationSummary = computed(() =>
    Object.values(errors.value).flat().filter(Boolean),
);
const now = ref(new Date());
let clock: number | undefined;
const sessionSecondsLeft = computed(() =>
    session.value ? secondsRemaining(session.value.expiresAt, now.value) : 0,
);
const sessionWarning = computed(
    () =>
        sessionSecondsLeft.value > 0 &&
        sessionSecondsLeft.value <= SESSION_WARNING_SECONDS,
);
const sessionLapsed = computed(
    () => !!session.value && sessionSecondsLeft.value === 0,
);
const contactErrors = computed(() =>
    Object.fromEntries(
        Object.entries(errors.value).map(([key, value]) => [key, value[0]]),
    ),
);
// Page review (owner, 7 Dec 2026): an old or revoked QR shows a plain "no longer active" card, not a start button.
const linkInactive = computed(() => !session.value && !loading.value);
// Optional e-mail and address stay folded until asked for; they open when required, filled in or marked wrong.
const showContact = ref(false);
const contactFields = [
    'email',
    'address_line_1',
    'address_line_2',
    'city',
    'state',
    'postcode',
] as const;
const contactOpen = computed(
    () =>
        showContact.value ||
        !!requirements.value?.requireEmail ||
        !!requirements.value?.requireAddress ||
        contactFields.some(
            (field) => form[field] !== '' || errors.value[field],
        ),
);
const nextStepLabel = computed(
    () =>
        [
            '',
            'Seterusnya: maklumat pesakit',
            'Seterusnya: maklumat penjaga',
            'Seterusnya: bayaran',
            'Seterusnya: semak dan hantar',
            'Langkah terakhir',
        ][step.value] ?? '',
);
// Owner, 7 Dec 2026: a Malaysian IC number fills the birth date and gender, as on Register. A value the patient chose
// is never overwritten; one filled from an earlier IC follows the IC when it changes.
const icFilled = ref<{ dateOfBirth: string; sex: string } | null>(null);
const filledFromIc = computed(
    () =>
        icFilled.value !== null &&
        form.identifier_type === 'nric' &&
        (form.date_of_birth === icFilled.value.dateOfBirth ||
            form.sex === icFilled.value.sex),
);
watch(
    () => [form.identifier_type, form.identifier_value],
    ([type, value]) => {
        const details =
            type === 'nric'
                ? nricDetails(
                      value,
                      new Intl.DateTimeFormat('en-CA', {
                          timeZone: 'Asia/Kuala_Lumpur',
                      }).format(new Date()),
                  )
                : null;

        if (!details) {
            return;
        }

        const previous = icFilled.value;

        if (
            form.date_of_birth === '' ||
            form.date_of_birth === previous?.dateOfBirth
        ) {
            form.date_of_birth = details.dateOfBirth;
        }

        if (form.sex === '' || form.sex === previous?.sex) {
            form.sex = details.sex;
        }

        icFilled.value = details;
    },
);
// Owner, 7 Dec 2026: scan the IC or type it, like a bank or Shopee sign-up. The photo is read on the phone only
// (lib/mykad-scan), never uploaded or kept; only what it read lands in the fields, for the patient to check.
const scanState = ref<
    'idle' | 'reading' | 'filled' | 'partial' | 'failed' | 'badPhoto'
>('idle');
const scanProgress = ref(0);
async function scanIc(event: Event) {
    const input = event.target as HTMLInputElement;
    const photo = input.files?.[0];
    input.value = '';

    if (!photo || scanState.value === 'reading') {
        return;
    }

    scanState.value = 'reading';
    scanProgress.value = 0;

    try {
        const { scanMyKad } = await import('@/lib/mykad-scan');
        const reading = await scanMyKad(photo, (percent) => {
            scanProgress.value = percent;
        });

        if (!reading.identifierValue && !reading.fullName) {
            scanState.value = 'failed';

            return;
        }

        form.identifier_type = 'nric';
        form.identifier_issuing_country_code = 'MY';

        if (reading.identifierValue) {
            form.identifier_value = reading.identifierValue;
        }

        if (reading.fullName) {
            form.full_name = reading.fullName;
        }

        if (reading.citizen) {
            form.nationality_code = 'MY';
        }

        if (collectContactDetails.value && reading.addressLine1) {
            form.address_line_1 = reading.addressLine1;
            form.address_line_2 = reading.addressLine2 ?? '';
            form.postcode = reading.postcode ?? '';
            form.city = reading.city ?? '';
            form.state = reading.state ?? '';
        }

        scanState.value = reading.identifierValue ? 'filled' : 'partial';
    } catch (error) {
        scanState.value =
            error instanceof Error && error.name === 'PhotoNotOpened'
                ? 'badPhoto'
                : 'failed';
    }
}
const purposeOptions = Object.entries(PURPOSE_LABELS).map(([value, label]) => ({
    value,
    label,
}));
// Quick answers that fill the free-text "Sejak bila?" box; the patient can still type their own.
const durationChips = [
    'Hari ini',
    'Sejak semalam',
    '2–3 hari',
    'Seminggu',
    'Lebih seminggu',
];
const summaryRows = computed(() =>
    reviewRows(form, panelOptions.value, collectContactDetails.value),
);
const checkStep = (target: number) => {
    const found = validateIntakeStep(target, form, {
        minorAge: props.minorAge,
        today: localToday(new Date()),
        requireNationality: requirements.value?.requireNationality ?? false,
        requireEmail: requirements.value?.requireEmail ?? false,
        requireAddress: requirements.value?.requireAddress ?? false,
        collectContactDetails: collectContactDetails.value,
    });
    errors.value = found;

    return Object.keys(found).length === 0;
};
const request = async (url: string, body?: object) => {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = (await response.json()) as Record<string, unknown>;

    if (!response.ok) {
        throw data;
    }

    return data;
};
const exchangeFragment = async () => {
    let rawToken = window.__KPOnePublicIntakeExchangeToken ?? '';
    const exchangeAttempted =
        window.__KPOnePublicIntakeExchangeAttempted === true;
    delete window.__KPOnePublicIntakeExchangeToken;
    delete window.__KPOnePublicIntakeExchangeAttempted;

    if (exchangeAttempted) {
        session.value = null;
        branch.value = null;
        panelOptions.value = [];
    }

    if (exchangeAttempted && rawToken === '') {
        loading.value = false;
        generalError.value =
            'Pautan pendaftaran tidak sah atau telah tamat. Sila imbas semula kod QR atau hadir ke kaunter.';

        return;
    }

    if (rawToken === '') {
        if (session.value) {
            return;
        }

        if (props.statusAvailable) {
            window.location.replace('/check-in/status');

            return;
        }
    }

    loading.value = true;
    generalError.value = '';

    try {
        if (!/^[A-Za-z0-9_-]{43}$/.test(rawToken)) {
            throw new Error('invalid public link token');
        }

        const exchanged = (await request('/check-in/exchange', {
            link_token: rawToken,
        })) as {
            branch: { name: string };
            intakeSession: IntakeSession;
            registrationRequirements: RegistrationRequirements;
            privacyNoticeVersion: string;
            collectContactDetails: boolean;
            panelOptions: Array<{ id: number; name: string }>;
        };
        branch.value = exchanged.branch;
        session.value = exchanged.intakeSession;
        panelOptions.value = exchanged.panelOptions;
        requirements.value = exchanged.registrationRequirements;
        privacyVersion.value = exchanged.privacyNoticeVersion;
        form.privacy_notice_version = exchanged.privacyNoticeVersion;
        collectContactDetails.value = exchanged.collectContactDetails;
    } catch {
        generalError.value =
            'Pautan pendaftaran tidak sah atau telah tamat. Sila imbas semula kod QR atau hadir ke kaunter.';
    } finally {
        rawToken = '';
        loading.value = false;
    }
};
const begin = () => {
    if (!session.value || loading.value) {
        generalError.value =
            'Pendaftaran tidak dapat dimulakan. Sila imbas semula kod QR atau hadir ke kaunter.';

        return;
    }

    generalError.value = '';
    step.value = 1;
};
const next = () => {
    generalError.value = '';

    if (!checkStep(step.value)) {
        window.scrollTo({ top: 0, behavior: 'smooth' });

        return;
    }

    step.value = Math.min(5, step.value + 1);
    window.scrollTo({ top: 0, behavior: 'smooth' });
};
const goTo = (target: number) => {
    errors.value = {};
    generalError.value = '';
    step.value = Math.min(5, Math.max(1, target));
    window.scrollTo({ top: 0, behavior: 'smooth' });
};
const back = () => {
    errors.value = {};
    step.value = Math.max(1, step.value - 1);
};
const submit = async () => {
    if (!session.value || submitting.value) {
        return;
    }

    if (!checkStep(5)) {
        return;
    }

    submitting.value = true;
    errors.value = {};
    generalError.value = '';

    try {
        const payload = intakeSubmission(form, collectContactDetails.value);
        const result = await request('/check-in/intakes', payload);
        window.location.assign(result.statusUrl as string);
    } catch (error) {
        const response = error as { errors?: Record<string, string[]> };
        errors.value = response.errors ?? {};
        generalError.value = response.errors
            ? 'Sila semak maklumat yang ditandakan.'
            : 'Maklumat tidak dapat dihantar. Jangan tutup halaman ini; cuba semula dengan maklumat yang sama.';

        if (response.errors) {
            const fields = Object.keys(response.errors);
            step.value = fields.some((field) =>
                [
                    'coverage_type',
                    'panel_id',
                    'coverage_member_reference',
                ].includes(field),
            )
                ? 4
                : fields.some((field) =>
                        [
                            'guardian_name',
                            'guardian_relationship',
                            'guardian_contact_number',
                            'guardian_attestation',
                        ].includes(field),
                    )
                  ? 3
                  : 2;
        }

        window.scrollTo({ top: 0, behavior: 'smooth' });
    } finally {
        submitting.value = false;
    }
};
watch(
    () => form.coverage_type,
    (coverageType) => {
        if (coverageType !== 'panel') {
            form.panel_id = '';
            form.coverage_member_reference = '';
        }
    },
);
watch(
    () => ({ ...form }),
    (current, previous) => {
        const changed = (Object.keys(current) as Array<keyof typeof form>)
            .filter((field) => current[field] !== previous[field])
            .map(String);
        const remaining = Object.fromEntries(
            Object.entries(errors.value).filter(
                ([field]) =>
                    !changed.includes(field) &&
                    !(
                        field === 'identifier_value' &&
                        changed.includes('identifier_issuing_country_code')
                    ),
            ),
        );

        if (
            Object.keys(remaining).length !== Object.keys(errors.value).length
        ) {
            errors.value = remaining;
        }
    },
);
onMounted(() => {
    document.documentElement.classList.add('kp-patient');
    void exchangeFragment();
    clock = window.setInterval(() => (now.value = new Date()), 1_000);
});
onBeforeUnmount(() => {
    document.documentElement.classList.remove('kp-patient');

    if (clock) {
        window.clearInterval(clock);
    }
});
</script>

<template>
    <Head :title="`Daftar di ${branchName}`"
        ><meta name="referrer" content="no-referrer"
    /></Head>
    <!-- Page review (owner, 7 Dec 2026, option C): light page, pink band behind the header and white cards with shadows;
         kp-patient also goes on <html> while this page is open. -->
    <main
        class="kp-patient mx-auto min-h-svh max-w-xl px-4 py-5 sm:px-6 sm:py-8"
        lang="ms"
    >
        <section class="overflow-x-clip">
            <div class="space-y-4 py-1">
                <header class="flex items-center gap-3 pb-1 text-white">
                    <img
                        src="/kp-mark.png"
                        alt=""
                        class="size-11 rounded-2xl bg-white object-contain p-1.5 shadow-[var(--shadow-tile)]"
                    />
                    <div class="min-w-0">
                        <p class="text-base font-bold">
                            {{ clinicName }}
                        </p>
                        <p v-if="branch" class="truncate text-sm font-medium">
                            Cawangan {{ branch.name }}
                        </p>
                    </div>
                </header>
                <div
                    v-if="
                        (generalError && !linkInactive) ||
                        validationSummary.length
                    "
                    tabindex="-1"
                    role="alert"
                    aria-live="assertive"
                    class="rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm text-destructive"
                >
                    <p class="font-semibold">
                        {{ generalError || 'Sila semak maklumat berikut.' }}
                    </p>
                    <ul
                        v-if="validationSummary.length"
                        class="mt-2 list-disc pl-5"
                    >
                        <li v-for="message in validationSummary" :key="message">
                            {{ message }}
                        </li>
                    </ul>
                </div>

                <template v-if="step === 0">
                    <!-- An old, revoked or broken QR: say so plainly instead of offering a start button (page review B7, 4 Dec 2026). -->
                    <div
                        v-if="linkInactive"
                        class="kp-step-card text-center"
                        role="alert"
                        data-testid="qr-inactive"
                    >
                        <div
                            class="mx-auto grid size-14 place-items-center rounded-full border border-border"
                        >
                            <QrCode class="size-6" aria-hidden="true" />
                        </div>
                        <div class="space-y-2">
                            <h1 class="text-2xl font-bold tracking-tight">
                                Kod QR ini sudah tidak aktif
                            </h1>
                            <p class="leading-7 text-muted-foreground">
                                Imbas kod QR baharu di kaunter, atau minta
                                bantuan staf untuk mendaftar.
                            </p>
                        </div>
                    </div>
                    <template v-else>
                        <!-- Option C: the welcome sits in a white card over the pink band, never on the band itself. -->
                        <div class="kp-step-card">
                            <div class="space-y-2">
                                <h1
                                    class="text-[28px] leading-tight font-bold tracking-tight"
                                >
                                    Daftar untuk lawatan anda
                                </h1>
                                <p class="leading-7 text-muted-foreground">
                                    Isi maklumat pesakit atau penjaga. Nombor
                                    giliran hanya akan diberi selepas staf
                                    klinik membuat semakan.
                                </p>
                            </div>
                            <ol
                                class="divide-y divide-border rounded-2xl bg-card-quiet"
                                aria-label="Cara pendaftaran"
                            >
                                <li class="flex items-center gap-3 px-4 py-3.5">
                                    <ClipboardList
                                        class="size-5 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    /><span class="text-sm"
                                        >Isi maklumat pesakit di telefon
                                        ini</span
                                    >
                                </li>
                                <li class="flex items-center gap-3 px-4 py-3.5">
                                    <UserCheck
                                        class="size-5 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    /><span class="text-sm"
                                        >Staf kaunter menyemak maklumat
                                        anda</span
                                    >
                                </li>
                                <li class="flex items-center gap-3 px-4 py-3.5">
                                    <Ticket
                                        class="size-5 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    /><span class="text-sm"
                                        >Nombor giliran dipaparkan di telefon
                                        ini</span
                                    >
                                </li>
                            </ol>
                        </div>
                        <div
                            class="flex items-start gap-3 rounded-2xl border border-border/60 bg-card p-4 text-sm shadow-[var(--shadow-tile)]"
                        >
                            <ShieldCheck
                                class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <p>
                                Maklumat disimpan secara terlindung selama 30
                                hari.
                                <a
                                    href="#privacy"
                                    class="font-medium underline underline-offset-4"
                                    >Baca notis privasi</a
                                >.
                            </p>
                        </div>
                        <p
                            class="rounded-2xl border border-warning/40 bg-warning-wash p-4 text-sm text-warning"
                        >
                            Jika anda mengalami sesak nafas teruk, sakit dada,
                            pengsan atau pendarahan banyak, sila terus maklumkan
                            staf di kaunter.
                        </p>
                        <button
                            v-if="session || loading"
                            type="button"
                            class="kp-cta w-full"
                            :disabled="loading"
                            @click="begin"
                        >
                            <LoaderCircle
                                v-if="loading"
                                class="size-5 animate-spin"
                            />{{ loading ? 'Memulakan…' : 'Mula Daftar'
                            }}<ArrowRight v-if="!loading" class="size-5" />
                        </button>
                    </template>
                    <div
                        id="privacy"
                        class="rounded-[14px] p-1 text-xs leading-5 text-muted-foreground"
                    >
                        <p class="font-semibold">Notis privasi — draf UAT</p>
                        <p class="mt-1">
                            Versi {{ privacyVersion }} belum merupakan teks
                            undang-undang muktamad. Maklumat digunakan untuk
                            semakan pendaftaran di cawangan ini sahaja.
                            <span v-if="collectContactDetails"
                                >E-mel dan alamat turut dikumpulkan untuk rekod
                                pendaftaran. Maklumat dalam pendaftaran yang
                                belum disahkan disulitkan dan dipadam selepas 30
                                hari. Selepas penerimaan oleh staf, maklumat
                                disalin ke rekod pesakit; tempoh 30 hari ini
                                tidak merujuk kepada rekod pesakit.</span
                            >
                        </p>
                    </div>
                </template>

                <template v-else
                    ><div class="flex items-center gap-3">
                        <div
                            class="relative grid size-11 shrink-0 place-items-center"
                            role="img"
                            :aria-label="`Langkah ${step} daripada 5`"
                        >
                            <svg
                                viewBox="0 0 44 44"
                                class="absolute inset-0 -rotate-90"
                                aria-hidden="true"
                            >
                                <circle
                                    cx="22"
                                    cy="22"
                                    r="19"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="3"
                                    class="text-white/30"
                                />
                                <circle
                                    cx="22"
                                    cy="22"
                                    r="19"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="3"
                                    stroke-linecap="round"
                                    class="text-white transition-all"
                                    :stroke-dasharray="`${step * 23.88} 119.4`"
                                />
                            </svg>
                            <span
                                class="text-xs font-bold text-white tabular-nums"
                                >{{ step }}/5</span
                            >
                        </div>
                        <div class="min-w-0 flex-1 text-white">
                            <p class="text-sm font-bold whitespace-nowrap">
                                Langkah {{ step }} daripada 5
                            </p>
                            <p class="truncate text-xs">
                                {{ nextStepLabel }}
                            </p>
                        </div>
                        <span
                            v-if="session"
                            class="flex shrink-0 items-center gap-2 rounded-2xl border px-2.5 py-1.5"
                            :class="
                                sessionWarning || sessionLapsed
                                    ? 'border-white bg-white text-warning'
                                    : 'border-white/30 bg-white/15 text-white'
                            "
                            role="timer"
                            :aria-label="`Masa sesi berbaki ${formatCountdown(sessionSecondsLeft)}`"
                            ><Clock3 class="size-4" aria-hidden="true" /><span
                                class="grid leading-tight"
                                ><span class="text-[10px]">Masa berbaki</span
                                ><span
                                    class="text-sm font-bold tabular-nums"
                                    :class="
                                        sessionWarning || sessionLapsed
                                            ? 'text-warning'
                                            : ''
                                    "
                                    >{{
                                        formatCountdown(sessionSecondsLeft)
                                    }}</span
                                ></span
                            ></span
                        >
                    </div>
                    <p
                        v-if="sessionWarning"
                        class="rounded-xl border border-warning/40 bg-warning-wash p-3 text-sm text-warning"
                        role="status"
                    >
                        Sesi pendaftaran akan tamat tidak lama lagi. Sila
                        lengkapkan dan hantar borang ini.
                    </p>
                    <p
                        v-if="sessionLapsed"
                        class="rounded-xl border border-warning/40 bg-warning-wash p-3 text-sm text-warning"
                        role="status"
                    >
                        Masa sesi mungkin telah tamat. Anda masih boleh cuba
                        menghantar; jika gagal, sila imbas semula kod QR atau
                        hadir ke kaunter.
                    </p></template
                >

                <section v-if="step === 1" class="kp-step-card">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight">
                            Siapa yang mengisi borang?
                        </h1>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Pesakit bawah {{ minorAge }} tahun mesti didaftarkan
                            oleh penjaga.
                        </p>
                    </div>
                    <div class="grid gap-3">
                        <button
                            type="button"
                            :aria-pressed="form.submission_type === 'patient'"
                            class="kp-option"
                            @click="form.submission_type = 'patient'"
                        >
                            <UserRound
                                class="size-6 shrink-0"
                                aria-hidden="true"
                            /><span class="min-w-0 flex-1"
                                ><strong class="font-semibold"
                                    >Saya pesakit</strong
                                ><span
                                    class="block text-sm text-muted-foreground"
                                    >Saya mengisi maklumat sendiri</span
                                ></span
                            ><Check
                                v-if="form.submission_type === 'patient'"
                                class="size-5 shrink-0"
                                aria-hidden="true"
                            />
                        </button>
                        <button
                            type="button"
                            :aria-pressed="form.submission_type === 'guardian'"
                            class="kp-option"
                            @click="form.submission_type = 'guardian'"
                        >
                            <UsersRound
                                class="size-6 shrink-0"
                                aria-hidden="true"
                            /><span class="min-w-0 flex-1"
                                ><strong class="font-semibold"
                                    >Saya penjaga</strong
                                ><span
                                    class="block text-sm text-muted-foreground"
                                    >Saya diberi kuasa untuk membantu
                                    pesakit</span
                                ></span
                            ><Check
                                v-if="form.submission_type === 'guardian'"
                                class="size-5 shrink-0"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                    <p
                        v-if="errorFor('submission_type')"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ errorFor('submission_type') }}
                    </p>
                    <div class="kp-step-actions">
                        <button type="button" class="kp-cta" @click="next">
                            Seterusnya <ArrowRight class="size-5" />
                        </button>
                    </div>
                </section>

                <section v-if="step === 2" class="kp-step-card">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight">
                            Maklumat pesakit
                        </h1>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Semua medan bertanda * diperlukan.
                        </p>
                    </div>
                    <div class="grid gap-3">
                        <h2 class="flex items-center gap-2 text-sm font-medium">
                            <span
                                class="grid size-6 place-items-center rounded-full bg-card-quiet text-xs"
                                aria-hidden="true"
                                >1</span
                            >Tentang pesakit
                        </h2>
                        <label
                            class="kp-option items-center gap-3"
                            :class="
                                scanState === 'reading'
                                    ? 'pointer-events-none opacity-70'
                                    : ''
                            "
                            data-testid="scan-ic"
                            ><input
                                type="file"
                                accept="image/*"
                                capture="environment"
                                class="sr-only"
                                :disabled="scanState === 'reading'"
                                @change="scanIc"
                            /><span
                                class="grid size-11 shrink-0 place-items-center rounded-full bg-primary text-primary-foreground"
                                aria-hidden="true"
                                ><LoaderCircle
                                    v-if="scanState === 'reading'"
                                    class="size-5 animate-spin" /><Camera
                                    v-else
                                    class="size-5" /></span
                            ><span class="grid min-w-0 gap-0.5"
                                ><span class="font-medium"
                                    >Imbas IC (MyKad)</span
                                ><span class="text-sm text-muted-foreground"
                                    >Ambil gambar bahagian depan IC. Nama dan
                                    nombor IC diisi untuk anda.</span
                                ></span
                            ></label
                        >
                        <p
                            class="text-sm"
                            role="status"
                            aria-live="polite"
                            :class="
                                scanState === 'failed' ||
                                scanState === 'badPhoto'
                                    ? 'text-destructive'
                                    : scanState === 'filled'
                                      ? 'text-success'
                                      : scanState === 'partial'
                                        ? 'text-warning'
                                        : 'text-muted-foreground'
                            "
                        >
                            <template v-if="scanState === 'reading'"
                                >Membaca IC… {{ scanProgress }}%</template
                            ><template v-else-if="scanState === 'filled'"
                                >Maklumat daripada IC telah diisi. Sila semak
                                setiap ruangan.</template
                            ><template v-else-if="scanState === 'failed'"
                                >IC tidak dapat dibaca. Cuba lagi di tempat
                                terang tanpa silau, atau isi sendiri.</template
                            ><template v-else-if="scanState === 'partial'"
                                >Nama telah diisi, tetapi nombor IC tidak dapat
                                dibaca. Sila taip nombor IC.</template
                            ><template v-else-if="scanState === 'badPhoto'"
                                >Gambar ini tidak dapat dibuka. Sila ambil
                                gambar baharu dengan kamera.</template
                            ><template v-else
                                >Gambar dibaca dalam telefon ini sahaja. Ia
                                tidak dihantar atau disimpan.</template
                            >
                        </p>
                        <div
                            class="flex items-center gap-3 text-xs text-muted-foreground"
                            aria-hidden="true"
                        >
                            <span class="h-px flex-1 bg-border" />atau isi
                            sendiri<span class="h-px flex-1 bg-border" />
                        </div>
                        <!-- Owner, 7 Dec 2026: name, IC and phone first, as on Register; the IC fills the birth date and gender. -->
                        <label
                            class="kp-fl-wrap relative grid gap-1.5"
                            for="full-name"
                            ><input
                                id="full-name"
                                v-model="form.full_name"
                                autocomplete="name"
                                placeholder=" "
                                class="kp-fl"
                                :aria-invalid="!!errorFor('full_name')"
                            /><span class="kp-fl-label">Nama penuh *</span
                            ><span
                                v-if="errorFor('full_name')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('full_name') }}</span
                            ></label
                        >
                        <fieldset class="grid gap-2">
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <legend class="text-sm font-medium">
                                    Pengenalan *
                                </legend>
                                <div
                                    class="kp-seg"
                                    role="radiogroup"
                                    aria-label="Jenis pengenalan"
                                >
                                    <SlidingPill />
                                    <label class="kp-seg-item"
                                        ><input
                                            v-model="form.identifier_type"
                                            type="radio"
                                            value="nric"
                                            class="sr-only"
                                        />No. IC</label
                                    ><label class="kp-seg-item"
                                        ><input
                                            v-model="form.identifier_type"
                                            type="radio"
                                            value="passport"
                                            class="sr-only"
                                        />Pasport</label
                                    >
                                </div>
                            </div>
                            <label class="kp-fl-wrap relative grid gap-1.5"
                                ><input
                                    v-model="form.identifier_value"
                                    autocomplete="off"
                                    :inputmode="
                                        form.identifier_type === 'nric'
                                            ? 'numeric'
                                            : 'text'
                                    "
                                    placeholder=" "
                                    class="kp-fl"
                                    aria-label="Nombor pengenalan"
                                    :aria-invalid="
                                        !!errorFor('identifier_value')
                                    "
                                /><span class="kp-fl-label">{{
                                    form.identifier_type === 'nric'
                                        ? 'Nombor IC, contoh 900101-14-5678'
                                        : 'Nombor pasport'
                                }}</span></label
                            >
                            <label
                                v-if="form.identifier_type === 'passport'"
                                class="relative grid gap-1.5"
                                ><input
                                    v-model="
                                        form.identifier_issuing_country_code
                                    "
                                    maxlength="2"
                                    aria-label="Negara pengeluar pasport"
                                    class="kp-fl uppercase"
                                    placeholder="MY"
                                /><span class="kp-fl-label"
                                    >Negara pengeluar pasport</span
                                ></label
                            ><span
                                v-if="errorFor('identifier_value')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('identifier_value') }}</span
                            >
                        </fieldset>
                        <label
                            class="kp-fl-wrap relative grid gap-1.5"
                            for="phone"
                            ><input
                                id="phone"
                                v-model="form.mobile_phone"
                                type="tel"
                                inputmode="tel"
                                autocomplete="tel"
                                placeholder=" "
                                class="kp-fl"
                                :aria-invalid="!!errorFor('mobile_phone')"
                            /><span class="kp-fl-label">{{
                                knownMinor(form.date_of_birth, todayText)
                                    ? 'Nombor telefon anak (pilihan)'
                                    : 'Nombor telefon pesakit *'
                            }}</span
                            ><span
                                v-if="errorFor('mobile_phone')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('mobile_phone') }}</span
                            ></label
                        >
                        <div class="grid grid-cols-2 items-start gap-3">
                            <label
                                class="relative grid min-w-0 grid-cols-[minmax(0,1fr)] gap-1.5"
                                for="dob"
                                ><DateField
                                    id="dob"
                                    v-model="form.date_of_birth"
                                    :aria-invalid="!!errorFor('date_of_birth')"
                                    locale="ms"
                                    look="patient"
                                /><span class="kp-fl-label">Tarikh lahir *</span
                                ><span
                                    v-if="errorFor('date_of_birth')"
                                    class="text-sm text-destructive"
                                    role="alert"
                                    >{{ errorFor('date_of_birth') }}</span
                                ></label
                            ><label
                                class="relative grid min-w-0 grid-cols-[minmax(0,1fr)] gap-1.5"
                                for="sex"
                                ><select
                                    id="sex"
                                    v-model="form.sex"
                                    class="kp-fl"
                                    :aria-invalid="!!errorFor('sex')"
                                >
                                    <option value="" disabled>Pilih</option>
                                    <option value="female">Perempuan</option>
                                    <option value="male">Lelaki</option>
                                    <option value="indeterminate">
                                        Tidak ditentukan
                                    </option>
                                    <option value="unknown">
                                        Tidak pasti
                                    </option></select
                                ><span class="kp-fl-label">Jantina *</span
                                ><span
                                    v-if="errorFor('sex')"
                                    class="text-sm text-destructive"
                                    role="alert"
                                    >{{ errorFor('sex') }}</span
                                ></label
                            >
                        </div>
                        <p
                            v-if="filledFromIc"
                            class="flex items-center gap-2 text-xs text-success"
                            role="status"
                        >
                            <CheckCircle2
                                class="size-4"
                                aria-hidden="true"
                            />Diisi daripada nombor IC. Sila semak.
                        </p>
                        <label class="relative grid gap-1.5" for="nationality"
                            ><input
                                id="nationality"
                                v-model="form.nationality_code"
                                :required="requirements?.requireNationality"
                                :aria-invalid="!!errorFor('nationality_code')"
                                maxlength="2"
                                placeholder="MY"
                                class="kp-fl uppercase"
                            /><span class="kp-fl-label"
                                >Kewarganegaraan{{
                                    requirements?.requireNationality
                                        ? ' *'
                                        : ' (pilihan)'
                                }}</span
                            ><span
                                v-if="errorFor('nationality_code')"
                                role="alert"
                                class="text-sm text-destructive"
                                >{{ errorFor('nationality_code') }}</span
                            ></label
                        >
                        <template v-if="collectContactDetails">
                            <RegistrationContactFields
                                v-if="contactOpen"
                                :model="form"
                                :require-email="requirements?.requireEmail"
                                :require-address="requirements?.requireAddress"
                                :errors="contactErrors"
                                public-form
                                id-prefix="public-contact"
                            />
                            <button
                                v-else
                                type="button"
                                class="flex min-h-12 items-center gap-2 rounded-[10px] border border-dashed border-border px-4 text-sm font-medium"
                                @click="showContact = true"
                            >
                                <Plus class="size-4" aria-hidden="true" />Tambah
                                e-mel dan alamat (pilihan)
                            </button>
                        </template>
                    </div>
                    <div class="grid gap-3">
                        <h2 class="flex items-center gap-2 text-sm font-medium">
                            <span
                                class="grid size-6 place-items-center rounded-full bg-card-quiet text-xs"
                                aria-hidden="true"
                                >2</span
                            >Lawatan hari ini
                        </h2>
                        <fieldset class="grid gap-2" data-testid="visit-kind">
                            <legend class="sr-only">
                                Apa yang anda perlukan hari ini? *
                            </legend>
                            <div class="grid grid-cols-2 gap-3">
                                <label
                                    class="kp-option flex-col items-start gap-2"
                                    ><input
                                        v-model="form.visit_kind"
                                        type="radio"
                                        value="consultation"
                                        class="sr-only"
                                    /><Stethoscope
                                        class="size-5 shrink-0"
                                        aria-hidden="true"
                                    /><span class="min-w-0"
                                        ><span class="block font-semibold"
                                            >Jumpa doktor</span
                                        ><span
                                            class="block text-xs text-muted-foreground"
                                            >Pemeriksaan dan rawatan</span
                                        ></span
                                    ></label
                                >
                                <label
                                    class="kp-option flex-col items-start gap-2"
                                    ><input
                                        v-model="form.visit_kind"
                                        type="radio"
                                        value="otc"
                                        class="sr-only"
                                    /><Pill
                                        class="size-5 shrink-0"
                                        aria-hidden="true"
                                    /><span class="min-w-0"
                                        ><span class="block font-semibold"
                                            >Beli ubat sahaja</span
                                        ><span
                                            class="block text-xs text-muted-foreground"
                                            >Terus ke farmasi</span
                                        ></span
                                    ></label
                                >
                            </div>
                        </fieldset>
                        <fieldset
                            v-if="form.visit_kind !== 'otc'"
                            id="visit-purpose"
                            class="grid gap-2"
                            :aria-invalid="!!errorFor('visit_purpose')"
                        >
                            <legend
                                class="mb-1.5 text-sm text-muted-foreground"
                            >
                                Tujuan lawatan *
                            </legend>
                            <div class="flex flex-wrap gap-2">
                                <label
                                    v-for="purpose in purposeOptions"
                                    :key="purpose.value"
                                    class="kp-chip"
                                    ><input
                                        v-model="form.visit_purpose"
                                        type="radio"
                                        name="visit-purpose"
                                        :value="purpose.value"
                                        class="sr-only"
                                    />{{ purpose.label }}</label
                                >
                            </div>
                            <span
                                v-if="errorFor('visit_purpose')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('visit_purpose') }}</span
                            >
                        </fieldset>
                        <label
                            class="relative grid gap-1.5"
                            for="chief-complaint"
                        >
                            <textarea
                                id="chief-complaint"
                                v-model="form.chief_complaint"
                                rows="3"
                                maxlength="500"
                                class="kp-fl h-auto min-h-28 pt-7"
                                placeholder="Contoh: Demam dan batuk sejak semalam."
                                :aria-invalid="!!errorFor('chief_complaint')"
                            ></textarea
                            ><span class="kp-fl-label">{{
                                form.visit_kind === 'otc'
                                    ? 'Ubat yang diperlukan (pilihan)'
                                    : 'Masalah atau tujuan utama hari ini *'
                            }}</span
                            ><span
                                v-if="errorFor('chief_complaint')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('chief_complaint') }}</span
                            ></label
                        >
                        <div
                            v-if="form.visit_kind !== 'otc'"
                            class="grid gap-2"
                        >
                            <label
                                class="relative grid gap-1.5"
                                for="complaint-duration"
                                ><input
                                    id="complaint-duration"
                                    v-model="form.complaint_duration"
                                    maxlength="120"
                                    class="kp-fl"
                                    placeholder="Contoh: Sejak semalam"
                                    :aria-invalid="
                                        !!errorFor('complaint_duration')
                                    "
                                /><span class="kp-fl-label"
                                    >Sejak bila? (pilihan)</span
                                ></label
                            >
                            <div
                                class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                                role="group"
                                aria-label="Pilihan cepat sejak bila"
                            >
                                <SlidingPill />
                                <button
                                    v-for="since in durationChips"
                                    :key="since"
                                    type="button"
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                                    :aria-pressed="
                                        form.complaint_duration === since
                                    "
                                    :class="
                                        form.complaint_duration === since
                                            ? 'font-semibold text-foreground'
                                            : ''
                                    "
                                    @click="form.complaint_duration = since"
                                >
                                    {{ since }}
                                </button>
                            </div>
                            <span
                                v-if="errorFor('complaint_duration')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('complaint_duration') }}</span
                            >
                        </div>
                    </div>
                    <div class="kp-step-actions">
                        <button
                            type="button"
                            class="kp-back"
                            @click="back"
                            aria-label="Kembali"
                        >
                            <ArrowLeft
                                class="size-5"
                                aria-hidden="true"
                            /></button
                        ><button type="button" class="kp-cta" @click="next">
                            Seterusnya <ArrowRight class="size-5" />
                        </button>
                    </div>
                </section>

                <section v-if="step === 3" class="kp-step-card">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight">
                            Maklumat penjaga
                        </h1>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                form.submission_type === 'guardian'
                                    ? 'Lengkapkan pengesahan penjaga.'
                                    : 'Tiada maklumat penjaga diperlukan.'
                            }}
                        </p>
                    </div>
                    <div
                        v-if="form.submission_type === 'guardian'"
                        class="grid gap-4"
                    >
                        <label class="kp-fl-wrap relative grid gap-1.5"
                            ><span class="kp-fl-label">Nama penjaga *</span
                            ><input
                                v-model="form.guardian_name"
                                autocomplete="name"
                                placeholder=" "
                                class="kp-fl"
                                :aria-invalid="!!errorFor('guardian_name')"
                            /><span
                                v-if="errorFor('guardian_name')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('guardian_name') }}</span
                            ></label
                        >
                        <label class="kp-fl-wrap relative grid gap-1.5"
                            ><span class="kp-fl-label">Hubungan *</span
                            ><select
                                v-model="form.guardian_relationship"
                                class="kp-fl"
                                :aria-invalid="
                                    !!errorFor('guardian_relationship')
                                "
                            >
                                <option value="" disabled>
                                    Pilih hubungan
                                </option>
                                <option value="mother">Ibu</option>
                                <option value="father">Bapa</option>
                                <option value="other_family_member">
                                    Ahli keluarga lain
                                </option>
                                <option value="parent">Ibu / Bapa</option>
                                <option value="legal_guardian">
                                    Penjaga sah
                                </option>
                                <option value="spouse">Suami / Isteri</option>
                                <option value="adult_child">Anak dewasa</option>
                                <option value="sibling">Adik-beradik</option>
                                <option value="other">Lain-lain</option></select
                            ><span
                                v-if="errorFor('guardian_relationship')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('guardian_relationship') }}</span
                            ></label
                        >
                        <label class="kp-fl-wrap relative grid gap-1.5"
                            ><span class="kp-fl-label"
                                >Nombor telefon penjaga *</span
                            ><input
                                v-model="form.guardian_contact_number"
                                type="tel"
                                inputmode="tel"
                                autocomplete="tel"
                                placeholder=" "
                                class="kp-fl"
                                :aria-invalid="
                                    !!errorFor('guardian_contact_number')
                                "
                            /><span
                                v-if="errorFor('guardian_contact_number')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('guardian_contact_number') }}</span
                            ></label
                        >
                        <label class="kp-option items-start text-sm"
                            ><input
                                v-model="form.guardian_attestation"
                                type="checkbox"
                                class="mt-0.5 size-5 shrink-0 accent-[#c92a62]"
                            /><span
                                >Saya mengesahkan bahawa saya diberi kuasa untuk
                                menghantar maklumat pesakit ini.</span
                            ></label
                        ><span
                            v-if="errorFor('guardian_attestation')"
                            class="text-sm text-destructive"
                            role="alert"
                            >{{ errorFor('guardian_attestation') }}</span
                        >
                    </div>
                    <div
                        v-else
                        class="flex items-center gap-3 rounded-xl border border-success/30 bg-success-wash p-4 text-sm text-success"
                    >
                        <CheckCircle2
                            class="size-5"
                            aria-hidden="true"
                        />Teruskan ke maklumat perlindungan.
                    </div>
                    <div class="kp-step-actions">
                        <button
                            type="button"
                            class="kp-back"
                            @click="back"
                            aria-label="Kembali"
                        >
                            <ArrowLeft
                                class="size-5"
                                aria-hidden="true"
                            /></button
                        ><button type="button" class="kp-cta" @click="next">
                            Seterusnya <ArrowRight class="size-5" />
                        </button>
                    </div>
                </section>

                <section v-if="step === 4" class="kp-step-card">
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight">
                            Maklumat perlindungan
                        </h1>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Maklumat ini diberikan oleh anda dan akan disahkan
                            oleh staf sebelum pendaftaran.
                        </p>
                    </div>
                    <fieldset id="coverage-type" class="grid gap-2">
                        <legend class="mb-1.5 text-sm font-medium">
                            Jenis bayaran *
                        </legend>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="kp-option"
                                ><input
                                    v-model="form.coverage_type"
                                    type="radio"
                                    value="self_pay"
                                    class="sr-only"
                                /><Wallet
                                    class="size-5 shrink-0"
                                    aria-hidden="true"
                                /><span class="font-semibold"
                                    >Bayar sendiri</span
                                ></label
                            >
                            <label class="kp-option"
                                ><input
                                    v-model="form.coverage_type"
                                    type="radio"
                                    value="panel"
                                    class="sr-only"
                                /><IdCard
                                    class="size-5 shrink-0"
                                    aria-hidden="true"
                                /><span class="font-semibold"
                                    >Panel</span
                                ></label
                            >
                        </div>
                        <span
                            v-if="errorFor('coverage_type')"
                            class="text-sm text-destructive"
                            role="alert"
                            >{{ errorFor('coverage_type') }}</span
                        >
                    </fieldset>
                    <template v-if="form.coverage_type === 'panel'">
                        <label
                            class="kp-fl-wrap relative grid gap-1.5"
                            for="panel-id"
                            ><span class="kp-fl-label">Panel *</span
                            ><select
                                id="panel-id"
                                v-model="form.panel_id"
                                class="kp-fl"
                                :aria-invalid="!!errorFor('panel_id')"
                            >
                                <option value="" disabled>Pilih panel</option>
                                <option
                                    v-for="panel in panelOptions"
                                    :key="panel.id"
                                    :value="panel.id"
                                >
                                    {{ panel.name }}
                                </option>
                            </select>
                            <span
                                v-if="panelOptions.length === 0"
                                class="text-sm text-warning"
                                >Tiada panel tersedia. Sila maklumkan kepada
                                staf di kaunter.</span
                            >
                            <span
                                v-if="errorFor('panel_id')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{ errorFor('panel_id') }}</span
                            ></label
                        >
                        <label
                            class="kp-fl-wrap relative grid gap-1.5"
                            for="coverage-member-reference"
                            ><span class="kp-fl-label"
                                >Nombor ahli panel (jika ada)</span
                            ><input
                                id="coverage-member-reference"
                                v-model="form.coverage_member_reference"
                                maxlength="100"
                                autocomplete="off"
                                placeholder=" "
                                class="kp-fl"
                                :aria-invalid="
                                    !!errorFor('coverage_member_reference')
                                "
                            />
                            <span
                                v-if="errorFor('coverage_member_reference')"
                                class="text-sm text-destructive"
                                role="alert"
                                >{{
                                    errorFor('coverage_member_reference')
                                }}</span
                            ></label
                        >
                    </template>
                    <div class="kp-step-actions">
                        <button
                            type="button"
                            class="kp-back"
                            @click="back"
                            aria-label="Kembali"
                        >
                            <ArrowLeft
                                class="size-5"
                                aria-hidden="true"
                            /></button
                        ><button
                            type="button"
                            class="kp-cta"
                            :disabled="
                                !form.coverage_type ||
                                (form.coverage_type === 'panel' &&
                                    !form.panel_id)
                            "
                            @click="next"
                        >
                            Semak persetujuan <ArrowRight class="size-5" />
                        </button>
                    </div>
                </section>

                <form
                    v-if="step === 5"
                    class="kp-step-card"
                    @submit.prevent="submit"
                >
                    <div>
                        <h1 class="text-2xl font-bold tracking-tight">
                            Persetujuan & hantar
                        </h1>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Staf akan menyemak maklumat sekali sebelum
                            pendaftaran dan nombor giliran diberi.
                        </p>
                    </div>
                    <section
                        aria-labelledby="review-heading"
                        class="rounded-xl border px-4 pt-4 pb-1"
                    >
                        <h2 id="review-heading" class="font-semibold">
                            Semak maklumat anda
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Pastikan semua maklumat betul sebelum dihantar.
                        </p>
                        <dl class="mt-3 divide-y divide-border text-sm">
                            <div
                                v-for="row in summaryRows"
                                :key="row.label"
                                class="flex items-start justify-between gap-3 py-2.5"
                            >
                                <div class="min-w-0">
                                    <dt class="text-muted-foreground">
                                        {{ row.label }}
                                    </dt>
                                    <dd class="font-medium break-words">
                                        {{ row.value }}
                                    </dd>
                                </div>
                                <button
                                    type="button"
                                    class="flex min-h-10 shrink-0 items-center gap-1 rounded-lg px-2 font-medium underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring/60 focus-visible:outline-none"
                                    :aria-label="`Ubah ${row.label}`"
                                    @click="goTo(row.step)"
                                >
                                    <Pencil
                                        class="size-4"
                                        aria-hidden="true"
                                    />Ubah
                                </button>
                            </div>
                        </dl>
                    </section>
                    <div
                        class="rounded-xl bg-card-quiet p-4 text-sm leading-6 text-muted-foreground"
                    >
                        <p class="font-semibold text-foreground">
                            Notis privasi — draf UAT
                        </p>
                        <p>
                            Versi {{ privacyVersion }}. Teks ini masih
                            memerlukan kelulusan privasi/undang-undang.
                            <span v-if="collectContactDetails"
                                >E-mel dan alamat digunakan untuk rekod
                                pendaftaran. Maklumat pendaftaran yang belum
                                disahkan disulitkan dan dipadam selepas 30 hari.
                                Selepas staf menerima pendaftaran, maklumat
                                disalin ke rekod pesakit; rekod pesakit tidak
                                dipadam selepas 30 hari.</span
                            >
                        </p>
                    </div>
                    <label class="kp-option items-start text-sm"
                        ><input
                            v-model="form.consent_confirmed"
                            type="checkbox"
                            class="mt-0.5 size-5 shrink-0 accent-[#c92a62]"
                        /><span
                            >Saya bersetuju maklumat ini digunakan untuk
                            pendaftaran lawatan di {{ branchName }}.</span
                        ></label
                    >
                    <span
                        v-if="errorFor('consent_confirmed')"
                        class="text-sm text-destructive"
                        role="alert"
                        >{{ errorFor('consent_confirmed') }}</span
                    >
                    <div class="kp-step-actions">
                        <button
                            type="button"
                            class="kp-back"
                            @click="back"
                            aria-label="Kembali"
                        >
                            <ArrowLeft
                                class="size-5"
                                aria-hidden="true"
                            /></button
                        ><button
                            type="submit"
                            class="kp-cta"
                            :disabled="submitting"
                        >
                            <LoaderCircle
                                v-if="submitting"
                                class="size-5 animate-spin"
                            />{{
                                submitting ? 'Menghantar…' : 'Hantar Maklumat'
                            }}
                        </button>
                    </div>
                </form>
            </div>
        </section>
    </main>
</template>
