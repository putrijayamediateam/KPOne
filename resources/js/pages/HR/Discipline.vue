<script setup lang="ts">
// HR-10c /hr/discipline: restricted discipline cases (Director, HR Manager). The list carries no allegation or note;
// those are shown only on the case page, after the view is recorded. KPOne never ends employment or changes an account.
import { Head, Link } from '@inertiajs/vue3';
import OpenCase from '@/components/hr/discipline/OpenCase.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { DateField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { useDisciplinePage } from '@/composables/hr/useDisciplinePage';
import type { DisciplinePageProps } from '@/composables/hr/useDisciplinePage';

const props = defineProps<DisciplinePageProps>();
const {
    errors,
    failure,
    tabs,
    selectTab,
    openCase,
    form,
    startCase,
    submit,
    textareaClass,
    reasonLine,
} = useDisciplinePage(props);

const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-xs font-semibold';
const statusTone = (status: string) =>
    status === 'open'
        ? 'bg-warning-wash text-warning'
        : 'bg-background text-muted-foreground';
const TINT = [
    'bg-[#e3f6f5] text-[#0b6f69] dark:bg-teal-950/70 dark:text-teal-200',
    'bg-[#f1ecfd] text-[#5a32a8] dark:bg-violet-950/70 dark:text-violet-200',
    'bg-warning-wash text-warning',
    'bg-info-wash text-info',
    'bg-[#fde7ef] dark:bg-brand/20 text-brand',
];
const initials = (name: string) =>
    name
        .split(' ')
        .map((w) => w[0])
        .join('')
        .slice(0, 2);
const rowClass = (on: boolean) =>
    `flex min-h-[44px] w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'bg-background shadow-[inset_3px_0_0_#007aff,inset_0_0_0_1px_rgba(0,0,0,0.12)]' : 'hover:bg-accent'}`;
const card = 'rounded-[14px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-[34px] items-center rounded-full px-3.5 text-[13px] font-semibold max-lg:min-h-11';
const ghost =
    'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full bg-[#f0f0f3] dark:bg-muted px-4 text-sm font-semibold text-foreground hover:bg-accent disabled:opacity-50';
</script>

<template>
    <Head title="Discipline" />
    <div
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-discipline"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c7c7cc]">/</span>
            <h1 class="text-[13px] font-semibold">Discipline</h1>
            <span
                class="ml-2 rounded-full bg-[#f1ecfd] px-2.5 py-1 text-xs font-semibold text-[#5a32a8] dark:bg-violet-950/70 dark:text-violet-200"
                >Restricted · Director and HR Manager</span
            >
            <button
                type="button"
                class="ml-auto min-h-[38px] cursor-pointer rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground max-lg:min-h-11"
                :aria-expanded="form.open"
                data-test="case-new"
                @click="startCase"
            >
                Open a disciplinary case
            </button>
        </header>
        <div class="flex flex-col gap-1 px-5 pt-3">
            <p class="sr-only">
                Restricted cases: the allegation, show-cause letters, the staff
                member's reply and one outcome.
            </p>
            <SyntheticNote />
        </div>
        <ErrorState
            v-if="failure && !form.open"
            class="mx-5 mt-3"
            :message="failure"
        />

        <div
            class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[290px_minmax(0,1fr)_300px]"
        >
            <aside
                aria-labelledby="h-cases"
                :class="[card, 'flex flex-col gap-0.5 px-3 py-4']"
            >
                <div class="flex items-center justify-between px-2 pb-1">
                    <h2
                        id="h-cases"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Cases
                    </h2>
                    <span class="text-xs text-[#86868b]"
                        >{{ discipline.counts.open }} open</span
                    >
                </div>
                <span class="px-2 pb-2 text-xs text-[#86868b]"
                    >Cases about you, or that only a Director may handle, are
                    not listed.</span
                >
                <div
                    role="tablist"
                    aria-label="Case sections"
                    class="flex flex-wrap gap-1.5 px-1.5 pb-2.5"
                >
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        role="tab"
                        :aria-selected="discipline.tab === t.value"
                        :class="[
                            pill,
                            discipline.tab === t.value
                                ? 'bg-card text-foreground ring-1 ring-foreground/[0.16]'
                                : 'bg-[#f0f0f3] text-muted-foreground dark:bg-muted',
                        ]"
                        @click="selectTab(t.value)"
                    >
                        {{ t.label }}
                    </button>
                </div>
                <EmptyState
                    v-if="discipline.cases.length === 0"
                    :title="
                        discipline.tab === 'open'
                            ? 'No open cases.'
                            : 'No closed cases.'
                    "
                    description="Cases about you, or about someone only a Director may handle, are not listed here."
                />
                <ul
                    v-else
                    class="flex flex-col gap-0.5"
                    data-test="case-list"
                    aria-label="Cases"
                >
                    <li
                        v-for="(c, i) in discipline.cases"
                        :key="c.id"
                        data-test="case-row"
                    >
                        <button
                            type="button"
                            :class="rowClass(discipline.open?.id === c.id)"
                            :aria-pressed="discipline.open?.id === c.id"
                            :aria-label="`Open the case about ${c.person}`"
                            @click="openCase(c.id)"
                        >
                            <span
                                aria-hidden="true"
                                class="flex size-[34px] flex-none items-center justify-center self-start rounded-full text-xs font-semibold"
                                :class="TINT[i % 5]"
                                >{{ initials(c.person) }}</span
                            >
                            <span
                                class="flex min-w-0 flex-1 flex-col gap-1 text-left"
                                ><span class="font-medium break-words">{{
                                    c.person
                                }}</span
                                ><span class="text-xs text-[#86868b]"
                                    >Happened {{ c.incidentOn }}</span
                                ><span class="text-xs text-[#86868b]"
                                    >Opened {{ c.openedOn }} ·
                                    {{
                                        c.entries === 1
                                            ? '1 entry'
                                            : `${c.entries} entries`
                                    }}</span
                                ><span
                                    v-if="c.outcome"
                                    class="text-xs text-[#86868b]"
                                    >{{ c.outcome }}, {{ c.closedOn }}</span
                                ><span class="flex flex-wrap gap-1"
                                    ><span
                                        :class="[chip, statusTone(c.status)]"
                                        >{{
                                            c.status === 'open'
                                                ? 'Open'
                                                : 'Closed'
                                        }}</span
                                    ></span
                                ></span
                            >
                        </button>
                    </li>
                </ul>
            </aside>

            <main class="flex min-w-0 flex-col gap-3.5">
                <OpenCase v-if="discipline.open" :report="discipline.open" />
                <p
                    v-else
                    :class="[
                        card,
                        'border border-dashed p-6 text-sm text-muted-foreground',
                    ]"
                    data-test="case-open-hint"
                >
                    Choose a case to read it here.
                </p>
            </main>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <section
                    v-if="form.open"
                    aria-label="Open a disciplinary case"
                    class="flex flex-col gap-2.5 rounded-[14px] bg-card px-4 py-[18px] shadow-[0_0_0_2px_#1d1d1f]"
                >
                    <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                        Open a disciplinary case
                    </h2>
                    <p class="text-xs text-[#86868b]">
                        The allegation is kept as written and cannot be edited.
                        Add notes, letters and the reply on the case page.
                    </p>
                    <form
                        class="flex flex-col gap-3"
                        data-test="case-sheet"
                        @submit.prevent="submit"
                    >
                        <ErrorState v-if="failure" :message="failure" />
                        <div class="flex flex-col gap-2">
                            <Label id="case-worker-label">Staff file</Label>
                            <OperationalSelect
                                :model-value="form.worker"
                                :options="
                                    discipline.workers.map((w) => ({
                                        value: w.id,
                                        label: w.name,
                                    }))
                                "
                                label="Staff file"
                                labelledby="case-worker-label"
                                placeholder="Choose a staff file"
                                trigger-class="max-lg:min-h-11"
                                @update:model-value="
                                    (v) => (form.worker = String(v))
                                "
                            />
                            <p class="text-sm text-muted-foreground">
                                You cannot open a case about yourself. A
                                Director's or HR Manager's case is opened by a
                                Director.
                            </p>
                            <InputError :message="errors.worker_id" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label for="case-incident">Date it happened</Label>
                            <DateField
                                id="case-incident"
                                v-model="form.incidentOn"
                                :max="discipline.today"
                                :aria-invalid="!!errors.incident_on"
                            />
                            <InputError :message="errors.incident_on" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label for="case-allegation">Allegation</Label>
                            <textarea
                                id="case-allegation"
                                v-model="form.allegation"
                                rows="6"
                                :maxlength="discipline.maxAllegation"
                                :class="textareaClass"
                                aria-describedby="case-allegation-help"
                                :aria-invalid="
                                    errors.allegation ? 'true' : undefined
                                "
                            ></textarea>
                            <p
                                id="case-allegation-help"
                                class="text-sm text-muted-foreground"
                            >
                                What is alleged, when and where. Write facts
                                only; no patient name, IC or diagnosis.
                                {{ form.allegation.length }} of
                                {{ discipline.maxAllegation }} characters.
                            </p>
                            <InputError :message="errors.allegation" />
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="submit"
                                class="min-h-11 cursor-pointer rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                                :disabled="
                                    form.processing ||
                                    !form.worker ||
                                    !form.incidentOn ||
                                    form.allegation.trim().length < 10
                                "
                                :aria-describedby="
                                    reasonLine ? 'case-save-reason' : undefined
                                "
                                data-test="case-save"
                            >
                                {{ form.processing ? 'Opening…' : 'Open case' }}
                            </button>
                            <button
                                type="button"
                                :class="ghost"
                                @click="form.open = false"
                            >
                                Cancel
                            </button>
                        </div>
                        <p
                            v-if="reasonLine"
                            id="case-save-reason"
                            class="text-sm text-muted-foreground"
                        >
                            {{ reasonLine }}
                        </p>
                    </form>
                </section>
                <section
                    v-if="discipline.open"
                    :class="[card, 'flex flex-col gap-2.5 px-4 py-[18px]']"
                    data-test="case-actions"
                >
                    <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                        Decision
                    </h2>
                    <p
                        v-if="discipline.open.outcome"
                        class="text-sm font-medium"
                    >
                        {{ discipline.open.outcome.label }}
                    </p>
                    <p v-else class="text-[13px] text-muted-foreground">
                        One outcome closes the case. It cannot be changed
                        afterwards.
                    </p>
                    <Link
                        :href="`/hr/discipline/${discipline.open.id}`"
                        :class="ghost"
                        >Open the full case</Link
                    >
                    <span class="text-xs text-[#86868b]"
                        >Adding a note or a file, linking a show-cause letter,
                        recording the reply and the one outcome are done on the
                        full case.</span
                    >
                </section>
                <section
                    :class="[card, 'flex flex-col gap-2 px-4 py-[18px]']"
                    data-test="case-never"
                >
                    <h2 class="text-[15px] font-semibold">
                        What KPOne will not do
                    </h2>
                    <ul
                        class="list-disc space-y-1 pl-5 text-[12.5px] text-muted-foreground"
                    >
                        <li>
                            Never ends employment or changes a KPOne account.
                        </li>
                        <li>
                            Never shows a case on the staff file, the dashboard
                            or any export.
                        </li>
                        <li>
                            Never lets you open or see a case about yourself.
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</template>
