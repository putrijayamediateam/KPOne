<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    Cake,
    ChevronRight,
    House,
    IdCard,
    Mail,
    Phone,
    Plus,
    Siren,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import PatientChangeHistory from '@/components/patient/PatientChangeHistory.vue';
import type { PatientChangeHistoryData } from '@/components/patient/PatientChangeHistory.vue';
import PatientMergePanel from '@/components/patient/PatientMergePanel.vue';
import type { PatientMergePanelData } from '@/components/patient/PatientMergePanel.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { useClearErrorsOnEdit } from '@/composables/useClearErrorsOnEdit';
import { dashNric, identityAttrs } from '@/lib/identity-input';
import { identifierIssuer } from '@/lib/patient-registration';
import { formatDate } from '@/lib/presentation';
import type { PatientDetail, PatientIdentifier } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patients', href: '/patients' },
            { title: 'Patient record' },
        ],
    },
});
const props = defineProps<{
    patient: PatientDetail;
    merge?: PatientMergePanelData;
    history?: PatientChangeHistoryData | null;
    /** CL3: this branch's visits for the patient (null when the viewer may not open visits). */
    visits?: Array<{
        visitNumber: string;
        registeredAt: string;
        visitType: string;
        status: string;
        coverage: string;
    }> | null;
    mergedGuardian?: {
        full_name: string | null;
        relationship: string | null;
        phone: string | null;
        email: string | null;
        fromPatientNumber: string;
    } | null;
    /** Drawn blurred and inert behind the Register visit popup (page review, 4 Dec 2026). */
    backdrop?: boolean;
}>();
const addOpen = ref(false);
// Page review (owner, 4 Dec 2026, design B): one profile card on the left, the record's parts in tabs on the right.
const tab = ref<'visits' | 'identifiers' | 'history'>('visits');
const initials = computed(() =>
    props.patient.identity.fullName
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join(''),
);
const ageLabel = computed(() => {
    const dob = props.patient.identity.dateOfBirth;

    if (!dob) {
        return null;
    }

    const born = new Date(dob);

    if (Number.isNaN(born.getTime())) {
        return null;
    }

    const now = new Date();
    let years = now.getFullYear() - born.getFullYear();

    if (
        now.getMonth() < born.getMonth() ||
        (now.getMonth() === born.getMonth() && now.getDate() < born.getDate())
    ) {
        years -= 1;
    }

    return `${years} y`;
});
const currentIdentifier = computed(
    () => props.patient.identifiers.find((item) => item.isCurrent) ?? null,
);
const addressLine = computed(() => {
    const a = props.patient.address;
    const parts = [a.line1, a.line2, a.postcode, a.city, a.state].filter(
        Boolean,
    );

    return parts.length ? parts.join(', ') : '—';
});
const guardianLine = computed(() => {
    const g = props.patient.guardian ?? props.mergedGuardian;

    if (!g || !g.full_name) {
        return '—';
    }

    const rel = g.relationship
        ? ` (${g.relationship.replaceAll('_', ' ')})`
        : '';

    return `${g.full_name}${rel}${g.phone ? ` · ${g.phone}` : ''}`;
});
const emergencyLine = computed(() => {
    const e = props.patient.emergencyContact;

    return e
        ? `${e.name} (${e.relationship.replaceAll('_', ' ')}) · ${e.phone}`
        : '—';
});
// An empty row offers "+ Add …" to someone who may edit the patient; everyone else sees a dash.
const detailRows = computed(() => [
    // Page review (owner, 4 Dec 2026): the label follows the identifier type, so a passport is not called IC.
    {
        label: currentIdentifier.value?.type === 'passport' ? 'Passport' : 'IC',
        icon: IdCard,
        value: currentIdentifier.value?.displayValue ?? '—',
        add: 'IC or passport',
    },
    {
        label: 'Date of birth',
        icon: Cake,
        value: props.patient.identity.dateOfBirth
            ? formatDate(props.patient.identity.dateOfBirth)
            : '—',
        add: 'date of birth',
    },
    {
        label: 'Phone',
        icon: Phone,
        value: props.patient.contact.mobilePhone ?? '—',
        add: 'phone',
    },
    {
        label: 'Email',
        icon: Mail,
        value: props.patient.contact.email ?? '—',
        add: 'email',
    },
    {
        label: 'Address',
        icon: House,
        value: addressLine.value,
        add: 'address',
    },
    {
        label: 'Guardian',
        icon: Users,
        value: guardianLine.value,
        add: 'guardian',
    },
    {
        label: 'Emergency contact',
        icon: Siren,
        value: emergencyLine.value,
        add: 'contact',
    },
]);
// Redesign round 2 (owner, 9 Dec 2026, layout B): the visit count and last visit sit in the title row's island.
const visitSummary = computed(() => {
    const list = props.visits;

    if (!list) {
        return null;
    }

    const count = list.length === 1 ? '1 visit' : `${list.length} visits`;

    return list.length
        ? `${count} · last ${formatDate(list[0].registeredAt)}`
        : count;
});
const sinceLabel = computed(
    () =>
        `Patient since ${new Date(props.patient.administrative.createdAt).getFullYear()}`,
);
const profileTabs = computed(() => [
    { value: 'visits', label: 'Visits', count: props.visits?.length },
    {
        value: 'identifiers',
        label: 'Identifiers',
        count: props.patient.identifiers.length,
    },
    { value: 'history', label: 'Record history' },
]);
// The missing identifier is added on the Identifiers tab, not on the Edit page.
const addFirstIdentifier = () => {
    tab.value = 'identifiers';
    addOpen.value = true;
};
const visitTypeLabels: Record<string, string> = {
    consultation: 'Consultation',
    otc: 'Medicine only',
};
const visitStatusLabels: Record<string, string> = {
    registered: 'Registered',
    completed: 'Completed',
    cancelled: 'Cancelled',
};
const coverageLabels: Record<string, string> = {
    self_pay: 'Self-pay',
    panel: 'Panel',
};
const correcting = ref<PatientIdentifier | null>(null);
const identifierForm = useForm({
    identifier_type: 'nric' as 'nric' | 'passport',
    issuing_country_code: 'MY',
    value: '',
});
useClearErrorsOnEdit(identifierForm);
const identifierTypeOptions = [
    { value: 'nric', label: 'Malaysian IC' },
    { value: 'passport', label: 'Passport' },
] as const;
const identifierTypeLabel = (type: string) =>
    type === 'passport' ? 'Passport' : 'Malaysian IC';
const setIdentifierType = (type: 'nric' | 'passport') => {
    identifierForm.identifier_type = type;
    identifierForm.issuing_country_code = identifierIssuer(
        type,
        identifierForm.issuing_country_code,
    );
};
const cancelIdentifier = () => {
    addOpen.value = false;
    correcting.value = null;
    identifierForm.reset();
    identifierForm.clearErrors();
};
const identifierError = () =>
    identifierForm.errors.value ??
    (identifierForm.errors as Record<string, string>).identifiers;
// The Patients list needs its own permission, so the back pill shows only to someone who can open it.
const canSearchPatients = computed(() =>
    usePage().props.auth.permissions.includes('patients.search.organisation'),
);
const canRegisterVisit = computed(() =>
    usePage().props.auth.permissions.includes('visits.create.branch'),
);
const patientUrl = () =>
    '/patients/' + encodeURIComponent(props.patient.patientNumber);
const submitIdentifier = () => {
    const url = correcting.value
        ? patientUrl() + '/identifiers/' + correcting.value.id
        : patientUrl() + '/identifiers';
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            addOpen.value = false;
            correcting.value = null;
            identifierForm.reset();
        },
    };

    if (correcting.value) {
        identifierForm.patch(url, options);
    } else {
        identifierForm.post(url, options);
    }
};
const startCorrection = (identifier: PatientIdentifier) => {
    correcting.value = identifier;
    identifierForm.identifier_type = identifier.type;
    identifierForm.issuing_country_code = identifier.issuingCountryCode;
    identifierForm.value = '';
    addOpen.value = true;
};
// Retiring asks in the themed confirm dialog, not the browser's own box (DD-18).
const retireTarget = ref<PatientIdentifier | null>(null);
const retireProcessing = ref(false);
const retire = (identifier: PatientIdentifier) => {
    retireTarget.value = identifier;
};
const confirmRetire = () => {
    const identifier = retireTarget.value;

    if (!identifier || retireProcessing.value) {
        return;
    }

    router.patch(
        patientUrl() + '/identifiers/' + identifier.id + '/retire',
        {},
        {
            preserveScroll: true,
            onStart: () => {
                retireProcessing.value = true;
            },
            onFinish: () => {
                retireProcessing.value = false;
                retireTarget.value = null;
            },
        },
    );
};
const formatTime = (value: string) =>
    new Intl.DateTimeFormat('en-MY', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date(value));
</script>

<template>
    <Head v-if="!backdrop" :title="patient.patientNumber" />
    <PageFrame width="wide">
        <!-- Page review design B (owner, 4 Dec 2026): title row, then the profile card | tabs for visits, identifiers and record history. -->
        <header class="flex flex-wrap items-center gap-3">
            <BackLink
                v-if="canSearchPatients"
                href="/patients"
                label="Patients"
            />
            <!-- Round 2 B: the patient's name is the title. -->
            <h1
                class="min-w-0 truncate text-[26px] font-semibold tracking-[-0.02em] text-foreground"
            >
                {{ patient.identity.fullName }}
            </h1>
            <span
                class="font-mono text-[13px] text-muted-foreground tabular-nums"
                >{{ patient.patientNumber }}</span
            >
            <!-- Owner, 9 Dec 2026: every island is dark and sits at the right end of the first row under the title. -->
            <div
                v-if="visitSummary || patient.can.update || canRegisterVisit"
                data-testid="patient-island"
                class="ml-auto flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-3.5 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 max-sm:w-full max-sm:justify-between sm:min-h-11 dark:bg-[#2c2c2e]"
            >
                <span
                    v-if="visitSummary"
                    class="font-medium whitespace-nowrap"
                    >{{ visitSummary }}</span
                >
                <span class="flex items-center gap-1.5">
                    <Button
                        v-if="patient.can.update"
                        as-child
                        variant="secondary"
                        class="min-h-11 rounded-full bg-white px-4 text-[#1c1c1e] hover:bg-white/90 lg:min-h-9"
                        ><Link :href="patientUrl() + '/edit'"
                            >Edit details</Link
                        ></Button
                    >
                    <Button
                        v-if="canRegisterVisit"
                        as-child
                        class="min-h-11 rounded-full px-4 lg:min-h-9"
                        ><Link
                            :href="
                                '/registration/create?from=patient&patient=' +
                                encodeURIComponent(patient.patientNumber)
                            "
                            >Register visit</Link
                        ></Button
                    >
                </span>
            </div>
        </header>

        <div class="grid items-start gap-5 lg:grid-cols-[340px_minmax(0,1fr)]">
            <div class="flex min-w-0 flex-col gap-4">
                <section
                    class="rounded-[14px] bg-card px-5 pt-6 pb-2 shadow-card dark:ring-1 dark:ring-white/10"
                    data-testid="patient-identity-card"
                >
                    <div class="flex flex-col items-center text-center">
                        <span
                            class="flex size-16 items-center justify-center rounded-full bg-primary/10 text-[22px] font-semibold text-primary"
                            aria-hidden="true"
                            >{{ initials }}</span
                        >
                        <h2
                            class="mt-3 text-[20px] leading-tight font-semibold tracking-[-0.01em]"
                        >
                            {{ patient.identity.fullName }}
                        </h2>
                        <p class="mt-1 text-[13px] text-muted-foreground">
                            {{ patient.patientNumber
                            }}<template v-if="ageLabel">
                                · {{ ageLabel }}</template
                            >
                            ·
                            <span class="capitalize">{{
                                patient.identity.sex
                            }}</span
                            ><template v-if="patient.identity.nationalityCode">
                                ·
                                {{ patient.identity.nationalityCode }}</template
                            >
                        </p>
                        <p class="mt-2 text-[12px] text-muted-foreground">
                            {{ sinceLabel }}
                        </p>
                    </div>
                    <dl class="mt-5 text-[14px]">
                        <div
                            v-for="row in detailRows"
                            :key="row.label"
                            class="flex min-h-11 items-center gap-3 border-t py-2"
                        >
                            <component
                                :is="row.icon"
                                class="size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <dt class="shrink-0 text-muted-foreground">
                                {{ row.label }}
                            </dt>
                            <dd
                                class="ml-auto flex min-w-0 items-center justify-end gap-2 text-right"
                            >
                                <template
                                    v-if="
                                        row.value === '—' && patient.can.update
                                    "
                                >
                                    <button
                                        v-if="row.icon === IdCard"
                                        type="button"
                                        class="text-[13px] font-medium text-primary hover:underline"
                                        @click="addFirstIdentifier"
                                    >
                                        + Add {{ row.add }}
                                    </button>
                                    <Link
                                        v-else
                                        :href="patientUrl() + '/edit'"
                                        class="text-[13px] font-medium text-primary hover:underline"
                                        >+ Add {{ row.add }}</Link
                                    >
                                </template>
                                <span v-else class="min-w-0 break-words">{{
                                    row.value
                                }}</span>
                                <WhatsAppLink
                                    v-if="
                                        row.label === 'Phone' &&
                                        row.value !== '—'
                                    "
                                    :can-whatsapp="patient.canWhatsapp"
                                    :route-key="patient.patientNumber"
                                />
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>

            <section
                class="min-w-0 rounded-[14px] bg-card shadow-card dark:ring-1 dark:ring-white/10"
            >
                <div class="px-5 pt-4">
                    <OperationalTabs
                        v-model="tab"
                        :tabs="profileTabs"
                        label="Patient record"
                        variant="segmented"
                    />
                </div>
                <div
                    v-if="tab === 'visits'"
                    role="tabpanel"
                    aria-label="Visits"
                    data-testid="patient-visits"
                >
                    <p class="px-5 pt-4 pb-1 text-[13px] text-muted-foreground">
                        Newest first · this branch
                    </p>
                    <p
                        v-if="!visits || !visits.length"
                        class="px-5 pb-5 text-sm text-muted-foreground"
                    >
                        {{
                            visits
                                ? 'No visits recorded at this branch yet.'
                                : '—'
                        }}
                    </p>
                    <ul v-else class="px-5 pb-3">
                        <li
                            v-for="visit in visits"
                            :key="visit.visitNumber"
                            class="border-t first:border-t-0"
                        >
                            <!-- Round 2 B: the row opens the visit. -->
                            <Link
                                :href="`/visits/${visit.visitNumber}`"
                                class="group -mx-2 flex min-h-11 items-center gap-4 rounded-[10px] px-2 py-3 text-[14px] transition-colors hover:bg-muted/40"
                            >
                                <span
                                    class="w-20 shrink-0 text-[13px] text-muted-foreground tabular-nums"
                                    >{{ formatDate(visit.registeredAt) }}</span
                                >
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium">{{
                                        visitTypeLabels[visit.visitType] ??
                                        visit.visitType
                                    }}</span>
                                    <span
                                        class="text-[12.5px] text-muted-foreground"
                                        >{{ visit.visitNumber }} ·
                                        {{
                                            coverageLabels[visit.coverage] ??
                                            visit.coverage
                                        }}</span
                                    >
                                </span>
                                <StatusBadge
                                    :status="visit.status"
                                    :label="
                                        visitStatusLabels[visit.status] ??
                                        visit.status
                                    "
                                    :tone="
                                        visit.status === 'completed'
                                            ? 'success'
                                            : visit.status === 'cancelled'
                                              ? 'danger'
                                              : 'neutral'
                                    "
                                /><ChevronRight
                                    aria-hidden="true"
                                    class="size-4 shrink-0 text-muted-foreground/60 transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                        </li>
                    </ul>
                </div>
                <div
                    v-else-if="tab === 'identifiers'"
                    role="tabpanel"
                    aria-label="Identifiers"
                >
                    <div
                        class="flex items-center justify-between gap-4 border-b px-5 py-3"
                    >
                        <p class="text-[13px] text-muted-foreground">
                            Retired values remain reserved and are never
                            overwritten.
                        </p>
                        <Button
                            v-if="patient.can.update"
                            size="sm"
                            variant="outline"
                            class="shrink-0"
                            @click="addOpen = !addOpen"
                            ><Plus class="size-4" />
                            {{
                                patient.identifiers.length
                                    ? 'Add identifier'
                                    : 'Add first identifier'
                            }}</Button
                        >
                    </div>
                    <!-- Page review (owner, 4 Dec 2026): the same labelled type chips as New patient, and a Cancel. -->
                    <form
                        v-if="addOpen"
                        class="grid gap-3 border-b bg-card-quiet p-5 md:grid-cols-[auto_110px_1fr] md:items-start"
                        @submit.prevent="submitIdentifier"
                    >
                        <div class="grid content-start gap-2">
                            <span
                                id="identifier-type-label"
                                class="text-sm font-medium"
                                >Identification type</span
                            >
                            <div
                                role="radiogroup"
                                aria-labelledby="identifier-type-label"
                                class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                            >
                                <SlidingPill />
                                <button
                                    v-for="option in identifierTypeOptions"
                                    :key="option.value"
                                    type="button"
                                    role="radio"
                                    :aria-checked="
                                        identifierForm.identifier_type ===
                                        option.value
                                    "
                                    :disabled="!!correcting"
                                    :class="
                                        identifierForm.identifier_type ===
                                        option.value
                                            ? 'font-semibold text-foreground'
                                            : ''
                                    "
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 lg:min-h-8"
                                    @click="setIdentifierType(option.value)"
                                >
                                    {{ option.label }}
                                </button>
                            </div>
                        </div>
                        <label class="grid content-start gap-2"
                            ><span class="text-sm font-medium"
                                >Issuing country</span
                            >
                            <input
                                v-model="identifierForm.issuing_country_code"
                                :disabled="
                                    identifierForm.identifier_type === 'nric'
                                "
                                maxlength="2"
                                aria-label="Issuing country"
                                class="h-10 w-full min-w-0 rounded-md border bg-background px-3 text-sm uppercase disabled:opacity-60"
                            />
                        </label>
                        <label class="grid content-start gap-2"
                            ><span class="text-sm font-medium">{{
                                correcting
                                    ? 'Corrected IC / Passport number'
                                    : 'IC / Passport number'
                            }}</span>
                            <input
                                v-model="identifierForm.value"
                                v-bind="
                                    identityAttrs(
                                        identifierForm.identifier_type,
                                    )
                                "
                                autocomplete="off"
                                @blur="
                                    identifierForm.identifier_type === 'nric' &&
                                    (identifierForm.value = dashNric(
                                        identifierForm.value,
                                    ))
                                "
                                :aria-invalid="!!identifierError()"
                                aria-describedby="identifier-error"
                                class="h-10 w-full min-w-0 rounded-md border bg-background px-3 text-sm"
                            />
                            <InputError
                                id="identifier-error"
                                :message="identifierError()"
                            />
                        </label>
                        <div class="flex justify-end gap-2 md:col-span-3">
                            <Button
                                type="button"
                                variant="outline"
                                @click="cancelIdentifier"
                                >Cancel</Button
                            >
                            <Button
                                type="submit"
                                :disabled="identifierForm.processing"
                                >{{ correcting ? 'Replace' : 'Add' }}</Button
                            >
                        </div>
                    </form>
                    <div class="divide-y">
                        <div
                            v-for="identifier in patient.identifiers"
                            :key="identifier.id"
                            class="flex flex-col justify-between gap-3 px-5 py-4 md:flex-row md:items-center"
                        >
                            <div>
                                <div
                                    class="flex items-center gap-2 font-medium"
                                >
                                    <BadgeCheck
                                        v-if="identifier.isCurrent"
                                        class="size-4 text-success"
                                    />{{ identifierTypeLabel(identifier.type) }}
                                    ·
                                    {{ identifier.displayValue }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ identifier.issuingCountryCode }} ·
                                    {{
                                        identifier.isCurrent
                                            ? 'Current'
                                            : 'Retired ' +
                                              formatTime(identifier.retiredAt!)
                                    }}
                                </div>
                            </div>
                            <div
                                v-if="
                                    patient.can.manageIdentifiers &&
                                    identifier.isCurrent
                                "
                                class="flex gap-2"
                            >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="startCorrection(identifier)"
                                    >Correct</Button
                                ><Button
                                    size="sm"
                                    variant="outline"
                                    @click="retire(identifier)"
                                    >Retire</Button
                                >
                            </div>
                        </div>
                        <div
                            v-if="!patient.identifiers.length"
                            class="p-8 text-center text-sm text-muted-foreground"
                        >
                            No identifier history recorded.
                        </div>
                    </div>
                </div>
                <div
                    v-else
                    role="tabpanel"
                    aria-label="Record history"
                    class="space-y-4 p-5"
                >
                    <div class="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <span class="text-muted-foreground">Created</span>
                            <div>
                                {{
                                    formatTime(patient.administrative.createdAt)
                                }}
                            </div>
                        </div>
                        <div>
                            <span class="text-muted-foreground"
                                >Last updated</span
                            >
                            <div>
                                {{
                                    formatTime(patient.administrative.updatedAt)
                                }}
                            </div>
                        </div>
                    </div>
                    <PatientChangeHistory v-if="history" :history="history" />
                    <PatientMergePanel
                        v-if="merge"
                        :patient-number="patient.patientNumber"
                        :merge="merge"
                    />
                </div>
            </section>
        </div>

        <section
            v-if="patient.guardian"
            class="space-y-2 rounded-[14px] border bg-card p-5 shadow-card"
        >
            <h2 class="font-semibold">Guardian contact</h2>
            <p class="break-words">
                {{ patient.guardian.full_name }} ·
                {{ patient.guardian.relationship.replaceAll('_', ' ') }}
            </p>
            <p class="break-words">{{ patient.guardian.phone }}</p>
            <p v-if="patient.guardian.email" class="break-words">
                {{ patient.guardian.email }}
            </p>
            <p class="text-sm text-muted-foreground">
                This guardian number is not used by WhatsApp or patient search.
            </p>
        </section>
        <section
            v-else-if="mergedGuardian"
            class="space-y-2 rounded-[14px] border bg-card p-5 shadow-card"
            data-test="merged-guardian"
        >
            <h2 class="font-semibold">Guardian contact</h2>
            <p class="text-xs text-muted-foreground">
                From merged record
                <span class="font-mono">{{
                    mergedGuardian.fromPatientNumber
                }}</span
                >. Read-only.
            </p>
            <p class="break-words">
                {{ mergedGuardian.full_name }}
                <template v-if="mergedGuardian.relationship">
                    ·
                    {{ mergedGuardian.relationship.replaceAll('_', ' ') }}
                </template>
            </p>
            <p v-if="mergedGuardian.phone" class="break-words">
                {{ mergedGuardian.phone }}
            </p>
            <p v-if="mergedGuardian.email" class="break-words">
                {{ mergedGuardian.email }}
            </p>
            <p class="text-sm text-muted-foreground">
                This guardian number is not used by WhatsApp or patient search.
                To keep this contact on this record, use Edit patient and save
                the guardian details.
            </p>
        </section>

        <OperationalConfirmDialog
            :open="retireTarget !== null"
            title="Retire this identifier?"
            description="The value remains permanently reserved in Patient Master history."
            confirm-label="Retire identifier"
            processing-label="Retiring…"
            :processing="retireProcessing"
            destructive
            @update:open="
                (open) => {
                    if (!open) retireTarget = null;
                }
            "
            @confirm="confirmRetire"
        />
    </PageFrame>
</template>
