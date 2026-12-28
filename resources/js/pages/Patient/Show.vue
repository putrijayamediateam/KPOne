<script setup lang="ts">
// Rebuilt 22 Dec 2026 (owner: "same as the prototype, from font to button"): the prototype's Patients page with a
// patient chosen. The list on the left; on the right the blue patient card (KP number, name, age, sex and ID, the
// fact tiles and Family), then one card with the pill tabs Visits, Identifiers and Record history.
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import FamilyPanel from '@/components/patient/FamilyPanel.vue';
import PatientChangeHistory from '@/components/patient/PatientChangeHistory.vue';
import type { PatientChangeHistoryData } from '@/components/patient/PatientChangeHistory.vue';
import PatientDirectoryPane from '@/components/patient/PatientDirectoryPane.vue';
import type { DirectoryPatient } from '@/components/patient/PatientDirectoryPane.vue';
import PatientMergePanel from '@/components/patient/PatientMergePanel.vue';
import type { PatientMergePanelData } from '@/components/patient/PatientMergePanel.vue';
import PatientsFrame from '@/components/patient/PatientsFrame.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { useClearErrorsOnEdit } from '@/composables/useClearErrorsOnEdit';
import { dashNric, identityAttrs } from '@/lib/identity-input';
import { identifierIssuer } from '@/lib/patient-registration';
import { formatRinggit } from '@/lib/supplier-terms';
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
    /** Rebuild page 7: the card's facts and the Visits tab lines; a part the viewer may not see is null. */
    summary?: {
        phone: string | null;
        allergies: string[] | null;
        lastVisit: string | null;
        visitsThisYear: number | null;
        payLaterOwedSen: number | null;
        visits: Array<{
            visitNumber: string;
            date: string;
            line: string;
            amountSen: number | null;
        }> | null;
    };
    recent?: DirectoryPatient[] | null;
    canCreate?: boolean;
    canSeeMergeRequests?: boolean;
    frameCounts?: {
        today: number | null;
        onlineCheckIn: number | null;
        followUps?: number | null;
    };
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
const page = usePage();
const permissions = computed(
    () =>
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [],
);
const branchId = computed(
    () =>
        (page.props.branchContext as { active?: { id?: number } } | undefined)
            ?.active?.id ?? 0,
);
const addOpen = ref(false);
// Merge requests' "Ask for a merge" opens Record history with the merge form open (?tab=history&merge=1).
const query = new URLSearchParams(
    typeof window === 'undefined' ? '' : window.location.search,
);
const tab = ref<'visits' | 'identifiers' | 'history'>(
    query.get('tab') === 'history' ? 'history' : 'visits',
);
const openMergeForm = query.get('merge') === '1';
const ageYears = computed(() => {
    const dob = props.patient.identity.dateOfBirth;

    if (!dob) {
        return null;
    }

    const born = new Date(dob);
    const now = new Date();
    let years = now.getFullYear() - born.getFullYear();

    if (
        now.getMonth() < born.getMonth() ||
        (now.getMonth() === born.getMonth() && now.getDate() < born.getDate())
    ) {
        years -= 1;
    }

    return years;
});
const currentIdentifier = computed(
    () => props.patient.identifiers.find((item) => item.isCurrent) ?? null,
);
const identifierTypeLabel = (type: string) =>
    type === 'passport' ? 'Passport' : 'MyKad (IC)';
const idLine = computed(() => {
    const id = currentIdentifier.value;

    return id
        ? `${id.type === 'passport' ? 'Passport' : 'IC'} ending ${id.displayValue.replace(/\W/g, '').slice(-4)}`
        : 'No IC or passport yet';
});
const sexLabel = (sex: string) =>
    ({ male: 'Male', female: 'Female' })[sex] ?? 'Sex not recorded';
const heroLine = computed(() =>
    [
        ageYears.value === null ? null : `${ageYears.value} years`,
        sexLabel(props.patient.identity.sex),
        idLine.value,
    ]
        .filter(Boolean)
        .join(' · '),
);
const facts = computed(() => {
    const s = props.summary;
    const e = props.patient.emergencyContact;
    const rows: Array<[string, string]> = [
        ['Phone', s?.phone ?? props.patient.contact.mobilePhone ?? '—'],
    ];

    if (s && s.allergies !== null) {
        rows.push([
            'Allergies',
            s.allergies.length ? s.allergies.join(', ') : 'None known',
        ]);
    }

    rows.push(['Emergency contact', e ? `${e.name}, ${e.phone}` : '—']);

    if (s && s.visits !== null) {
        rows.push(['Last visit', s.lastVisit ?? 'No visit yet']);
        rows.push(['Visits this year', String(s.visitsThisYear ?? 0)]);
    }

    if (s && s.payLaterOwedSen !== null) {
        rows.push(['Pay later owed', `RM ${formatRinggit(s.payLaterOwedSen)}`]);
    }

    return rows;
});
const visitLines = computed(() => props.summary?.visits ?? null);
const profileTabs = computed(() => [
    {
        value: 'visits' as const,
        label:
            visitLines.value === null
                ? 'Visits'
                : `Visits (${visitLines.value.length})`,
    },
    {
        value: 'identifiers' as const,
        label: `Identifiers (${props.patient.identifiers.length})`,
    },
    { value: 'history' as const, label: 'Record history' },
]);

// Family: the chips under the card come from the existing family endpoint; "+ Link family member" opens the family panel.
type FamilyMember = {
    patientNumber: string;
    name: string;
    roleLabel: string;
    isCurrent: boolean;
};
const family = ref<FamilyMember[] | null>(null);
const familyOpen = ref(false);
const canSeeFamily = computed(() =>
    permissions.value.includes('patients.view.organisation'),
);
const loadFamily = async () => {
    if (!canSeeFamily.value || props.backdrop) {
        return;
    }

    try {
        const response = await fetch(
            `/patients/${encodeURIComponent(props.patient.patientNumber)}/family`,
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            },
        );

        if (response.ok) {
            const payload = await response.json();
            family.value = (payload.members ?? []).filter(
                (m: FamilyMember) => !m.isCurrent,
            );
        }
    } catch {
        family.value = null;
    }
};
onMounted(loadFamily);
const closeFamily = (open: boolean) => {
    familyOpen.value = open;

    if (!open) {
        loadFamily();
    }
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
const canRegisterVisit = computed(() =>
    permissions.value.includes('visits.create.branch'),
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
const guardian = computed(() => {
    const g = props.patient.guardian ?? props.mergedGuardian;

    if (!g || !g.full_name) {
        return null;
    }

    return `${g.full_name}${g.relationship ? ` (${g.relationship.replaceAll('_', ' ')})` : ''}${g.phone ? `, ${g.phone}` : ''}`;
});
const TILE = 'rounded-xl bg-white/80 px-2.5 py-2 dark:bg-white/10';
const CARD =
    'rounded-[18px] bg-white p-3.5 dark:bg-card dark:ring-1 dark:ring-white/10';
const PILL_BTN =
    'rounded-full border px-3.5 py-2 text-[13px] font-bold whitespace-nowrap';
</script>

<template>
    <Head v-if="!backdrop" :title="patient.patientNumber" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 pt-[22px] pb-10 text-[14px] leading-[1.45] text-[#1d1d1f] sm:px-[26px] dark:text-foreground"
    >
        <PatientsFrame
            active="dir"
            :frame-counts="frameCounts"
            :can-see-merge-requests="canSeeMergeRequests"
        />
        <div class="flex flex-wrap items-start gap-4">
            <PatientDirectoryPane
                :recent="recent"
                :can-create="canCreate"
                :selected="patient.patientNumber"
            />
            <div class="flex min-w-0 flex-[999_1_480px] flex-col gap-3">
                <section
                    class="rounded-[18px] bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-[18px] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.22),rgba(0,98,204,0.08))]"
                    data-testid="patient-identity-card"
                >
                    <div class="flex flex-wrap justify-between gap-2.5">
                        <div class="min-w-0">
                            <div
                                class="text-[13px] font-semibold text-[#1a4fa0] dark:text-blue-300"
                            >
                                {{ patient.patientNumber }}
                            </div>
                            <h2 class="text-[22px] font-bold">
                                {{ patient.identity.fullName }}
                            </h2>
                            <div
                                class="text-[13px] text-[#3a3a3c] dark:text-zinc-300"
                            >
                                {{ heroLine }}
                            </div>
                        </div>
                        <div
                            class="flex max-w-[460px] flex-wrap items-center justify-end gap-2 self-start"
                        >
                            <WhatsAppLink
                                :can-whatsapp="patient.canWhatsapp"
                                :route-key="patient.patientNumber"
                                compact
                                class="patient-wa"
                            />
                            <Link
                                v-if="patient.can.update"
                                :href="patientUrl() + '/edit'"
                                class="rounded-full border border-black/15 bg-white px-3 py-[7px] text-[13px] font-semibold text-[#1d1d1f] dark:border-white/15 dark:bg-card dark:text-foreground"
                                >Edit details</Link
                            >
                            <Link
                                v-if="canRegisterVisit"
                                :href="
                                    '/registration/create?from=patient&patient=' +
                                    encodeURIComponent(patient.patientNumber)
                                "
                                class="rounded-full bg-[#006ae0] px-4 py-2 font-bold text-white"
                                >Register visit</Link
                            >
                        </div>
                    </div>
                    <div
                        class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-2"
                    >
                        <div v-for="[k, v] in facts" :key="k" :class="TILE">
                            <div
                                class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                            >
                                {{ k }}
                            </div>
                            <div class="font-semibold break-words">
                                {{ v }}
                            </div>
                        </div>
                    </div>
                    <div
                        v-if="canSeeFamily"
                        class="mt-2.5 flex flex-wrap items-center gap-1.5"
                    >
                        <span
                            class="text-[12px] font-semibold text-[#6e6e73] dark:text-zinc-400"
                            >Family</span
                        >
                        <Link
                            v-for="m in family ?? []"
                            :key="m.patientNumber"
                            :href="`/patients/${encodeURIComponent(m.patientNumber)}`"
                            class="rounded-full bg-white/80 px-2.5 py-1 text-[13px] dark:bg-white/10"
                            >{{ m.name }} ({{
                                m.roleLabel.toLowerCase()
                            }})</Link
                        >
                        <span
                            v-if="family && !family.length"
                            class="rounded-full bg-white/80 px-2.5 py-1 text-[13px] dark:bg-white/10"
                            >No family linked</span
                        >
                        <button
                            v-if="patient.can.update"
                            type="button"
                            class="text-[13px] font-bold text-[#006ae0] dark:text-blue-300"
                            @click="familyOpen = true"
                        >
                            + Link family member
                        </button>
                    </div>
                </section>

                <section :class="CARD">
                    <div
                        role="tablist"
                        aria-label="Patient record"
                        class="inline-flex gap-0.5 rounded-full bg-black/[0.06] p-[3px] dark:bg-white/10"
                    >
                        <button
                            v-for="t in profileTabs"
                            :key="t.value"
                            type="button"
                            role="tab"
                            :aria-selected="tab === t.value"
                            class="rounded-full px-3.5 py-1.5 text-[13px] font-semibold"
                            :class="
                                tab === t.value
                                    ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                                    : 'text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400'
                            "
                            @click="tab = t.value"
                        >
                            {{ t.label }}
                        </button>
                    </div>

                    <div
                        v-if="tab === 'visits'"
                        role="tabpanel"
                        aria-label="Visits"
                        class="mt-2.5"
                        data-testid="patient-visits"
                    >
                        <Link
                            v-for="v in visitLines ?? []"
                            :key="v.visitNumber"
                            :href="`/visits/${v.visitNumber}`"
                            class="flex justify-between gap-2.5 border-t border-black/[0.07] py-2 text-[13px] hover:bg-black/[0.02] dark:border-white/10"
                        >
                            <span
                                ><b>{{ v.date }}</b> · {{ v.line }}</span
                            ><span class="text-[#6e6e73] dark:text-zinc-400">{{
                                v.amountSen === null
                                    ? ''
                                    : `RM ${formatRinggit(v.amountSen)}`
                            }}</span>
                        </Link>
                        <p
                            v-if="!visitLines || !visitLines.length"
                            class="border-t border-black/[0.07] py-2 text-[13px] text-[#6e6e73] dark:border-white/10 dark:text-zinc-400"
                        >
                            {{
                                visitLines
                                    ? 'No visits at this branch yet.'
                                    : 'You do not see visits at this branch.'
                            }}
                        </p>
                    </div>

                    <div
                        v-else-if="tab === 'identifiers'"
                        role="tabpanel"
                        aria-label="Identifiers"
                        class="mt-3.5"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2.5"
                        >
                            <div>
                                <div class="text-[15px] font-bold">
                                    Identifiers
                                </div>
                                <div
                                    class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                                >
                                    IC and phone numbers are partly hidden. Old
                                    values stay in the record history.
                                </div>
                            </div>
                            <button
                                v-if="patient.can.update"
                                type="button"
                                :class="[
                                    PILL_BTN,
                                    'border-[#006ae0] bg-[#006ae0] text-white',
                                ]"
                                @click="addOpen = !addOpen"
                            >
                                Add identifier
                            </button>
                        </div>
                        <form
                            v-if="addOpen"
                            class="mt-2.5 grid gap-3 rounded-xl bg-[#f5f5f7] p-3 md:grid-cols-[auto_110px_1fr] md:items-start dark:bg-white/5"
                            @submit.prevent="submitIdentifier"
                        >
                            <div class="grid content-start gap-1">
                                <span
                                    id="identifier-type-label"
                                    class="text-[12px] font-semibold text-[#3a3a3c] dark:text-zinc-300"
                                    >Identification type</span
                                >
                                <div
                                    role="radiogroup"
                                    aria-labelledby="identifier-type-label"
                                    class="inline-flex gap-0.5 rounded-full bg-black/[0.06] p-[3px] dark:bg-white/10"
                                >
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
                                        class="rounded-full px-3.5 py-1.5 text-[13px] font-semibold disabled:opacity-60"
                                        :class="
                                            identifierForm.identifier_type ===
                                            option.value
                                                ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                                                : 'text-[#6e6e73] dark:text-zinc-400'
                                        "
                                        @click="setIdentifierType(option.value)"
                                    >
                                        {{ option.label }}
                                    </button>
                                </div>
                            </div>
                            <label class="grid content-start gap-1"
                                ><span
                                    class="text-[12px] font-semibold text-[#3a3a3c] dark:text-zinc-300"
                                    >Issuing country</span
                                >
                                <input
                                    v-model="
                                        identifierForm.issuing_country_code
                                    "
                                    :disabled="
                                        identifierForm.identifier_type ===
                                        'nric'
                                    "
                                    maxlength="2"
                                    aria-label="Issuing country"
                                    class="h-10 w-full min-w-0 rounded-[10px] border border-[#c7c7cc] bg-white px-3 text-sm uppercase disabled:opacity-60 dark:bg-card"
                                />
                            </label>
                            <label class="grid content-start gap-1"
                                ><span
                                    class="text-[12px] font-semibold text-[#3a3a3c] dark:text-zinc-300"
                                    >{{
                                        correcting
                                            ? 'Corrected IC / Passport number'
                                            : 'IC / Passport number'
                                    }}</span
                                >
                                <input
                                    v-model="identifierForm.value"
                                    v-bind="
                                        identityAttrs(
                                            identifierForm.identifier_type,
                                        )
                                    "
                                    autocomplete="off"
                                    @blur="
                                        identifierForm.identifier_type ===
                                            'nric' &&
                                        (identifierForm.value = dashNric(
                                            identifierForm.value,
                                        ))
                                    "
                                    :aria-invalid="!!identifierError()"
                                    aria-describedby="identifier-error"
                                    class="h-10 w-full min-w-0 rounded-[10px] border border-[#c7c7cc] bg-white px-3 text-sm dark:bg-card"
                                />
                                <InputError
                                    id="identifier-error"
                                    :message="identifierError()"
                                />
                            </label>
                            <div class="flex justify-end gap-2 md:col-span-3">
                                <button
                                    type="button"
                                    :class="[
                                        PILL_BTN,
                                        'border-black/15 bg-white text-[#1d1d1f] dark:border-white/15 dark:bg-card dark:text-foreground',
                                    ]"
                                    @click="cancelIdentifier"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    :disabled="identifierForm.processing"
                                    :class="[
                                        PILL_BTN,
                                        'border-[#006ae0] bg-[#006ae0] text-white disabled:opacity-60',
                                    ]"
                                >
                                    {{ correcting ? 'Replace' : 'Add' }}
                                </button>
                            </div>
                        </form>
                        <div class="mt-2 overflow-x-auto">
                            <div class="min-w-[560px]">
                                <div
                                    class="grid grid-cols-[1fr_1.2fr_0.8fr_1.2fr] gap-2 px-2.5 py-2 text-[12px] font-semibold text-[#6e6e73] dark:text-zinc-400"
                                >
                                    <span>Type</span><span>Number</span
                                    ><span>Status</span><span></span>
                                </div>
                                <div
                                    v-for="identifier in patient.identifiers"
                                    :key="identifier.id"
                                    class="grid grid-cols-[1fr_1.2fr_0.8fr_1.2fr] items-center gap-2 border-t border-black/[0.07] p-2.5 dark:border-white/10"
                                >
                                    <span class="font-bold">{{
                                        identifierTypeLabel(identifier.type)
                                    }}</span>
                                    <span>{{ identifier.displayValue }}</span>
                                    <span
                                        ><span
                                            class="rounded-full px-[9px] py-0.5 text-[12px] font-bold"
                                            :class="
                                                identifier.isCurrent
                                                    ? 'bg-[#e3f4e8] text-[#1d6b34] dark:bg-green-500/20 dark:text-green-200'
                                                    : 'bg-[#ececf0] text-[#48484a] dark:bg-white/10 dark:text-zinc-300'
                                            "
                                            >{{
                                                identifier.isCurrent
                                                    ? 'In use'
                                                    : 'Retired'
                                            }}</span
                                        ></span
                                    >
                                    <span
                                        class="flex flex-wrap justify-end gap-3 text-[13px] font-bold"
                                    >
                                        <template
                                            v-if="
                                                patient.can.manageIdentifiers &&
                                                identifier.isCurrent
                                            "
                                        >
                                            <button
                                                type="button"
                                                class="text-[#006ae0] dark:text-blue-300"
                                                @click="
                                                    startCorrection(identifier)
                                                "
                                            >
                                                Correct</button
                                            ><button
                                                type="button"
                                                class="text-[#a3121c] dark:text-red-300"
                                                @click="retire(identifier)"
                                            >
                                                Retire
                                            </button>
                                        </template>
                                    </span>
                                </div>
                                <div
                                    v-if="!patient.identifiers.length"
                                    class="p-5 text-center text-[#6e6e73] dark:text-zinc-400"
                                >
                                    Nothing here.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        role="tabpanel"
                        aria-label="Record history"
                        class="mt-3.5 flex flex-col gap-3.5"
                    >
                        <PatientChangeHistory
                            v-if="history"
                            :history="history"
                        />
                        <PatientMergePanel
                            v-if="merge"
                            :patient-number="patient.patientNumber"
                            :merge="merge"
                            :open-form="openMergeForm"
                        />
                    </div>
                </section>

                <section
                    v-if="guardian"
                    :class="CARD"
                    data-test="merged-guardian"
                >
                    <div class="text-[15px] font-bold">Guardian contact</div>
                    <div class="text-[12px] text-[#6e6e73] dark:text-zinc-400">
                        For a child or a patient who needs one. Never used for
                        WhatsApp<template
                            v-if="!patient.guardian && mergedGuardian"
                        >
                            · From merged record
                            {{ mergedGuardian.fromPatientNumber }}.
                            Read-only.</template
                        ><template v-else>.</template>
                    </div>
                    <div
                        class="mt-2.5 grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-2"
                    >
                        <div
                            class="rounded-xl bg-[#f5f5f7] px-2.5 py-2 dark:bg-white/5"
                        >
                            <div
                                class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                            >
                                Guardian
                            </div>
                            <div class="font-semibold break-words">
                                {{ guardian }}
                            </div>
                        </div>
                        <div
                            class="rounded-xl bg-[#f5f5f7] px-2.5 py-2 dark:bg-white/5"
                        >
                            <div
                                class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                            >
                                Emergency contact
                            </div>
                            <div class="font-semibold break-words">
                                {{
                                    patient.emergencyContact
                                        ? `${patient.emergencyContact.name}, ${patient.emergencyContact.phone}`
                                        : '·'
                                }}
                            </div>
                        </div>
                        <div
                            class="rounded-xl bg-[#f5f5f7] px-2.5 py-2 dark:bg-white/5"
                        >
                            <div
                                class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                            >
                                Record history
                            </div>
                            <div class="font-semibold">
                                Every change, who and when
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <Dialog :open="familyOpen" @update:open="closeFamily">
            <DialogContent
                class="w-[min(560px,calc(100vw-24px))] max-w-none rounded-[22px] border-0 p-5 sm:max-w-none"
            >
                <DialogTitle class="text-[19px] font-bold"
                    >Link family member</DialogTitle
                >
                <DialogDescription
                    class="text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                    >{{ patient.identity.fullName }} ·
                    {{ patient.patientNumber }}</DialogDescription
                >
                <FamilyPanel
                    v-if="familyOpen"
                    :patient-number="patient.patientNumber"
                    :patient-name="patient.identity.fullName"
                    :branch-id="branchId"
                />
            </DialogContent>
        </Dialog>

        <OperationalConfirmDialog
            :open="retireTarget !== null"
            title="Retire this identifier?"
            description="The value remains permanently reserved in Patient Master history."
            :hero="{
                label: 'Identifier',
                value: retireTarget?.displayValue,
                detail: patient.identity.fullName,
            }"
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
    </main>
</template>

<style scoped>
/* The prototype's WhatsApp button: a filled green circle, 30px. */
.patient-wa :deep(svg) {
    width: 30px;
    height: 30px;
    opacity: 1;
}
</style>
