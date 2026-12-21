<script setup lang="ts">
import { usePage, Head, Link, router, useForm } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import PatientFormFields from '@/components/patient/PatientFormFields.vue';
import { Button } from '@/components/ui/button';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { useClearErrorsOnEdit } from '@/composables/useClearErrorsOnEdit';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { knownMinor } from '@/lib/guardian-contact';
import { dashNric, identityAttrs } from '@/lib/identity-input';
import {
    phoneError,
    identityError,
    identifierIssuer,
    focusInvalidField,
    nricDetails,
} from '@/lib/patient-registration';
import type PatientDirectoryPage from '@/pages/Patient/Index.vue';
import type RegistrationBoardPage from '@/pages/Registration/Index.vue';
import type { PatientFormValues } from '@/types';
import type { RegistrationRequirements } from '@/types/registration-settings';

// Lazy: a page imported statically by another page loses its own Vite manifest entry, so a full load of it fails.
const PatientDirectory = defineAsyncComponent(
    () => import('@/pages/Patient/Index.vue'),
);
const RegistrationBoard = defineAsyncComponent(
    () => import('@/pages/Registration/Index.vue'),
);
const props = defineProps<{
    requirements: RegistrationRequirements;
    guardianToday?: string;
    /** Opened from Register visit: the Registration board behind the dialog (deferred; blurred and inert). */
    board?: InstanceType<typeof RegistrationBoardPage>['$props'] | null;
    /** Opened from the Patients page: the Patient directory behind the popup (deferred; blurred and inert). */
    directory?: InstanceType<typeof PatientDirectoryPage>['$props'] | null;
}>();

// Opened from Register visit (?then=register): close goes back there, and saving returns there with the new patient.
const thenRegister =
    new URLSearchParams(window.location.search).get('then') === 'register';
// Owner, 4 Dec 2026: Close and Cancel shut the popup (Find patient is the switch, not the X).
const closeHref = thenRegister ? '/registration' : '/patients';
// The demo's New patient step sits inside the Register visit dialog, so the header says where the CA is.
const registerSubline = `${
    (usePage().props.branchContext as { active?: { name: string } } | null)
        ?.active?.name ?? ''
} · ${new Date().toLocaleDateString('en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
})} · new patient first, then the visit`;

// Dialog behaviour: Escape closes back to the Patient directory.
const closeOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
        router.visit(closeHref);
    }
};
onMounted(() => window.addEventListener('keydown', closeOnEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', closeOnEscape));

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patients', href: '/patients' },
            { title: 'Create', href: '/patients/create' },
        ],
    },
});
type IdentifierInput = {
    identifier_type: 'nric' | 'passport';
    issuing_country_code: string;
    value: string;
};
// EC-1 (owner, 14 Dec 2026): Registration settings decide whether the emergency contact is required. When it is optional,
// a contact that was started must still be whole (name, relation and phone), as the server checks.
const emergencyRequired = computed(
    () => props.requirements.requireEmergencyContact,
);
const emergencyStarted = computed(
    () =>
        !!form.emergency_contact_name.trim() ||
        !!form.emergency_contact_relationship ||
        !!form.emergency_contact_phone.trim(),
);
// Redesign round 2 (owner, 9 Dec 2026, layout B): a one-line summary beside Create patient in the dark island.
const islandSummary = computed(() => {
    const identifier = form.identifiers[0];
    const value = identifier?.value.trim() ?? '';

    return [
        form.full_name.trim() || 'Name needed',
        value
            ? `${identifier.identifier_type === 'passport' ? 'Passport' : 'IC'} ••${value.slice(-4)}`
            : 'IC or passport needed',
        form.emergency_contact_name.trim()
            ? 'emergency contact set'
            : emergencyRequired.value
              ? 'emergency contact needed'
              : '',
    ]
        .filter(Boolean)
        .join(' · ');
});
const identityTypeOptions = [
    { value: 'nric', label: 'Malaysian IC' },
    { value: 'passport', label: 'Passport' },
];
const form = useForm<
    PatientFormValues & {
        identifiers: IdentifierInput[];
        duplicate_override: boolean;
        then_register: boolean;
    }
>({
    adult_confirmed: false,
    adult_confirmation_key: crypto.randomUUID(),
    guardian: null,
    expected_branch_id: (
        usePage().props.branchContext as { active?: { id: number } } | undefined
    )?.active?.id,
    full_name: '',
    date_of_birth: '',
    sex: 'unknown',
    nationality_code: '',
    mobile_phone: '',
    phone_country: 'MY',
    email: '',
    address_line_1: '',
    address_line_2: '',
    postcode: '',
    city: '',
    state: '',
    country_code: 'MY',
    emergency_contact_name: '',
    emergency_contact_relationship: '',
    emergency_contact_phone: '',
    emergency_contact_phone_country: 'MY',
    identifiers: [
        { identifier_type: 'nric', issuing_country_code: 'MY', value: '' },
    ],
    duplicate_override: false,
    then_register: thenRegister,
});
useLeaveGuard(form);
useClearErrorsOnEdit(form);
// Opened from Register visit's search: fill in what was typed there (an IC, a phone number or a name).
const typed = thenRegister
    ? (new URLSearchParams(window.location.search).get('q') ?? '').trim()
    : '';

if (typed && !typed.toUpperCase().startsWith('KP-')) {
    if (/^\d{12}$/.test(typed.replace(/[\s-]/g, ''))) {
        form.identifiers[0].value = typed.replace(/[\s-]/g, '');
    } else if (/^\+?[()\d][()\d\s-]{6,}$/.test(typed)) {
        form.mobile_phone = typed;
    } else {
        form.full_name = typed;
    }
}

const errorFor = (key: string) => (form.errors as Record<string, string>)[key];
// Page review (4 Dec 2026): a Malaysian IC fills date of birth and gender as a starting value. A value the CA typed
// is never overwritten; one filled from an earlier IC follows the IC when it changes.
const filledFromIc = ref<{ dateOfBirth: string; sex: string } | null>(null);
const icFilled = computed(
    () =>
        filledFromIc.value !== null &&
        (form.date_of_birth === filledFromIc.value.dateOfBirth ||
            form.sex === filledFromIc.value.sex),
);
watch(
    () => [form.identifiers[0]?.identifier_type, form.identifiers[0]?.value],
    ([type, value]) => {
        const details =
            type === 'nric'
                ? nricDetails(
                      String(value ?? ''),
                      props.guardianToday ??
                          new Intl.DateTimeFormat('en-CA', {
                              timeZone: 'Asia/Kuala_Lumpur',
                          }).format(new Date()),
                  )
                : null;

        if (!details) {
            return;
        }

        const previous = filledFromIc.value;

        if (
            form.date_of_birth === '' ||
            form.date_of_birth === previous?.dateOfBirth
        ) {
            form.date_of_birth = details.dateOfBirth;
        }

        if (form.sex === 'unknown' || form.sex === previous?.sex) {
            form.sex = details.sex;
        }

        filledFromIc.value = details;
    },
);
const updateIdentifierType = (
    identifier: IdentifierInput,
    value: string | number,
) => {
    identifier.identifier_type = String(value) as 'nric' | 'passport';
    identifier.issuing_country_code = identifierIssuer(
        identifier.identifier_type,
        identifier.issuing_country_code,
    );
};
const submit = () => {
    form.clearErrors();
    const missingName = !form.full_name.trim();

    if (missingName) {
        form.setError('full_name', 'Please enter the Patient name.');
    }

    const phone = phoneError(
        form.mobile_phone,
        form.phone_country,
        !knownMinor(form.date_of_birth, props.guardianToday),
    );
    const identity = form.identifiers[0];
    identity.issuing_country_code = identifierIssuer(
        identity.identifier_type,
        identity.issuing_country_code,
    );
    const identifier = identityError(
        identity.identifier_type,
        identity.value,
        identity.issuing_country_code,
    );

    if (phone) {
        form.setError('mobile_phone', phone);
    }

    if (identifier) {
        form.setError('identifiers', identifier);
    }

    // Page review (owner, 4 Dec 2026): the emergency contact a new patient needs, checked with the server's words so
    // every missing field shows on the first press of Save. The server still checks it again.
    const emergency: Record<string, string> = {};
    const checkEmergency = emergencyRequired.value || emergencyStarted.value;

    if (checkEmergency && !form.emergency_contact_name.trim()) {
        emergency.emergency_contact_name = 'Enter the emergency contact name.';
    }

    if (checkEmergency && !form.emergency_contact_relationship) {
        emergency.emergency_contact_relationship =
            'Choose how the emergency contact is related to the patient.';
    }

    if (!checkEmergency) {
        // Optional and left empty: nothing to check.
    } else if (!form.emergency_contact_phone.trim()) {
        emergency.emergency_contact_phone =
            'Enter the emergency contact phone number.';
    } else if (
        phoneError(
            form.emergency_contact_phone,
            form.emergency_contact_phone_country ?? 'MY',
            true,
        )
    ) {
        emergency.emergency_contact_phone =
            'Enter a valid emergency contact phone number for the selected country.';
    }

    for (const [key, message] of Object.entries(emergency)) {
        form.setError(key as 'emergency_contact_name', message);
    }

    if (missingName || phone || identifier || Object.keys(emergency).length) {
        return focusInvalidField();
    }

    form.transform((data) => {
        const { adult_confirmation_key, adult_confirmed, ...rest } = data;

        return !data.date_of_birth
            ? { ...rest, adult_confirmation_key, adult_confirmed }
            : rest;
    });

    form.post('/patients', { preserveState: true, onError: focusInvalidField });
};
</script>

<template>
    <Head title="Create patient" />
    <!-- Clean Look port (demo PatientCreate), page review 4 Dec 2026: a popup over the blurred Patient directory. Opened from
         Register visit it is the demo's New patient step: the same dialog over the blurred Registration board. -->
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
            v-else-if="directory"
            aria-hidden="true"
            inert
            class="pointer-events-none absolute inset-0 overflow-hidden blur-[2px] select-none"
        >
            <PatientDirectory v-bind="directory" backdrop />
        </div>
        <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
        <main
            role="dialog"
            aria-modal="true"
            aria-labelledby="create-patient-title"
            class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-80px)] w-[min(1100px,calc(100%-32px))] flex-col gap-4 overflow-hidden rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-6 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4 lg:my-4 lg:max-h-[calc(100vh-32px)]"
        >
            <header class="flex flex-wrap items-start gap-3">
                <div class="flex min-w-0 flex-[1_1_14rem] flex-col gap-1">
                    <h1
                        id="create-patient-title"
                        class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                    >
                        {{ thenRegister ? 'Register visit' : 'Create patient' }}
                    </h1>
                    <p
                        v-if="thenRegister"
                        class="text-[13px] text-muted-foreground"
                    >
                        {{ registerSubline }}
                    </p>
                    <p v-else class="text-[13px] text-muted-foreground">
                        Front desk · Add a patient to the clinic's patient list.
                        This does not register a visit.
                    </p>
                </div>
                <div class="ml-auto flex items-center gap-2">
                    <Link
                        :href="closeHref"
                        aria-label="Close"
                        class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                        ><X class="size-4"
                    /></Link>
                </div>
            </header>
            <div
                class="-m-1 flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-1"
            >
                <form
                    id="create-patient-form"
                    class="flex shrink-0 flex-col gap-3 rounded-[14px] bg-card px-5 pt-4 pb-4 shadow-card dark:ring-1 dark:ring-white/10"
                    novalidate
                    @submit.prevent="submit"
                >
                    <div
                        v-if="thenRegister"
                        class="flex flex-wrap items-center gap-2.5"
                    >
                        <h2 class="text-[15px] font-semibold">1. Patient</h2>
                        <div
                            role="group"
                            aria-label="Patient"
                            class="ml-auto inline-flex gap-0.5 rounded-full bg-muted p-[3px]"
                        >
                            <SlidingPill />
                            <Link
                                href="/registration/create"
                                class="inline-flex min-h-8 items-center rounded-full px-3.5 text-[12.5px] font-medium text-muted-foreground hover:text-foreground max-lg:min-h-11"
                                >Find patient</Link
                            >
                            <span
                                aria-current="true"
                                class="inline-flex min-h-8 items-center rounded-full bg-card px-3.5 text-[12.5px] font-semibold text-foreground shadow-sm max-lg:min-h-11"
                                >New patient</span
                            >
                        </div>
                    </div>
                    <PatientFormFields
                        look="register"
                        :model="form"
                        :guardian-today="guardianToday"
                        :requirements="requirements"
                        :errors="form.errors"
                        new-patient
                    >
                        <template #identifier>
                            <div
                                v-for="(identifier, index) in form.identifiers"
                                :key="index"
                                class="grid grid-cols-1 gap-3 sm:grid-cols-[10.5rem_minmax(0,1fr)]"
                            >
                                <div
                                    class="grid content-start gap-2 sm:col-span-2"
                                >
                                    <span
                                        :id="
                                            'patient-identifier-type-label-' +
                                            index
                                        "
                                        class="text-sm font-medium"
                                        >Identification type *</span
                                    >
                                    <div
                                        :id="'patient-identifier-type-' + index"
                                        role="radiogroup"
                                        :aria-labelledby="
                                            'patient-identifier-type-label-' +
                                            index
                                        "
                                        class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 justify-self-start rounded-full bg-muted p-1"
                                    >
                                        <SlidingPill />
                                        <button
                                            v-for="option in identityTypeOptions"
                                            :key="option.value"
                                            type="button"
                                            role="radio"
                                            :aria-checked="
                                                identifier.identifier_type ===
                                                option.value
                                            "
                                            :class="
                                                identifier.identifier_type ===
                                                option.value
                                                    ? 'text-foreground'
                                                    : ''
                                            "
                                            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                                            @click="
                                                updateIdentifierType(
                                                    identifier,
                                                    option.value,
                                                )
                                            "
                                        >
                                            {{ option.label }}
                                        </button>
                                    </div>
                                </div>
                                <label class="grid content-start gap-2"
                                    ><span class="text-sm font-medium"
                                        >Issuing country *</span
                                    >
                                    <input
                                        v-model="
                                            identifier.issuing_country_code
                                        "
                                        aria-label="Passport issuing country"
                                        maxlength="2"
                                        :disabled="
                                            identifier.identifier_type ===
                                            'nric'
                                        "
                                        class="h-10 w-full min-w-0 rounded-md border bg-background px-3 text-sm uppercase"
                                    />
                                    <InputError
                                        :message="
                                            errorFor(
                                                'identifiers.' +
                                                    index +
                                                    '.issuing_country_code',
                                            )
                                        "
                                    />
                                </label>
                                <label class="grid content-start gap-2"
                                    ><span class="text-sm font-medium"
                                        >IC / Passport number *</span
                                    >
                                    <input
                                        v-model="identifier.value"
                                        aria-label="IC or Passport number"
                                        required
                                        :aria-invalid="
                                            !!(
                                                errorFor(
                                                    'identifiers.' +
                                                        index +
                                                        '.value',
                                                ) ||
                                                errorFor(
                                                    'identifiers.' +
                                                        index +
                                                        '.issuing_country_code',
                                                ) ||
                                                errorFor('identifiers')
                                            )
                                        "
                                        :aria-describedby="
                                            'identity-error-' + index
                                        "
                                        autocomplete="off"
                                        class="h-10 w-full min-w-0 rounded-md border bg-background px-3 text-sm"
                                        v-bind="
                                            identityAttrs(
                                                identifier.identifier_type,
                                            )
                                        "
                                        @blur="
                                            identifier.identifier_type ===
                                                'nric' &&
                                            (identifier.value = dashNric(
                                                identifier.value,
                                            ))
                                        "
                                    />
                                    <!-- Page review (owner, 4 Dec 2026): each message sits under its own box. -->
                                    <InputError
                                        :id="'identity-error-' + index"
                                        :message="
                                            errorFor(
                                                'identifiers.' +
                                                    index +
                                                    '.value',
                                            ) || errorFor('identifiers')
                                        "
                                    />
                                </label>
                            </div>
                            <p
                                v-if="icFilled"
                                class="mt-2 text-xs text-muted-foreground"
                                data-testid="ic-filled-note"
                            >
                                Date of birth and gender were filled from the
                                IC. Check them before saving.
                            </p>
                        </template>
                    </PatientFormFields>
                    <label
                        v-if="form.errors.duplicate_override"
                        class="flex items-start gap-3 rounded-lg border border-warning/25 bg-warning/10 p-4 text-sm text-warning-strong"
                    >
                        <input
                            v-model="form.duplicate_override"
                            type="checkbox"
                            class="mt-1"
                        />
                        <span
                            ><strong>Possible duplicate:</strong>
                            {{ form.errors.duplicate_override }} Confirm only
                            after reviewing the Patient Directory.</span
                        >
                    </label>
                </form>
            </div>
            <div
                class="flex shrink-0 flex-wrap items-center justify-end gap-2 pt-1"
            >
                <Button
                    as-child
                    variant="ghost"
                    size="lg"
                    class="min-h-11 rounded-full bg-muted px-[18px] hover:bg-muted/70"
                    ><Link :href="closeHref">Cancel</Link></Button
                >
                <!-- Round 2 B: the summary and the save button sit in the dark island, as on Register visit. -->
                <div
                    data-testid="create-patient-island"
                    class="flex max-w-full min-w-0 items-center gap-3 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-4 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 max-sm:w-full max-sm:justify-between dark:bg-[#2c2c2e]"
                >
                    <span
                        class="min-w-0 truncate text-white/70"
                        aria-live="polite"
                        >{{ islandSummary }}</span
                    >
                    <Button
                        type="submit"
                        form="create-patient-form"
                        class="min-h-11 shrink-0 rounded-full px-5 font-semibold lg:min-h-9"
                        :disabled="form.processing"
                        >{{
                            thenRegister ? 'Save patient' : 'Create patient'
                        }}</Button
                    >
                </div>
            </div>
        </main>
    </div>
</template>
