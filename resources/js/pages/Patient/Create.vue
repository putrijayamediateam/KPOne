<script setup lang="ts">
import { usePage, Head, Link, router, useForm } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PatientFormFields from '@/components/patient/PatientFormFields.vue';
import { Button } from '@/components/ui/button';
import { OperationalSelect } from '@/components/ui/select';
import { knownMinor } from '@/lib/guardian-contact';
import {
    phoneError,
    identityError,
    identifierIssuer,
    focusInvalidField,
} from '@/lib/patient-registration';
import type { PatientFormValues } from '@/types';
import type { RegistrationRequirements } from '@/types/registration-settings';
const props = defineProps<{
    requirements: RegistrationRequirements;
    guardianToday?: string;
}>();

const showInfo = ref(true);
const requiredRows = computed(() => {
    const r = props.requirements;
    const opt = (on: boolean) => ({
        required: on,
        note: on ? 'Required' : 'Optional',
    });

    return [
        { label: 'Name', required: true, note: 'Required' },
        {
            label: "Phone (guardian's for a child)",
            required: true,
            note: 'Required',
        },
        { label: 'NRIC / Passport', required: true, note: 'Required' },
        { label: 'Date of birth', ...opt(r.requireDateOfBirth) },
        { label: 'Nationality', ...opt(r.requireNationality) },
        { label: 'Email', ...opt(r.requireEmail) },
        { label: 'Address', ...opt(r.requireAddress) },
    ];
});
// Dialog behaviour: Escape closes back to the Patient directory.
const closeOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
        router.visit('/patients');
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
const identityTypeOptions = [
    { value: 'nric', label: 'Malaysian IC' },
    { value: 'passport', label: 'Passport' },
];
const form = useForm<
    PatientFormValues & {
        identifiers: IdentifierInput[];
        duplicate_override: boolean;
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
    identifiers: [
        { identifier_type: 'nric', issuing_country_code: 'MY', value: '' },
    ],
    duplicate_override: false,
});
const errorFor = (key: string) => (form.errors as Record<string, string>)[key];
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

    if (missingName || phone || identifier) {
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
    <!-- Clean Look port (demo PatientCreate): a dialog-style card with the form and a helpful-info column. -->
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        role="dialog"
        aria-modal="true"
        aria-labelledby="create-patient-title"
        class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-72px)] w-[min(920px,calc(100%-32px))] flex-col gap-4 overflow-y-auto rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-6 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4"
    >
        <header class="flex flex-wrap items-start gap-3">
            <div class="flex min-w-0 flex-[1_1_14rem] flex-col gap-1">
                <h1
                    id="create-patient-title"
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Create patient
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    Front desk · Add a patient to the clinic's patient list.
                    This does not register a visit.
                </p>
            </div>
            <div class="ml-auto flex items-center gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    class="rounded-full bg-muted hover:bg-muted/70"
                    :aria-expanded="showInfo ? 'true' : 'false'"
                    @click="showInfo = !showInfo"
                    >{{
                        showInfo ? 'Hide helpful info' : 'Show helpful info'
                    }}</Button
                >
                <Link
                    href="/patients"
                    aria-label="Close"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                    ><X class="size-4"
                /></Link>
            </div>
        </header>
        <div class="flex flex-wrap items-start gap-4">
            <form
                class="min-w-0 flex-[999_1_480px] space-y-4"
                novalidate
                @submit.prevent="submit"
            >
                <PatientFormFields
                    :model="form"
                    :guardian-today="guardianToday"
                    :requirements="requirements"
                    :errors="form.errors"
                    new-patient
                />
                <section class="rounded-lg border bg-card">
                    <div
                        class="flex items-start justify-between gap-4 border-b px-5 py-4"
                    >
                        <div>
                            <h2 class="font-semibold">Identifiers</h2>
                            <p class="text-sm text-muted-foreground">
                                Required Malaysian IC or Passport. Values remain
                                reserved if later retired.
                            </p>
                        </div>
                    </div>
                    <div class="space-y-3 p-5">
                        <div
                            v-if="!form.identifiers.length"
                            class="text-sm text-muted-foreground"
                        >
                            No identifier supplied.
                        </div>
                        <div
                            v-for="(identifier, index) in form.identifiers"
                            :key="index"
                            class="grid grid-cols-1 gap-3 rounded-md border p-4 md:grid-cols-3"
                        >
                            <div class="grid gap-2">
                                <span
                                    :id="
                                        'patient-identifier-type-label-' + index
                                    "
                                    class="text-sm font-medium"
                                    >Identification type *</span
                                >
                                <OperationalSelect
                                    :id="'patient-identifier-type-' + index"
                                    :model-value="identifier.identifier_type"
                                    label="Identification type"
                                    :labelledby="
                                        'patient-identifier-type-label-' + index
                                    "
                                    :options="identityTypeOptions"
                                    trigger-class="h-10"
                                    @update:model-value="
                                        updateIdentifierType(identifier, $event)
                                    "
                                />
                            </div>
                            <label class="grid gap-2"
                                ><span class="text-sm font-medium"
                                    >Issuing country *</span
                                >
                                <input
                                    v-model="identifier.issuing_country_code"
                                    aria-label="Passport issuing country"
                                    maxlength="2"
                                    :disabled="
                                        identifier.identifier_type === 'nric'
                                    "
                                    class="h-10 w-full min-w-0 rounded-md border bg-background px-3 text-sm uppercase"
                                />
                            </label>
                            <label class="grid gap-2"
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
                                    placeholder="Identifier value"
                                />
                            </label>
                            <InputError
                                :id="'identity-error-' + index"
                                class="md:col-span-3"
                                :message="
                                    errorFor(
                                        'identifiers.' + index + '.value',
                                    ) ||
                                    errorFor(
                                        'identifiers.' +
                                            index +
                                            '.issuing_country_code',
                                    ) ||
                                    errorFor('identifiers')
                                "
                            />
                        </div>
                    </div>
                </section>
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
                        {{ form.errors.duplicate_override }} Confirm only after
                        reviewing the Patient Directory.</span
                    >
                </label>
                <div
                    class="sticky bottom-0 z-10 flex justify-end gap-3 bg-card/95 py-2"
                >
                    <Button
                        variant="ghost"
                        size="lg"
                        as-child
                        class="rounded-full bg-muted hover:bg-muted/70"
                        ><Link href="/patients">Cancel</Link></Button
                    >
                    <Button
                        type="submit"
                        size="lg"
                        class="rounded-full"
                        :disabled="form.processing"
                        >Create patient</Button
                    >
                </div>
            </form>
            <aside
                v-if="showInfo"
                aria-label="Helpful information"
                class="flex w-full min-w-0 flex-[1_1_260px] flex-col gap-3 lg:max-w-[300px]"
            >
                <section
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">
                        Required by Registration settings
                    </h2>
                    <ul class="mt-2 text-[13.5px]">
                        <li
                            v-for="row in requiredRows"
                            :key="row.label"
                            class="flex min-h-10 items-center justify-between gap-3 border-t first:border-t-0"
                        >
                            <span>{{ row.label }}</span>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-[12px] font-medium"
                                :class="
                                    row.required
                                        ? 'bg-destructive/10 text-destructive'
                                        : 'bg-muted text-muted-foreground'
                                "
                                >{{ row.note }}</span
                            >
                        </li>
                    </ul>
                </section>
                <section
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">Quicker way</h2>
                    <p class="mt-1 text-[13px] text-muted-foreground">
                        At the counter, "Register visit" and its Find patient
                        step find or create the patient and the visit together.
                    </p>
                    <Link
                        href="/registration/create"
                        class="mt-2 inline-flex min-h-9 items-center text-[13.5px] font-medium text-link hover:underline"
                        >Register visit ›</Link
                    >
                </section>
            </aside>
        </div>
    </main>
</template>
