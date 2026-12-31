<script setup lang="ts">
// One training: its details, who is on it, the attendance and the certificates (owner, 28 Dec 2026, idea 18).
import { router } from '@inertiajs/vue3';
import { computed, ref, useTemplateRef } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import { Button } from '@/components/ui/button';
import { ErrorState } from '@/components/ui/state';
import { dots, HR_CHIP, HR_LINK, hrDate } from '@/lib/hr-ui';
import { myr } from '@/types/billing';
import {
    ATTENDANCE,
    hoursWords,
    TRAINING_STATUS,
    trainingStatus,
} from './training';
import type { Participant, Training } from './training';

const props = defineProps<{
    training: Training;
    today: string;
    types: Record<string, string>;
    errors: Record<string, string | undefined>;
}>();
const emit = defineEmits<{ edit: []; people: []; cancel: [] }>();
const open = defineModel<boolean>('open', { required: true });

const status = computed(() => trainingStatus(props.training, props.today));
const started = computed(
    () => !props.training.cancelled && props.training.heldOn <= props.today,
);
const facts = computed(() => [
    { label: 'Date', value: hrDate(props.training.heldOn) },
    { label: 'Hours', value: String(props.training.hours) },
    { label: 'Cost', value: myr(props.training.costSen) },
    {
        label: 'HRD Corp',
        value: props.training.hrdClaimable ? 'Claimable' : 'Not claimable',
    },
]);

// Marks not saved yet, on top of the saved ones.
const marks = ref<Record<string, string>>({});
const mark = (p: Participant) => marks.value[p.id] ?? p.status;
const canMark = (p: Participant) =>
    started.value && !p.refusal && !p.documentId;
const changed = computed(() =>
    Object.fromEntries(
        props.training.participants
            .filter((p) => canMark(p) && mark(p) !== p.status)
            .map((p) => [p.id, mark(p)]),
    ),
);
const unmarked = computed(() =>
    props.training.participants.filter(
        (p) => canMark(p) && mark(p) === 'registered',
    ),
);
const allAttended = () =>
    unmarked.value.forEach((p) => (marks.value[p.id] = 'attended'));

const busy = ref(false);
const failure = computed(
    () =>
        props.errors.marks ??
        props.errors.file ??
        props.errors.training ??
        props.errors.records,
);
const post = (
    path: string,
    data: Record<string, string | Record<string, string> | File>,
    done?: () => void,
) => {
    busy.value = true;
    router.post(
        `/hr/training/${props.training.id}/${path}`,
        {
            ...data,
            expected_lock_version: props.training.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: done,
            onFinish: () => (busy.value = false),
        },
    );
};
const save = () =>
    post('attendance', { marks: changed.value }, () => (marks.value = {}));

const picker = useTemplateRef<HTMLInputElement>('picker');
const target = ref('');
const pick = (p: Participant) => {
    target.value = p.id;
    picker.value?.click();
};
const upload = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (file) {
        post(`participants/${target.value}/certificate`, { file });
    }
};
const CHOICES = [
    { value: 'attended', label: 'Attended' },
    { value: 'absent', label: 'Absent' },
];
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        title="Training details"
        :hero="{
            label: types[training.type],
            value: training.title,
            detail: dots(training.provider, hoursWords(training.hours)),
        }"
        width="sm:max-w-[680px]"
        data-test="training-detail"
    >
        <ErrorState v-if="failure" :message="failure" />
        <dl
            class="grid grid-cols-2 gap-x-3 gap-y-2 rounded-[14px] bg-muted/60 px-3.5 py-3 text-[13.5px] sm:grid-cols-4 [&_dd]:font-semibold [&_dt]:text-xs [&_dt]:text-muted-foreground"
        >
            <div v-for="f in facts" :key="f.label">
                <dt>{{ f.label }}</dt>
                <dd>{{ f.value }}</dd>
            </div>
        </dl>
        <section aria-labelledby="training-people">
            <div class="flex min-h-9 flex-wrap items-center gap-x-3 gap-y-1">
                <h3 id="training-people" class="text-[14.5px] font-semibold">
                    Participants
                </h3>
                <span :class="HR_CHIP[TRAINING_STATUS[status].tone]">{{
                    TRAINING_STATUS[status].label
                }}</span>
                <button
                    v-if="unmarked.length > 1"
                    type="button"
                    :class="HR_LINK.blue"
                    class="ml-auto"
                    data-test="mark-all"
                    @click="allAttended"
                >
                    Mark all as attended
                </button>
            </div>
            <ul class="divide-y divide-border/60">
                <li
                    v-for="p in training.participants"
                    :key="p.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1.5 py-2.5"
                    data-test="participant"
                >
                    <div class="min-w-0 flex-1 basis-40">
                        <p class="text-[14px] font-semibold break-words">
                            {{ p.name }}
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ (started && p.refusal) || p.role }}
                        </p>
                    </div>
                    <template
                        v-if="
                            !training.cancelled &&
                            p.status === 'attended' &&
                            mark(p) === 'attended'
                        "
                    >
                        <a
                            v-if="p.documentId"
                            :href="`/hr/records/${p.workerId}/documents/${p.documentId}`"
                            :class="HR_LINK.blue"
                            title="Opening a document is recorded."
                            >View certificate</a
                        >
                        <button
                            v-if="!p.refusal"
                            type="button"
                            :class="HR_LINK.blue"
                            :disabled="busy"
                            :aria-label="`${p.documentId ? 'Replace' : 'Add'} certificate for ${p.name}`"
                            data-test="certificate"
                            @click="pick(p)"
                        >
                            {{ p.documentId ? 'Replace' : 'Add certificate' }}
                        </button>
                    </template>
                    <button
                        v-else-if="
                            !training.cancelled &&
                            p.status === 'registered' &&
                            mark(p) === 'registered' &&
                            training.participants.length > 1
                        "
                        type="button"
                        :class="HR_LINK.red"
                        :disabled="busy"
                        :aria-label="`Remove ${p.name}`"
                        @click="post(`participants/${p.id}/remove`, {})"
                    >
                        Remove
                    </button>
                    <PolicyTabs
                        v-if="canMark(p)"
                        :model-value="mark(p)"
                        :options="CHOICES"
                        :label="`Attendance of ${p.name}`"
                        :remember="`training-${p.id}`"
                        @update:model-value="(v) => (marks[p.id] = v)"
                    />
                    <span v-else :class="HR_CHIP[ATTENDANCE[p.status].tone]">{{
                        ATTENDANCE[p.status].label
                    }}</span>
                </li>
            </ul>
            <input
                ref="picker"
                type="file"
                accept="application/pdf,image/jpeg,image/png"
                class="sr-only"
                tabindex="-1"
                aria-label="Certificate file"
                @change="upload"
            />
        </section>
        <template v-if="!training.cancelled" #more>
            <button
                type="button"
                data-test="training-edit"
                @click="emit('edit')"
            >
                Edit training
            </button>
            <button
                type="button"
                data-test="training-add-people"
                @click="emit('people')"
            >
                Add participants
            </button>
            <button
                v-if="
                    training.participants.every(
                        (p) => p.status === 'registered',
                    )
                "
                type="button"
                class="text-destructive"
                data-test="training-cancel"
                @click="emit('cancel')"
            >
                Cancel training
            </button>
        </template>
        <template #foot>
            <Button variant="outline" @click="open = false">Close</Button>
            <Button
                v-if="unmarked.length || Object.keys(changed).length"
                :disabled="busy || !Object.keys(changed).length"
                data-test="save-attendance"
                @click="save"
                >{{ busy ? 'Saving…' : 'Save attendance' }}</Button
            >
        </template>
    </HrFormDialog>
</template>
