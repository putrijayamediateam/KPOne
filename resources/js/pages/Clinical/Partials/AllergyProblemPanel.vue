<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, Check, Plus } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import ClinicalSafetyConfirmDialog from '@/components/clinical/ClinicalSafetyConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { OperationalSelect } from '@/components/ui/select';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type {
    ClinicalAllergyRecord,
    ClinicalAllergySafety,
    ClinicalProblemList,
    ClinicalProblemRecord,
} from '@/types';

const props = defineProps<{
    visitNumber: string;
    branchId: number;
    timeZone: string;
    allergies: ClinicalAllergySafety | null;
    problems: ClinicalProblemList | null;
    // Allergies design B (owner, 21 Dec 2026): the consultation shows one part at a time under pill tabs. Both stay
    // mounted, so a dialog or an error is never lost by switching tab. Left out, both parts show.
    section?: 'allergies' | 'problems';
}>();

type ClinicalSafetyConfirmationKind =
    | 'declare-no-known'
    | 'allergy-entered-in-error'
    | 'problem-resolve'
    | 'problem-entered-in-error';

// REG-5: problems from merged records are read only. The group opens by default while any of them is active, and the
// count line names the active ones, so a doctor never reads "0 active" past an active merged condition.
const mergedHeadingId = useId();
const mergedActiveCount = computed(
    () =>
        props.problems?.merged?.filter((record) => record.status === 'active')
            .length ?? 0,
);
const mergedResolvedCount = computed(
    () =>
        props.problems?.merged?.filter((record) => record.status === 'resolved')
            .length ?? 0,
);
const baseUrl = computed(
    () => `/visits/${encodeURIComponent(props.visitNumber)}/encounter`,
);
const allergyBusy = ref(false);
const problemBusy = ref(false);
const actionError = ref<string | null>(null);
const showAllergyForm = ref(false);
const editingAllergy = ref<string | null>(null);
const showProblemForm = ref(false);
const editingProblem = ref<string | null>(null);
const confirmationOpen = ref(false);
const confirmationKind = ref<ClinicalSafetyConfirmationKind | null>(null);
const confirmationRecord = ref<
    ClinicalAllergyRecord | ClinicalProblemRecord | null
>(null);
const allergyCategoryOptions = [
    { value: '', label: 'Not recorded' },
    { value: 'medication', label: 'Medication' },
    { value: 'food', label: 'Food' },
    { value: 'environmental', label: 'Environmental' },
    { value: 'other', label: 'Other' },
];
const allergySeverityOptions = [
    { value: '', label: 'Not recorded' },
    { value: 'mild', label: 'Mild' },
    { value: 'moderate', label: 'Moderate' },
    { value: 'severe', label: 'Severe' },
];

const allergyForm = useForm({
    expected_branch_id: props.branchId,
    profile_lock_version: props.allergies?.profileLockVersion ?? null,
    allergen_text: '',
    category: '' as '' | 'medication' | 'food' | 'environmental' | 'other',
    reaction_text: '',
    severity: '' as '' | 'mild' | 'moderate' | 'severe',
});

const problemForm = useForm({
    expected_branch_id: props.branchId,
    lock_version: null as number | null,
    condition_text: '',
    condition_code: '',
    code_system: '',
    onset_date: '',
});

const reviewCurrent = computed(
    () => props.allergies?.encounterReview?.isCurrent === true,
);

const resetAllergyForm = () => {
    editingAllergy.value = null;
    showAllergyForm.value = false;
    allergyForm.reset();
    allergyForm.clearErrors();
};

const startAllergyEdit = (record: ClinicalAllergyRecord) => {
    editingAllergy.value = record.publicId;
    showAllergyForm.value = true;
    allergyForm.allergen_text = record.allergen;
    allergyForm.category = record.category ?? '';
    allergyForm.reaction_text = record.reaction ?? '';
    allergyForm.severity = record.severity ?? '';
    allergyForm.clearErrors();
};

const saveAllergy = () => {
    allergyForm.expected_branch_id = props.branchId;
    allergyForm.profile_lock_version =
        props.allergies?.profileLockVersion ?? null;
    const options = {
        preserveScroll: true,
        onSuccess: resetAllergyForm,
    };

    if (editingAllergy.value) {
        allergyForm.patch(
            `${baseUrl.value}/allergies/${encodeURIComponent(editingAllergy.value)}`,
            options,
        );
    } else {
        allergyForm.post(`${baseUrl.value}/allergies`, options);
    }
};

const requestConfirmation = (
    kind: ClinicalSafetyConfirmationKind,
    record: ClinicalAllergyRecord | ClinicalProblemRecord | null = null,
) => {
    actionError.value = null;
    confirmationKind.value = kind;
    confirmationRecord.value = record;
    confirmationOpen.value = true;
};

const handleConfirmationProcessing = (processing: boolean) => {
    if (
        confirmationKind.value === 'declare-no-known' ||
        confirmationKind.value === 'allergy-entered-in-error'
    ) {
        allergyBusy.value = processing;
    } else {
        problemBusy.value = processing;
    }
};

const reviewAllergies = () => {
    if (!props.allergies?.profileLockVersion) {
        return;
    }

    actionError.value = null;
    allergyBusy.value = true;
    router.post(
        `${baseUrl.value}/allergies/review`,
        {
            expected_branch_id: props.branchId,
            profile_lock_version: props.allergies.profileLockVersion,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                actionError.value =
                    Object.values(errors)[0] ??
                    'The Allergy review could not be recorded. Review the latest information and try again.';
            },
            onFinish: () => (allergyBusy.value = false),
        },
    );
};

const resetProblemForm = () => {
    editingProblem.value = null;
    showProblemForm.value = false;
    problemForm.reset();
    problemForm.clearErrors();
};

const startProblemEdit = (record: ClinicalProblemRecord) => {
    editingProblem.value = record.publicId;
    showProblemForm.value = true;
    problemForm.lock_version = record.lockVersion;
    problemForm.condition_text = record.condition;
    problemForm.condition_code = record.conditionCode ?? '';
    problemForm.code_system = record.codeSystem ?? '';
    problemForm.onset_date = record.onsetDate ?? '';
    problemForm.clearErrors();
};

const saveProblem = () => {
    problemForm.expected_branch_id = props.branchId;
    const options = {
        preserveScroll: true,
        onSuccess: resetProblemForm,
    };

    if (editingProblem.value) {
        problemForm.patch(
            `${baseUrl.value}/problems/${encodeURIComponent(editingProblem.value)}`,
            options,
        );
    } else {
        problemForm.transform((data) => ({
            expected_branch_id: data.expected_branch_id,
            condition_text: data.condition_text,
            condition_code: data.condition_code,
            code_system: data.code_system,
            onset_date: data.onset_date,
        }));
        problemForm.post(`${baseUrl.value}/problems`, {
            ...options,
            onFinish: () => problemForm.transform((data) => data),
        });
    }
};
</script>

<template>
    <section
        id="clinical-safety"
        aria-label="Allergies & Conditions"
        class="space-y-3"
        title="Longitudinal clinical safety information for the current Patient."
    >
        <p
            v-if="actionError"
            role="alert"
            class="rounded-md border border-destructive/25 bg-destructive/10 px-3 py-2 text-sm text-destructive"
        >
            {{ actionError }}
        </p>

        <div
            class="grid sm:grid-cols-[minmax(0,11fr)_minmax(0,9fr)] sm:items-stretch xl:grid-cols-1"
        >
            <section
                v-if="allergies"
                :class="{ hidden: section === 'problems' }"
                class="min-w-0 space-y-2 p-4 sm:border-l xl:border-l-0"
                aria-labelledby="allergies-heading"
            >
                <div class="space-y-1">
                    <div
                        class="flex min-h-7 flex-wrap items-start justify-between gap-1"
                    >
                        <h3
                            id="allergies-heading"
                            class="text-sm font-semibold"
                        >
                            Allergies
                        </h3>
                        <div
                            class="inline-flex shrink-0 items-center gap-1 rounded-md border px-2 py-1 text-xs font-medium"
                            :class="
                                reviewCurrent
                                    ? 'border-success/25 bg-success-wash text-success'
                                    : 'border-warning/25 bg-warning-wash text-warning-strong'
                            "
                        >
                            <Check v-if="reviewCurrent" class="size-3.5" />
                            <AlertTriangle v-else class="size-3.5" />
                            <span v-if="reviewCurrent">
                                Reviewed for this consultation
                            </span>
                            <!-- DSP-30 (Daniel): nothing to press while the check waits, so the chip says what happened. -->
                            <span
                                v-else-if="
                                    allergies.readOnlyReason === 'doctor_check'
                                "
                                >Changed since your review.</span
                            >
                            <span v-else>Review required</span>
                        </div>
                    </div>

                    <!-- DSP-30: the medicine is with Dispensary for the doctor's check, so the list is shown read only. -->
                    <p
                        v-if="allergies.readOnlyReason === 'doctor_check'"
                        class="text-xs text-muted-foreground"
                        data-testid="allergies-read-only"
                    >
                        Read only while the medicine waits for your check.
                    </p>
                    <!-- Page review 20: "not yet reviewed" shows once, as the line under the patient card. -->
                    <p
                        v-if="allergies.status === 'no_known_allergies'"
                        class="text-sm font-medium"
                        :title="
                            allergies.reviewedAt
                                ? `Recorded ${formatDateTime(allergies.reviewedAt, timeZone)}`
                                : undefined
                        "
                    >
                        No known allergies
                        <span v-if="allergies.reviewedAt" class="sr-only"
                            >· Recorded
                            {{
                                formatDateTime(allergies.reviewedAt, timeZone)
                            }}</span
                        >
                    </p>
                    <p
                        v-else-if="allergies.status === 'has_allergies'"
                        class="text-sm font-medium"
                    >
                        Allergies recorded ·
                        {{ allergies.records.length }} active
                    </p>

                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            v-if="
                                allergies.canReview &&
                                allergies.status !== 'unknown' &&
                                !reviewCurrent
                            "
                            size="sm"
                            variant="outline"
                            type="button"
                            :disabled="allergyBusy"
                            @click="reviewAllergies"
                        >
                            Review for this consultation
                        </Button>
                        <Button
                            v-if="allergies.canUpdate"
                            size="sm"
                            variant="outline"
                            type="button"
                            @click="showAllergyForm = true"
                        >
                            Record allergy
                        </Button>
                        <Button
                            v-if="
                                allergies.canUpdate &&
                                allergies.status !== 'has_allergies'
                            "
                            size="sm"
                            variant="outline"
                            type="button"
                            :disabled="allergyBusy"
                            @click="requestConfirmation('declare-no-known')"
                        >
                            Declare no known allergies
                        </Button>
                    </div>
                </div>

                <details v-if="allergies.records.length" class="divide-y">
                    <summary class="cursor-pointer text-xs">
                        Allergy details
                    </summary>
                    <div
                        v-for="record in allergies.records"
                        :key="record.publicId"
                        class="grid gap-1 py-2 text-sm sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start sm:gap-3"
                    >
                        <div class="min-w-0">
                            <div class="font-medium">{{ record.allergen }}</div>
                            <div class="text-xs text-muted-foreground">
                                Reaction:
                                {{ record.reaction ?? 'Not recorded' }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ record.category ?? 'Category not recorded' }}
                                · Severity:
                                {{ record.severity ?? 'Not recorded' }}
                            </div>
                        </div>
                        <div
                            v-if="allergies.canUpdate"
                            class="flex flex-wrap gap-1 sm:justify-end"
                        >
                            <Button
                                size="sm"
                                variant="ghost"
                                type="button"
                                @click="startAllergyEdit(record)"
                            >
                                Edit
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                type="button"
                                class="text-destructive hover:text-destructive"
                                :disabled="allergyBusy"
                                @click="
                                    requestConfirmation(
                                        'allergy-entered-in-error',
                                        record,
                                    )
                                "
                            >
                                Entered in error
                            </Button>
                        </div>
                    </div>
                </details>
                <p
                    v-else-if="allergies.status !== 'no_known_allergies'"
                    class="text-xs text-muted-foreground"
                >
                    No active structured allergies recorded. This does not imply
                    no known allergies.
                </p>

                <form
                    v-if="showAllergyForm && allergies.canUpdate"
                    class="grid gap-2 rounded-md border bg-card-quiet p-3 sm:grid-cols-2"
                    @submit.prevent="saveAllergy"
                >
                    <label class="text-sm sm:col-span-2">
                        <span>Allergen</span>
                        <input
                            v-model="allergyForm.allergen_text"
                            maxlength="500"
                            required
                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                        />
                    </label>
                    <label class="text-sm" for="allergy-category">
                        Category
                        <OperationalSelect
                            id="allergy-category"
                            v-model="allergyForm.category"
                            class="mt-1"
                            label="Allergy category"
                            :options="allergyCategoryOptions"
                        />
                    </label>
                    <label class="text-sm" for="allergy-severity">
                        Severity
                        <OperationalSelect
                            id="allergy-severity"
                            v-model="allergyForm.severity"
                            class="mt-1"
                            label="Allergy severity"
                            :options="allergySeverityOptions"
                        />
                    </label>
                    <label class="text-sm sm:col-span-2">
                        <span>Reaction</span>
                        <textarea
                            v-model="allergyForm.reaction_text"
                            maxlength="1000"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-input bg-card px-3 py-2 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                        />
                    </label>
                    <p
                        v-if="Object.keys(allergyForm.errors).length"
                        class="text-xs text-destructive sm:col-span-2"
                    >
                        Review the highlighted Allergy information and try
                        again.
                    </p>
                    <div class="flex gap-2 sm:col-span-2">
                        <Button size="sm" :disabled="allergyForm.processing">
                            {{
                                editingAllergy ? 'Save allergy' : 'Add allergy'
                            }}
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            type="button"
                            @click="resetAllergyForm"
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            </section>

            <div
                v-else
                :class="{ hidden: section === 'problems' }"
                class="rounded-md border border-warning/25 bg-warning-wash px-3 py-2 text-sm text-warning-strong"
            >
                Allergy information is unavailable for this consultation. Do not
                interpret this as no known allergies.
            </div>

            <section
                v-if="problems"
                :class="{ hidden: section === 'allergies' }"
                class="min-w-0 space-y-2 border-t p-4 sm:order-first sm:border-t-0 xl:order-none xl:border-t"
                aria-labelledby="problems-heading"
            >
                <div
                    class="space-y-1"
                    data-testid="underlying-conditions-summary"
                >
                    <div class="flex min-h-7 items-start">
                        <h3 id="problems-heading" class="text-sm font-semibold">
                            Underlying conditions
                        </h3>
                    </div>
                    <p
                        class="text-xs leading-[18.75px] text-muted-foreground"
                        title="No automated medicine checks. No active structured conditions recorded does not imply that no medical conditions exist."
                    >
                        <template v-if="problems.merged?.length">
                            This record: {{ problems.active.length }} active ·
                            {{ problems.resolved.length }} resolved. From merged
                            records:
                            <span
                                :class="
                                    mergedActiveCount ? 'text-foreground' : ''
                                "
                                data-test="merged-active-count"
                                >{{ mergedActiveCount }} active</span
                            >
                            · {{ mergedResolvedCount }} resolved
                        </template>
                        <template v-else>
                            {{ problems.active.length }} active ·
                            {{ problems.resolved.length }} resolved
                        </template>
                    </p>
                    <div class="flex min-h-[30px] items-center">
                        <Button
                            v-if="problems.canUpdate"
                            size="sm"
                            variant="outline"
                            type="button"
                            @click="showProblemForm = true"
                        >
                            <Plus class="size-3.5" /> Add problem
                        </Button>
                    </div>
                </div>

                <details v-if="problems.active.length" class="divide-y">
                    <summary class="cursor-pointer text-xs">
                        Condition details
                    </summary>
                    <div
                        v-for="record in problems.active"
                        :key="record.publicId"
                        class="grid gap-1 py-2 text-sm sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start sm:gap-3"
                    >
                        <div class="min-w-0">
                            <div class="font-medium">
                                {{ record.condition }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                <span v-if="record.conditionCode">
                                    {{ record.codeSystem }}
                                    {{ record.conditionCode }} ·
                                </span>
                                Onset:
                                {{
                                    record.onsetDate
                                        ? formatDate(record.onsetDate)
                                        : 'Not recorded'
                                }}
                            </div>
                        </div>
                        <div
                            v-if="problems.canUpdate"
                            class="flex flex-wrap gap-1 sm:justify-end"
                        >
                            <Button
                                size="sm"
                                variant="ghost"
                                type="button"
                                @click="startProblemEdit(record)"
                            >
                                Edit
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                type="button"
                                :disabled="problemBusy"
                                @click="
                                    requestConfirmation(
                                        'problem-resolve',
                                        record,
                                    )
                                "
                            >
                                Resolve
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                type="button"
                                class="text-destructive hover:text-destructive"
                                :disabled="problemBusy"
                                @click="
                                    requestConfirmation(
                                        'problem-entered-in-error',
                                        record,
                                    )
                                "
                            >
                                Entered in error
                            </Button>
                        </div>
                    </div>
                </details>

                <details
                    v-if="problems.resolved.length"
                    class="border-t pt-2 text-sm text-muted-foreground"
                >
                    <summary
                        class="cursor-pointer font-medium text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        Resolved problems ({{ problems.resolved.length }})
                    </summary>
                    <div
                        v-for="record in problems.resolved"
                        :key="record.publicId"
                        class="grid gap-1 border-t py-2 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:gap-2"
                    >
                        <span>
                            {{ record.condition }} · Resolved
                            {{ record.resolvedDate ?? 'date not recorded' }}
                        </span>
                        <Button
                            v-if="problems.canUpdate"
                            size="sm"
                            variant="ghost"
                            type="button"
                            class="text-destructive hover:text-destructive"
                            :disabled="problemBusy"
                            @click="
                                requestConfirmation(
                                    'problem-entered-in-error',
                                    record,
                                )
                            "
                        >
                            Entered in error
                        </Button>
                    </div>
                </details>

                <details
                    v-if="problems.merged?.length"
                    class="border-t pt-2 text-sm text-muted-foreground"
                    data-test="merged-problems"
                    :open="mergedActiveCount > 0"
                >
                    <summary
                        :id="mergedHeadingId"
                        class="cursor-pointer font-medium text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        From merged records ({{ problems.merged.length }})
                    </summary>
                    <div role="group" :aria-labelledby="mergedHeadingId">
                        <p class="pt-1 text-xs">
                            Read-only. To change one, a doctor records it again
                            on this record.
                        </p>
                        <p v-if="problems.mergedTruncated" class="pt-1 text-xs">
                            Showing the {{ problems.merged.length }} most
                            recent.
                        </p>
                        <div
                            v-for="record in problems.merged"
                            :key="record.key"
                            class="grid gap-1 border-t py-2 text-sm"
                        >
                            <span
                                class="font-medium break-words text-foreground"
                                >{{ record.condition }}</span
                            >
                            <span class="text-xs">
                                From
                                <span class="font-mono">{{
                                    record.fromPatientNumber ?? 'merged record'
                                }}</span>
                                ·
                                <template v-if="record.status === 'active'"
                                    ><span class="text-foreground">Active</span
                                    ><template v-if="record.onsetDate">
                                        · Onset:
                                        {{
                                            formatDate(record.onsetDate)
                                        }}</template
                                    ></template
                                >
                                <template v-else
                                    >Resolved
                                    {{
                                        record.resolvedDate ??
                                        'date not recorded'
                                    }}</template
                                >
                            </span>
                        </div>
                    </div>
                </details>

                <form
                    v-if="showProblemForm && problems.canUpdate"
                    class="grid items-start gap-2 rounded-md border bg-card-quiet p-3 sm:grid-cols-2"
                    @submit.prevent="saveProblem"
                >
                    <label class="text-sm sm:col-span-2">
                        <span>Condition</span>
                        <input
                            v-model="problemForm.condition_text"
                            maxlength="500"
                            required
                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                        />
                    </label>
                    <label class="text-sm">
                        <span>Condition code</span>
                        <input
                            v-model="problemForm.condition_code"
                            maxlength="50"
                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                        />
                    </label>
                    <label class="text-sm">
                        <span>Code system</span>
                        <input
                            v-model="problemForm.code_system"
                            maxlength="50"
                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                        />
                    </label>
                    <label class="text-sm">
                        <span>Onset date</span>
                        <DateField v-model="problemForm.onset_date" />
                    </label>
                    <p
                        v-if="Object.keys(problemForm.errors).length"
                        class="text-xs text-destructive sm:col-span-2"
                    >
                        Review the highlighted Problem information and try
                        again.
                    </p>
                    <div class="flex gap-2 sm:col-span-2">
                        <Button size="sm" :disabled="problemForm.processing">
                            {{
                                editingProblem ? 'Save problem' : 'Add problem'
                            }}
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            type="button"
                            @click="resetProblemForm"
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            </section>

            <div
                v-else
                class="rounded-md border px-3 py-2 text-sm text-muted-foreground"
            >
                Structured Problem List information is unavailable for this
                consultation.
            </div>
        </div>
        <ClinicalSafetyConfirmDialog
            :open="confirmationOpen"
            :kind="confirmationKind"
            :visit-number="visitNumber"
            :branch-id="branchId"
            :profile-lock-version="allergies?.profileLockVersion"
            :record-public-id="confirmationRecord?.publicId"
            :record-lock-version="
                confirmationRecord && 'lockVersion' in confirmationRecord
                    ? confirmationRecord.lockVersion
                    : null
            "
            :record-label="
                confirmationRecord && 'allergen' in confirmationRecord
                    ? confirmationRecord.allergen
                    : confirmationRecord && 'condition' in confirmationRecord
                      ? confirmationRecord.condition
                      : undefined
            "
            @update:open="confirmationOpen = $event"
            @processing="handleConfirmationProcessing"
        />
    </section>
</template>
