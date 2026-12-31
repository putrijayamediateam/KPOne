<script setup lang="ts">
// Add or edit a training, or add people to one (owner, 28 Dec 2026, prototype idea 18).
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ErrorState } from '@/components/ui/state';
import { dots, HR_LINK, hrDate } from '@/lib/hr-ui';
import { hoursWords } from './training';
import type { Person, Training } from './training';

const props = defineProps<{
    mode: 'add' | 'edit' | 'people';
    training: Training | null;
    people: Person[];
    types: Record<string, string>;
    errors: Record<string, string | undefined>;
}>();
const emit = defineEmits<{ saved: [] }>();
const open = defineModel<boolean>('open', { required: true });

const t = props.training;
const form = reactive({
    title: t?.title ?? '',
    type: t?.type ?? 'in_house',
    provider: t?.provider ?? '',
    held_on: t?.heldOn ?? '',
    hours: t ? String(t.hours) : '',
    cost: t ? (t.costSen / 100).toFixed(2) : '',
    hrd_claimable: t?.hrdClaimable ?? false,
});
const chosen = ref<string[]>([]);
const processing = ref(false);
const key = crypto.randomUUID();

const typeOptions = computed(() =>
    Object.entries(props.types).map(([value, label]) => ({ value, label })),
);
const groups = computed(() => {
    const on = new Set(props.training?.participants.map((p) => p.workerId));
    const left = props.people.filter((p) => !on.has(p.id));

    return [...new Set(left.map((p) => p.branch ?? 'No branch'))]
        .sort()
        .map((branch) => ({
            branch,
            people: left.filter((p) => (p.branch ?? 'No branch') === branch),
        }));
});
const toggle = (id: string) =>
    (chosen.value = chosen.value.includes(id)
        ? chosen.value.filter((x) => x !== id)
        : [...chosen.value, id]);
const allIn = (people: Person[]) =>
    people.every((p) => chosen.value.includes(p.id));
const toggleAll = (people: Person[]) => {
    const ids = people.map((p) => p.id);
    const rest = chosen.value.filter((id) => !ids.includes(id));
    chosen.value = allIn(people) ? rest : [...rest, ...ids];
};
const count = computed(
    () =>
        `${chosen.value.length} ${chosen.value.length === 1 ? 'participant' : 'participants'}`,
);

const TITLES = {
    add: 'Add training',
    edit: 'Edit training',
    people: 'Add participants',
};
const send = () => {
    processing.value = true;
    const base = `/hr/training${t ? `/${t.id}` : ''}`;
    router.visit(props.mode === 'people' ? `${base}/participants` : base, {
        method: props.mode === 'edit' ? 'put' : 'post',
        data: {
            ...(props.mode === 'people' ? {} : form),
            ...(props.mode === 'edit' ? {} : { workers: chosen.value }),
            ...(t ? { expected_lock_version: t.lockVersion } : {}),
            idempotency_key: key,
        },
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('saved'),
        onFinish: () => (processing.value = false),
    });
};
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        :title="TITLES[mode]"
        :hero="{
            label: types[form.type] ?? 'Training',
            value: form.title.trim() || 'New training',
            detail:
                dots(
                    form.held_on && hrDate(form.held_on),
                    Number(form.hours) > 0 && hoursWords(Number(form.hours)),
                    chosen.length > 0 && count,
                ) || undefined,
        }"
        width="sm:max-w-[680px]"
        data-test="training-form"
    >
        <form
            id="training-form"
            class="flex flex-col gap-4"
            @submit.prevent="send"
        >
            <ErrorState
                v-if="errors.training || errors.records"
                :message="errors.training ?? errors.records ?? ''"
            />
            <div
                v-if="mode !== 'people'"
                class="grid items-start gap-x-3 gap-y-4 sm:grid-cols-6"
            >
                <div class="grid gap-1.5 sm:col-span-6">
                    <Label for="training-title">Training title *</Label>
                    <Input
                        id="training-title"
                        v-model="form.title"
                        maxlength="160"
                        autocomplete="off"
                        :aria-invalid="!!errors.title"
                    />
                    <InputError :message="errors.title" />
                </div>
                <div class="grid gap-1.5 sm:col-span-6">
                    <p class="text-[13px] font-semibold">Type *</p>
                    <PolicyTabs
                        v-model="form.type"
                        :options="typeOptions"
                        label="Type"
                        remember="hr-training-type"
                    />
                    <InputError :message="errors.type" />
                </div>
                <div class="grid gap-1.5 sm:col-span-3">
                    <Label for="training-provider">Trainer or provider *</Label>
                    <Input
                        id="training-provider"
                        v-model="form.provider"
                        maxlength="120"
                        autocomplete="off"
                        :aria-invalid="!!errors.provider"
                    />
                    <InputError :message="errors.provider" />
                </div>
                <div class="grid gap-1.5 sm:col-span-3">
                    <Label for="training-date">Date *</Label>
                    <DateField
                        id="training-date"
                        v-model="form.held_on"
                        :aria-invalid="!!errors.held_on"
                    />
                    <InputError :message="errors.held_on" />
                </div>
                <div class="grid gap-1.5 sm:col-span-3">
                    <Label for="training-hours">Hours *</Label>
                    <Input
                        id="training-hours"
                        v-model="form.hours"
                        inputmode="decimal"
                        autocomplete="off"
                        :aria-invalid="!!errors.hours"
                    />
                    <InputError :message="errors.hours" />
                </div>
                <div class="grid gap-1.5 sm:col-span-3">
                    <Label for="training-cost">Cost (RM)</Label>
                    <Input
                        id="training-cost"
                        v-model="form.cost"
                        inputmode="decimal"
                        placeholder="0.00"
                        autocomplete="off"
                        :aria-invalid="!!errors.cost"
                    />
                    <InputError :message="errors.cost" />
                </div>
                <label
                    class="flex min-h-11 w-fit cursor-pointer items-center gap-2 text-[13.5px] sm:col-span-6 sm:min-h-8"
                >
                    <input
                        v-model="form.hrd_claimable"
                        type="checkbox"
                        class="size-4"
                    />
                    Claimable from HRD Corp
                </label>
            </div>
            <fieldset v-if="mode !== 'edit'" class="min-w-0">
                <legend class="mb-2 text-[13px] font-semibold">
                    Participants *
                </legend>
                <div class="flex flex-col gap-3">
                    <div v-for="g in groups" :key="g.branch">
                        <div
                            class="mb-1 flex flex-wrap items-center justify-between gap-x-3"
                        >
                            <span class="text-[12.5px] text-muted-foreground">{{
                                g.branch
                            }}</span>
                            <button
                                type="button"
                                :class="HR_LINK.blue"
                                :aria-label="`${allIn(g.people) ? 'Clear' : 'Select all'} ${g.branch}`"
                                @click="toggleAll(g.people)"
                            >
                                {{ allIn(g.people) ? 'Clear' : 'Select all' }}
                            </button>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="p in g.people"
                                :key="p.id"
                                type="button"
                                class="kp-multi"
                                :aria-pressed="chosen.includes(p.id)"
                                data-test="training-person"
                                @click="toggle(p.id)"
                            >
                                {{ p.name }}
                            </button>
                        </div>
                    </div>
                    <p
                        v-if="!groups.length"
                        class="text-[13px] text-muted-foreground"
                    >
                        Everyone is already registered.
                    </p>
                </div>
                <InputError class="mt-1.5" :message="errors.workers" />
            </fieldset>
        </form>
        <template #foot>
            <Button type="button" variant="outline" @click="open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="training-form"
                :disabled="processing || (mode === 'people' && !chosen.length)"
                data-test="training-save"
                >{{
                    processing
                        ? 'Saving…'
                        : mode === 'people' && chosen.length
                          ? `Add ${count}`
                          : mode === 'edit'
                            ? 'Save changes'
                            : TITLES[mode]
                }}</Button
            >
        </template>
    </HrFormDialog>
</template>
