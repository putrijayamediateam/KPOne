<script setup lang="ts">
import { usePage, Head, Link, router, useForm } from '@inertiajs/vue3';
import { House, IdCard, Phone, Siren, X } from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import PatientFormFields from '@/components/patient/PatientFormFields.vue';
import { Button } from '@/components/ui/button';
import { useClearErrorsOnEdit } from '@/composables/useClearErrorsOnEdit';
import { knownMinor } from '@/lib/guardian-contact';
import { phoneError, focusInvalidField } from '@/lib/patient-registration';
import type PatientProfilePage from '@/pages/Patient/Show.vue';
import type { PatientDetail, PatientFormValues } from '@/types';
import type { RegistrationRequirements } from '@/types/registration-settings';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patients', href: '/patients' },
            { title: 'Edit' },
        ],
    },
});
// Lazy: a page imported statically by another page loses its own Vite manifest entry, so a full load of it fails.
const PatientProfile = defineAsyncComponent(
    () => import('@/pages/Patient/Show.vue'),
);
const props = defineProps<{
    patient: PatientDetail;
    guardianToday?: string;
    requirements: RegistrationRequirements;
    /** The patient's profile behind the dialog (deferred; drawn blurred and inert), as in the demo. */
    profile?: InstanceType<typeof PatientProfilePage>['$props'] | null;
}>();
const identifierTypeLabel = (type: string) =>
    type === 'passport' ? 'Passport' : 'IC';
const initials = props.patient.identity.fullName
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((word) => word[0]?.toUpperCase())
    .join('');
const currentIdentifier = props.patient.identifiers.find(
    (identifier) => identifier.isCurrent,
);
// Page review (owner, 4 Dec 2026, design A): one section of the form at a time, picked from a menu on the left.
type Section = 'identity' | 'contact' | 'emergency' | 'address';
const sections: {
    key: Section;
    label: string;
    icon: typeof IdCard;
    owns: RegExp;
}[] = [
    {
        key: 'identity',
        label: 'Identity',
        icon: IdCard,
        owns: /^(full_name|date_of_birth|sex|nationality_code|guardian|adult_confirm)/,
    },
    {
        key: 'contact',
        label: 'Contact',
        icon: Phone,
        owns: /^(mobile_phone|phone_country|email)/,
    },
    {
        key: 'emergency',
        label: 'Emergency',
        icon: Siren,
        owns: /^emergency_contact_/,
    },
    {
        key: 'address',
        label: 'Address',
        icon: House,
        owns: /^(address_line_|postcode|city|state|country_code)/,
    },
];
const activeSection = ref<Section>('identity');
const sectionOf = (key: string) =>
    sections.find((section) => section.owns.test(key))?.key;
const patientPageUrl =
    '/patients/' + encodeURIComponent(props.patient.patientNumber);
// Dialog behaviour: Escape closes back to the patient page.
const closeOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
        router.visit(patientPageUrl);
    }
};
onMounted(() => window.addEventListener('keydown', closeOnEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', closeOnEscape));
const form = useForm<PatientFormValues & { lock_version: number }>({
    adult_confirmed: false,
    adult_confirmation_key: crypto.randomUUID(),
    guardian: props.patient.guardian
        ? { ...props.patient.guardian, retry_key: crypto.randomUUID() }
        : null,
    expected_branch_id: (
        usePage().props.branchContext as { active?: { id: number } } | undefined
    )?.active?.id,
    full_name: props.patient.identity.fullName,
    date_of_birth: props.patient.identity.dateOfBirth ?? '',
    sex: props.patient.identity.sex,
    nationality_code: props.patient.identity.nationalityCode ?? '',
    mobile_phone: props.patient.contact.mobilePhone ?? '',
    phone_country: 'MY',
    email: props.patient.contact.email ?? '',
    address_line_1: props.patient.address.line1 ?? '',
    address_line_2: props.patient.address.line2 ?? '',
    postcode: props.patient.address.postcode ?? '',
    city: props.patient.address.city ?? '',
    state: props.patient.address.state ?? '',
    country_code: props.patient.address.countryCode ?? '',
    emergency_contact_name: props.patient.emergencyContact?.name ?? '',
    emergency_contact_relationship:
        props.patient.emergencyContact?.relationship ?? '',
    emergency_contact_phone: props.patient.emergencyContact?.phone ?? '',
    emergency_contact_phone_country: 'MY',
    lock_version: props.patient.administrative.lockVersion,
});
useClearErrorsOnEdit(form);
// CL3: the demo's Changes card, worked out in the browser by comparing the form with the values the page loaded.
const fieldLabels: Record<string, string> = {
    full_name: 'Full name',
    date_of_birth: 'Date of birth',
    sex: 'Gender',
    nationality_code: 'Nationality country code',
    mobile_phone: 'Phone',
    email: 'Email',
    address_line_1: 'Address line 1',
    address_line_2: 'Address line 2',
    postcode: 'Postcode',
    city: 'City',
    state: 'State',
    country_code: 'Country code',
    emergency_contact_name: 'Emergency contact name',
    emergency_contact_relationship: 'Emergency contact relation',
    emergency_contact_phone: 'Emergency contact phone',
};
const loaded: Record<string, string> = {
    full_name: props.patient.identity.fullName,
    date_of_birth: props.patient.identity.dateOfBirth ?? '',
    sex: props.patient.identity.sex,
    nationality_code: props.patient.identity.nationalityCode ?? '',
    mobile_phone: props.patient.contact.mobilePhone ?? '',
    email: props.patient.contact.email ?? '',
    address_line_1: props.patient.address.line1 ?? '',
    address_line_2: props.patient.address.line2 ?? '',
    postcode: props.patient.address.postcode ?? '',
    city: props.patient.address.city ?? '',
    state: props.patient.address.state ?? '',
    country_code: props.patient.address.countryCode ?? '',
    emergency_contact_name: props.patient.emergencyContact?.name ?? '',
    emergency_contact_relationship:
        props.patient.emergencyContact?.relationship ?? '',
    emergency_contact_phone: props.patient.emergencyContact?.phone ?? '',
};
const changes = computed(() =>
    Object.keys(fieldLabels)
        .map((key) => ({
            key,
            label: fieldLabels[key],
            from: loaded[key],
            to: String((form as unknown as Record<string, unknown>)[key] ?? ''),
        }))
        .filter((change) => change.to !== change.from),
);
const changedSections = computed(
    () => new Set(changes.value.map((change) => sectionOf(change.key))),
);
const sectionsWithErrors = computed(
    () => new Set(Object.keys(form.errors).map(sectionOf)),
);
// A field message can sit in a section that is not open: open the first such section. focusInvalidField waits a
// frame, so the section is drawn before it looks for the field.
watch(sectionsWithErrors, (withErrors) => {
    const first = sections.find((section) => withErrors.has(section.key));

    if (first) {
        activeSection.value = first.key;
    }
});
// Undo all only puts the form back to the values the page loaded; it sends nothing and saves nothing.
const undoAll = () => {
    form.reset();
    form.clearErrors();
};
const submit = () => {
    form.clearErrors();

    if (form.mobile_phone !== (props.patient.contact.mobilePhone ?? '')) {
        const error = phoneError(
            form.mobile_phone,
            form.phone_country,
            !knownMinor(form.date_of_birth, props.guardianToday),
        );

        if (error) {
            form.setError('mobile_phone', error);

            return focusInvalidField();
        }
    }

    form.transform((data) => {
        const { adult_confirmation_key, adult_confirmed, ...rest } = data;

        return !data.date_of_birth && !!props.patient.identity.dateOfBirth
            ? { ...rest, adult_confirmation_key, adult_confirmed }
            : rest;
    });

    form.patch('/patients/' + encodeURIComponent(props.patient.patientNumber), {
        preserveState: true,
        onError: focusInvalidField,
    });
};
</script>

<template>
    <Head :title="'Edit ' + patient.patientNumber" />
    <!-- Clean Look port (demo PatientEdit) over the blurred patient profile. Page review (owner, 4 Dec 2026, design A):
         a section menu on the left, one section of the form at a time, changed fields marked with their old value, and
         the unsaved changes counted beside Cancel and Save in the footer. -->
    <div
        v-if="profile"
        aria-hidden="true"
        inert
        class="pointer-events-none fixed inset-0 overflow-hidden blur-[2px] select-none"
    >
        <PatientProfile v-bind="profile" backdrop />
    </div>
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-patient-title"
        class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-80px)] w-[min(920px,calc(100%-32px))] flex-col gap-4 overflow-hidden rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-6 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4"
    >
        <header class="flex shrink-0 items-center gap-3">
            <span
                class="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[16px] font-semibold text-primary"
                aria-hidden="true"
                >{{ initials }}</span
            >
            <div class="flex min-w-0 flex-1 flex-col">
                <h1
                    id="edit-patient-title"
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Edit patient
                </h1>
                <p class="truncate text-[13px] text-muted-foreground">
                    {{ patient.identity.fullName }} ·
                    <span class="tabular-nums">{{
                        patient.patientNumber
                    }}</span>
                </p>
            </div>
            <Link
                :href="patientPageUrl"
                aria-label="Close"
                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                ><X class="size-4"
            /></Link>
        </header>
        <div
            class="-m-1 grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)] items-start gap-5 overflow-y-auto p-1 md:min-h-[420px] md:grid-cols-[190px_minmax(0,1fr)]"
        >
            <nav
                aria-label="Patient details sections"
                class="flex min-w-0 flex-col gap-3 md:sticky md:top-0"
            >
                <ul
                    class="grid grid-cols-2 gap-1 md:flex md:flex-col"
                    data-testid="patient-edit-sections"
                >
                    <li v-for="section in sections" :key="section.key">
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center gap-2.5 rounded-[10px] px-3 text-left text-[14px] whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:min-h-10"
                            :class="
                                activeSection === section.key
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : 'font-medium text-foreground hover:bg-muted'
                            "
                            :aria-current="
                                activeSection === section.key
                                    ? 'true'
                                    : undefined
                            "
                            @click="activeSection = section.key"
                        >
                            <component
                                :is="section.icon"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span class="flex-1">{{ section.label }}</span>
                            <span
                                v-if="sectionsWithErrors.has(section.key)"
                                class="size-2 rounded-full bg-destructive"
                                ><span class="sr-only">
                                    has a problem</span
                                ></span
                            >
                            <span
                                v-else-if="changedSections.has(section.key)"
                                class="size-2 rounded-full bg-primary"
                                ><span class="sr-only">
                                    changed, not saved</span
                                ></span
                            >
                        </button>
                    </li>
                </ul>
                <div
                    class="hidden rounded-[12px] border bg-card-quiet px-3 py-2.5 text-[12.5px] md:block"
                    data-testid="patient-edit-identifier"
                >
                    <p
                        v-if="currentIdentifier"
                        class="font-medium text-foreground"
                    >
                        {{ identifierTypeLabel(currentIdentifier.type) }}
                        <span class="tabular-nums">{{
                            currentIdentifier.displayValue
                        }}</span>
                    </p>
                    <p v-else class="font-medium text-foreground">
                        No IC or passport yet
                    </p>
                    <Link
                        :href="patientPageUrl"
                        class="mt-0.5 inline-flex text-link hover:underline"
                        >{{
                            currentIdentifier
                                ? 'Change on the profile ›'
                                : 'Add on the profile ›'
                        }}</Link
                    >
                </div>
            </nav>
            <form
                id="edit-patient-form"
                class="min-w-0 space-y-5"
                @submit.prevent="submit"
            >
                <!-- Round 2 B: the same filled fields and Gender pills as New patient. -->
                <PatientFormFields
                    look="register"
                    :model="form"
                    :section="activeSection"
                    :guardian-today="guardianToday"
                    :requirements="requirements"
                    :errors="form.errors"
                    :original-phone="patient.contact.mobilePhone ?? ''"
                    :original-dob="patient.identity.dateOfBirth ?? ''"
                    :original-emergency-name="
                        patient.emergencyContact?.name ?? ''
                    "
                    :original-values="loaded"
                    :can-whatsapp="patient.canWhatsapp"
                    :patient-number="patient.patientNumber"
                    :changed-keys="changes.map((change) => change.key)"
                />
                <div
                    v-if="form.errors.lock_version"
                    class="rounded-md border border-warning/25 bg-warning/10 p-4 text-sm text-warning-strong"
                >
                    {{ form.errors.lock_version }}
                </div>
            </form>
        </div>
        <footer
            class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t pt-4"
        >
            <Button
                variant="ghost"
                size="lg"
                as-child
                class="rounded-full bg-muted hover:bg-muted/70"
                ><Link :href="patientPageUrl">Cancel</Link></Button
            >
            <!-- Round 2 B: the change count, Undo all and Save changes in the dark island, as on Edit visit. -->
            <div
                data-testid="patient-edit-island"
                class="flex max-w-full items-center gap-3 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-4 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 max-sm:w-full max-sm:justify-between dark:bg-[#2c2c2e]"
            >
                <p
                    class="text-[13px]"
                    aria-live="polite"
                    data-testid="patient-edit-changes"
                >
                    <template v-if="changes.length">
                        <span class="font-medium"
                            >{{ changes.length }}
                            {{ changes.length === 1 ? 'change' : 'changes' }}
                            not saved</span
                        >
                        ·
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center font-medium text-[#64b5ff] hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-0"
                            @click="undoAll"
                        >
                            Undo all
                        </button>
                    </template>
                    <span v-else class="text-white/60">No changes yet</span>
                </p>
                <Button
                    type="submit"
                    form="edit-patient-form"
                    class="min-h-11 shrink-0 rounded-full px-5 lg:min-h-9"
                    :disabled="form.processing"
                    >Save changes</Button
                >
            </div>
        </footer>
    </main>
</template>
