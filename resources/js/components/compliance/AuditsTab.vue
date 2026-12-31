<script setup lang="ts">
// HR-11c monthly audits and supervisor tasks. A record of what a person typed, not a certification. Nothing is sent: the
// "last month not audited" line and the open tasks show only when this page is opened. Photos are images only.
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import type { AuditItem, AuditsTabData, TaskRow } from './auditTypes';
import { panelContent, panelGroup, panelLabel } from './panel';
import PanelPills from './PanelPills.vue';

const props = defineProps<{ audits: AuditsTabData }>();
const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const base = '/clinic-compliance';
const open = (audit?: string) =>
    router.get(base, audit ? { tab: 'audits', audit } : { tab: 'audits' }, {
        preserveScroll: !audit,
    });

// ---- Start an audit ----
const start = reactive({
    branch: '',
    month: props.audits.missedLastMonth.length ? 'previous' : 'current',
    processing: false,
});
const branchOptions = computed(() =>
    props.audits.startable.map((b) => ({ value: String(b.id), label: b.name })),
);
const monthOptions = [
    { value: 'current', label: 'This month' },
    { value: 'previous', label: 'Last month' },
];
const startFor = (branch: number | string, month: string) => {
    start.processing = true;
    router.post(
        `${base}/audits`,
        {
            branch_id: branch,
            month,
            idempotency_key: crypto.randomUUID(),
        },
        { onFinish: () => (start.processing = false) },
    );
};
const startAudit = () => startFor(start.branch, start.month);

// ---- Answers on the open audit (kept on screen until saved) ----
type Draft = { result: string; note: string };
const draft = reactive<Record<string, Draft>>({});
const seed = () => {
    Object.keys(draft).forEach((k) => delete draft[k]);
    props.audits.selected?.sections.forEach((s) =>
        s.items.forEach((i) => {
            draft[i.id] = { result: i.result ?? '', note: i.note ?? '' };
        }),
    );
};
watch(() => props.audits.selected?.id, seed, { immediate: true });
const results = [
    { value: 'pass', label: 'Pass' },
    { value: 'fail', label: 'Fail' },
    { value: 'na', label: 'Not applicable' },
];
const items = computed(() =>
    (props.audits.selected?.sections ?? []).flatMap((s) => s.items),
);
const answered = computed(
    () => items.value.filter((i) => draft[i.id]?.result).length,
);
const saving = ref(false);
const saveAnswers = (after?: () => void) => {
    const a = props.audits.selected;

    if (!a) {
        return;
    }

    saving.value = true;
    router.post(
        `${base}/audits/${a.id}/answers`,
        {
            expected_lock_version: a.lockVersion,
            idempotency_key: crypto.randomUUID(),
            answers: items.value
                .filter((i) => draft[i.id]?.result)
                .map((i) => ({
                    item_id: i.id,
                    result: draft[i.id].result,
                    note: draft[i.id].note,
                })),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => after?.(),
            onFinish: () => (saving.value = false),
        },
    );
};
const failedCount = computed(
    () => items.value.filter((i) => draft[i.id]?.result === 'fail').length,
);
const submitDescription = computed(() =>
    failedCount.value === 0
        ? 'Submitting is final. No item failed, so no task will be made.'
        : `Submitting is final. ${failedCount.value} failed ${failedCount.value === 1 ? 'item' : 'items'} will become ${failedCount.value === 1 ? 'a task' : 'tasks'} for the branch.`,
);
const confirmSubmit = ref(false);
const submitting = ref(false);
const submitAudit = () => {
    const a = props.audits.selected;

    if (!a) {
        return;
    }

    submitting.value = true;
    router.post(
        `${base}/audits/${a.id}/submit`,
        {
            expected_lock_version: a.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            onSuccess: () => (confirmSubmit.value = false),
            onFinish: () => (submitting.value = false),
        },
    );
};
const startSubmit = () =>
    saveAnswers(() => {
        confirmSubmit.value = true;
    });
const addAuditPhoto = (item: AuditItem, event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    const a = props.audits.selected;

    if (!file || !a) {
        return;
    }

    router.post(
        `${base}/audits/${a.id}/items/${item.id}/photos`,
        { photo: file },
        { forceFormData: true, preserveScroll: true, preserveState: true },
    );
    input.value = '';
};
const removeAuditPhoto = (photoId: string) => {
    const a = props.audits.selected;

    if (a) {
        router.post(
            `${base}/audits/${a.id}/photos/${photoId}/remove`,
            {},
            { preserveScroll: true, preserveState: true },
        );
    }
};
const needsNote = (i: AuditItem) =>
    draft[i.id]?.result === 'fail' && !draft[i.id]?.note.trim();

// ---- Tasks ----
const done = reactive({
    open: false,
    task: null as TaskRow | null,
    note: '',
    processing: false,
});
const openDone = (t: TaskRow) =>
    Object.assign(done, { open: true, task: t, note: '', processing: false });
const sendDone = () => {
    if (!done.task) {
        return;
    }

    done.processing = true;
    router.post(
        `${base}/tasks/${done.task.id}/done`,
        {
            note: done.note,
            expected_lock_version: done.task.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            onSuccess: () => (done.open = false),
            onFinish: () => (done.processing = false),
        },
    );
};
const verify = (t: TaskRow) =>
    router.post(
        `${base}/tasks/${t.id}/verify`,
        {
            expected_lock_version: t.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        { preserveScroll: true },
    );
const cancel = reactive({
    open: false,
    task: null as TaskRow | null,
    reason: '',
    processing: false,
});
const openCancel = (t: TaskRow) =>
    Object.assign(cancel, {
        open: true,
        task: t,
        reason: '',
        processing: false,
    });
const sendCancel = () => {
    if (!cancel.task) {
        return;
    }

    cancel.processing = true;
    router.post(
        `${base}/tasks/${cancel.task.id}/cancel`,
        {
            reason: cancel.reason,
            expected_lock_version: cancel.task.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            onSuccess: () => (cancel.open = false),
            onFinish: () => (cancel.processing = false),
        },
    );
};
const addTaskPhoto = (t: TaskRow, event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    router.post(
        `${base}/tasks/${t.id}/photos`,
        { photo: file },
        { forceFormData: true, preserveScroll: true },
    );
    input.value = '';
};
// ---- One list at a time; an audit or a task opens in the pop-up (29 Dec 2026) ----
const part = ref('audits');
const parts = computed(() => [
    {
        value: 'audits',
        label: 'Monthly audits',
        count: props.audits.audits.length,
    },
    {
        value: 'tasks',
        label: 'Supervisor tasks',
        count: props.audits.tasks.length,
    },
]);
const starting = ref(false);
const taskId = ref(''),
    showTask = ref(false);
const task = computed(
    () => props.audits.tasks.find((t) => t.id === taskId.value) ?? null,
);
const openTask = (t: TaskRow) => {
    taskId.value = t.id;
    showTask.value = true;
};
const taskStatus = (
    t: TaskRow,
): { label: string; tone: 'warning' | 'neutral' | 'success' } =>
    t.status === 'open'
        ? { label: 'Open', tone: 'warning' }
        : t.status === 'done' && t.verifyRequired
          ? { label: 'Pending verification', tone: 'neutral' }
          : { label: 'Done', tone: 'success' };
const taskFacts = computed(() => {
    const t = task.value;

    return t
        ? [
              ['Audit', `${t.monthLabel}`],
              ['Location', t.branchName],
              ['Status', taskStatus(t).label],
              ['Completed by', t.doneBy],
              ['Remarks', t.doneNote],
          ].filter(([, v]) => v)
        : [];
});
const statusLabel = (s: string) =>
    s === 'open'
        ? 'Open'
        : s === 'done'
          ? 'Done, waiting to be verified'
          : s === 'submitted'
            ? 'Submitted'
            : s;
</script>

<template>
    <section class="flex flex-col gap-4" aria-label="Audits">
        <Teleport defer to="#settings-actions"
            ><Button
                v-if="audits.canPerform && audits.checklistReady"
                data-test="start-audit"
                @click="starting = true"
                >Start audit</Button
            ></Teleport
        >
        <ErrorState
            v-if="errors.compliance && !done.open && !cancel.open"
            :message="errors.compliance"
        />
        <OperationalTabs
            v-model="part"
            :tabs="parts"
            label="Audits"
            variant="pill"
            class="max-w-full self-start"
        />
        <p
            v-if="audits.canPerform && !audits.checklistReady"
            class="text-[14px] text-muted-foreground"
        >
            No checklist yet. Add it under Settings.
        </p>
        <section
            v-if="part === 'audits'"
            class="rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
        >
            <p
                v-if="!audits.audits.length && !audits.missedLastMonth.length"
                class="py-8 text-center text-[14px] text-muted-foreground"
            >
                No audits yet.
            </p>
            <table v-else class="w-full text-left text-[14px]">
                <thead>
                    <tr
                        class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                    >
                        <th>Month</th>
                        <th class="max-sm:hidden">Location</th>
                        <th class="max-lg:hidden">Submitted by</th>
                        <th class="max-md:hidden">Open tasks</th>
                        <th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="a in audits.audits"
                        :key="a.id"
                        class="cursor-pointer border-b last:border-b-0 hover:bg-muted/60 [&_td]:px-2 [&_td]:py-3"
                        data-test="audit-row"
                        @click="open(a.id)"
                    >
                        <td class="font-semibold">
                            {{ a.monthLabel
                            }}<span
                                class="block text-[13px] font-normal text-muted-foreground sm:hidden"
                                >{{ a.branchName }}</span
                            >
                        </td>
                        <td class="max-sm:hidden">{{ a.branchName }}</td>
                        <td class="max-lg:hidden">
                            {{ a.submittedBy ?? '—' }}
                        </td>
                        <td class="tabular-nums max-md:hidden">
                            {{ a.unfinishedTasks }}
                        </td>
                        <td>
                            <StatusBadge
                                :status="a.status"
                                :label="
                                    a.status === 'open'
                                        ? 'In progress'
                                        : 'Submitted'
                                "
                                :tone="
                                    a.status === 'open' ? 'warning' : 'success'
                                "
                            />
                        </td>
                        <td class="text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                class="rounded-full"
                                @click.stop="open(a.id)"
                                >{{
                                    a.status === 'open' && audits.canPerform
                                        ? 'Continue'
                                        : 'View'
                                }}<span class="sr-only">
                                    {{ a.monthLabel }} {{ a.branchName }}</span
                                ></Button
                            >
                        </td>
                    </tr>
                    <tr
                        v-for="m in audits.missedLastMonth"
                        :key="`m${m.branchId}`"
                        class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                        data-test="missed-month"
                    >
                        <td class="font-semibold">
                            {{ m.monthLabel
                            }}<span
                                class="block text-[13px] font-normal text-muted-foreground sm:hidden"
                                >{{ m.branchName }}</span
                            >
                        </td>
                        <td class="max-sm:hidden">{{ m.branchName }}</td>
                        <td class="max-lg:hidden">—</td>
                        <td class="max-md:hidden">—</td>
                        <td>
                            <StatusBadge
                                status="overdue"
                                label="Not submitted"
                                tone="danger"
                            />
                        </td>
                        <td class="text-right">
                            <Button
                                v-if="m.canStart && audits.checklistReady"
                                variant="outline"
                                size="sm"
                                class="rounded-full"
                                :disabled="start.processing"
                                @click="startFor(m.branchId, 'previous')"
                                >Start<span class="sr-only">
                                    {{ m.branchName }}, {{ m.monthLabel }}</span
                                ></Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
        <section
            v-else
            class="rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
        >
            <p
                v-if="!audits.tasks.length"
                class="py-8 text-center text-[14px] text-muted-foreground"
            >
                No open tasks.
            </p>
            <table v-else class="w-full text-left text-[14px]">
                <thead>
                    <tr
                        class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                    >
                        <th>Task</th>
                        <th class="max-sm:hidden">Location</th>
                        <th class="max-md:hidden">Audit</th>
                        <th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="t in audits.tasks"
                        :key="t.id"
                        class="cursor-pointer border-b last:border-b-0 hover:bg-muted/60 [&_td]:px-2 [&_td]:py-3"
                        data-test="task-row"
                        @click="openTask(t)"
                    >
                        <td class="font-semibold">
                            {{ t.itemTitle
                            }}<span
                                class="block text-[13px] font-normal text-muted-foreground sm:hidden"
                                >{{ t.branchName }}</span
                            >
                        </td>
                        <td class="max-sm:hidden">{{ t.branchName }}</td>
                        <td class="max-md:hidden">{{ t.monthLabel }}</td>
                        <td>
                            <StatusBadge status="task" v-bind="taskStatus(t)" />
                        </td>
                        <td class="text-right">
                            <Button
                                variant="outline"
                                size="sm"
                                class="rounded-full"
                                @click.stop="openTask(t)"
                                >View<span class="sr-only">
                                    {{ t.itemTitle }}, {{ t.branchName }}</span
                                ></Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <HrFormDialog
            v-model:open="starting"
            title="Start audit"
            :hero="{
                label: 'Monthly audit',
                value:
                    branchOptions.find((b) => b.value === start.branch)
                        ?.label ?? 'Select a branch',
                detail:
                    start.month === 'previous' ? 'Last month' : 'This month',
            }"
            width="sm:max-w-[480px]"
        >
            <form
                id="start-form"
                class="grid gap-4"
                @submit.prevent="
                    starting = false;
                    startAudit();
                "
            >
                <div class="grid gap-1.5">
                    <p id="start-branch-label" :class="panelLabel">Branch *</p>
                    <PanelPills
                        v-if="branchOptions.length <= 4"
                        v-model="start.branch"
                        :options="branchOptions"
                        labelledby="start-branch-label"
                    /><OperationalSelect
                        v-else
                        v-model="start.branch"
                        labelledby="start-branch-label"
                        label="Branch"
                        placeholder="Select"
                        :options="branchOptions"
                    /><InputError :message="errors.branch_id" />
                </div>
                <div class="grid gap-1.5">
                    <p id="start-month-label" :class="panelLabel">Month *</p>
                    <PanelPills
                        v-model="start.month"
                        :options="monthOptions"
                        labelledby="start-month-label"
                    />
                </div>
            </form>
            <template #foot
                ><Button variant="outline" @click="starting = false"
                    >Cancel</Button
                ><Button
                    type="submit"
                    form="start-form"
                    :disabled="start.processing || !start.branch"
                    >Start audit</Button
                ></template
            >
        </HrFormDialog>

        <HrFormDialog
            v-if="audits.selected"
            :open="true"
            title="Monthly audit"
            :hero="{
                label: audits.selected.branchName,
                value: audits.selected.monthLabel,
                detail: audits.selected.canEdit
                    ? `${answered} of ${items.length} answered`
                    : 'Submitted',
            }"
            width="sm:max-w-[640px]"
            @update:open="(v: boolean) => !v && open()"
        >
            <fieldset
                v-for="s in audits.selected.sections"
                :key="s.title"
                class="flex flex-col gap-3 rounded-[14px] border px-4 py-3"
            >
                <legend class="px-1 text-sm font-semibold">
                    {{ s.title }}
                </legend>
                <div
                    v-for="i in s.items"
                    :key="i.id"
                    class="flex flex-col gap-2 border-b pb-3 last:border-0 last:pb-0"
                    data-test="audit-item"
                >
                    <p
                        :id="`item-title-${i.id}`"
                        class="text-sm font-medium break-words"
                    >
                        {{ i.title }}
                    </p>
                    <p v-if="i.help" class="text-xs text-muted-foreground">
                        {{ i.help }}
                    </p>
                    <div
                        v-if="audits.selected.canEdit"
                        role="radiogroup"
                        :aria-labelledby="`item-title-${i.id}`"
                        class="flex flex-wrap gap-2"
                    >
                        <label
                            v-for="r in results"
                            :key="r.value"
                            :class="[
                                'inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm lg:min-h-9',
                                draft[i.id]?.result === r.value
                                    ? 'border-brand bg-brand/10 font-medium'
                                    : 'bg-card',
                            ]"
                        >
                            <input
                                v-model="draft[i.id].result"
                                type="radio"
                                :name="`result-${i.id}`"
                                :value="r.value"
                                class="size-4"
                            />
                            {{ r.label }}
                        </label>
                    </div>
                    <p v-else class="text-sm">
                        <StatusBadge
                            :status="i.result ?? 'none'"
                            :label="
                                i.result === 'pass'
                                    ? 'Pass'
                                    : i.result === 'fail'
                                      ? 'Fail'
                                      : i.result === 'na'
                                        ? 'Not applicable'
                                        : 'Not answered'
                            "
                            :tone="
                                i.result === 'fail'
                                    ? 'danger'
                                    : i.result === 'pass'
                                      ? 'success'
                                      : 'neutral'
                            "
                        />
                    </p>
                    <div
                        v-if="audits.selected.canEdit && draft[i.id]?.result"
                        class="grid gap-1.5"
                    >
                        <Label :for="`note-${i.id}`"
                            >Note{{
                                draft[i.id].result === 'fail'
                                    ? ' *'
                                    : ' (optional)'
                            }}</Label
                        >
                        <Input
                            :id="`note-${i.id}`"
                            v-model="draft[i.id].note"
                            maxlength="300"
                            class="max-lg:h-11"
                            :aria-invalid="needsNote(i)"
                        />
                        <p
                            v-if="needsNote(i)"
                            class="text-xs text-destructive"
                            role="status"
                        >
                            A failed item needs a note.
                        </p>
                    </div>
                    <p v-else-if="i.note" class="text-sm break-words">
                        {{ i.note }}
                    </p>
                    <p
                        v-if="
                            i.photoRequired &&
                            (draft[i.id]?.result === 'fail' ||
                                i.result === 'fail')
                        "
                        class="text-xs text-muted-foreground"
                    >
                        A photo is needed if this fails.
                    </p>
                    <ul v-if="i.photos.length" class="flex flex-wrap gap-2">
                        <li
                            v-for="p in i.photos"
                            :key="p.id"
                            class="flex items-center gap-1"
                        >
                            <a
                                :href="`${base}/audit-photos/${p.id}`"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-3 text-sm font-medium text-brand-strong hover:bg-muted/50 lg:min-h-9"
                                >{{ p.label
                                }}<span class="sr-only">
                                    of {{ i.title }}</span
                                ></a
                            >
                            <Button
                                v-if="audits.selected.canEdit"
                                type="button"
                                variant="outline"
                                class="min-h-11 lg:min-h-9"
                                @click="removeAuditPhoto(p.id)"
                                >Remove<span class="sr-only">
                                    {{ p.label }} of {{ i.title }}</span
                                ></Button
                            >
                        </li>
                    </ul>
                    <FileChooseButton
                        v-if="
                            audits.selected.canEdit &&
                            i.photos.length < 3 &&
                            (draft[i.id]?.result === 'fail' || i.photoRequired)
                        "
                        :id="`photo-${i.id}`"
                        accept="image/jpeg,image/png"
                        :label="`Add a photo for ${i.title}`"
                        status="JPG or PNG"
                        :status-id="`photo-state-${i.id}`"
                        @change="addAuditPhoto(i, $event)"
                    />
                    <p
                        v-if="i.taskStatus"
                        class="text-xs text-muted-foreground"
                    >
                        Task: {{ statusLabel(i.taskStatus) }}
                    </p>
                </div>
            </fieldset>
            <InputError :message="errors.photo" />
            <template #foot
                ><template v-if="audits.selected.canEdit"
                    ><Button
                        variant="outline"
                        :disabled="saving || !answered"
                        @click="saveAnswers()"
                        >Save answers</Button
                    ><Button
                        :disabled="saving || answered < items.length"
                        data-test="submit-audit"
                        @click="startSubmit"
                        >Submit audit</Button
                    ></template
                ><Button v-else variant="outline" @click="open()"
                    >Close</Button
                ></template
            >
        </HrFormDialog>
        <OperationalConfirmDialog
            v-if="audits.selected"
            :open="confirmSubmit"
            title="Submit this audit?"
            :description="submitDescription"
            :hero="{
                label: 'Audit',
                value: audits.selected?.monthLabel,
                detail: `${audits.selected?.branchName ?? ''} · ${failedCount} failed ${failedCount === 1 ? 'item' : 'items'}`,
            }"
            confirm-label="Submit audit"
            processing-label="Submitting…"
            :processing="submitting"
            :error="errors.compliance"
            @update:open="(v: boolean) => (confirmSubmit = v)"
            @confirm="submitAudit"
        />

        <HrFormDialog
            v-if="task"
            v-model:open="showTask"
            title="Supervisor task"
            :hero="{
                label: 'Task',
                value: task.itemTitle,
                detail: `${task.branchName} · ${taskStatus(task).label}`,
            }"
            width="sm:max-w-[520px]"
        >
            <dl>
                <div
                    v-for="[k, v] in taskFacts"
                    :key="String(k)"
                    class="grid min-h-10 grid-cols-[130px_1fr] items-center gap-3 border-b py-1.5 text-[14px] last:border-b-0"
                >
                    <dt class="text-muted-foreground">{{ k }}</dt>
                    <dd class="font-medium">{{ v }}</dd>
                </div>
                <div
                    class="grid min-h-10 grid-cols-[130px_1fr] items-center gap-3 border-b py-1.5 text-[14px] last:border-b-0"
                >
                    <dt class="text-muted-foreground">Photos</dt>
                    <dd class="flex flex-wrap gap-3">
                        <a
                            v-for="p in task.photos"
                            :key="p.id"
                            :href="`${base}/task-photos/${p.id}`"
                            target="_blank"
                            rel="noopener"
                            class="font-medium text-link hover:underline"
                            >{{ p.label }}</a
                        ><span v-if="!task.photos.length">None</span>
                    </dd>
                </div>
            </dl>
            <FileChooseButton
                v-if="task.canAct && task.photos.length < 3"
                :id="`task-photo-${task.id}`"
                accept="image/jpeg,image/png"
                label="Add photo"
                status="JPG or PNG"
                :status-id="`task-photo-state-${task.id}`"
                @change="addTaskPhoto(task, $event)"
            />
            <InputError :message="errors.photo" />
            <template v-if="task.canAct" #more
                ><button
                    type="button"
                    class="text-destructive"
                    @click="
                        showTask = false;
                        openCancel(task);
                    "
                >
                    Cancel task
                </button></template
            >
            <template #foot
                ><Button variant="outline" @click="showTask = false"
                    >Close</Button
                ><Button
                    v-if="task.canAct && task.status === 'open'"
                    @click="
                        showTask = false;
                        openDone(task);
                    "
                    >Mark as done</Button
                ><Button
                    v-else-if="
                        task.canAct &&
                        task.status === 'done' &&
                        task.verifyRequired &&
                        !task.doneByMe
                    "
                    @click="
                        verify(task);
                        showTask = false;
                    "
                    >Verify</Button
                ></template
            >
        </HrFormDialog>

        <Dialog
            :open="done.open"
            @update:open="(v: boolean) => (done.open = v)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                :class="panelContent"
                data-test="task-done-sheet"
            >
                <DialogTitle>Mark done</DialogTitle>
                <ConfirmHero
                    label="Audit item"
                    :value="done.task?.itemTitle"
                    :detail="
                        done.task
                            ? `${done.task.branchName} · ${done.task.monthLabel} audit`
                            : null
                    "
                />
                <div class="form-panel">
                    <DialogDescription
                        >Say briefly what was done. Add photos of the fix from
                        the task afterwards. Do not photograph patients or
                        papers.</DialogDescription
                    >
                    <form
                        id="task-done-form"
                        class="grid gap-4"
                        @submit.prevent="sendDone"
                    >
                        <ErrorState
                            v-if="errors.compliance"
                            :message="errors.compliance"
                        />

                        <section :class="panelGroup">
                            <div class="grid gap-1.5">
                                <Label for="task-note">Note (optional)</Label>
                                <Input
                                    id="task-note"
                                    v-model="done.note"
                                    maxlength="300"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.note"
                                />
                                <InputError :message="errors.note" />
                            </div>
                        </section>
                    </form>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="done.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="task-done-form"
                        :disabled="done.processing"
                        >Mark done</Button
                    >
                </div></DialogContent
            >
        </Dialog>

        <HrFormDialog
            v-model:open="cancel.open"
            title="Cancel task"
            :hero="{
                label: 'Task',
                value: cancel.task?.itemTitle,
                detail: cancel.task?.branchName,
                destructive: true,
            }"
            width="sm:max-w-[480px]"
        >
            <form
                id="task-cancel-form"
                class="grid gap-3"
                @submit.prevent="sendCancel"
            >
                <ErrorState
                    v-if="errors.compliance"
                    :message="errors.compliance"
                />
                <div class="grid gap-1.5">
                    <p id="task-cancel-reason-label" :class="panelLabel">
                        Reason *
                    </p>
                    <PanelPills
                        v-model="cancel.reason"
                        :options="audits.cancelReasons"
                        labelledby="task-cancel-reason-label"
                    /><InputError :message="errors.reason" />
                </div>
            </form>
            <template #foot
                ><Button variant="outline" @click="cancel.open = false"
                    >Keep task</Button
                ><Button
                    type="submit"
                    form="task-cancel-form"
                    variant="destructive"
                    :disabled="cancel.processing || !cancel.reason"
                    >Cancel task</Button
                ></template
            >
        </HrFormDialog>
    </section>
</template>
