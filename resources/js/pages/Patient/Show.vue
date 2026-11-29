<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { BadgeCheck, Pencil, Plus } from '@lucide/vue';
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
import { PageHeader } from '@/components/ui/page-header';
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
        <PageHeader
            :title="patient.identity.fullName"
            :eyebrow="patient.patientNumber"
            description="Organisation-level Patient Master record"
        >
            <template v-if="patient.can.update" #actions>
                <Button variant="outline" as-child
                    ><Link :href="patientUrl() + '/edit'"
                        ><Pencil class="size-4" /> Edit demographics</Link
                    ></Button
                >
            </template>
        </PageHeader>

        <div class="grid gap-5 xl:grid-cols-3">
            <section class="rounded-[14px] border bg-card shadow-card">
                <div class="border-b bg-card-quiet px-5 py-4">
                    <h2 class="font-semibold">Identity</h2>
                </div>
                <dl class="grid gap-4 p-5 text-sm">
                    <div>
                        <dt class="text-muted-foreground">Date of birth</dt>
                        <dd class="font-medium">
                            {{ patient.identity.dateOfBirth ?? 'Not recorded' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Gender</dt>
                        <dd class="font-medium capitalize">
                            {{ patient.identity.sex }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Nationality</dt>
                        <dd class="font-medium">
                            {{
                                patient.identity.nationalityCode ??
                                'Not recorded'
                            }}
                        </dd>
                    </div>
                </dl>
            </section>
            <section class="rounded-[14px] border bg-card shadow-card">
                <div class="border-b bg-card-quiet px-5 py-4">
                    <h2 class="font-semibold">Contact</h2>
                </div>
                <dl class="grid gap-4 p-5 text-sm">
                    <div>
                        <dt class="text-muted-foreground">Mobile</dt>
                        <dd
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            <span>{{
                                patient.contact.mobilePhone ?? 'Not recorded'
                            }}</span>
                            <WhatsAppLink
                                :can-whatsapp="patient.canWhatsapp"
                                :route-key="patient.patientNumber"
                            />
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Email</dt>
                        <dd class="font-medium">
                            {{ patient.contact.email ?? 'Not recorded' }}
                        </dd>
                    </div>
                </dl>
            </section>
            <section class="rounded-[14px] border bg-card shadow-card">
                <div class="border-b bg-card-quiet px-5 py-4">
                    <h2 class="font-semibold">Address</h2>
                </div>
                <div class="p-5 text-sm">
                    <template v-if="patient.address.line1"
                        ><p>{{ patient.address.line1 }}</p>
                        <p v-if="patient.address.line2">
                            {{ patient.address.line2 }}
                        </p>
                        <p>
                            {{
                                [patient.address.postcode, patient.address.city]
                                    .filter(Boolean)
                                    .join(' ')
                            }}
                        </p>
                        <p>
                            {{
                                [
                                    patient.address.state,
                                    patient.address.countryCode,
                                ]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </p></template
                    >
                    <p v-else class="text-muted-foreground">Not recorded</p>
                </div>
            </section>
        </div>

        <section
            v-if="visits"
            class="rounded-[14px] border bg-card shadow-card"
            data-testid="patient-visits"
        >
            <div class="border-b bg-card-quiet px-5 py-4">
                <h2 class="text-[15px] font-semibold">Visits</h2>
                <p class="text-sm text-muted-foreground">
                    Latest 10 visits, newest first, at this branch.
                </p>
            </div>
            <p v-if="!visits.length" class="p-5 text-sm text-muted-foreground">
                No visits recorded at this branch yet.
            </p>
            <ul v-else class="divide-y">
                <li
                    v-for="visit in visits"
                    :key="visit.visitNumber"
                    class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-3 text-sm"
                >
                    <span class="font-medium tabular-nums"
                        >{{ formatDate(visit.registeredAt) }}
                        <span class="font-mono text-xs text-muted-foreground">{{
                            visit.visitNumber
                        }}</span></span
                    >
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="text-muted-foreground"
                            >{{
                                visitTypeLabels[visit.visitType] ??
                                visit.visitType
                            }}
                            ·
                            {{
                                coverageLabels[visit.coverage] ?? visit.coverage
                            }}</span
                        >
                        <StatusBadge
                            :status="visit.status"
                            :label="
                                visitStatusLabels[visit.status] ?? visit.status
                            "
                            :tone="
                                visit.status === 'completed'
                                    ? 'success'
                                    : visit.status === 'cancelled'
                                      ? 'danger'
                                      : 'neutral'
                            "
                        />
                    </span>
                </li>
            </ul>
        </section>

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
