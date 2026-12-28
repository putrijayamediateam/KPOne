<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, Check } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import ClinicalSafetyConfirmDialog from '@/components/clinical/ClinicalSafetyConfirmDialog.vue';
import type { ClinicalAllergyRecord, ClinicalAllergySafety } from '@/types';

// Owner, 28 Dec 2026 (design A): allergies are recorded in the blue card, in one place. A press records the answer and
// reviews it for this consultation together, so there is no pop-up and no separate Review button.
const props = defineProps<{
    visitNumber: string;
    branchId: number;
    allergies: ClinicalAllergySafety | null;
}>();

const baseUrl = computed(
    () =>
        `/visits/${encodeURIComponent(props.visitNumber)}/encounter/allergies`,
);
const busy = ref(false);
const error = ref('');
const changing = ref(false);
const formOpen = ref(false);
const editing = ref<string | null>(null);
const wrongRecord = ref<ClinicalAllergyRecord | null>(null);
const categoryFromName = ref(false);
const allergenInput = ref<HTMLInputElement | null>(null);
const reviewed = computed(
    () => props.allergies?.encounterReview?.isCurrent === true,
);

const commonAllergens: { name: string; category: 'medication' | 'food' }[] = [
    { name: 'Penicillin', category: 'medication' },
    { name: 'NSAID', category: 'medication' },
    { name: 'Sulfa', category: 'medication' },
    { name: 'Aspirin', category: 'medication' },
    { name: 'Seafood', category: 'food' },
    { name: 'Egg', category: 'food' },
    { name: 'Peanut', category: 'food' },
];
const severities = ['mild', 'moderate', 'severe'] as const;

const form = useForm({
    allergen_text: '',
    category: '' as '' | 'medication' | 'food' | 'environmental' | 'other',
    reaction_text: '',
    severity: '' as '' | 'mild' | 'moderate' | 'severe',
});

const describe = (record: ClinicalAllergyRecord) => {
    const detail = [record.reaction, record.severity]
        .filter(Boolean)
        .join(', ');

    return detail ? `${record.allergen} (${detail})` : record.allergen;
};
const line = computed(() => {
    const status = props.allergies?.status;

    if (status === 'has_allergies') {
        return {
            text: `Allergic to: ${props.allergies?.records.map(describe).join(', ')}`,
            tone: 'text-[#c7141f] dark:text-red-400',
        };
    }

    const amber = 'text-[#8a5a00] dark:text-amber-300';

    if (status === 'no_known_allergies') {
        return {
            text: 'No known allergies',
            tone: reviewed.value ? 'text-[#1d7a3a] dark:text-green-400' : amber,
        };
    }

    return {
        text: props.allergies?.canUpdate
            ? 'Any allergies?'
            : 'Allergy status not yet reviewed',
        tone: amber,
    };
});

const version = () => ({
    expected_branch_id: props.branchId,
    profile_lock_version: props.allergies?.profileLockVersion ?? null,
});
const andReview = (): Record<string, boolean> =>
    props.allergies?.canReview ? { review: true } : {};
const send = (path: string, data: Record<string, number | boolean | null>) => {
    if (busy.value) {
        return;
    }

    busy.value = true;
    error.value = '';
    router.post(`${baseUrl.value}/${path}`, data, {
        preserveScroll: true,
        onSuccess: close,
        onError: (errors) => {
            error.value =
                Object.values(errors)[0] ??
                'The allergy answer was not saved. Try again.';
        },
        onFinish: () => (busy.value = false),
    });
};
const recordNone = () => send('no-known', { ...version(), ...andReview() });
const stillCorrect = () => send('review', version());

const openForm = (record: ClinicalAllergyRecord | null = null) => {
    editing.value = record?.publicId ?? null;
    form.allergen_text = record?.allergen ?? '';
    form.category = record?.category ?? '';
    form.reaction_text = record?.reaction ?? '';
    form.severity = record?.severity ?? '';
    form.clearErrors();
    categoryFromName.value = false;
    formOpen.value = true;
    void nextTick(() => allergenInput.value?.focus());
};
const close = () => {
    formOpen.value = false;
    changing.value = false;
    editing.value = null;
    error.value = '';
};
const change = () => {
    changing.value = true;

    if (!props.allergies?.records.length) {
        openForm();
    }
};
const choose = (item: (typeof commonAllergens)[number]) => {
    form.allergen_text = item.name;
    form.category = item.category;
    categoryFromName.value = true;
};
const typed = () => {
    const known = commonAllergens.find(
        (item) =>
            item.name.toLowerCase() === form.allergen_text.trim().toLowerCase(),
    );

    // Only a category taken from a common name is cleared; one already on the record is kept.
    if (known || categoryFromName.value) {
        form.category = known?.category ?? '';
    }

    categoryFromName.value = known !== undefined;
};
const save = () => {
    if (!form.allergen_text.trim() || form.processing) {
        return;
    }

    const options = { preserveScroll: true, onSuccess: close };
    form.transform((data) => ({ ...data, ...version(), ...andReview() }));

    if (editing.value) {
        form.patch(
            `${baseUrl.value}/${encodeURIComponent(editing.value)}`,
            options,
        );
    } else {
        form.post(baseUrl.value, options);
    }
};
const formError = computed(() => Object.values(form.errors)[0] ?? '');
const box =
    'h-10 w-full rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] border-input bg-card px-3 text-foreground outline-none focus-visible:!border-[#007aff] focus-visible:ring-3 focus-visible:ring-ring/40 dark:!border-white/20';
</script>

<template>
    <p
        v-if="!allergies"
        class="text-[13px] font-semibold text-[#8a5a00] dark:text-amber-300"
    >
        Allergy information is unavailable for this consultation. Do not
        interpret this as no known allergies.
    </p>
    <div v-else class="space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p
                class="flex min-w-0 flex-1 items-start gap-1.5 text-[14px] font-bold"
                :class="line.tone"
                data-testid="allergy-status"
            >
                <Check
                    v-if="reviewed && allergies.status === 'no_known_allergies'"
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <AlertTriangle
                    v-else
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span class="min-w-0 break-words"
                    >{{ line.text
                    }}<template v-if="allergies.status !== 'unknown'">{{
                        reviewed
                            ? ' · reviewed for this consultation'
                            : ' · review required'
                    }}</template></span
                >
            </p>
            <div v-if="!formOpen" class="flex flex-wrap gap-2">
                <button
                    v-if="allergies.status === 'unknown' && allergies.canUpdate"
                    type="button"
                    class="allergy-pill allergy-pill-main"
                    :disabled="busy"
                    data-testid="no-known-allergies"
                    @click="recordNone"
                >
                    No known allergies
                </button>
                <button
                    v-if="
                        allergies.status !== 'unknown' &&
                        !reviewed &&
                        allergies.canReview
                    "
                    type="button"
                    class="allergy-pill allergy-pill-main"
                    :disabled="busy"
                    data-testid="allergies-still-correct"
                    @click="stillCorrect"
                >
                    Still correct
                </button>
                <template v-if="allergies.canUpdate">
                    <button
                        v-if="allergies.status !== 'no_known_allergies'"
                        type="button"
                        class="allergy-pill"
                        :disabled="busy"
                        data-testid="add-allergy"
                        @click="openForm()"
                    >
                        + Add allergy
                    </button>
                    <button
                        v-if="allergies.status !== 'unknown'"
                        type="button"
                        class="allergy-pill"
                        :aria-expanded="changing"
                        @click="changing ? close() : change()"
                    >
                        {{ changing ? 'Done' : 'Change' }}
                    </button>
                </template>
            </div>
        </div>

        <p v-if="error" role="alert" class="text-xs text-destructive">
            {{ error }}
        </p>

        <ul
            v-if="changing && !formOpen && allergies.records.length"
            class="divide-y divide-border/70 border-t border-border/70"
        >
            <li
                v-for="record in allergies.records"
                :key="record.publicId"
                class="flex flex-wrap items-center justify-between gap-2 py-2 text-[13px]"
            >
                <span class="min-w-0 font-semibold break-words">{{
                    describe(record)
                }}</span>
                <span class="flex gap-2">
                    <button
                        type="button"
                        class="allergy-pill"
                        :disabled="busy"
                        @click="openForm(record)"
                    >
                        Edit
                    </button>
                    <button
                        type="button"
                        class="allergy-pill !text-destructive"
                        :disabled="busy"
                        @click="wrongRecord = record"
                    >
                        Entered in error
                    </button>
                </span>
            </li>
        </ul>

        <form
            v-if="formOpen && allergies.canUpdate"
            class="space-y-2.5 border-t border-border/70 pt-2.5"
            data-testid="allergy-form"
            @submit.prevent="save"
        >
            <div class="grid gap-2.5 sm:grid-cols-2">
                <label class="block text-xs text-muted-foreground">
                    <span class="mb-1 block">Allergic to</span>
                    <input
                        ref="allergenInput"
                        v-model="form.allergen_text"
                        maxlength="500"
                        required
                        autocomplete="off"
                        class="border-input bg-card focus-visible:ring-3"
                        :class="box"
                        @input="typed"
                    />
                </label>
                <label class="block text-xs text-muted-foreground">
                    <span class="mb-1 block">Reaction (optional)</span>
                    <input
                        v-model="form.reaction_text"
                        maxlength="1000"
                        autocomplete="off"
                        placeholder="Rash, swelling, short of breath"
                        class="border-input bg-card focus-visible:ring-3"
                        :class="box"
                    />
                </label>
            </div>
            <div
                class="flex flex-wrap gap-1.5"
                role="group"
                aria-label="Common allergies"
            >
                <button
                    v-for="item in commonAllergens"
                    :key="item.name"
                    type="button"
                    class="allergy-pill"
                    :class="{
                        'allergy-pill-main': form.allergen_text === item.name,
                    }"
                    :aria-pressed="form.allergen_text === item.name"
                    @click="choose(item)"
                >
                    {{ item.name }}
                </button>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div
                    class="flex flex-wrap items-center gap-1.5"
                    role="group"
                    aria-label="Severity"
                >
                    <span class="mr-1 text-xs text-muted-foreground"
                        >Severity (optional)</span
                    >
                    <button
                        v-for="level in severities"
                        :key="level"
                        type="button"
                        class="allergy-pill capitalize"
                        :class="{
                            'allergy-pill-main': form.severity === level,
                        }"
                        :aria-pressed="form.severity === level"
                        @click="
                            form.severity = form.severity === level ? '' : level
                        "
                    >
                        {{ level }}
                    </button>
                </div>
                <div class="flex gap-2">
                    <button type="button" class="allergy-pill" @click="close">
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="allergy-pill allergy-pill-main"
                        :disabled="
                            form.processing || !form.allergen_text.trim()
                        "
                    >
                        {{ form.processing ? 'Saving…' : 'Save allergy' }}
                    </button>
                </div>
            </div>
            <p v-if="formError" role="alert" class="text-xs text-destructive">
                {{ formError }}
            </p>
        </form>

        <ClinicalSafetyConfirmDialog
            :open="wrongRecord !== null"
            :kind="wrongRecord ? 'allergy-entered-in-error' : null"
            :visit-number="visitNumber"
            :branch-id="branchId"
            :profile-lock-version="allergies.profileLockVersion"
            :record-public-id="wrongRecord?.publicId"
            :record-label="wrongRecord?.allergen"
            @update:open="$event || (wrongRecord = null)"
            @processing="busy = $event"
        />
    </div>
</template>

<style scoped>
/* One size and one border for every button here; the page's own button rule is overridden on purpose. */
.allergy-pill {
    height: 34px !important;
    border: 1px solid
        color-mix(in srgb, var(--color-foreground) 15%, transparent);
    border-radius: 9999px;
    background: var(--color-card);
    padding-inline: 14px !important;
    color: var(--color-foreground);
    font-size: 13px !important;
    font-weight: 600;
    white-space: nowrap;
}
.allergy-pill:hover:not(:disabled) {
    background: var(--color-muted);
}
.allergy-pill:disabled {
    opacity: 0.5;
}
.allergy-pill-main,
.allergy-pill-main:hover:not(:disabled) {
    border-color: #006ae0;
    background: #006ae0;
    color: #fff;
}
input {
    height: 40px !important;
    font-size: 14px !important;
    font-weight: 500;
}
</style>
