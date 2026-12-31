<script setup lang="ts">
// HR-10c /hr/discipline (look of the HR prototype, 29 Dec 2026): restricted cases for the Director and HR Manager. The
// list carries no allegation or note; a case opens in a pop-up, and opening it is recorded.
import { Head } from '@inertiajs/vue3';
import { computed, defineAsyncComponent } from 'vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { useDisciplinePage } from '@/composables/hr/useDisciplinePage';
import type { DisciplinePageProps } from '@/composables/hr/useDisciplinePage';
import { HR_CARD, HR_CHIP, HR_H2, HR_ROW, HR_TABLE, hrDate } from '@/lib/hr-ui';

// A page may not import another page directly: it would lose its own build entry (page-static-import-guard).
const DisciplineCase = defineAsyncComponent(
    () => import('@/pages/HR/DisciplineCase.vue'),
);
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

const counts = computed(() => props.discipline.counts);
const closed = computed(() => props.discipline.tab === 'closed');
const person = computed(
    () => props.discipline.workers.find((w) => w.id === form.worker)?.name,
);
</script>

<template>
    <Head title="Discipline" />
    <ConductHead title="Discipline" current="discipline">
        Restricted to the Director and the HR Manager.
        <template #actions>
            <Button
                class="min-h-11 rounded-full sm:min-h-9"
                data-test="case-new"
                @click="startCase"
                >Open a disciplinary case</Button
            >
        </template>
    </ConductHead>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-discipline"
    >
        <ErrorState
            v-if="failure && !form.open && !discipline.open"
            :message="failure"
        />
        <ConductHero
            label="Disciplinary cases"
            :headline="`${counts.open} open ${counts.open === 1 ? 'case' : 'cases'}`"
            line="Cases about you, or about someone only a Director may handle, are not listed here."
            :tiles="[{ label: 'Closed', value: counts.closed }]"
        />
        <section
            :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
            aria-labelledby="cases-title"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="cases-title" :class="HR_H2">Cases</h2>
                    <p
                        v-if="discipline.cases.length"
                        class="text-[13px] text-muted-foreground"
                    >
                        Select a row to view the case. Each view is recorded.
                    </p>
                </div>
                <PolicyTabs
                    :model-value="discipline.tab"
                    :options="tabs"
                    label="Discipline sections"
                    remember="hr-discipline-tabs"
                    @update:model-value="selectTab"
                />
            </div>
            <EmptyState
                v-if="!discipline.cases.length"
                :title="closed ? 'No closed cases.' : 'No open cases.'"
                :description="
                    closed
                        ? 'A case moves here once its outcome is recorded.'
                        : 'Use Open a disciplinary case to start one.'
                "
            />
            <OperationalTable
                v-else
                label="Cases"
                :columns="5"
                fit
                min-width="680px"
                :class="HR_TABLE"
                data-test="case-list"
            >
                <template #head>
                    <tr>
                        <th scope="col">Staff member</th>
                        <th scope="col">Incident date</th>
                        <th scope="col">Opened</th>
                        <th scope="col">
                            {{ closed ? 'Decision' : 'Status' }}
                        </th>
                        <th scope="col"><span class="sr-only">Action</span></th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="c in discipline.cases"
                        :key="c.id"
                        class="cursor-pointer"
                        :class="discipline.open?.id === c.id && 'row-chosen'"
                        data-test="case-row"
                        @click="openCase(c.id)"
                    >
                        <td class="font-semibold">{{ c.person }}</td>
                        <td class="whitespace-nowrap">{{ c.incidentOn }}</td>
                        <td>
                            {{ c.openedOn }}
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >{{ c.entries }}
                                {{
                                    c.entries === 1 ? 'entry' : 'entries'
                                }}</span
                            >
                        </td>
                        <td>
                            <template v-if="closed">
                                {{ c.outcome }}
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >Closed {{ c.closedOn }}</span
                                >
                            </template>
                            <span v-else :class="HR_CHIP.amber">Open</span>
                        </td>
                        <td class="text-right">
                            <Button
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`View the case of ${c.person}`"
                                @click.stop="openCase(c.id)"
                                >View</Button
                            >
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>

        <DisciplineCase
            v-if="discipline.open"
            :key="discipline.open.id"
            :case="discipline.open"
            in-list
        />

        <HrFormDialog
            v-model:open="form.open"
            title="Open a disciplinary case"
            description="The allegation is kept as written and cannot be edited."
            :hero="{
                label: 'Disciplinary case',
                value: person ?? 'New case',
                detail: form.incidentOn
                    ? `Incident on ${hrDate(form.incidentOn)}`
                    : undefined,
            }"
            data-test="case-panel"
        >
            <form
                id="case-form"
                class="flex flex-col gap-4"
                data-test="case-sheet"
                @submit.prevent="submit"
            >
                <ErrorState v-if="failure" :message="failure" />
                <div class="flex flex-col gap-4">
                    <div class="flex flex-col gap-1.5">
                        <Label id="case-worker-label">Staff file *</Label>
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
                            placeholder="Select a staff file"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="
                                (v) => (form.worker = String(v))
                            "
                        />
                        <p class="text-[13px] text-muted-foreground">
                            You cannot open a case about yourself. A Director's
                            or HR Manager's case is opened by a Director.
                        </p>
                        <InputError :message="errors.worker_id" />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="case-incident">Incident date *</Label>
                        <DateField
                            id="case-incident"
                            v-model="form.incidentOn"
                            :max="discipline.today"
                            :aria-invalid="!!errors.incident_on"
                        />
                        <InputError :message="errors.incident_on" />
                    </div>
                </div>
                <div class="flex flex-col gap-4">
                    <div class="flex flex-col gap-1.5">
                        <Label for="case-allegation">Allegation *</Label>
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
                            class="text-[13px] text-muted-foreground"
                        >
                            State facts only; no patient name, IC or diagnosis.
                            {{ form.allegation.length }} of
                            {{ discipline.maxAllegation }} characters.
                        </p>
                        <InputError :message="errors.allegation" />
                    </div>
                </div>
                <p
                    v-if="reasonLine"
                    id="case-save-reason"
                    class="text-[13px] text-muted-foreground"
                >
                    {{ reasonLine }}
                </p>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="form.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="case-form"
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
                    >{{ form.processing ? 'Opening…' : 'Open case' }}</Button
                >
            </template>
        </HrFormDialog>
    </div>
</template>
