<script setup lang="ts">
// HR-10b /hr/appraisals: your own appraisals (everyone), and appraisal cycles and criteria (Director, HR Manager).
// No ranking and no total score: each criterion is rated on its own.
import { Head, Link } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyRows from '@/components/hr/policies/PolicyRows.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';

import { useAppraisalsPage } from '@/composables/hr/useAppraisalsPage';
import type { AppraisalsPageProps } from '@/composables/hr/useAppraisalsPage';
import { useChosenPillInView } from '@/composables/hr/useChosenPillInView';
import { openRow } from '@/composables/useRowLink';
import { formatDate } from '@/lib/presentation';

const props = defineProps<AppraisalsPageProps>();
const { pillRow } = useChosenPillInView();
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
        ? `${formatDate(cycleForm.start)} – ${formatDate(cycleForm.end)}`
        : 'Choose the first and last day',
);

// Layout B (owner, 9 Dec 2026): pill counts and the blue summary come only from the lists the server sends. Counts of
// appraisals and cycles, never a score: there is no total and no ranking.
const pillCount = (tab: string) =>
    tab === 'mine'
        ? props.appraisals.mine.length
        : tab === 'cycles'
          ? props.appraisals.cycles.length
          : (props.appraisals.criteria?.items.length ?? 0);
const hero = computed(() => {
    const a = props.appraisals;

    if (a.canManage) {
        const open = a.cycles.filter((c) => c.status === 'open').length;

        return {
            headline: `${open} open ${open === 1 ? 'cycle' : 'cycles'}`,
            line: 'Enter the criteria, open a cycle for chosen staff and rate each criterion from 1 to 5. A Director signs each appraisal off.',
            tiles: [
                {
                    label: a.criteria
                        ? `Criteria · version ${a.criteria.version}`
                        : 'Criteria',
                    value: a.criteria ? a.criteria.items.length : 'Not entered',
                },
                ...(a.tabs.includes('mine')
                    ? [{ label: 'My appraisals', value: a.mine.length }]
                    : []),
            ],
        };
    }

    const waiting = a.mine.filter(
        (m) => m.status === 'sent' && !m.commented,
    ).length;

    return {
        headline: `${a.mine.length} ${a.mine.length === 1 ? 'appraisal' : 'appraisals'} for you`,
        line: 'Your appraisals from HR. Read each one and add your own comment.',
        tiles: [{ label: 'Waiting for your comment', value: waiting }],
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
                sub="KPJaya ships no criteria. Each save is a new version; a cycle keeps the version it was opened with."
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
    <div
        v-else
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-appraisals"
    >
        <PageHeader eyebrow="Human Capital" title="Appraisals">
            <template #title-extra>
                <HrHubTabs hub="conduct" current="appraisals" />
            </template>
            <template v-if="tabs.length > 1" #actions>
                <div
                    ref="pillRow"
                    role="tablist"
                    aria-label="Appraisal sections"
                    class="relative inline-flex max-w-[calc(100vw-2rem)] [scrollbar-width:none] items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1 sm:max-w-full sm:flex-wrap"
                >
                    <SlidingPill remember="hr-appraisals-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        role="tab"
                        :aria-selected="appraisals.tab === t.value"
                        :class="[
                            'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8',
                            appraisals.tab === t.value
                                ? 'font-semibold text-foreground'
                                : '',
                        ]"
                        @click="selectTab(t.value)"
                    >
                        {{ t.label
                        }}<span
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ pillCount(t.value) }}</span
                        >
                    </button>
                </div>
            </template>
        </PageHeader>
        <ConductHero
            label="Appraisals · 1 to 5 per criterion · no total · no ranking"
            :headline="hero.headline"
            :line="hero.line"
            :tiles="hero.tiles"
        />
        <SyntheticNote />

        <ErrorState
            v-if="
                failure && !cycleForm.open && !criteriaForm.editing && !closing
            "
            :message="failure"
        />

        <!-- My appraisals -->
        <section
            v-if="appraisals.tab === 'mine'"
            aria-labelledby="my-appraisals-title"
            class="flex flex-col gap-3"
            data-test="my-appraisals"
        >
            <h2 id="my-appraisals-title" class="sr-only">My appraisals</h2>
            <EmptyState
                v-if="!appraisals.mine.length"
                title="No appraisals for you yet."
                description="When HR sends you an appraisal, it appears here."
            />
            <ul
                v-else
                class="flex flex-col divide-y divide-background rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
            >
                <li
                    v-for="a in appraisals.mine"
                    :key="a.id"
                    class="flex cursor-pointer flex-wrap items-center justify-between gap-3 px-4 py-3 hover:bg-muted/40"
                    data-test="my-appraisal"
                    @click="openRow($event, `/hr/appraisals/${a.id}`)"
                >
                    <div class="min-w-0">
                        <div
                            class="flex flex-wrap items-center gap-x-2 gap-y-1"
                        >
                            <p class="font-medium break-words">{{ a.cycle }}</p>
                            <StatusBadge
                                :status="a.status"
                                :label="a.statusLabel"
                                :tone="tone(a.status)"
                            />
                        </div>
                        <p class="text-sm text-muted-foreground">
                            {{ a.period
                            }}<template v-if="a.sentOn">
                                · sent {{ a.sentOn }}</template
                            ><template v-if="a.commented">
                                · you commented</template
                            >
                        </p>
                    </div>
                    <Button as-child variant="outline" class="max-lg:min-h-11">
                        <Link
                            :href="`/hr/appraisals/${a.id}`"
                            :aria-label="`Open ${a.cycle}`"
                            >Open</Link
                        >
                    </Button>
                </li>
            </ul>
        </section>

        <!-- Cycles -->
        <section
            v-if="appraisals.tab === 'cycles'"
            aria-labelledby="cycles-title"
            class="flex flex-col gap-3"
            data-test="appraisal-cycles"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="cycles-title"
                    class="text-[17px] font-semibold tracking-[-0.01em]"
                >
                    Cycles
                </h2>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-if="!appraisals.criteria"
                        id="cycle-hint"
                        class="text-sm text-muted-foreground"
                        >Enter the criteria first.</span
                    >
                    <Button
                        class="max-lg:min-h-11"
                        :disabled="!appraisals.criteria"
                        :aria-describedby="
                            appraisals.criteria ? undefined : 'cycle-hint'
                        "
                        data-test="cycle-new"
                        @click="startCycle"
                        >Open a cycle</Button
                    >
                </div>
            </div>
            <EmptyState
                v-if="!appraisals.cycles.length"
                title="No cycles yet."
                description="Open a cycle with its dates and the staff to appraise."
            />
            <div
                v-else
                class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:items-start"
            >
                <ul
                    class="flex min-w-0 flex-col divide-y divide-background rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                >
                    <li
                        v-for="c in appraisals.cycles"
                        :key="c.id"
                        class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                        data-test="appraisal-cycle"
                    >
                        <div class="min-w-0">
                            <div
                                class="flex flex-wrap items-center gap-x-2 gap-y-1"
                            >
                                <p class="font-medium break-words">
                                    {{ c.name }}
                                </p>
                                <StatusBadge
                                    :status="c.status"
                                    :label="
                                        c.status === 'open' ? 'Open' : 'Closed'
                                    "
                                    :tone="
                                        c.status === 'open'
                                            ? 'accent'
                                            : 'neutral'
                                    "
                                />
                            </div>
                            <p class="text-sm text-muted-foreground">
                                {{ c.period }} · {{ c.draft }} not sent ·
                                {{ c.sent }} sent · {{ c.signedOff }} signed off
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                :aria-label="`Show people in ${c.name}`"
                                @click="openCycle(c.id)"
                                >People</Button
                            >
                            <Button
                                v-if="c.status === 'open'"
                                variant="outline"
                                class="max-lg:min-h-11"
                                :aria-label="`Close ${c.name}`"
                                @click="askClose(c)"
                                >Close cycle</Button
                            >
                        </div>
                    </li>
                </ul>

                <section
                    v-if="appraisals.cycle"
                    aria-labelledby="cycle-people-title"
                    class="flex flex-col gap-2"
                    data-test="cycle-people"
                >
                    <h3 id="cycle-people-title" class="text-sm font-semibold">
                        {{ appraisals.cycle.name }} ·
                        {{ appraisals.cycle.period }}
                    </h3>
                    <ul
                        class="flex flex-col divide-y divide-background rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                    >
                        <li
                            v-for="p in appraisals.cycle.people"
                            :key="p.id"
                            class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                            :class="
                                !p.refusal && 'cursor-pointer hover:bg-muted/40'
                            "
                            data-test="cycle-person"
                            @click="
                                openRow(
                                    $event,
                                    p.refusal ? null : `/hr/appraisals/${p.id}`,
                                )
                            "
                        >
                            <div class="min-w-0">
                                <div
                                    class="flex flex-wrap items-center gap-x-2 gap-y-1"
                                >
                                    <p class="font-medium break-words">
                                        {{ p.name }}
                                    </p>
                                    <StatusBadge
                                        :status="p.status"
                                        :label="p.statusLabel"
                                        :tone="tone(p.status)"
                                    />
                                </div>
                                <p
                                    v-if="p.refusal"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ p.refusal }}
                                </p>
                                <p
                                    v-else-if="p.commented"
                                    class="text-sm text-muted-foreground"
                                >
                                    The staff member added a comment.
                                </p>
                            </div>
                            <Button
                                v-if="!p.refusal"
                                as-child
                                variant="outline"
                                class="max-lg:min-h-11"
                            >
                                <Link
                                    :href="`/hr/appraisals/${p.id}`"
                                    :aria-label="`Open the appraisal of ${p.name}`"
                                    >{{
                                        p.status === 'draft' &&
                                        appraisals.cycle.status === 'open'
                                            ? 'Rate'
                                            : 'Open'
                                    }}</Link
                                >
                            </Button>
                        </li>
                    </ul>
                </section>
            </div>
        </section>

        <!-- Open a cycle (side-panel review, layout B, 9 Dec): live preview band, soft groups, staff as tap-to-toggle
             name chips, sticky Cancel / Open cycle footer. The fields and what it saves are unchanged. -->
        <Sheet v-model:open="cycleForm.open">
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto sm:max-w-lg"
                data-test="cycle-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>Open a cycle</SheetTitle>
                    <SheetDescription class="sr-only"
                        >It uses the current criteria (version
                        {{ appraisals.criteria?.version }}). Its name, dates and
                        criteria never change.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="cycle-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="saveCycle"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <!-- The cycle as it will be opened; it follows the form. -->
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        aria-live="polite"
                        data-test="cycle-preview"
                    >
                        <p class="truncate text-base font-semibold">
                            {{ cycleForm.name.trim() || 'New cycle' }}
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            {{ cyclePeriod }} · criteria version
                            {{ appraisals.criteria?.version }}
                        </p>
                        <p class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs tabular-nums"
                                >{{ cycleForm.workers.length }} of
                                {{ appraisals.workers.length }} staff</span
                            >
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Name, dates and criteria never change</span
                            >
                        </p>
                    </div>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <h3 class="text-sm font-semibold">Cycle</h3>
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
                        class="flex flex-col gap-2.5 rounded-[18px] bg-muted/50 px-4 py-3"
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
                        <ul
                            class="flex flex-wrap gap-1.5"
                            data-test="cycle-staff"
                        >
                            <li v-for="w in appraisals.workers" :key="w.id">
                                <label
                                    class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full px-3 text-[13px] font-medium transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring sm:min-h-8"
                                    :class="
                                        cycleForm.workers.includes(w.id)
                                            ? 'bg-primary/10 font-semibold text-foreground'
                                            : 'bg-card text-muted-foreground shadow-card hover:text-foreground'
                                    "
                                >
                                    <input
                                        v-model="cycleForm.workers"
                                        type="checkbox"
                                        :value="w.id"
                                        class="sr-only"
                                    />
                                    <Check
                                        v-if="cycleForm.workers.includes(w.id)"
                                        class="size-3.5 text-link"
                                        aria-hidden="true"
                                    />{{ w.name }}
                                </label>
                            </li>
                        </ul>
                        <p class="text-xs text-foreground/75">
                            Tap a name to add or remove it. Staff with an open
                            staff file and an active account. Locums are not
                            appraised in KPJaya.
                        </p>
                        <InputError :message="errors.worker_ids" />
                    </section>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="cycle-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="cycleForm.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="cycle-form"
                        class="min-h-11 flex-[2]"
                        :disabled="cycleForm.processing"
                        data-test="cycle-save"
                    >
                        {{
                            cycleForm.processing
                                ? 'Opening…'
                                : `Open cycle · ${cycleForm.workers.length} staff`
                        }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>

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
    </div>
</template>
