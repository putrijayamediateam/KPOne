<script setup lang="ts">
// HR-7b Runs tab (HR-PLAN 16.9; owner, 28 Dec 2026, from the HR prototype): close this month step by step, its figures
// beside it, and every run in one table. Managers' own pay and locums stay outside KPJaya in v1.
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { useRunsTab } from '@/composables/hr/useRunsTab';
import type { RunsTabProps } from '@/composables/hr/useRunsTab';
import { openRow } from '@/composables/useRowLink';
import { dots, HR_CARD, HR_CHIP, HR_H2, HR_NOTE, HR_TABLE } from '@/lib/hr-ui';
import { myr } from '@/types/billing';
import CloseMonth from './CloseMonth.vue';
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
    asking,
    prepareMonth,
    step,
} = useRunsTab(props);

const lastLocked = computed(
    () => props.runs.find((r) => r.status === 'locked') ?? null,
);
const kindWord = (kind: string) =>
    kinds.find((k) => k.value === kind)?.label ?? kind;
const peopleWord = (count: number) =>
    `${count} ${count === 1 ? 'person' : 'people'}`;
const net = computed(() => {
    const { run, monthLabel, previous } = props.close;

    return {
        label: `Net pay · ${monthLabel}`,
        value: run ? myr(run.total.net) : 'Not prepared yet',
        detail: dots(
            run && peopleWord(run.people.length),
            previous.netSen !== null &&
                `${previous.label} ${myr(previous.netSen)}`,
        ),
    };
});
const figures = computed(() => {
    const t = props.close.run?.total;

    return t
        ? [
              { label: 'Earnings', value: myr(t.earnings) },
              { label: 'Deductions', value: `− ${myr(t.deduction)}` },
              {
                  label: 'Employee EPF, SOCSO, EIS',
                  value: `− ${myr(t.employee)}`,
              },
              { label: 'MTD (PCB)', value: `− ${myr(t.mtd)}` },
              { label: 'Claim refunds', value: myr(t.refund) },
              { label: 'Net pay', value: myr(t.net), strong: true },
              { label: 'Employer pays on top', value: myr(t.employer) },
          ]
        : [];
});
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
const confirmText = computed(() =>
    asking.value === 'approve'
        ? {
              title: 'Approve this run?',
              description:
                  props.close.run?.status === 'draft'
                      ? 'It is frozen and approved: nothing in it changes unless it is returned. You then lock it to finish.'
                      : 'You then lock it to finish.',
              label: 'Approve',
          }
        : asking.value === 'lock'
          ? {
                title: 'Lock this run?',
                description:
                    'A locked run never changes; a correction is an adjustment run. Staff claims in this run are recorded as paid through payroll.',
                label: 'Lock run',
            }
          : {
                title: 'Send this run for approval?',
                description:
                    'Sending freezes it: nothing in it changes unless it is returned.',
                label: 'Send for approval',
            },
);
</script>

<template>
    <div
        class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_19rem]"
        data-test="payroll-runs"
    >
        <div class="flex min-w-0 flex-col gap-4">
            <CloseMonth
                :close="close"
                :groups="groups"
                :ready="ready"
                :prepare-refusal="prepareRefusal"
                :busy="busy"
                :problem="
                    open ? undefined : (errors.month ?? errors.pay_group_id)
                "
                @month="show"
                @prepare="prepareMonth"
                @again="step('again')"
                @ask="(name) => (asking = name)"
            />

            <section
                aria-labelledby="runs-title"
                :class="HR_CARD"
                class="flex flex-col gap-3 p-[18px]"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 basis-64">
                        <h2 id="runs-title" :class="HR_H2">Payroll runs</h2>
                        <p class="text-[13px] text-muted-foreground">
                            In this first version, the Director's and the HR
                            Manager's own pay is kept outside KPJaya, and locums
                            are paid outside it too.
                        </p>
                        <p
                            v-if="prepareRefusal"
                            id="prepare-refusal"
                            class="mt-1 text-[13px] text-muted-foreground"
                        >
                            {{ prepareRefusal }}
                        </p>
                    </div>
                    <Button
                        class="min-h-11 lg:min-h-9"
                        :disabled="!groups.length || !!prepareRefusal"
                        :aria-describedby="
                            prepareRefusal ? 'prepare-refusal' : undefined
                        "
                        data-test="run-prepare"
                        @click="ask"
                        >Prepare a run</Button
                    >
                </div>
                <div
                    v-if="lastLocked"
                    :class="HR_NOTE"
                    data-test="last-locked-run"
                >
                    Last locked run
                    <span
                        class="block text-[14.5px] font-semibold text-foreground tabular-nums"
                        >{{ lastLocked.month }} · net
                        {{ myr(lastLocked.netSen) }}</span
                    >
                </div>
                <EmptyState
                    v-if="!runs.length"
                    title="No runs yet."
                    description="Prepare a run for a pay group and month. Nothing is paid or filed by KPJaya."
                />
                <OperationalTable
                    v-else
                    label="Payroll runs"
                    :columns="5"
                    fit
                    min-width="640px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Run</th>
                            <th scope="col">Kind</th>
                            <th scope="col">People</th>
                            <th scope="col">Net</th>
                            <th scope="col">Status</th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="r in runs"
                            :key="r.id"
                            class="cursor-pointer"
                            data-test="payroll-run"
                            @click="openRow($event, `/hr/payroll/runs/${r.id}`)"
                        >
                            <td>
                                <Link
                                    :href="`/hr/payroll/runs/${r.id}`"
                                    class="font-semibold underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    >{{ r.group }} · {{ r.month }}</Link
                                >
                                <span
                                    v-if="r.lockedAt || r.errors"
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{
                                        dots(
                                            r.lockedAt &&
                                                `locked ${on(r.lockedAt)}`,
                                            r.errors > 0 &&
                                                `${r.errors} ${r.errors === 1 ? 'error' : 'errors'}`,
                                        )
                                    }}</span
                                >
                            </td>
                            <td>{{ kindWord(r.kind) }}</td>
                            <td class="tabular-nums">{{ r.people }}</td>
                            <td class="whitespace-nowrap tabular-nums">
                                {{ myr(r.netSen) }}
                            </td>
                            <td>
                                <span :class="HR_CHIP[runTone[r.status]]">{{
                                    runWords[r.status]
                                }}</span>
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>
        </div>

        <aside
            class="flex min-w-0 flex-col gap-4 max-xl:order-first"
            aria-label="This month's figures"
            data-test="close-figures"
        >
            <ConfirmHero v-bind="net" />
            <dl v-if="figures.length" :class="HR_CARD" class="px-[18px] py-2">
                <div
                    v-for="f in figures"
                    :key="f.label"
                    class="flex items-baseline justify-between gap-3 border-t border-border/60 py-2 text-[13.5px] first:border-t-0"
                    :class="f.strong && 'font-semibold'"
                >
                    <dt>{{ f.label }}</dt>
                    <dd class="whitespace-nowrap tabular-nums">
                        {{ f.value }}
                    </dd>
                </div>
            </dl>
        </aside>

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

        <OperationalConfirmDialog
            :open="asking !== null"
            :title="confirmText.title"
            :description="confirmText.description"
            :hero="{
                label: 'Payroll run',
                value: close.monthLabel,
                detail: `${close.groupName} · net ${myr(close.run?.total.net ?? 0)}`,
            }"
            :confirm-label="confirmText.label"
            processing-label="Saving…"
            :processing="busy"
            :error="errors.payroll"
            @update:open="(v: boolean) => !v && (asking = null)"
            @confirm="asking && step(asking)"
        />
    </div>
</template>
