<script setup lang="ts">
// HR-10c /hr/discipline: restricted discipline cases (Director, HR Manager). The list carries no allegation or note;
// those are shown only on the case page, after the view is recorded. KPJaya never ends employment or changes an account.
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import OpenCase from '@/components/hr/discipline/OpenCase.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { useChosenPillInView } from '@/composables/hr/useChosenPillInView';
import { useDisciplinePage } from '@/composables/hr/useDisciplinePage';
import type { DisciplinePageProps } from '@/composables/hr/useDisciplinePage';
import { formatDate } from '@/lib/presentation';

const props = defineProps<DisciplinePageProps>();
const { pillRow } = useChosenPillInView();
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
    'bg-muted text-muted-foreground',
];
const initials = (name: string) =>
    name
        .split(' ')
        .map((w) => w[0])
        .join('')
        .slice(0, 2);
const rowClass = (on: boolean) =>
    `flex min-h-[44px] w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'row-chosen' : 'hover:bg-accent'}`;
const card = 'rounded-[14px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
const ghost =
    'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full bg-[#f0f0f3] dark:bg-muted px-4 text-sm font-semibold text-foreground hover:bg-accent disabled:opacity-50';
const HERO_BUTTON =
    'relative inline-flex min-h-11 cursor-pointer items-center justify-center self-center rounded-full bg-white px-5 text-sm font-semibold text-[#0062cc] hover:bg-white/90 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-[#0062cc] focus-visible:outline-none dark:bg-white dark:text-[#073a78]';
// The band repeats the staff member and the date as they are chosen.
const bandTitle = computed(
    () =>
        props.discipline.workers.find((w) => String(w.id) === form.worker)
            ?.name ?? 'Choose a staff file',
);
const bandChips = computed(() => [
    ...(form.incidentOn ? [formatDate(form.incidentOn)] : []),
    'Kept as written, cannot be edited',
]);
</script>

<template>
    <Head title="Discipline" />
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-discipline"
    >
        <PageHeader eyebrow="Human Capital" title="Discipline">
            <template #title-extra>
                <HrHubTabs hub="conduct" current="discipline" />
            </template>
            <template #actions>
                <div
                    ref="pillRow"
                    role="tablist"
                    aria-label="Case sections"
                    class="relative inline-flex max-w-[calc(100vw-2rem)] [scrollbar-width:none] items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1 sm:max-w-full sm:flex-wrap"
                >
                    <SlidingPill remember="hr-discipline-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        role="tab"
                        :aria-selected="discipline.tab === t.value"
                        :class="[
                            pill,
                            discipline.tab === t.value
                                ? 'font-semibold text-foreground'
                                : '',
                        ]"
                        @click="selectTab(t.value)"
                    >
                        {{ t.label
                        }}<span
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ t.count }}</span
                        >
                    </button>
                </div>
            </template>
        </PageHeader>
        <ConductHero
            label="Disciplinary cases · Director and HR Manager only"
            :headline="`${discipline.counts.open} open ${discipline.counts.open === 1 ? 'case' : 'cases'}`"
            line="Cases about you, or that only a Director may handle, are not listed or counted."
            :tiles="[{ label: 'Closed', value: discipline.counts.closed }]"
        >
            <button
                type="button"
                :class="HERO_BUTTON"
                :aria-expanded="form.open"
                data-test="case-new"
                @click="startCase"
            >
                Open a disciplinary case
            </button>
        </ConductHero>
        <div class="flex flex-col gap-1">
            <p class="sr-only">
                Restricted cases: the allegation, show-cause letters, the staff
                member's reply and one outcome.
            </p>
            <SyntheticNote />
        </div>
        <ErrorState v-if="failure && !form.open" :message="failure" />

        <div
            class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 xl:grid-cols-[290px_minmax(0,1fr)_300px]"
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
                    <span class="text-xs text-muted-foreground"
                        >{{ discipline.counts.open }} open</span
                    >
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
                                ><span
                                    class="break-words"
                                    :class="
                                        discipline.open?.id === c.id
                                            ? 'font-semibold'
                                            : 'font-medium'
                                    "
                                    >{{ c.person }}</span
                                ><span class="text-xs text-muted-foreground"
                                    >Happened {{ c.incidentOn }}</span
                                ><span class="text-xs text-muted-foreground"
                                    >Opened {{ c.openedOn }} ·
                                    {{
                                        c.entries === 1
                                            ? '1 entry'
                                            : `${c.entries} entries`
                                    }}</span
                                ><span
                                    v-if="c.outcome"
                                    class="text-xs text-muted-foreground"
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
                    <span class="text-xs text-muted-foreground"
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
                        What KPJaya will not do
                    </h2>
                    <ul
                        class="list-disc space-y-1 pl-5 text-[12.5px] text-muted-foreground"
                    >
                        <li>
                            Never ends employment or changes a KPJaya account.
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

        <!-- Owner, 10 Dec 2026: the same side panel as Report an incident. -->
        <Sheet :open="form.open" @update:open="(v) => (form.open = v)">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-md"
                data-test="case-panel"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>Open a disciplinary case</SheetTitle>
                    <SheetDescription class="sr-only"
                        >The allegation is kept as written and cannot be edited.
                        Add notes, letters and the reply on the case
                        page.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="case-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    data-test="case-sheet"
                    @submit.prevent="submit"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div
                        class="rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-test="case-band"
                    >
                        <p class="text-[12.5px] text-white/85">
                            Open a disciplinary case
                        </p>
                        <p class="truncate text-xl font-extrabold">
                            {{ bandTitle }}
                        </p>
                        <p class="mt-1.5 flex flex-wrap gap-1.5">
                            <span
                                v-for="c in bandChips"
                                :key="c"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                                >{{ c }}</span
                            >
                        </p>
                    </div>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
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
                    </section>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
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
                    </section>
                    <p
                        v-if="reasonLine"
                        id="case-save-reason"
                        class="text-sm text-muted-foreground"
                    >
                        {{ reasonLine }}
                    </p>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="case-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="form.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="case-form"
                        class="min-h-11 flex-[2]"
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
                    </Button>
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>
