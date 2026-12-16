<script setup lang="ts">
// HR-10d /hr/incidents: report a workplace incident (every human role) and, for the Director and HR Manager, open
// reports, patient-care reports for clinical review, and closed reports. Lists carry no description or note text.
import { Head, Link } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import OpenReport from '@/components/hr/incidents/OpenReport.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateTimeField } from '@/components/ui/date-field';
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
import { Switch } from '@/components/ui/switch';
import { useChosenPillInView } from '@/composables/hr/useChosenPillInView';
import { useIncidentsPage } from '@/composables/hr/useIncidentsPage';
import type { IncidentsPageProps } from '@/composables/hr/useIncidentsPage';

const props = defineProps<IncidentsPageProps>();
const { pillRow } = useChosenPillInView();
const {
    errors,
    failure,
    tabs,
    tabLabels,
    selectTab,
    openReport,
    rows,
    chooser,
    form,
    startReport,
    addPhoto,
    missing,
    submit,
    textareaClass,
} = useIncidentsPage(props);

const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-xs font-semibold';
const TONE = {
    ok: 'bg-success-wash text-success',
    warn: 'bg-warning-wash text-warning',
    info: 'bg-info-wash text-info',
    mute: 'bg-background text-muted-foreground',
    bad: 'bg-destructive/10 text-destructive',
} as const;
const statusTone = (status: string) =>
    status === 'reported'
        ? TONE.warn
        : status === 'acknowledged'
          ? TONE.info
          : TONE.mute;
const rowClass = (on: boolean) =>
    `flex min-h-[44px] w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'row-chosen' : 'hover:bg-accent'}`;
const card = 'rounded-[14px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
const ghost =
    'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full bg-[#f0f0f3] dark:bg-muted px-4 text-sm font-semibold text-foreground hover:bg-accent disabled:opacity-50';
// Layout B (owner, 9 Dec 2026): the blue summary uses the server's own counts; HR managers lead with open reports.
const heroTab = computed(() =>
    props.incidents.canManage && props.incidents.tabs.includes('open')
        ? 'open'
        : 'mine',
);
const heroHeadline = computed(() => {
    const n = props.incidents.counts[heroTab.value];

    return heroTab.value === 'open'
        ? `${n} open ${n === 1 ? 'report' : 'reports'}`
        : `${n} ${n === 1 ? 'report' : 'reports'} you sent`;
});
const heroTiles = computed(() =>
    props.incidents.tabs
        .filter((t) => t !== heroTab.value)
        .map((t) => ({
            label: tabLabels[t],
            value: props.incidents.counts[t],
        })),
);
const HERO_BUTTON =
    'relative inline-flex min-h-11 cursor-pointer items-center justify-center self-center rounded-full bg-white px-5 text-sm font-semibold text-[#0062cc] hover:bg-white/90 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-[#0062cc] focus-visible:outline-none dark:bg-white dark:text-[#073a78]';
// The band repeats the kind and branch as they are chosen.
const bandTitle = computed(() => {
    const kind =
        props.incidents.categories.find(
            (c) => String(c.value) === form.category,
        )?.label ?? 'Choose what kind';
    const branch = props.incidents.branches.find(
        (b) => String(b.id) === form.branch,
    )?.name;

    return branch ? `${kind} · ${branch}` : kind;
});
</script>

<template>
    <Head title="Incidents" />
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-incidents"
    >
        <PageHeader eyebrow="Human Capital" title="Incidents">
            <template #title-extra>
                <HrHubTabs hub="conduct" current="incidents" />
            </template>
            <template v-if="tabs.length > 1" #actions>
                <div
                    ref="pillRow"
                    role="tablist"
                    aria-label="Incident sections"
                    class="relative inline-flex max-w-[calc(100vw-2rem)] [scrollbar-width:none] items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1 sm:max-w-full sm:flex-wrap"
                >
                    <SlidingPill remember="hr-incidents-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        role="tab"
                        :aria-selected="incidents.tab === t.value"
                        :class="[
                            pill,
                            incidents.tab === t.value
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
            label="Incident reports"
            :headline="heroHeadline"
            line="HR reads every report. Patient-care reports are flagged for clinical review."
            :tiles="heroTiles"
        >
            <button
                v-if="incidents.canReport"
                type="button"
                :class="HERO_BUTTON"
                :aria-expanded="form.open"
                data-test="incident-new"
                @click="startReport"
            >
                Report an incident
            </button>
        </ConductHero>
        <div class="flex flex-col gap-1">
            <p class="sr-only">
                Report a workplace incident, a near miss or a patient-care
                concern.
            </p>
            <SyntheticNote />
        </div>
        <ErrorState v-if="failure && !form.open" :message="failure" />

        <div
            class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 xl:grid-cols-[300px_minmax(0,1fr)_300px]"
        >
            <aside
                aria-labelledby="h-reports"
                :class="[card, 'flex flex-col gap-0.5 px-3 py-4']"
            >
                <div class="flex items-center justify-between px-2 pb-2">
                    <h2
                        id="h-reports"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Reports
                    </h2>
                    <span class="text-xs text-muted-foreground"
                        >{{ rows.length }}
                        {{ rows.length === 1 ? 'report' : 'reports' }}</span
                    >
                </div>
                <EmptyState
                    v-if="rows.length === 0"
                    :title="
                        incidents.tab === 'mine'
                            ? 'You have not reported anything.'
                            : 'Nothing here.'
                    "
                    :description="
                        incidents.tab === 'mine'
                            ? 'Use Report an incident when something happens. HR sees it at once.'
                            : 'Reports appear here as staff send them.'
                    "
                />
                <ul
                    v-else
                    class="flex flex-col gap-0.5"
                    data-test="incident-list"
                    aria-label="Reports"
                >
                    <li v-for="r in rows" :key="r.id" data-test="incident-row">
                        <button
                            type="button"
                            :class="rowClass(incidents.open?.id === r.id)"
                            :aria-pressed="incidents.open?.id === r.id"
                            :aria-label="`Open ${r.categoryLabel} report from ${r.occurredAt}`"
                            @click="openReport(r.id)"
                        >
                            <span
                                aria-hidden="true"
                                class="flex size-7 flex-none items-center justify-center self-start rounded-[9px] text-[10.5px] font-bold"
                                :class="
                                    r.needsClinicalReview ? TONE.bad : TONE.mute
                                "
                                >{{ r.categoryLabel.charAt(0) }}</span
                            >
                            <span
                                class="flex min-w-0 flex-1 flex-col gap-1 text-left"
                                ><span
                                    :class="
                                        incidents.open?.id === r.id
                                            ? 'font-semibold'
                                            : 'font-medium'
                                    "
                                    >{{ r.categoryLabel }}</span
                                ><span class="text-xs text-muted-foreground"
                                    >{{ r.branch }} · {{ r.occurredAt }}</span
                                ><span
                                    v-if="
                                        r.reporter ||
                                        (r.own && incidents.tab !== 'mine')
                                    "
                                    class="text-xs text-muted-foreground"
                                    >{{ r.reporter
                                    }}<template
                                        v-if="r.own && incidents.tab !== 'mine'"
                                    >
                                        · your own report</template
                                    ></span
                                ><span class="flex flex-wrap gap-1"
                                    ><span
                                        :class="[chip, statusTone(r.status)]"
                                        >{{ r.statusLabel }}</span
                                    ><span
                                        v-if="r.needsClinicalReview"
                                        :class="[chip, TONE.bad]"
                                        >Needs clinical review</span
                                    ><span
                                        v-if="r.directorOnly"
                                        :class="[chip, TONE.mute]"
                                        >Director only</span
                                    ></span
                                ></span
                            >
                        </button>
                    </li>
                </ul>
            </aside>

            <main class="flex min-w-0 flex-col gap-3.5">
                <OpenReport v-if="incidents.open" :report="incidents.open" />
                <p
                    v-else
                    :class="[
                        card,
                        'border border-dashed p-6 text-sm text-muted-foreground',
                    ]"
                    data-test="incident-open-hint"
                >
                    Choose a report to read it here.
                </p>
            </main>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <section
                    v-if="incidents.open"
                    :class="[card, 'flex flex-col gap-2.5 px-4 py-[18px]']"
                    data-test="incident-status"
                >
                    <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                        Status
                    </h2>
                    <div
                        v-for="(step, i) in [
                            {
                                k: 'Reported',
                                when: incidents.open.reportedOn,
                            },
                            {
                                k: 'Acknowledged',
                                when: incidents.open.acknowledgedOn,
                            },
                            { k: 'Closed', when: incidents.open.closedOn },
                        ]"
                        :key="step.k"
                        class="flex min-h-9 items-center gap-2.5"
                    >
                        <span
                            class="flex size-6 flex-none items-center justify-center rounded-full text-xs font-bold"
                            :class="
                                step.when
                                    ? 'bg-success-wash text-success'
                                    : 'bg-background text-muted-foreground'
                            "
                            >{{ step.when ? '✓' : i + 1 }}</span
                        ><span class="flex-1">{{ step.k }}</span
                        ><span class="text-xs text-muted-foreground">{{
                            step.when ?? '—'
                        }}</span>
                    </div>
                    <Link
                        :href="`/hr/incidents/${incidents.open.id}`"
                        :class="ghost"
                        >Open the full report</Link
                    >
                    <!-- HR-only hint: a reporter is not told what HR does with a report. -->
                    <span
                        v-if="incidents.open.manager"
                        class="text-xs text-muted-foreground"
                        >Acknowledging, adding an action or a note, linking a
                        discipline case and closing are done on the full report.
                        Closing: the reporter sees that it is closed, but not
                        the outcome.</span
                    >
                </section>
            </aside>
        </div>

        <!-- Owner picked C (10 Dec 2026): a side panel like the others, the kind as a tick list. -->
        <Sheet :open="form.open" @update:open="(v) => (form.open = v)">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-md"
                data-test="incident-panel"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>Report an incident</SheetTitle>
                    <SheetDescription class="sr-only"
                        >Tell HR what happened. You cannot change a report once
                        it is sent; HR may ask you for more.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="incident-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    data-test="incident-sheet"
                    @submit.prevent="submit"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div
                        class="rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-test="incident-band"
                    >
                        <p class="text-[12.5px] text-white/85">
                            Report an incident
                        </p>
                        <p class="truncate text-xl font-extrabold">
                            {{ bandTitle }}
                        </p>
                        <p class="mt-1.5 flex flex-wrap gap-1.5">
                            <span
                                v-for="c in [
                                    'HR sees it at once',
                                    'You cannot change it once sent',
                                ]"
                                :key="c"
                                class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                                >{{ c }}</span
                            >
                        </p>
                    </div>
                    <section
                        class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <Label id="incident-category-label">Kind</Label>
                        <div
                            role="radiogroup"
                            aria-labelledby="incident-category-label"
                            class="flex flex-col"
                            data-test="incident-kind"
                        >
                            <button
                                v-for="k in incidents.categories"
                                :key="k.value"
                                type="button"
                                role="radio"
                                :aria-checked="
                                    form.category === String(k.value)
                                "
                                class="flex min-h-11 items-center justify-between gap-3 border-b border-border/60 text-left text-sm last:border-b-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                @click="form.category = String(k.value)"
                            >
                                {{ k.label }}
                                <span
                                    class="size-[18px] shrink-0 rounded-full border-2"
                                    :class="
                                        form.category === String(k.value)
                                            ? 'border-[5px] border-primary'
                                            : 'border-muted-foreground/40'
                                    "
                                    aria-hidden="true"
                                ></span>
                            </button>
                        </div>
                        <p
                            v-if="form.category === 'patient_care'"
                            class="text-sm text-muted-foreground"
                            data-test="incident-patient-warning"
                        >
                            Patient-care reports are flagged for clinical
                            review, which happens outside KPJaya. HR reads this
                            report: do not write the patient's name, IC number
                            or clinical details. Give the visit number only.
                        </p>
                        <div
                            v-if="form.category === 'staff_conduct'"
                            class="flex flex-col gap-1 rounded-[14px] bg-background/60 px-3 py-2"
                        >
                            <div
                                class="flex min-h-11 items-center justify-between gap-3"
                            >
                                <Label for="incident-director-only"
                                    >Send to the Director only</Label
                                >
                                <Switch
                                    id="incident-director-only"
                                    :model-value="form.directorOnly"
                                    hide-word
                                    @update:model-value="
                                        (v) => (form.directorOnly = v)
                                    "
                                />
                            </div>
                            <p class="text-xs text-muted-foreground">
                                For example, if this is about the HR Manager.
                                The HR Manager will not see it. You cannot
                                change this after sending.
                            </p>
                        </div>
                        <InputError :message="errors.category" />
                        <InputError :message="errors.director_only" />
                    </section>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div class="flex flex-col gap-2">
                            <Label id="incident-branch-label">Branch</Label>
                            <div
                                v-if="incidents.branches.length <= 5"
                                role="group"
                                aria-labelledby="incident-branch-label"
                                class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                                data-test="incident-branch"
                            >
                                <SlidingPill />
                                <Button
                                    v-for="b in incidents.branches"
                                    :key="b.id"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="min-h-11 rounded-full sm:min-h-8"
                                    :class="
                                        form.branch === String(b.id)
                                            ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                            : 'text-muted-foreground'
                                    "
                                    :aria-pressed="form.branch === String(b.id)"
                                    @click="form.branch = String(b.id)"
                                    >{{ b.name }}</Button
                                >
                            </div>
                            <OperationalSelect
                                v-else
                                :model-value="form.branch"
                                :options="
                                    incidents.branches.map((b) => ({
                                        value: b.id,
                                        label: b.name,
                                    }))
                                "
                                label="Branch"
                                labelledby="incident-branch-label"
                                trigger-class="max-lg:min-h-11"
                                @update:model-value="
                                    (v) => (form.branch = String(v))
                                "
                            />
                            <InputError :message="errors.branch_id" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label for="incident-when">When it happened</Label>
                            <DateTimeField
                                id="incident-when"
                                v-model="form.occurredAt"
                                :max="incidents.today"
                                :aria-invalid="
                                    !!(
                                        errors.occurred_on ||
                                        errors.occurred_time
                                    )
                                "
                            />
                            <InputError :message="errors.occurred_on" />
                            <InputError :message="errors.occurred_time" />
                        </div>
                    </section>
                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div class="flex flex-col gap-2">
                            <Label for="incident-text">What happened</Label>
                            <textarea
                                id="incident-text"
                                v-model="form.description"
                                rows="6"
                                :maxlength="incidents.maxText"
                                :class="textareaClass"
                                aria-describedby="incident-text-help"
                                :aria-invalid="
                                    errors.description ? 'true' : undefined
                                "
                            ></textarea>
                            <p
                                id="incident-text-help"
                                class="text-sm text-muted-foreground"
                            >
                                Do not write a patient's name, IC or diagnosis.
                                {{ form.description.length }} of
                                {{ incidents.maxText }} characters.
                            </p>
                            <InputError :message="errors.description" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label for="incident-photo"
                                >Photos (optional)</Label
                            >
                            <p
                                id="incident-photo-help"
                                class="text-sm text-muted-foreground"
                            >
                                JPG or PNG, up to {{ incidents.maxPhotos }}.
                                Camera and location details are removed. No
                                photos of patients.
                            </p>
                            <ul
                                v-if="form.photos.length"
                                class="flex flex-col gap-1 text-sm"
                            >
                                <li
                                    v-for="(p, i) in form.photos"
                                    :key="i"
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span class="min-w-0 truncate">{{
                                        p.name
                                    }}</span>
                                    <button
                                        type="button"
                                        class="inline-flex size-11 cursor-pointer items-center justify-center rounded-full hover:bg-accent lg:size-8"
                                        :aria-label="`Remove ${p.name}`"
                                        @click="form.photos.splice(i, 1)"
                                    >
                                        <X class="size-4" aria-hidden="true" />
                                    </button>
                                </li>
                            </ul>
                            <FileChooseButton
                                v-if="form.photos.length < incidents.maxPhotos"
                                id="incident-photo"
                                ref="chooser"
                                accept="image/jpeg,image/png"
                                :label="
                                    form.photos.length
                                        ? 'Add another photo'
                                        : 'Add a photo'
                                "
                                :status="`${form.photos.length} of ${incidents.maxPhotos} photos`"
                                status-id="incident-photo-state"
                                aria-describedby="incident-photo-help"
                                @change="addPhoto"
                            />
                            <InputError
                                :message="
                                    errors.photos ??
                                    errors['photos.0'] ??
                                    errors['photos.1'] ??
                                    errors['photos.2']
                                "
                            />
                        </div>
                    </section>
                    <p v-if="missing" class="text-sm text-muted-foreground">
                        {{ missing }}
                    </p>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="incident-foot"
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
                        form="incident-form"
                        class="min-h-11 flex-[2]"
                        :disabled="form.processing || missing !== null"
                        data-test="incident-save"
                    >
                        {{ form.processing ? 'Sending…' : 'Send report' }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>
