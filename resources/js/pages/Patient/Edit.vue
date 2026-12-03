<script setup lang="ts">
import { usePage, Head, Link, router, useForm } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PatientFormFields from '@/components/patient/PatientFormFields.vue';
import { Button } from '@/components/ui/button';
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
const showInfo = ref(true);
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
    <!-- Clean Look port (demo PatientEdit): a dialog-style card, the form on the left, changes and identifiers beside it. -->
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        role="dialog"
        aria-modal="true"
        aria-labelledby="edit-patient-title"
        class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-72px)] w-[min(920px,calc(100%-32px))] flex-col gap-4 overflow-y-auto rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-6 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4"
    >
        <header class="flex flex-wrap items-start gap-3">
            <div class="flex min-w-0 flex-[1_1_14rem] flex-col gap-1">
                <h1
                    id="edit-patient-title"
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Edit patient
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    Front desk · {{ patient.identity.fullName }}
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
                    :href="patientPageUrl"
                    aria-label="Close"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                    ><X class="size-4"
                /></Link>
            </div>
        </header>
        <div class="flex flex-wrap items-start gap-4">
            <div class="min-w-0 flex-[999_1_480px]">
                <h2 class="text-[17px] font-semibold">Edit Patient Master</h2>
                <p class="mb-3 text-[13px] text-muted-foreground">
                    {{ patient.patientNumber }} · Identifiers are managed
                    separately
                </p>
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
                    <div
                        class="sticky bottom-0 z-10 flex justify-end gap-3 bg-card/95 py-2"
                    >
                        <Button
                            variant="ghost"
                            size="lg"
                            as-child
                            class="rounded-full bg-muted hover:bg-muted/70"
                            ><Link :href="patientPageUrl">Cancel</Link></Button
                        >
                        <Button
                            type="submit"
                            size="lg"
                            class="rounded-full"
                            :disabled="form.processing"
                            >Save changes</Button
                        >
                    </div>
                </form>
            </div>
            <aside
                v-if="showInfo"
                aria-label="Helpful information"
                class="flex w-full min-w-0 flex-[1_1_260px] flex-col gap-3 lg:max-w-[300px]"
                data-testid="patient-edit-summary"
            >
                <section
                    class="space-y-2 rounded-[14px] border bg-card p-5 shadow-card"
                    aria-live="polite"
                    data-testid="patient-edit-changes"
                >
                    <h2 class="text-[15px] font-semibold">Changes</h2>
                    <p
                        v-if="!changes.length"
                        class="text-sm text-muted-foreground"
                    >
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
                                <span class="font-medium">{{
                                    change.label
                                }}</span>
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
                            '/patients/' +
                            encodeURIComponent(patient.patientNumber)
                        "
                        class="inline-flex min-h-11 items-center text-sm font-medium text-link lg:min-h-0"
                        >Open patient page</Link
                    >
                </section>
                <section
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">About this page</h2>
                    <p class="mt-1 text-[13px] text-muted-foreground">
                        Changes the Patient Master details of one patient.
                        Identifiers are managed separately.
                    </p>
                </section>
            </aside>
        </div>
    </main>
</template>
