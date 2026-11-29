<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, Plus } from '@lucide/vue';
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
import { StatusBadge } from '@/components/ui/status';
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
}>();
const addOpen = ref(false);
const showSide = ref(true);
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
const detailRows = computed(() => [
    { label: 'IC', value: currentIdentifier.value?.displayValue ?? '—' },
    {
        label: 'Date of birth',
        value: props.patient.identity.dateOfBirth
            ? formatDate(props.patient.identity.dateOfBirth)
            : 'Not recorded',
    },
    { label: 'Phone', value: props.patient.contact.mobilePhone ?? '—' },
    { label: 'Email', value: props.patient.contact.email ?? '—' },
    { label: 'Address', value: addressLine.value },
    { label: 'Guardian', value: guardianLine.value },
]);
const statTiles = computed(() => {
    const list = props.visits ?? null;

    return [
        { value: list ? String(list.length) : '—', note: 'visits' },
        {
            value: list?.length ? formatDate(list[0].registeredAt) : '—',
            note: 'last visit',
        },
        {
            value: `Since ${new Date(props.patient.administrative.createdAt).getFullYear()}`,
            note: 'patient',
        },
        { value: '—', note: 'branches used' },
    ];
});
// Demo side cards whose data KPOne does not hold on this page render empty rather than disappear.
const sideCards = [
    { title: 'Still to collect', body: '—' },
    { title: 'Panel', body: '—' },
    { title: 'Problems the doctor noted', body: '—' },
    {
        title: 'About this page',
        body: "One patient's record: details, visits newest first and the latest change.",
    },
];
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
    <Head :title="patient.patientNumber" />
    <PageFrame width="wide">
        <BackLink v-if="canSearchPatients" href="/patients" label="Patients" />
        <!-- Clean Look port (demo Patient): title row, then identity card and details | stats and visits | side cards. -->
        <header class="flex flex-wrap items-center gap-3">
            <h1
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground"
            >
                Patient
            </h1>
            <span class="text-[13px] text-muted-foreground"
                >Patients · {{ patient.identity.fullName }} ·
                {{ patient.patientNumber }}</span
            >
            <div class="ml-auto flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    class="rounded-full bg-muted text-foreground hover:bg-muted/70"
                    :aria-expanded="showSide ? 'true' : 'false'"
                    @click="showSide = !showSide"
                    >{{
                        showSide ? 'Hide helpful info' : 'Show helpful info'
                    }}</Button
                >
                <Button
                    v-if="patient.can.update"
                    variant="outline"
                    as-child
                    class="rounded-full"
                    ><Link :href="patientUrl() + '/edit'"
                        >Edit details</Link
                    ></Button
                >
                <Button v-if="canRegisterVisit" as-child class="rounded-full"
                    ><Link href="/registration/create"
                        >Register visit</Link
                    ></Button
                >
            </div>
        </header>

        <div class="flex flex-wrap items-start gap-5">
            <div class="flex w-full flex-col gap-4 lg:w-[300px] lg:shrink-0">
                <section
                    class="rounded-[20px] bg-gradient-to-br from-[#0a84ff] to-[#0050c8] p-5 text-white"
                    data-testid="patient-identity-card"
                >
                    <span
                        class="flex size-14 items-center justify-center rounded-full bg-white text-[20px] font-semibold text-[#0050c8]"
                        aria-hidden="true"
                        >{{ initials }}</span
                    >
                    <h2
                        class="mt-4 text-[22px] leading-tight font-semibold tracking-[-0.01em]"
                    >
                        {{ patient.identity.fullName }}
                    </h2>
                    <p class="mt-1 text-[13px] text-white/90">
                        {{ patient.patientNumber
                        }}<template v-if="ageLabel"> · {{ ageLabel }}</template>
                        ·
                        <span class="capitalize">{{
                            patient.identity.sex
                        }}</span
                        ><template v-if="patient.identity.nationalityCode">
                            · {{ patient.identity.nationalityCode }}</template
                        >
                    </p>
                </section>
                <section
                    class="rounded-[14px] border bg-card px-5 py-2 shadow-card"
                >
                    <dl class="text-[14px]">
                        <div
                            v-for="row in detailRows"
                            :key="row.label"
                            class="flex min-h-11 items-center justify-between gap-4 border-t first:border-t-0"
                        >
                            <dt class="text-muted-foreground">
                                {{ row.label }}
                            </dt>
                            <dd
                                class="flex min-w-0 items-center gap-2 text-right"
                            >
                                <span class="break-words">{{ row.value }}</span>
                                <WhatsAppLink
                                    v-if="row.label === 'Phone'"
                                    :can-whatsapp="patient.canWhatsapp"
                                    :route-key="patient.patientNumber"
                                />
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>

            <div class="flex min-w-0 flex-[999_1_420px] flex-col gap-4">
                <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div
                        v-for="tile in statTiles"
                        :key="tile.note"
                        class="flex min-w-0 flex-wrap items-baseline gap-x-2 rounded-[14px] border bg-card px-4 py-3 shadow-card"
                    >
                        <span
                            class="text-[20px] font-semibold whitespace-nowrap tabular-nums"
                            >{{ tile.value }}</span
                        >
                        <span class="text-[13px] text-muted-foreground">{{
                            tile.note
                        }}</span>
                    </div>
                </div>
                <section
                    class="rounded-[14px] border bg-card shadow-card"
                    data-testid="patient-visits"
                >
                    <div class="flex items-baseline gap-3 px-5 pt-4 pb-2">
                        <h2 class="text-[17px] font-semibold">Visits</h2>
                        <span class="text-[13px] text-muted-foreground"
                            >newest first · this branch</span
                        >
                    </div>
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
                            class="flex items-center gap-4 border-t py-3 text-[14px] first:border-t-0"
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
                            />
                        </li>
                    </ul>
                </section>
            </div>

            <aside
                v-if="showSide"
                aria-label="Helpful information"
                class="flex w-full flex-col gap-3 lg:w-[300px] lg:shrink-0"
            >
                <section
                    v-for="card in sideCards"
                    :key="card.title"
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">{{ card.title }}</h2>
                    <p class="mt-1 text-[13px] text-muted-foreground">
                        {{ card.body }}
                    </p>
                </section>
            </aside>
        </div>

        <section class="rounded-[14px] border bg-card shadow-card">
            <div
                class="flex items-start justify-between gap-4 border-b px-5 py-4"
            >
                <div>
                    <h2 class="font-semibold">Identifier history</h2>
                    <p class="text-sm text-muted-foreground">
                        Retired values remain reserved and are never
                        overwritten.
                    </p>
                </div>
                <Button
                    v-if="patient.can.update"
                    size="sm"
                    variant="outline"
                    @click="addOpen = !addOpen"
                    ><Plus class="size-4" /> Add first identifier</Button
                >
            </div>
            <form
                v-if="addOpen"
                class="grid gap-3 border-b bg-card-quiet p-5 md:grid-cols-[150px_110px_1fr_auto]"
                @submit.prevent="submitIdentifier"
            >
                <select
                    v-model="identifierForm.identifier_type"
                    aria-label="Identifier type"
                    :disabled="!!correcting"
                    class="h-10 rounded-md border bg-background px-3 text-sm"
                >
                    <option value="nric">NRIC</option>
                    <option value="passport">Passport</option>
                </select>
                <input
                    v-model="identifierForm.issuing_country_code"
                    :disabled="identifierForm.identifier_type === 'nric'"
                    maxlength="2"
                    aria-label="Issuing country"
                    class="h-10 rounded-md border bg-background px-3 text-sm uppercase"
                    placeholder="Issuer"
                />
                <input
                    v-model="identifierForm.value"
                    aria-label="Identifier value"
                    autocomplete="off"
                    class="h-10 rounded-md border bg-background px-3 text-sm"
                    :placeholder="
                        correcting
                            ? 'Corrected identifier value'
                            : 'Identifier value'
                    "
                />
                <Button type="submit" :disabled="identifierForm.processing">{{
                    correcting ? 'Replace' : 'Add'
                }}</Button>
                <InputError
                    class="md:col-span-4"
                    :message="identifierError()"
                />
            </form>
            <div class="divide-y">
                <div
                    v-for="identifier in patient.identifiers"
                    :key="identifier.id"
                    class="flex flex-col justify-between gap-3 px-5 py-4 md:flex-row md:items-center"
                >
                    <div>
                        <div class="flex items-center gap-2 font-medium">
                            <BadgeCheck
                                v-if="identifier.isCurrent"
                                class="size-4 text-success"
                            />{{ identifier.type.toUpperCase() }} ·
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
        </section>

        <section class="rounded-[14px] border bg-card shadow-card">
            <div class="border-b bg-card-quiet px-5 py-4">
                <h2 class="font-semibold">Administrative metadata</h2>
            </div>
            <div class="grid gap-4 p-5 text-sm md:grid-cols-2">
                <div>
                    <span class="text-muted-foreground">Created</span>
                    <div>
                        {{ formatTime(patient.administrative.createdAt) }}
                    </div>
                </div>
                <div>
                    <span class="text-muted-foreground">Last updated</span>
                    <div>
                        {{ formatTime(patient.administrative.updatedAt) }}
                    </div>
                </div>
            </div>
        </section>

        <PatientChangeHistory v-if="history" :history="history" />
        <PatientMergePanel
            v-if="merge"
            :patient-number="patient.patientNumber"
            :merge="merge"
        />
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
