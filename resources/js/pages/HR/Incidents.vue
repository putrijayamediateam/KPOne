<script setup lang="ts">
// HR-10d /hr/incidents (look of the HR prototype, 29 Dec 2026): report a workplace incident (every human role) and, for
// the Director and HR Manager, open reports, patient-care reports for clinical review, and closed reports. Lists carry
// no description or note text; a report opens in a pop-up.
import { Head } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, defineAsyncComponent } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateTimeField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { OperationalTable } from '@/components/ui/table';
import { useIncidentsPage } from '@/composables/hr/useIncidentsPage';
import type { IncidentsPageProps } from '@/composables/hr/useIncidentsPage';
import { dots, HR_CARD, HR_H2, HR_ROW, HR_TABLE, toneChip } from '@/lib/hr-ui';

// A page may not import another page directly: it would lose its own build entry (page-static-import-guard).
const Incident = defineAsyncComponent(() => import('@/pages/HR/Incident.vue'));
const props = defineProps<IncidentsPageProps>();
const {
    errors,
    failure,
    tabs,
    tabLabels,
    selectTab,
    openReport,
    rows,
    tone,
    chooser,
    form,
    startReport,
    addPhoto,
    missing,
    submit,
    typeForm,
    startType,
    saveType,
    switching,
    switchType,
    textareaClass,
} = useIncidentsPage(props);

// The summary uses the server's own counts; a manager leads with the open reports.
const manages = computed(() => props.incidents.canManage);
const mine = computed(() => props.incidents.tab === 'mine');
const headline = computed(() => {
    const n = props.incidents.counts[manages.value ? 'open' : 'mine'];

    return `${n} ${manages.value ? 'open ' : ''}${n === 1 ? 'report' : 'reports'}`;
});
const tiles = computed(() =>
    manages.value
        ? (['clinical', 'closed'] as const).map((t) => ({
              label: tabLabels[t],
              value: props.incidents.counts[t],
          }))
        : [],
);
const kind = computed(
    () =>
        props.incidents.categories.find(
            (c) => String(c.value) === form.category,
        )?.label,
);
const branch = computed(
    () =>
        props.incidents.branches.find((b) => String(b.id) === form.branch)
            ?.name,
);
</script>

<template>
    <Head :title="incidents.types ? 'HR Policies' : 'Incidents'" />
    <!-- Incident types, a page of HR Policies -->
    <template v-if="incidents.types">
        <HrPolicies section="incidents" />
        <div
            class="flex min-w-0 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        >
            <ErrorState v-if="failure && !typeForm.open" :message="failure" />
            <PolicyCard
                title="Incident types"
                sub="Shown in Report an incident. A type switched off can no longer be selected; earlier reports keep it."
                data-test="incident-types"
            >
                <template #actions
                    ><Button
                        class="min-h-11 sm:min-h-9"
                        data-test="incident-type-new"
                        @click="startType"
                        >Add an incident type</Button
                    ></template
                >
                <PolicyTable
                    caption="Incident types"
                    :heads="['Incident type', 'Added by', 'Active']"
                    :widths="['', 'w-[28%]', 'w-[150px] text-right']"
                >
                    <tr v-for="t in incidents.types" :key="t.code">
                        <th scope="row">{{ t.name }}</th>
                        <td data-label="Added by">
                            {{ t.standard ? 'Standard' : 'HR' }}
                        </td>
                        <td>
                            <span
                                v-if="t.alwaysOn"
                                class="inline-flex min-h-11 items-center text-[13px] text-muted-foreground"
                                >Always on</span
                            >
                            <Switch
                                v-else
                                :model-value="t.active"
                                :label="t.name"
                                :disabled="switching"
                                hide-word
                                @update:model-value="(v) => switchType(t, v)"
                            />
                        </td>
                    </tr>
                </PolicyTable>
            </PolicyCard>
        </div>
        <HrFormDialog
            v-model:open="typeForm.open"
            title="Add an incident type"
            description="The name cannot be changed afterwards. It can be switched off."
            :hero="{
                label: 'Incident type',
                value: typeForm.name.trim() || 'New type',
            }"
            data-test="incident-type-panel"
        >
            <form id="incident-type-form" @submit.prevent="saveType">
                <ErrorState v-if="failure" :message="failure" />
                <div class="grid gap-1.5">
                    <Label for="incident-type-name">Name *</Label>
                    <Input
                        id="incident-type-name"
                        v-model="typeForm.name"
                        maxlength="60"
                        placeholder="For example Verbal abuse by a visitor"
                        :aria-invalid="!!errors.name"
                    />
                    <InputError :message="errors.name" />
                </div>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="typeForm.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="incident-type-form"
                    :disabled="
                        typeForm.processing || typeForm.name.trim().length < 2
                    "
                    data-test="incident-type-save"
                    >{{ typeForm.processing ? 'Adding…' : 'Add type' }}</Button
                >
            </template>
        </HrFormDialog>
    </template>
    <template v-else>
        <ConductHead title="Incidents" current="incidents">
            Report a workplace incident, a near miss or a patient-care concern.
            <template #actions>
                <Button
                    v-if="incidents.canReport"
                    class="min-h-11 rounded-full sm:min-h-9"
                    data-test="incident-new"
                    @click="startReport"
                    >Report an incident</Button
                >
            </template>
        </ConductHead>
        <div
            class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
            data-test="hr-incidents"
        >
            <ErrorState
                v-if="failure && !form.open && !incidents.open"
                :message="failure"
            />
            <ConductHero
                :label="manages ? 'Incident reports' : 'Your incident reports'"
                :headline="headline"
                line="HR reads every report. Patient-care reports are flagged for clinical review."
                :tiles="tiles"
            />
            <section
                :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
                aria-labelledby="incident-reports-title"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="incident-reports-title" :class="HR_H2">
                            {{ mine ? 'My reports' : 'Reports' }}
                        </h2>
                        <p
                            v-if="rows.length"
                            class="text-[13px] text-muted-foreground"
                        >
                            Select a row to view the report.
                        </p>
                    </div>
                    <PolicyTabs
                        v-if="tabs.length > 1"
                        :model-value="incidents.tab"
                        :options="tabs"
                        label="Incident sections"
                        remember="hr-incidents-tabs"
                        data-test="incident-tabs"
                        @update:model-value="selectTab"
                    />
                </div>
                <EmptyState
                    v-if="rows.length === 0"
                    :title="mine ? 'No reports from you.' : 'No reports.'"
                    :description="
                        mine
                            ? 'Use Report an incident. HR sees it at once.'
                            : 'Reports appear here as staff send them.'
                    "
                />
                <OperationalTable
                    v-else
                    label="Reports"
                    :columns="mine ? 4 : 5"
                    fit
                    min-width="680px"
                    :class="HR_TABLE"
                    data-test="incident-list"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Report</th>
                            <th scope="col">Location and date</th>
                            <th v-if="!mine" scope="col">Reported by</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="r in rows"
                            :key="r.id"
                            class="cursor-pointer"
                            :class="incidents.open?.id === r.id && 'row-chosen'"
                            data-test="incident-row"
                            @click="openReport(r.id)"
                        >
                            <td>
                                <span class="font-semibold">{{
                                    r.categoryLabel
                                }}</span>
                                <span
                                    v-if="
                                        r.needsClinicalReview || r.directorOnly
                                    "
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{
                                        dots(
                                            r.needsClinicalReview &&
                                                'Needs clinical review',
                                            r.directorOnly && 'Director only',
                                        )
                                    }}</span
                                >
                            </td>
                            <td>
                                {{ r.branch }}
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ r.occurredAt }}</span
                                >
                            </td>
                            <td v-if="!mine">
                                {{ r.reporter }}
                                <span
                                    v-if="r.own"
                                    class="block text-[12.5px] text-muted-foreground"
                                    >Your own report</span
                                >
                            </td>
                            <td>
                                <span :class="toneChip(tone(r.status))">{{
                                    r.statusLabel
                                }}</span>
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`View the ${r.categoryLabel} report of ${r.occurredAt}`"
                                    @click.stop="openReport(r.id)"
                                    >View</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>

            <Incident
                v-if="incidents.open"
                :key="incidents.open.id"
                :incident="incidents.open"
                in-list
            />

            <HrFormDialog
                v-model:open="form.open"
                title="Report an incident"
                description="HR sees it at once. A report cannot be changed after it is sent."
                :hero="{
                    label: 'Incident report',
                    value: kind ?? 'New report',
                    detail: branch,
                }"
                data-test="incident-panel"
            >
                <form
                    id="incident-form"
                    class="flex flex-col gap-4"
                    data-test="incident-sheet"
                    @submit.prevent="submit"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div class="flex flex-col gap-1.5">
                        <Label id="incident-category-label"
                            >Incident type *</Label
                        >
                        <div
                            role="radiogroup"
                            aria-labelledby="incident-category-label"
                            class="flex max-h-[320px] flex-col overflow-y-auto"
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
                            class="flex flex-col gap-1 rounded-[14px] bg-muted/50 px-3 py-2"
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
                    </div>
                    <div class="flex flex-col gap-4">
                        <div class="flex flex-col gap-1.5">
                            <Label id="incident-branch-label">Branch *</Label>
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
                        <div class="flex flex-col gap-1.5">
                            <Label for="incident-when">Date and time *</Label>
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
                    </div>
                    <div class="flex flex-col gap-4">
                        <div class="flex flex-col gap-1.5">
                            <Label for="incident-text">Description *</Label>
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
                                class="text-[13px] text-muted-foreground"
                            >
                                Do not write a patient's name, IC or diagnosis.
                                {{ form.description.length }} of
                                {{ incidents.maxText }} characters.
                            </p>
                            <InputError :message="errors.description" />
                        </div>
                        <div class="flex flex-col gap-1.5">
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
                    </div>
                </form>
                <p
                    v-if="missing"
                    class="text-[13px] text-muted-foreground"
                    data-test="incident-missing"
                >
                    {{ missing }}
                </p>
                <template #foot>
                    <Button
                        type="button"
                        variant="outline"
                        @click="form.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="incident-form"
                        :disabled="form.processing || missing !== null"
                        :title="missing ?? undefined"
                        data-test="incident-save"
                        >{{
                            form.processing ? 'Sending…' : 'Send report'
                        }}</Button
                    >
                </template>
            </HrFormDialog>
        </div>
    </template>
</template>
