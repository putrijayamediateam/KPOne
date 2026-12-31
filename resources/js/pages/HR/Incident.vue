<script setup lang="ts">
// HR-10d one incident report, as the pop-up on /hr/incidents and at its own address /hr/incidents/{id}. The reporter
// sees what they sent and its status only. A manager (not the reporter) acknowledges, adds notes and actions, links a
// staff-conduct report to a discipline case, and closes it. One job at a time (owner pick A, 29 Dec 2026).
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import StepLine from '@/components/hr/StepLine.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import { useIncidentPage } from '@/composables/hr/useIncidentPage';
import type { IncidentPageProps } from '@/composables/hr/useIncidentPage';
import { dots, HR_CHIP, HR_LINK, HR_NOTE, HR_ROW } from '@/lib/hr-ui';

const props = defineProps<IncidentPageProps & { inList?: boolean }>();
const {
    errors,
    failure,
    leave,
    r,
    base,
    textareaClass,
    ack,
    acknowledge,
    note,
    addNote,
    action,
    actionMissing,
    addAction,
    doneBusy,
    markDone,
    link,
    linkCase,
    closing,
    openActions,
    close,
} = useIncidentPage(props);

const part = ref('report');
const parts = computed(() => [
    { value: 'report', label: 'Report' },
    {
        value: 'actions',
        label: 'Actions',
        count: r.value.actions?.length ?? 0,
        due: openActions.value > 0,
    },
    { value: 'notes', label: 'HR notes', count: r.value.notes?.length ?? 0 },
]);
const steps = computed(() => [
    { name: 'Reported', when: r.value.reportedOn },
    { name: 'Acknowledged', when: r.value.acknowledgedOn },
    { name: 'Closed', when: r.value.closedOn },
]);
const at = computed(
    () => ({ reported: 0, acknowledged: 1, closed: 3 })[r.value.status],
);
// One pop-up at a time: the report steps aside for the form it opens.
const anyOpen = computed(
    () => closing.open || action.open || note.open || link.open,
);
const H3 = 'text-[14.5px] font-semibold';
const ON_BLUE =
    'rounded-full bg-white/20 px-2.5 py-0.5 text-[12.5px] font-semibold';
</script>

<template>
    <template v-if="!inList">
        <Head title="Incident report" />
        <ConductHead title="Incidents" current="incidents"
            >Report a workplace incident, a near miss or a patient-care
            concern.</ConductHead
        >
    </template>
    <HrFormDialog
        :open="!anyOpen"
        title="Incident report"
        :hero="{
            label: dots(r.branch, r.occurredAt),
            value: r.categoryLabel,
            detail: r.reporter ? `Reported by ${r.reporter}` : null,
        }"
        width="sm:max-w-[680px]"
        data-test="incident-dialog"
        @update:open="(v: boolean) => !v && !anyOpen && leave()"
    >
        <template #hero>
            <p class="mt-2 flex flex-wrap gap-1.5" data-test="incident-flags">
                <span :class="ON_BLUE">{{ r.statusLabel }}</span>
                <span v-if="r.needsClinicalReview" :class="ON_BLUE"
                    >Needs clinical review</span
                >
                <span v-if="r.directorOnly" :class="ON_BLUE"
                    >Director only</span
                >
            </p>
        </template>
        <template #top>
            <ErrorState v-if="failure" :message="failure" />
            <StepLine :steps="steps" :at="at" data-test="incident-progress" />
            <PolicyTabs
                v-if="r.manager"
                v-model="part"
                :options="parts"
                label="Incident report"
                remember="hr-incident-part"
                class="!w-full [&>button]:flex-1 [&>button]:justify-center"
                data-test="incident-parts"
            />
        </template>

        <p v-if="r.ownRefusal" :class="HR_NOTE" data-test="incident-own">
            {{ r.ownRefusal }}
        </p>
        <div v-if="!r.manager || part === 'report'" class="flex flex-col gap-4">
            <section aria-labelledby="description-title">
                <h3 id="description-title" :class="H3">Description</h3>
                <p class="mt-1 text-[14px] break-words whitespace-pre-wrap">
                    {{ r.description ?? 'This text cannot be read.' }}
                </p>
                <p
                    v-if="r.photos.length"
                    class="mt-1.5 flex flex-wrap gap-x-4"
                    data-test="incident-photos"
                >
                    <a
                        v-for="(p, i) in r.photos"
                        :key="p.id"
                        :href="`${base}/photos/${p.id}`"
                        target="_blank"
                        rel="noopener"
                        :class="HR_LINK.blue"
                        >Open photo {{ i + 1 }}</a
                    >
                </p>
            </section>
            <section
                v-if="!r.manager"
                aria-labelledby="status-title"
                class="border-t border-border/60 pt-3"
                data-test="incident-status"
            >
                <h3 id="status-title" :class="H3">Status</h3>
                <p class="mt-1 text-[14px]">
                    <template v-if="r.status === 'reported'"
                        >HR has your report and will look at it.</template
                    >
                    <template v-else-if="r.status === 'acknowledged'"
                        >HR acknowledged your report on
                        {{ r.acknowledgedOn }}.</template
                    >
                    <template v-else
                        >HR closed your report on {{ r.closedOn }}.</template
                    >
                </p>
                <p class="text-[13px] text-muted-foreground">
                    HR's notes and actions are not shown here. Contact HR for
                    more information.
                </p>
            </section>
            <template v-else>
                <section
                    v-if="r.link && (r.link.linked || r.link.canLink)"
                    aria-labelledby="link-title"
                    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-border/60 pt-3"
                    data-test="incident-link"
                >
                    <div class="min-w-0">
                        <h3 id="link-title" :class="H3">Disciplinary case</h3>
                        <p class="text-[13px] text-muted-foreground">
                            <template v-if="r.link.linked"
                                >Linked to a discipline case.</template
                            >
                            <template v-else-if="r.link.options.length"
                                >Not linked to a case.</template
                            >
                            <template v-else
                                >No open case you may handle. Open one in
                                Discipline first.</template
                            >
                        </p>
                    </div>
                    <Button
                        v-if="r.link.linked && r.link.caseId"
                        as-child
                        variant="outline"
                        :class="HR_ROW"
                    >
                        <Link :href="`/hr/discipline?open=${r.link.caseId}`"
                            >View case</Link
                        >
                    </Button>
                    <Button
                        v-else-if="r.link.options.length"
                        variant="outline"
                        :class="HR_ROW"
                        data-test="incident-link-open"
                        @click="link.open = true"
                        >Link to a case</Button
                    >
                    <Button
                        v-else-if="!r.link.linked"
                        as-child
                        variant="outline"
                        :class="HR_ROW"
                    >
                        <Link href="/hr/discipline">Discipline</Link>
                    </Button>
                </section>
                <section
                    v-if="r.outcome"
                    aria-labelledby="outcome-title"
                    class="border-t border-border/60 pt-3"
                    data-test="incident-outcome"
                >
                    <h3 id="outcome-title" :class="H3">Outcome</h3>
                    <p class="mt-1 text-[14px] break-words whitespace-pre-wrap">
                        {{ r.outcome }}
                    </p>
                </section>
                <p
                    v-if="r.acknowledgedBy || r.closedBy"
                    class="border-t border-border/60 pt-3 text-[13px] text-muted-foreground"
                >
                    {{
                        dots(
                            r.acknowledgedBy &&
                                `Acknowledged by ${r.acknowledgedBy}`,
                            r.closedBy && `Closed by ${r.closedBy}`,
                        )
                    }}
                </p>
            </template>
        </div>
        <template v-if="r.manager">
            <section
                v-if="part === 'actions'"
                aria-labelledby="actions-title"
                data-test="incident-actions"
            >
                <div class="flex items-center justify-between gap-3">
                    <h3 id="actions-title" :class="H3">Actions</h3>
                    <Button
                        v-if="r.can?.add"
                        variant="outline"
                        :class="HR_ROW"
                        data-test="incident-action-new"
                        @click="action.open = true"
                        >Add an action</Button
                    >
                </div>
                <ul v-if="r.actions?.length" class="mt-2">
                    <li
                        v-for="a in r.actions"
                        :key="a.id"
                        class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-border/60 py-2.5"
                    >
                        <div class="min-w-0 flex-1 basis-56">
                            <p class="text-[14px] font-semibold break-words">
                                {{ a.description }}
                            </p>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{
                                    dots(
                                        a.owner,
                                        `due ${a.dueOn}`,
                                        a.done &&
                                            `done ${a.doneOn} by ${a.doneBy}`,
                                    )
                                }}
                            </p>
                        </div>
                        <span v-if="a.done" :class="HR_CHIP.green">Done</span>
                        <template v-else>
                            <span v-if="a.overdue" :class="HR_CHIP.amber"
                                >Overdue</span
                            >
                            <Button
                                v-if="r.can?.add"
                                variant="outline"
                                :class="HR_ROW"
                                :disabled="doneBusy.processing"
                                @click="markDone(a)"
                                >Mark done<span class="sr-only">
                                    : {{ a.description }}</span
                                ></Button
                            >
                        </template>
                    </li>
                </ul>
                <p v-else class="mt-2 text-[13px] text-muted-foreground">
                    No actions recorded.
                </p>
            </section>
            <section
                v-if="part === 'notes'"
                aria-labelledby="notes-title"
                data-test="incident-notes"
            >
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 id="notes-title" :class="H3">HR notes</h3>
                        <p class="text-[12.5px] text-muted-foreground">
                            Not shown to the person who reported it.
                        </p>
                    </div>
                    <Button
                        v-if="r.can?.add"
                        variant="outline"
                        :class="HR_ROW"
                        data-test="incident-note-new"
                        @click="note.open = true"
                        >Add a note</Button
                    >
                </div>
                <ul v-if="r.notes?.length" class="mt-2">
                    <li
                        v-for="(n, i) in r.notes"
                        :key="i"
                        class="border-t border-border/60 py-2.5"
                    >
                        <p class="text-[14px] break-words whitespace-pre-wrap">
                            {{ n.body }}
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ dots(n.by, n.on) }}
                        </p>
                    </li>
                </ul>
                <p v-else class="mt-2 text-[13px] text-muted-foreground">
                    No notes recorded.
                </p>
            </section>
        </template>
        <p
            v-if="r.can?.close && openActions > 0"
            id="incident-close-reason"
            :class="HR_NOTE"
        >
            To close this report: Mark every action done first.
        </p>

        <template #foot>
            <Button variant="outline" @click="leave">Close</Button>
            <Button
                v-if="r.can?.acknowledge"
                :disabled="ack.processing"
                data-test="incident-acknowledge"
                @click="acknowledge"
                >Acknowledge</Button
            >
            <Button
                v-if="r.can?.close"
                :disabled="openActions > 0"
                :aria-describedby="
                    openActions > 0 ? 'incident-close-reason' : undefined
                "
                data-test="incident-close"
                @click="
                    closing.outcome = '';
                    closing.open = true;
                "
                >Close report</Button
            >
        </template>
    </HrFormDialog>

    <!-- Add an action -->
    <HrFormDialog
        v-model:open="action.open"
        title="Add an action"
        :hero="{
            label: 'Incident report',
            value: r.categoryLabel,
            detail: dots(r.branch, r.occurredAt),
        }"
        width="sm:max-w-[520px]"
        data-test="incident-action-dialog"
    >
        <form
            id="incident-action-form"
            class="flex flex-col gap-4"
            @submit.prevent="addAction"
        >
            <ErrorState v-if="failure" :message="failure" />
            <div class="grid gap-1.5">
                <Label for="action-text">Action *</Label>
                <Input
                    id="action-text"
                    v-model="action.text"
                    maxlength="300"
                    :aria-invalid="!!errors.action"
                />
                <InputError :message="errors.action" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid content-start gap-1.5">
                    <Label id="action-owner-label">Person in charge *</Label>
                    <OperationalSelect
                        :model-value="action.owner"
                        :options="
                            (r.owners ?? []).map((o) => ({
                                value: String(o.id),
                                label: o.name,
                            }))
                        "
                        label="Person in charge"
                        labelledby="action-owner-label"
                        placeholder="Select a person"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="(v) => (action.owner = String(v))"
                    />
                    <InputError :message="errors.owner_id" />
                </div>
                <div class="grid content-start gap-1.5">
                    <Label for="action-due">Due date *</Label>
                    <DateField
                        id="action-due"
                        v-model="action.due"
                        :min="r.today"
                        :aria-invalid="!!errors.due_on"
                    />
                    <InputError :message="errors.due_on" />
                </div>
            </div>
        </form>
        <template #foot>
            <Button variant="outline" @click="action.open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="incident-action-form"
                :disabled="action.processing || actionMissing !== null"
                data-test="incident-action-save"
                >{{ action.processing ? 'Saving…' : 'Add action' }}</Button
            >
        </template>
    </HrFormDialog>

    <!-- Add a note -->
    <HrFormDialog
        v-model:open="note.open"
        title="Add a note"
        :hero="{
            label: 'Incident report',
            value: r.categoryLabel,
            detail: 'Not shown to the person who reported it',
        }"
        width="sm:max-w-[520px]"
        data-test="incident-note-dialog"
    >
        <form
            id="incident-note-form"
            class="grid gap-1.5"
            @submit.prevent="addNote"
        >
            <ErrorState v-if="failure" :message="failure" />
            <Label for="incident-note">Note *</Label>
            <textarea
                id="incident-note"
                v-model="note.text"
                rows="4"
                :maxlength="r.maxNote"
                :class="textareaClass"
                :aria-invalid="errors.note ? 'true' : undefined"
            ></textarea>
            <InputError :message="errors.note" />
        </form>
        <template #foot>
            <Button variant="outline" @click="note.open = false">Cancel</Button>
            <Button
                type="submit"
                form="incident-note-form"
                :disabled="note.processing || !note.text.trim()"
                data-test="incident-note-save"
                >{{ note.processing ? 'Saving…' : 'Add note' }}</Button
            >
        </template>
    </HrFormDialog>

    <!-- Link to a discipline case -->
    <HrFormDialog
        v-model:open="link.open"
        title="Link to a discipline case"
        :hero="{
            label: 'Incident report',
            value: r.categoryLabel,
            detail: dots(r.branch, r.occurredAt),
        }"
        width="sm:max-w-[520px]"
        data-test="incident-link-dialog"
    >
        <form
            id="incident-link-form"
            class="grid gap-1.5"
            @submit.prevent="linkCase"
        >
            <ErrorState v-if="failure" :message="failure" />
            <Label id="link-case-label">Open case *</Label>
            <OperationalSelect
                :model-value="link.caseId"
                :options="r.link?.options ?? []"
                label="Open case"
                labelledby="link-case-label"
                placeholder="Select a case"
                trigger-class="max-lg:min-h-11"
                @update:model-value="(v) => (link.caseId = String(v))"
            />
            <InputError :message="errors.case_id" />
        </form>
        <template #foot>
            <Button variant="outline" @click="link.open = false">Cancel</Button>
            <Button
                type="submit"
                form="incident-link-form"
                :disabled="link.processing || !link.caseId"
                >Link to case</Button
            >
        </template>
    </HrFormDialog>

    <OperationalConfirmDialog
        :open="closing.open"
        title="Close this report?"
        description="The reporter sees that it is closed, but not the outcome. Nothing more can be added afterwards."
        :hero="{
            label: 'Incident report',
            value: r.categoryLabel,
            detail: r.branch,
        }"
        destructive
        confirm-label="Close report"
        cancel-label="Keep open"
        processing-label="Closing…"
        :processing="closing.processing"
        :error="failure ?? errors.outcome"
        @update:open="(v: boolean) => (closing.open = v)"
        @confirm="close"
    >
        <div class="flex flex-col gap-2">
            <Label for="incident-outcome">Outcome</Label>
            <textarea
                id="incident-outcome"
                v-model="closing.outcome"
                rows="3"
                :maxlength="r.maxNote"
                :class="textareaClass"
            ></textarea>
        </div>
    </OperationalConfirmDialog>
</template>
