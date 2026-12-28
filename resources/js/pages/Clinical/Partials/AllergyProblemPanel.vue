<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import ClinicalSafetyConfirmDialog from '@/components/clinical/ClinicalSafetyConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { formatDate } from '@/lib/presentation';
import type { ClinicalProblemList, ClinicalProblemRecord } from '@/types';

const props = defineProps<{
    visitNumber: string;
    branchId: number;
    problems: ClinicalProblemList | null;
}>();

type ClinicalSafetyConfirmationKind =
    'problem-resolve' | 'problem-entered-in-error';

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
const problemBusy = ref(false);
const showProblemForm = ref(false);
const editingProblem = ref<string | null>(null);
const confirmationOpen = ref(false);
const confirmationKind = ref<ClinicalSafetyConfirmationKind | null>(null);
const confirmationRecord = ref<ClinicalProblemRecord | null>(null);
const problemForm = useForm({
    expected_branch_id: props.branchId,
    lock_version: null as number | null,
    condition_text: '',
    condition_code: '',
    code_system: '',
    onset_date: '',
});

const requestConfirmation = (
    kind: ClinicalSafetyConfirmationKind,
    record: ClinicalProblemRecord | null = null,
) => {
    confirmationKind.value = kind;
    confirmationRecord.value = record;
    confirmationOpen.value = true;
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
        aria-label="Conditions"
        class="space-y-3"
        title="Longitudinal clinical safety information for the current Patient."
    >
        <div>
            <section
                v-if="problems"
                class="min-w-0 space-y-2 p-4"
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
            :record-public-id="confirmationRecord?.publicId"
            :record-lock-version="confirmationRecord?.lockVersion ?? null"
            :record-label="confirmationRecord?.condition"
            @update:open="confirmationOpen = $event"
            @processing="problemBusy = $event"
        />
    </section>
</template>
