<script setup lang="ts">
// HR-7b Runs tab (HR-PLAN 16.9; owner pick B, 29 Dec 2026): the month and its five steps, with every earlier run behind
// Past payrolls. Managers' own pay and locums stay outside KPJaya in v1.
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { useRunsTab } from '@/composables/hr/useRunsTab';
import type { RunsTabProps } from '@/composables/hr/useRunsTab';
import { dots, HR_CHIP, HR_NOTE } from '@/lib/hr-ui';
import { myr } from '@/types/billing';
import MonthSteps from './MonthSteps.vue';
import { on, runTone, runWords } from './types';

const props = defineProps<RunsTabProps>();
const {
    errors,
    form,
    kinds,
    prepare,
    open,
    ask,
    show,
    busy,
    prepareMonth,
    back,
} = useRunsTab(props);

const past = ref(false);
const lastLocked = computed(
    () => props.runs.find((r) => r.status === 'locked') ?? null,
);
const kindWord = (kind: string) =>
    kinds.find((k) => k.value === kind)?.label ?? kind;
const peopleWord = (count: number) =>
    `${count} ${count === 1 ? 'person' : 'people'}`;
const refusal = computed(() =>
    !props.ready || !props.close.group
        ? 'Add a pay group, pay profiles and checked tables first.'
        : props.prepareRefusal,
);
// The Prepare a run card repeats what is chosen.
const formHero = computed(() => ({
    label: kindWord(form.kind),
    value:
        props.months.find((m) => m.value === form.month)?.label ??
        'Choose a month',
    detail:
        props.groups.find((g) => g.value === form.group)?.label ??
        'Choose a pay group',
}));
const askAnother = () => {
    past.value = false;
    ask();
};
const ARROW =
    'inline-flex min-h-11 cursor-pointer items-center gap-1 px-3 text-[13px] font-semibold hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4" data-test="payroll-runs">
        <div class="flex flex-wrap items-center gap-2">
            <div
                class="flex overflow-hidden rounded-full border border-border bg-card"
            >
                <button
                    type="button"
                    :class="ARROW"
                    :aria-label="close.previous.label"
                    :title="close.previous.label"
                    data-test="close-previous"
                    @click="show(close.previous.month)"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                </button>
                <span
                    class="inline-flex items-center px-1 text-[13.5px] font-semibold"
                    >{{ close.monthLabel }}</span
                >
                <button
                    type="button"
                    :class="[ARROW, !close.next && 'opacity-35']"
                    :disabled="!close.next"
                    :aria-label="close.next?.label ?? 'No later month'"
                    :title="close.next?.label"
                    data-test="close-next"
                    @click="close.next && show(close.next.month)"
                >
                    <ChevronRight class="size-4" aria-hidden="true" />
                </button>
            </div>
            <div
                v-if="groups.length > 1"
                class="flex flex-wrap gap-1"
                role="group"
                aria-label="Pay group"
            >
                <button
                    v-for="g in groups"
                    :key="g.value"
                    type="button"
                    class="min-h-11 cursor-pointer rounded-full px-3.5 text-[13px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :class="
                        g.value === close.group
                            ? 'bg-foreground text-background'
                            : 'bg-muted text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="g.value === close.group"
                    @click="show(close.month, g.value)"
                >
                    {{ g.label }}
                </button>
            </div>
            <Button
                variant="outline"
                class="ml-auto max-lg:min-h-11"
                data-test="past-payrolls"
                @click="past = true"
                >Past payrolls</Button
            >
        </div>

        <MonthSteps
            :run="close.run"
            :month-label="close.monthLabel"
            :waiting="close.waiting"
            :refusal="refusal"
            :preparing="busy"
            :problem="
                open || past ? undefined : (errors.month ?? errors.pay_group_id)
            "
            :back="back()"
            @prepare="prepareMonth"
        />

        <p v-if="close.run?.lateCount" :class="HR_NOTE" data-test="close-late">
            {{ close.run.lateCount }}
            {{ close.run.lateCount === 1 ? 'change' : 'changes' }} after the
            lock.
            <Link
                :href="`/hr/payroll/runs/${close.run.id}`"
                class="font-semibold text-primary hover:underline"
                >See them on the run</Link
            >
        </p>

        <HrFormDialog
            v-model:open="past"
            title="Past payrolls"
            :hero="{
                label: 'Last locked',
                value: lastLocked?.month ?? 'None yet',
                detail: lastLocked
                    ? dots(
                          peopleWord(lastLocked.people),
                          `net ${myr(lastLocked.netSen)}`,
                      )
                    : 'A payroll is here once it is prepared.',
            }"
            data-test="past-payrolls-list"
        >
            <EmptyState
                v-if="!runs.length"
                title="No runs yet."
                description="Prepare a month to start."
            />
            <ul v-else class="flex flex-col">
                <li
                    v-for="r in runs"
                    :key="r.id"
                    class="relative flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t border-border/60 py-2.5 first:border-t-0 hover:bg-muted/40"
                    data-test="payroll-run"
                >
                    <div class="min-w-0">
                        <Link
                            :href="`/hr/payroll/runs/${r.id}`"
                            class="font-semibold after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-ring"
                            >{{ r.month }}</Link
                        >
                        <p class="text-[12.5px] text-muted-foreground">
                            {{
                                dots(
                                    groups.length > 1 && r.group,
                                    r.kind === 'adjustment' && 'Adjustment',
                                    peopleWord(r.people),
                                    r.lockedAt && `locked ${on(r.lockedAt)}`,
                                    r.errors > 0 &&
                                        `${r.errors} ${r.errors === 1 ? 'error' : 'errors'}`,
                                )
                            }}
                        </p>
                    </div>
                    <span class="flex items-center gap-3">
                        <span class="font-semibold tabular-nums">{{
                            myr(r.netSen)
                        }}</span>
                        <span :class="HR_CHIP[runTone[r.status]]">{{
                            runWords[r.status]
                        }}</span>
                    </span>
                </li>
            </ul>
            <p
                v-if="prepareRefusal"
                id="prepare-refusal"
                class="text-[13px] text-muted-foreground"
            >
                {{ prepareRefusal }}
            </p>
            <template #foot>
                <Button type="button" variant="outline" @click="past = false"
                    >Close</Button
                >
                <Button
                    :disabled="!groups.length || !!prepareRefusal"
                    :aria-describedby="
                        prepareRefusal ? 'prepare-refusal' : undefined
                    "
                    data-test="run-prepare"
                    @click="askAnother"
                    >Prepare a run</Button
                >
            </template>
        </HrFormDialog>

        <HrFormDialog
            v-model:open="open"
            title="Prepare a run"
            :hero="formHero"
            data-test="run-prepare-form"
        >
            <form
                id="run-prepare-fields"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="prepare"
            >
                <p
                    v-if="!ready"
                    class="text-[13px] text-muted-foreground sm:col-span-2"
                >
                    Add a pay group, pay profiles and checked tables first.
                </p>
                <div class="grid gap-1.5">
                    <Label for="run-group"
                        ><span id="run-group-label">Pay group *</span></Label
                    >
                    <OperationalSelect
                        id="run-group"
                        v-model="form.group"
                        labelledby="run-group-label"
                        label="Pay group"
                        placeholder="Choose a pay group"
                        :options="groups"
                        :invalid="!!errors.pay_group_id"
                    />
                    <InputError :message="errors.pay_group_id" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="run-month"
                        ><span id="run-month-label">Month *</span></Label
                    >
                    <OperationalSelect
                        id="run-month"
                        v-model="form.month"
                        labelledby="run-month-label"
                        label="Month"
                        :options="months"
                        :invalid="!!errors.month"
                    />
                    <InputError :message="errors.month" />
                </div>
                <div class="grid gap-1.5 sm:col-span-2">
                    <Label for="run-kind"
                        ><span id="run-kind-label">Kind</span></Label
                    >
                    <OperationalSelect
                        id="run-kind"
                        v-model="form.kind"
                        labelledby="run-kind-label"
                        label="Kind"
                        :options="kinds"
                    />
                </div>
                <InputError class="sm:col-span-2" :message="errors.payroll" />
            </form>
            <template #foot>
                <Button type="button" variant="outline" @click="open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="run-prepare-fields"
                    :disabled="form.processing"
                    data-test="run-prepare-send"
                    >{{
                        form.processing ? 'Preparing…' : 'Prepare run'
                    }}</Button
                >
            </template>
        </HrFormDialog>
    </div>
</template>
