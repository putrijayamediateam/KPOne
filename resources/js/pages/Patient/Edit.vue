<script setup lang="ts">
import { usePage, Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Save } from '@lucide/vue';
import { computed } from 'vue';
import PatientFormFields from '@/components/patient/PatientFormFields.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { knownMinor } from '@/lib/guardian-contact';
import { phoneError, focusInvalidField } from '@/lib/patient-registration';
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
const props = defineProps<{
    patient: PatientDetail;
    guardianToday?: string;
    requirements: RegistrationRequirements;
}>();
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
    lock_version: props.patient.administrative.lockVersion,
});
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
    <PageFrame>
        <PageHeader
            title="Edit Patient Master"
            :eyebrow="patient.patientNumber"
            description="Identifiers are managed separately"
        />
        <div
            class="grid gap-4 md:grid-cols-2"
            data-testid="patient-edit-summary"
        >
            <section
                class="space-y-2 rounded-[14px] border bg-card p-5 shadow-card"
            >
                <h2 class="text-[15px] font-semibold">Identifiers</h2>
                <ul class="space-y-1 text-sm">
                    <li
                        v-for="identifier in patient.identifiers"
                        :key="identifier.id"
                        class="flex flex-wrap items-baseline gap-x-2"
                    >
                        <span class="font-medium uppercase">{{
                            identifier.type
                        }}</span>
                        <span class="tabular-nums">{{
                            identifier.displayValue
                        }}</span>
                        <span
                            v-if="!identifier.isCurrent"
                            class="text-muted-foreground"
                            >Retired</span
                        >
                    </li>
                </ul>
                <p class="text-[13px] text-muted-foreground">
                    Add or retire an IC or passport on the patient page. A
                    retired value stays reserved.
                </p>
                <Link
                    :href="
                        '/patients/' + encodeURIComponent(patient.patientNumber)
                    "
                    class="inline-flex min-h-11 items-center text-sm font-medium text-link lg:min-h-0"
                    >Open patient page</Link
                >
            </section>
            <section
                class="space-y-2 rounded-[14px] border bg-card p-5 shadow-card"
                aria-live="polite"
                data-testid="patient-edit-changes"
            >
                <h2 class="text-[15px] font-semibold">Changes</h2>
                <p v-if="!changes.length" class="text-sm text-muted-foreground">
                    No changes yet.
                </p>
                <template v-else>
                    <p class="text-sm">
                        {{ changes.length }}
                        {{ changes.length === 1 ? 'field' : 'fields' }}
                        changed, not saved yet.
                    </p>
                    <ul class="space-y-1 text-sm">
                        <li v-for="change in changes" :key="change.key">
                            <span class="font-medium">{{ change.label }}</span>
                            <span class="text-muted-foreground">
                                changed from
                            </span>
                            <span class="break-words">{{
                                change.from || 'empty'
                            }}</span>
                            <span class="text-muted-foreground"> to </span>
                            <span class="break-words">{{
                                change.to || 'empty'
                            }}</span>
                        </li>
                    </ul>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 lg:min-h-9"
                        @click="undoAll"
                        >Undo all</Button
                    >
                    <p class="text-[13px] text-muted-foreground">
                        Undo all only puts the form back as it was loaded.
                        Nothing is saved.
                    </p>
                </template>
            </section>
        </div>
        <form class="space-y-5" @submit.prevent="submit">
            <PatientFormFields
                :model="form"
                :guardian-today="guardianToday"
                :requirements="requirements"
                :errors="form.errors"
                :original-phone="patient.contact.mobilePhone ?? ''"
                :original-dob="patient.identity.dateOfBirth ?? ''"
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
            <div class="flex justify-end gap-3">
                <Button variant="outline" as-child
                    ><Link
                        :href="
                            '/patients/' +
                            encodeURIComponent(patient.patientNumber)
                        "
                        ><ArrowLeft class="size-4" /> Cancel</Link
                    ></Button
                >
                <Button type="submit" :disabled="form.processing"
                    ><Save class="size-4" /> Save changes</Button
                >
            </div>
        </form>
    </PageFrame>
</template>
