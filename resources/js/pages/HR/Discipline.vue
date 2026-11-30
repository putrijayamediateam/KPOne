<script setup lang="ts">
// HR-10c /hr/discipline: restricted discipline cases (Director, HR Manager). The list carries no allegation or note;
// those are shown only on the case page, after the view is recorded. KPOne never ends employment or changes an account.
import { Head } from '@inertiajs/vue3';
import OpenCase from '@/components/hr/discipline/OpenCase.vue';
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
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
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
</script>

<template>
    <Head title="Discipline" />
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-4 px-4 py-4 md:px-5">
        <PageHeader
            eyebrow="Human Capital"
            title="Discipline"
            description="Restricted cases: the allegation, show-cause letters, the staff member's reply and one outcome."
        >
            <template #actions>
                <Button
                    class="max-lg:min-h-11"
                    data-test="case-new"
                    @click="startCase"
                    >Open a case</Button
                >
            </template>
        </PageHeader>
        <p class="max-w-prose text-sm text-muted-foreground">
            Cases never show on the staff file, the dashboard or any export.
            KPOne never ends employment or changes an account.
        </p>
        <SyntheticNote />
        <ErrorState v-if="failure && !form.open" :message="failure" />

        <OperationalTabs
            :model-value="discipline.tab"
            :tabs="tabs"
            label="Case sections"
            class="min-w-0 max-lg:[&>button]:h-11"
            @update:model-value="selectTab"
        />

        <EmptyState
            v-if="discipline.cases.length === 0"
            :title="
                discipline.tab === 'open'
                    ? 'No open cases.'
                    : 'No closed cases.'
            "
            description="Cases about you, or about someone only a Director may handle, are not listed here."
        />
        <div
            v-else
            class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:items-start"
        >
            <ul
                class="flex flex-col gap-1 rounded-xl border bg-card p-2"
                data-test="case-list"
                aria-label="Cases"
            >
                <li
                    v-for="c in discipline.cases"
                    :key="c.id"
                    data-test="case-row"
                >
                    <button
                        type="button"
                        class="flex min-h-14 w-full flex-col items-start gap-0.5 rounded-[10px] px-3 py-2 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            discipline.open?.id === c.id ? 'bg-primary/10' : ''
                        "
                        :aria-pressed="discipline.open?.id === c.id"
                        :aria-label="`Open the case about ${c.person}`"
                        @click="openCase(c.id)"
                    >
                        <span
                            class="flex flex-wrap items-center gap-2 text-sm font-medium"
                        >
                            <span class="break-words">{{ c.person }}</span>
                            <StatusBadge
                                :status="c.status"
                                :label="c.status === 'open' ? 'Open' : 'Closed'"
                                :tone="
                                    c.status === 'open' ? 'warning' : 'neutral'
                                "
                            />
                        </span>
                        <span class="text-[12.5px] text-muted-foreground">
                            Happened {{ c.incidentOn }} · opened
                            {{ c.openedOn }} ·
                            {{
                                c.entries === 1
                                    ? '1 entry'
                                    : `${c.entries} entries`
                            }}
                            <template v-if="c.outcome">
                                · {{ c.outcome }}, {{ c.closedOn }}</template
                            >
                        </span>
                    </button>
                </li>
            </ul>
            <OpenCase v-if="discipline.open" :report="discipline.open" />
            <p
                v-else
                class="rounded-xl border border-dashed bg-card p-6 text-sm text-muted-foreground"
                data-test="case-open-hint"
            >
                Choose a case to read it here.
            </p>
        </div>

        <Sheet v-model:open="form.open">
            <SheetContent
                class="w-full overflow-y-auto sm:max-w-lg"
                data-test="case-sheet"
            >
                <SheetHeader>
                    <SheetTitle>Open a discipline case</SheetTitle>
                    <SheetDescription
                        >The allegation is kept as written and cannot be edited.
                        Add notes, letters and the reply on the case
                        page.</SheetDescription
                    >
                </SheetHeader>
                <form
                    class="flex flex-col gap-4 px-4 pb-4"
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
                            You cannot open a case about yourself. A Director's
                            or HR Manager's case is opened by a Director.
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
                            What is alleged, when and where. Write facts only;
                            no patient name, IC or diagnosis.
                            {{ form.allegation.length }} of
                            {{ discipline.maxAllegation }} characters.
                        </p>
                        <InputError :message="errors.allegation" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            class="max-lg:min-h-11"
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
                            >{{
                                form.processing ? 'Opening…' : 'Open case'
                            }}</Button
                        >
                        <Button
                            type="button"
                            variant="outline"
                            class="max-lg:min-h-11"
                            @click="form.open = false"
                            >Cancel</Button
                        >
                    </div>
                    <p
                        v-if="reasonLine"
                        id="case-save-reason"
                        class="text-sm text-muted-foreground"
                    >
                        {{ reasonLine }}
                    </p>
                </form>
            </SheetContent>
        </Sheet>
    </div>
</template>
