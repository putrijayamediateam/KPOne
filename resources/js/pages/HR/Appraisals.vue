<script setup lang="ts">
// HR-10b /hr/appraisals: your own appraisals (everyone), and appraisal cycles and criteria (Director, HR Manager).
// No ranking and no total score: each criterion is rated on its own.
import { Head, Link } from '@inertiajs/vue3';
import { computed, defineAsyncComponent } from 'vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyRows from '@/components/hr/policies/PolicyRows.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';

import { useAppraisalsPage } from '@/composables/hr/useAppraisalsPage';
import type { AppraisalsPageProps } from '@/composables/hr/useAppraisalsPage';
import {
    HR_CARD,
    HR_H2,
    HR_LINK,
    HR_ROW,
    HR_TABLE,
    hrDate,
    toneChip,
} from '@/lib/hr-ui';

// A page may not import another page directly: it would lose its own build entry (page-static-import-guard).
const Appraisal = defineAsyncComponent(
    () => import('@/pages/HR/Appraisal.vue'),
);
const props = defineProps<AppraisalsPageProps>();
const {
    errors,
    failure,
    tabs,
    selectTab,
    tone,
    criteriaForm,
    startCriteria,
    addCriterion,
    removeCriterion,
    saveCriteria,
    cycleForm,
    startCycle,
    allChosen,
    toggleAll,
    saveCycle,
    openCycle,
    openAppraisal,
    closing,
    closeBusy,
    askClose,
    sendClose,
    textareaClass,
} = useAppraisalsPage(props);

// Open a cycle panel: Everyone picks every listed person, Choose clears the list so names can be tapped one by one.
const staffModes = [
    { value: 'everyone', label: 'Everyone' },
    { value: 'choose', label: 'Choose' },
] as const;
const staffMode = computed(() => (allChosen.value ? 'everyone' : 'choose'));
const chooseStaffMode = (mode: 'everyone' | 'choose') => {
    if ((mode === 'everyone') !== allChosen.value) {
        toggleAll();
    }
};
const cyclePeriod = computed(() =>
    cycleForm.start && cycleForm.end
        ? `${hrDate(cycleForm.start)} to ${hrDate(cycleForm.end)}`
        : 'Select the dates',
);

// Counts of appraisals only, never a score: there is no total and no ranking.
const mine = computed(() => props.appraisals.tab === 'mine');
const cycle = computed(() =>
    props.appraisals.cycles.find((c) => c.id === props.appraisals.cycle?.id),
);
const cycleOptions = computed(() =>
    props.appraisals.cycles.map((c) => ({
        value: c.id,
        label: `${c.name} (${c.status === 'open' ? 'open' : 'closed'})`,
    })),
);
const hero = computed(() => {
    const c = cycle.value;

    if (mine.value) {
        const list = props.appraisals.mine;

        return {
            label: 'Your appraisals',
            headline: `${list.length} ${list.length === 1 ? 'appraisal' : 'appraisals'}`,
            line: 'Read each one and add your own comment.',
            tiles: [
                {
                    label: 'Waiting for your comment',
                    value: list.filter(
                        (m) => m.status === 'sent' && !m.commented,
                    ).length,
                },
            ],
        };
    }

    return {
        label: 'Appraisal cycle',
        headline: c?.name ?? 'No cycle yet',
        line: c
            ? `${c.period} · ${c.status === 'open' ? 'open' : 'closed'}`
            : 'Open a cycle to start appraising staff.',
        tiles: c
            ? [
                  { label: 'Not sent', value: c.draft },
                  { label: 'Sent', value: c.sent },
                  { label: 'Signed off', value: c.signedOff },
              ]
            : [],
    };
});
</script>

<template>
    <Head
        :title="appraisals.tab === 'criteria' ? 'HR Policies' : 'Appraisals'"
    />
    <!-- Appraisal criteria, a page of HR Policies -->
    <template v-if="appraisals.tab === 'criteria'">
        <HrPolicies section="appraisals" />
        <div
            class="flex min-w-0 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
            data-test="appraisal-criteria"
        >
            <ErrorState
                v-if="failure && !criteriaForm.editing"
                :message="failure"
            />
            <PolicyCard
                :title="
                    appraisals.criteria
                        ? `Criteria · version ${appraisals.criteria.version}`
                        : 'Criteria'
                "
                sub="What staff are scored on. An open cycle keeps its own version."
            >
                <template #actions
                    ><Button
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                        data-test="criteria-edit"
                        @click="startCriteria"
                        >{{
                            appraisals.criteria
                                ? 'Change criteria'
                                : 'Enter criteria'
                        }}</Button
                    ></template
                >
                <EmptyState
                    v-if="!appraisals.criteria"
                    title="No criteria yet."
                    :description="`Enter up to ${appraisals.maxCriteria} criteria, for example teamwork or punctuality.`"
                />
                <PolicyRows
                    v-else
                    :rows="
                        appraisals.criteria.items.map((c, i) => ({
                            label: `${i + 1}. ${c.title}`,
                            value: c.description,
                        }))
                    "
                />
            </PolicyCard>
        </div>
        <HrFormDialog
            v-model:open="criteriaForm.editing"
            :title="appraisals.criteria ? 'Change criteria' : 'Enter criteria'"
            description="Each save is a new version; a cycle keeps the version it was opened with."
            :hero="{
                label: 'Appraisal criteria',
                value: `${criteriaForm.items.length} of ${appraisals.maxCriteria}`,
                detail: appraisals.criteria
                    ? `Now: version ${appraisals.criteria.version}`
                    : undefined,
            }"
            data-test="criteria-sheet"
        >
            <form
                id="criteria-form"
                class="flex flex-col gap-3"
                data-test="criteria-form"
                @submit.prevent="saveCriteria"
            >
                <ErrorState v-if="failure" :message="failure" />
                <fieldset
                    v-for="(c, i) in criteriaForm.items"
                    :key="i"
                    class="flex flex-col gap-2 rounded-[14px] border p-3"
                >
                    <legend class="px-1 text-sm font-medium">
                        Criterion {{ i + 1 }}
                    </legend>
                    <div class="grid gap-1.5">
                        <Label :for="`crit-title-${i}`">Title *</Label>
                        <Input
                            :id="`crit-title-${i}`"
                            v-model="c.title"
                            maxlength="80"
                            class="max-lg:h-11"
                            :aria-invalid="!!errors[`criteria.${i}.title`]"
                        />
                        <InputError :message="errors[`criteria.${i}.title`]" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label :for="`crit-desc-${i}`"
                            >What it means (optional)</Label
                        >
                        <textarea
                            :id="`crit-desc-${i}`"
                            v-model="c.description"
                            rows="2"
                            maxlength="300"
                            :class="textareaClass"
                            :aria-invalid="
                                errors[`criteria.${i}.description`]
                                    ? 'true'
                                    : undefined
                            "
                        ></textarea>
                        <InputError
                            :message="errors[`criteria.${i}.description`]"
                        />
                    </div>
                    <Button
                        v-if="criteriaForm.items.length > 1"
                        type="button"
                        variant="outline"
                        class="self-start max-lg:min-h-11"
                        :aria-label="`Remove criterion ${i + 1}`"
                        @click="removeCriterion(i)"
                        >Remove</Button
                    >
                </fieldset>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="max-lg:min-h-11"
                        :disabled="
                            criteriaForm.items.length >= appraisals.maxCriteria
                        "
                        @click="addCriterion"
                        >Add a criterion</Button
                    >
                    <span class="text-sm text-muted-foreground"
                        >{{ criteriaForm.items.length }} of
                        {{ appraisals.maxCriteria }}</span
                    >
                </div>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="criteriaForm.editing = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="criteria-form"
                    :disabled="criteriaForm.processing"
                    data-test="criteria-save"
                    >{{
                        criteriaForm.processing ? 'Saving…' : 'Save criteria'
                    }}</Button
                >
            </template>
        </HrFormDialog>
    </template>
    <template v-else>
        <ConductHead title="Appraisals" current="appraisals">
            Each criterion is rated from 1 to 5. No total and no ranking.
            <template v-if="appraisals.canManage" #actions>
                <div class="flex flex-col items-end gap-1">
                    <Button
                        class="min-h-11 rounded-full sm:min-h-9"
                        :disabled="!appraisals.criteria"
                        :aria-describedby="
                            appraisals.criteria ? undefined : 'cycle-hint'
                        "
                        data-test="cycle-new"
                        @click="startCycle"
                        >Open a cycle</Button
                    >
                    <Link
                        v-if="!appraisals.criteria"
                        id="cycle-hint"
                        href="/hr/appraisals?tab=criteria"
                        :class="HR_LINK.blue"
                        >Enter the criteria first</Link
                    >
                </div>
            </template>
        </ConductHead>
        <div
            class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
            data-test="hr-appraisals"
        >
            <ErrorState
                v-if="
                    failure && !cycleForm.open && !closing && !appraisals.open
                "
                :message="failure"
            />
            <ConductHero v-bind="hero" />

            <section
                :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
                aria-labelledby="appraisals-title"
                :data-test="mine ? 'my-appraisals' : 'appraisal-cycles'"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="appraisals-title" :class="HR_H2">
                        {{ mine ? 'My appraisals' : 'Staff appraisals' }}
                    </h2>
                    <PolicyTabs
                        v-if="tabs.length > 1"
                        :model-value="appraisals.tab"
                        :options="tabs"
                        label="Appraisal sections"
                        remember="hr-appraisals-tabs"
                        @update:model-value="selectTab"
                    />
                </div>

                <!-- My appraisals -->
                <template v-if="mine">
                    <EmptyState
                        v-if="!appraisals.mine.length"
                        title="No appraisals for you yet."
                        description="When HR sends you an appraisal, it appears here."
                    />
                    <OperationalTable
                        v-else
                        label="My appraisals"
                        :columns="4"
                        fit
                        min-width="600px"
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Cycle</th>
                                <th scope="col">Sent</th>
                                <th scope="col">Status</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="a in appraisals.mine"
                                :key="a.id"
                                class="cursor-pointer"
                                :class="
                                    appraisals.open?.id === a.id && 'row-chosen'
                                "
                                data-test="my-appraisal"
                                @click="openAppraisal(a.id)"
                            >
                                <td>
                                    <span class="font-semibold">{{
                                        a.cycle
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ a.period }}</span
                                    >
                                </td>
                                <td class="whitespace-nowrap">
                                    {{ a.sentOn }}
                                </td>
                                <td>
                                    <span :class="toneChip(tone(a.status))">{{
                                        a.statusLabel
                                    }}</span>
                                    <span
                                        v-if="a.commented"
                                        class="block text-[12.5px] text-muted-foreground"
                                        >You commented</span
                                    >
                                </td>
                                <td class="text-right">
                                    <Button
                                        variant="outline"
                                        :class="HR_ROW"
                                        :aria-label="`View ${a.cycle}`"
                                        @click.stop="openAppraisal(a.id)"
                                        >View</Button
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </template>

                <!-- One cycle at a time -->
                <template v-else>
                    <EmptyState
                        v-if="!appraisals.cycle"
                        title="No cycles yet."
                        description="Open a cycle with its dates and the staff to appraise."
                    />
                    <template v-else>
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <div class="w-full sm:w-80">
                                <OperationalSelect
                                    :model-value="appraisals.cycle.id"
                                    :options="cycleOptions"
                                    label="Appraisal cycle"
                                    trigger-class="max-lg:min-h-11"
                                    data-test="appraisal-cycle"
                                    @update:model-value="
                                        (v) => openCycle(String(v))
                                    "
                                />
                            </div>
                            <button
                                v-if="cycle?.status === 'open'"
                                type="button"
                                :class="HR_LINK.red"
                                data-test="cycle-close"
                                @click="askClose(cycle)"
                            >
                                Close cycle
                            </button>
                        </div>
                        <OperationalTable
                            label="Staff in this cycle"
                            :columns="3"
                            fit
                            min-width="560px"
                            :class="HR_TABLE"
                            data-test="cycle-people"
                        >
                            <template #head>
                                <tr>
                                    <th scope="col">Staff member</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">
                                        <span class="sr-only">Action</span>
                                    </th>
                                </tr>
                            </template>
                            <template #body>
                                <tr
                                    v-for="p in appraisals.cycle.people"
                                    :key="p.id"
                                    :class="[
                                        !p.refusal && 'cursor-pointer',
                                        appraisals.open?.id === p.id &&
                                            'row-chosen',
                                    ]"
                                    data-test="cycle-person"
                                    @click="!p.refusal && openAppraisal(p.id)"
                                >
                                    <td>
                                        <span class="font-semibold">{{
                                            p.name
                                        }}</span>
                                        <span
                                            v-if="p.refusal || p.commented"
                                            class="block text-[12.5px] text-muted-foreground"
                                            >{{
                                                p.refusal ?? 'Added a comment'
                                            }}</span
                                        >
                                    </td>
                                    <td>
                                        <span
                                            :class="toneChip(tone(p.status))"
                                            >{{ p.statusLabel }}</span
                                        >
                                    </td>
                                    <td class="text-right">
                                        <Button
                                            v-if="!p.refusal"
                                            variant="outline"
                                            :class="HR_ROW"
                                            :aria-label="`Open the appraisal of ${p.name}`"
                                            @click.stop="openAppraisal(p.id)"
                                            >{{
                                                p.status === 'draft' &&
                                                appraisals.cycle.status ===
                                                    'open'
                                                    ? 'Rate'
                                                    : 'View'
                                            }}</Button
                                        >
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </template>
                </template>
            </section>
        </div>

        <Appraisal
            v-if="appraisals.open"
            :key="appraisals.open.id"
            :appraisal="appraisals.open"
            in-list
        />

        <HrFormDialog
            v-model:open="cycleForm.open"
            title="Open a cycle"
            description="The name, dates and criteria cannot be changed afterwards."
            :hero="{
                label: `Appraisal cycle · criteria version ${appraisals.criteria?.version ?? ''}`,
                value: cycleForm.name.trim() || 'New cycle',
                detail: `${cyclePeriod} · ${cycleForm.workers.length} of ${appraisals.workers.length} staff`,
            }"
            data-test="cycle-sheet"
        >
            <form
                id="cycle-form"
                class="flex flex-col gap-4"
                @submit.prevent="saveCycle"
            >
                <ErrorState v-if="failure" :message="failure" />
                <section class="flex flex-col gap-3">
                    <div class="grid gap-1.5">
                        <Label for="cycle-name">Name *</Label>
                        <Input
                            id="cycle-name"
                            v-model="cycleForm.name"
                            maxlength="80"
                            class="max-lg:h-11"
                            :aria-invalid="!!errors.name"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="grid gap-1.5">
                            <Label for="cycle-start">First day *</Label>
                            <DateField
                                id="cycle-start"
                                v-model="cycleForm.start"
                                :aria-invalid="!!errors.period_start"
                            />
                            <InputError :message="errors.period_start" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="cycle-end">Last day *</Label>
                            <DateField
                                id="cycle-end"
                                v-model="cycleForm.end"
                                :min="cycleForm.start || undefined"
                                :aria-invalid="!!errors.period_end"
                            />
                            <InputError :message="errors.period_end" />
                        </div>
                    </div>
                </section>

                <section
                    class="flex flex-col gap-2.5"
                    aria-labelledby="cycle-staff-label"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h3
                            id="cycle-staff-label"
                            class="text-sm font-semibold"
                        >
                            Staff to appraise *
                        </h3>
                        <div
                            class="relative inline-flex rounded-full bg-muted p-[3px]"
                            role="group"
                            aria-label="Who to appraise"
                            data-test="cycle-staff-mode"
                        >
                            <SlidingPill />
                            <Button
                                v-for="m in staffModes"
                                :key="m.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="
                                    staffMode === m.value
                                        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                        : 'text-muted-foreground'
                                "
                                :aria-pressed="staffMode === m.value"
                                @click="chooseStaffMode(m.value)"
                                >{{ m.label }}</Button
                            >
                        </div>
                    </div>
                    <ul class="flex flex-wrap gap-1.5" data-test="cycle-staff">
                        <li v-for="w in appraisals.workers" :key="w.id">
                            <label class="kp-multi">
                                <input
                                    v-model="cycleForm.workers"
                                    type="checkbox"
                                    :value="w.id"
                                    class="sr-only"
                                />{{ w.name }}
                            </label>
                        </li>
                    </ul>
                    <p class="text-xs text-foreground/75">
                        Active staff with a staff file. Locums are not
                        appraised.
                    </p>
                    <InputError :message="errors.worker_ids" />
                </section>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="cycleForm.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="cycle-form"
                    :disabled="cycleForm.processing"
                    data-test="cycle-save"
                    >{{
                        cycleForm.processing ? 'Opening…' : 'Open cycle'
                    }}</Button
                >
            </template>
        </HrFormDialog>

        <OperationalConfirmDialog
            :open="closing !== null"
            title="Close this cycle?"
            description="Appraisals never sent will stay unsent; they can no longer be rated. Sent appraisals can still take comments and be signed off. This cannot be undone."
            :hero="{
                label: 'Appraisal cycle',
                value: closing?.name,
                detail: closing
                    ? `${closing.draft} ${closing.draft === 1 ? 'appraisal' : 'appraisals'} never sent`
                    : '',
            }"
            destructive
            confirm-label="Close cycle"
            cancel-label="Keep open"
            processing-label="Closing…"
            :processing="closeBusy"
            :error="failure"
            @update:open="(v: boolean) => !v && (closing = null)"
            @confirm="sendClose"
        />
    </template>
</template>
