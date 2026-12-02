<script setup lang="ts">
// HR-10d /hr/incidents: report a workplace incident (every human role) and, for the Director and HR Manager, open
// reports, patient-care reports for clinical review, and closed reports. Lists carry no description or note text.
import { Head, Link } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import OpenReport from '@/components/hr/incidents/OpenReport.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { DateTimeField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { useIncidentsPage } from '@/composables/hr/useIncidentsPage';
import type { IncidentsPageProps } from '@/composables/hr/useIncidentsPage';

const props = defineProps<IncidentsPageProps>();
const {
    errors,
    failure,
    tabs,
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
    bad: 'bg-[#fde7ef] dark:bg-brand/20 text-brand',
} as const;
const statusTone = (status: string) =>
    status === 'reported'
        ? TONE.warn
        : status === 'acknowledged'
          ? TONE.info
          : TONE.mute;
const rowClass = (on: boolean) =>
    `flex min-h-[44px] w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'bg-background shadow-[inset_3px_0_0_#007aff,inset_0_0_0_1px_rgba(0,0,0,0.12)]' : 'hover:bg-accent'}`;
const card = 'rounded-[14px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-[34px] items-center rounded-full px-3.5 text-[13px] font-semibold max-lg:min-h-11';
const ghost =
    'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full bg-[#f0f0f3] dark:bg-muted px-4 text-sm font-semibold text-foreground hover:bg-accent disabled:opacity-50';
const countOf = (status: 'reported' | 'acknowledged') =>
    rows.value.filter((r) => r.status === status).length;
</script>

<template>
    <Head title="Incidents" />
    <div
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-incidents"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c7c7cc]">/</span>
            <h1 class="text-[13px] font-semibold">Incidents</h1>
            <span class="ml-auto text-xs text-[#86868b]"
                >HR reads every report. Patient-care reports are flagged for
                clinical review.</span
            >
            <button
                v-if="incidents.canReport"
                type="button"
                class="min-h-[38px] cursor-pointer rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground max-lg:min-h-11"
                :aria-expanded="form.open"
                data-test="incident-new"
                @click="startReport"
            >
                Report an incident
            </button>
        </header>
        <div class="flex flex-col gap-1 px-5 pt-3">
            <p class="sr-only">
                Report a workplace incident, a near miss or a patient-care
                concern.
            </p>
            <SyntheticNote />
        </div>
        <ErrorState
            v-if="failure && !form.open"
            class="mx-5 mt-3"
            :message="failure"
        />

        <div
            class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[300px_minmax(0,1fr)_300px]"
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
                    <span class="text-xs text-[#86868b]"
                        >{{ rows.length }}
                        {{ rows.length === 1 ? 'report' : 'reports' }}</span
                    >
                </div>
                <div
                    v-if="tabs.length > 1"
                    role="tablist"
                    aria-label="Incident sections"
                    class="flex flex-wrap gap-1.5 px-1.5 pb-2.5"
                >
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        role="tab"
                        :aria-selected="incidents.tab === t.value"
                        :class="[
                            pill,
                            incidents.tab === t.value
                                ? 'bg-card text-foreground ring-1 ring-foreground/[0.16]'
                                : 'bg-[#f0f0f3] text-muted-foreground dark:bg-muted',
                        ]"
                        @click="selectTab(t.value)"
                    >
                        {{ t.label }}
                    </button>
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
                                ><span class="font-medium">{{
                                    r.categoryLabel
                                }}</span
                                ><span class="text-xs text-[#86868b]"
                                    >{{ r.branch }} · {{ r.occurredAt }}</span
                                ><span
                                    v-if="
                                        r.reporter ||
                                        (r.own && incidents.tab !== 'mine')
                                    "
                                    class="text-xs text-[#86868b]"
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
                <div class="flex flex-wrap gap-2.5" data-test="incident-strip">
                    <div
                        class="flex flex-[1_1_140px] items-baseline gap-2 rounded-[14px] bg-gradient-to-br from-[#5ac8fa] via-[#007aff] to-[#0062cc] px-4 py-2.5 text-white"
                    >
                        <span
                            class="text-[18px] font-semibold tracking-[-0.02em]"
                            >{{ rows.length }}</span
                        ><span
                            class="text-[12.5px] whitespace-nowrap opacity-85"
                            >in this list</span
                        >
                    </div>
                    <div
                        class="flex flex-[1_1_140px] items-baseline gap-2 rounded-[14px] bg-card px-4 py-2.5 shadow-card"
                    >
                        <span
                            class="text-[18px] font-semibold tracking-[-0.02em]"
                            >{{ countOf('reported') }}</span
                        ><span
                            class="text-[12.5px] whitespace-nowrap text-muted-foreground"
                            >not acknowledged</span
                        >
                    </div>
                    <div
                        class="flex flex-[1_1_140px] items-baseline gap-2 rounded-[14px] bg-card px-4 py-2.5 shadow-card"
                    >
                        <span
                            class="text-[18px] font-semibold tracking-[-0.02em]"
                            >{{ countOf('acknowledged') }}</span
                        ><span
                            class="text-[12.5px] whitespace-nowrap text-muted-foreground"
                            >acknowledged</span
                        >
                    </div>
                    <div
                        class="flex flex-[1_1_140px] items-baseline gap-2 rounded-[14px] bg-card px-4 py-2.5 shadow-card"
                    >
                        <span
                            class="text-[18px] font-semibold tracking-[-0.02em]"
                            >{{
                                rows.filter((r) => r.needsClinicalReview).length
                            }}</span
                        ><span
                            class="text-[12.5px] whitespace-nowrap text-muted-foreground"
                            >need clinical review</span
                        >
                    </div>
                </div>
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
                    v-if="form.open"
                    aria-label="Report an incident"
                    class="flex flex-col gap-2.5 rounded-[14px] bg-card px-4 py-[18px] shadow-[0_0_0_2px_#1d1d1f]"
                >
                    <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                        Report an incident
                    </h2>
                    <p class="text-xs text-[#86868b]">
                        Tell HR what happened. You cannot change a report once
                        it is sent; HR may ask you for more.
                    </p>
                    <form
                        class="flex flex-col gap-3"
                        data-test="incident-sheet"
                        @submit.prevent="submit"
                    >
                        <ErrorState v-if="failure" :message="failure" />
                        <div class="flex flex-col gap-2">
                            <Label id="incident-category-label">Kind</Label>
                            <OperationalSelect
                                :model-value="form.category"
                                :options="incidents.categories"
                                label="Kind"
                                labelledby="incident-category-label"
                                placeholder="Choose what kind"
                                trigger-class="max-lg:min-h-11"
                                @update:model-value="
                                    (v) => (form.category = String(v))
                                "
                            />
                            <p
                                v-if="form.category === 'patient_care'"
                                class="text-sm text-muted-foreground"
                                data-test="incident-patient-warning"
                            >
                                Patient-care reports are flagged for clinical
                                review, which happens outside KPOne. HR reads
                                this report: do not write the patient's name, IC
                                number or clinical details. Give the visit
                                number only.
                            </p>
                            <div
                                v-if="form.category === 'staff_conduct'"
                                class="flex items-start gap-2"
                            >
                                <Checkbox
                                    id="incident-director-only"
                                    :model-value="form.directorOnly"
                                    @update:model-value="
                                        (v) => (form.directorOnly = v === true)
                                    "
                                />
                                <div class="flex flex-col gap-1">
                                    <Label for="incident-director-only"
                                        >Send to the Director only</Label
                                    >
                                    <p class="text-sm text-muted-foreground">
                                        For example, if this is about the HR
                                        Manager. The HR Manager will not see it.
                                        You cannot change this after sending.
                                    </p>
                                </div>
                            </div>
                            <InputError :message="errors.category" />
                            <InputError :message="errors.director_only" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label id="incident-branch-label">Branch</Label>
                            <OperationalSelect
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
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="submit"
                                class="min-h-11 cursor-pointer rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                                :disabled="form.processing || missing !== null"
                                data-test="incident-save"
                            >
                                {{
                                    form.processing ? 'Sending…' : 'Send report'
                                }}
                            </button>
                            <button
                                type="button"
                                :class="ghost"
                                @click="form.open = false"
                            >
                                Cancel
                            </button>
                        </div>
                        <p v-if="missing" class="text-sm text-muted-foreground">
                            {{ missing }}
                        </p>
                    </form>
                </section>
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
                        ><span class="text-xs text-[#86868b]">{{
                            step.when ?? '—'
                        }}</span>
                    </div>
                    <Link
                        :href="`/hr/incidents/${incidents.open.id}`"
                        :class="ghost"
                        >Open the full report</Link
                    >
                    <span class="text-xs text-[#86868b]"
                        >Acknowledging, adding an action or a note, linking a
                        discipline case and closing are done on the full report.
                        Closing: the reporter sees that it is closed, but not
                        the outcome.</span
                    >
                </section>
            </aside>
        </div>
    </div>
</template>
