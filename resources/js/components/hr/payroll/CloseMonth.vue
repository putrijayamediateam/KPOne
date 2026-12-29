<script setup lang="ts">
// "Close <month>" (owner, 28 Dec 2026, from the HR prototype): one pay group's monthly run in five steps, each with the
// button that moves it on. Every refusal is the server's own, and the run page has the same steps.
import { Link } from '@inertiajs/vue3';
import { Check, ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import type { CloseStep } from '@/composables/hr/useRunsTab';
import { dots, HR_CARD, HR_CHIP, HR_H2, HR_ROW } from '@/lib/hr-ui';
import type { HrTone } from '@/lib/hr-ui';
import { on } from './types';
import type { CloseMonth, Option } from './types';

const props = defineProps<{
    close: CloseMonth;
    groups: Option[];
    ready: boolean;
    prepareRefusal: string | null;
    busy: boolean;
    problem?: string;
}>();
const emit = defineEmits<{
    month: [month: string, group?: string];
    prepare: [];
    again: [];
    ask: [step: CloseStep];
}>();

const run = computed(() => props.close.run);
const status = computed(() => run.value?.status ?? null);
const locked = computed(() => status.value === 'locked');
const approved = computed(() => status.value === 'approved' || locked.value);
const n = (count: number, one: string, many: string) =>
    count ? `${count} ${count === 1 ? one : many}` : '';
const waiting = computed(() => {
    const w = props.close.waiting;

    return {
        count: w.requests + w.profiles + w.tables,
        text: dots(
            n(w.requests, 'request to decide', 'requests to decide'),
            n(w.profiles, 'pay profile to finish', 'pay profiles to finish'),
            n(w.tables, 'table to check', 'tables to check'),
        ),
    };
});
const notes = computed(() =>
    (run.value?.people ?? []).flatMap((p) =>
        [...p.errors, ...p.warnings].map((text) => `${p.name}: ${text}`),
    ),
);
const errorCount = computed(() =>
    (run.value?.people ?? []).reduce((sum, p) => sum + p.errors.length, 0),
);
type Row = {
    title: string;
    note: string;
    done: boolean;
    chip: string;
    tone: HrTone;
};
const rows = computed<Row[]>(() => {
    const r = run.value;
    const people = r?.people.length ?? 0;

    return [
        {
            title: 'Clear what is waiting',
            note:
                (!locked.value && waiting.value.text) ||
                (locked.value
                    ? 'What still waits goes into the next month.'
                    : 'No request, pay profile or table is waiting.'),
            done: locked.value || waiting.value.count === 0,
            chip: locked.value
                ? 'Done'
                : waiting.value.count
                  ? `${waiting.value.count} waiting`
                  : 'All clear',
            tone: locked.value || waiting.value.count === 0 ? 'green' : 'amber',
        },
        {
            title: 'Prepare the run',
            note: r
                ? `Prepared by ${r.preparedBy}`
                : !props.ready
                  ? 'Add a pay group, pay profiles and checked tables first.'
                  : (props.prepareRefusal ??
                    'KPJaya works out each pay from approved records.'),
            done: r !== null,
            chip: r ? 'Prepared' : 'Not prepared',
            tone: r ? 'green' : 'grey',
        },
        {
            title: 'Check each person',
            note: !r
                ? 'After the run is prepared.'
                : (notes.value[0] ??
                      (people
                          ? 'Nothing to look at.'
                          : 'Nobody is in this run yet.')) +
                  (notes.value.length > 1
                      ? ` (and ${notes.value.length - 1} more)`
                      : ''),
            done: approved.value || (people > 0 && notes.value.length === 0),
            chip: !r
                ? 'Later'
                : approved.value
                  ? 'Checked'
                  : errorCount.value
                    ? `${errorCount.value} to fix`
                    : notes.value.length
                      ? `${notes.value.length} to look at`
                      : people
                        ? 'No warnings'
                        : 'Nobody yet',
            tone: !r
                ? 'grey'
                : approved.value
                  ? 'green'
                  : errorCount.value
                    ? 'red'
                    : notes.value.length
                      ? 'amber'
                      : people
                        ? 'green'
                        : 'grey',
        },
        {
            title: 'Approve',
            note: r?.approvedBy
                ? `Approved by ${r.approvedBy}`
                : status.value === 'sent' && r?.steps.approve.refusal
                  ? r.steps.approve.refusal
                  : status.value === 'draft' && r?.draftRefusal
                    ? r.draftRefusal
                    : r?.sentBy
                      ? `Sent by ${r.sentBy}`
                      : 'The HR Manager or the Director approves.',
            done: approved.value,
            chip: approved.value
                ? 'Approved'
                : status.value === 'sent'
                  ? 'Waiting for approval'
                  : 'Not approved',
            tone: approved.value
                ? 'green'
                : status.value === 'sent'
                  ? 'amber'
                  : 'grey',
        },
        {
            title: 'Lock, payslips and files',
            note:
                locked.value && r?.lockedAt
                    ? `Locked ${on(r.lockedAt)} · payslips are ready`
                    : status.value === 'approved' && r?.steps.lock.refusal
                      ? r.steps.lock.refusal
                      : 'Then the bank file and the EPF, SOCSO, EIS and MTD totals.',
            done: locked.value,
            chip: locked.value
                ? 'Locked'
                : status.value === 'approved'
                  ? 'Ready to lock'
                  : 'Later',
            tone: locked.value
                ? 'green'
                : status.value === 'approved'
                  ? 'amber'
                  : 'grey',
        },
    ];
});
const canApprove = computed(
    () =>
        run.value &&
        !run.value.steps.approve.refusal &&
        (status.value === 'sent' ||
            (status.value === 'draft' && !run.value.sendRefusal)),
);
const canSend = computed(
    () =>
        run.value &&
        status.value === 'draft' &&
        !canApprove.value &&
        !run.value.sendRefusal &&
        !run.value.draftRefusal,
);
const ARROW =
    'inline-flex min-h-11 items-center gap-1 px-3 text-[13px] font-semibold hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
</script>

<template>
    <section
        aria-labelledby="close-title"
        :class="HR_CARD"
        class="flex flex-col p-[18px]"
        data-test="close-month"
    >
        <div class="flex flex-wrap items-start justify-between gap-3 pb-3">
            <div class="min-w-0">
                <h2 id="close-title" :class="HR_H2">
                    Close {{ close.monthLabel }}
                </h2>
                <p class="text-[13px] text-muted-foreground">
                    {{
                        dots(
                            close.groupName || 'No pay group yet',
                            run &&
                                `${run.people.length} ${run.people.length === 1 ? 'person' : 'people'}`,
                            'five steps',
                        )
                    }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div
                    v-if="groups.length > 1"
                    class="flex flex-wrap gap-1"
                    role="group"
                    aria-label="Pay group"
                >
                    <button
                        v-for="g in groups"
                        :key="g.value"
                        type="button"
                        class="min-h-11 cursor-pointer rounded-full px-3.5 text-[13px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        :class="
                            g.value === close.group
                                ? 'bg-foreground text-background'
                                : 'bg-muted text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="g.value === close.group"
                        @click="emit('month', close.month, g.value)"
                    >
                        {{ g.label }}
                    </button>
                </div>
                <div
                    class="flex overflow-hidden rounded-full border border-border bg-card"
                >
                    <button
                        type="button"
                        class="cursor-pointer"
                        :class="ARROW"
                        data-test="close-previous"
                        @click="emit('month', close.previous.month)"
                    >
                        <ChevronLeft class="size-4" aria-hidden="true" />{{
                            close.previous.label
                        }}
                    </button>
                    <button
                        v-if="close.next"
                        type="button"
                        class="cursor-pointer border-l border-border"
                        :class="ARROW"
                        :aria-label="close.next.label"
                        :title="close.next.label"
                        data-test="close-next"
                        @click="emit('month', close.next.month)"
                    >
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </div>
        <ol>
            <li
                v-for="(row, i) in rows"
                :key="row.title"
                class="flex flex-wrap items-center gap-3 border-t border-border/60 py-3"
                :data-test="`close-step-${i + 1}`"
            >
                <span
                    aria-hidden="true"
                    class="grid size-8 shrink-0 place-items-center rounded-full text-[13.5px] font-bold"
                    :class="
                        row.done ? 'bg-success-wash text-success' : 'bg-muted'
                    "
                    ><Check v-if="row.done" class="size-4" /><template v-else>{{
                        i + 1
                    }}</template></span
                >
                <div class="min-w-0 flex-1 basis-52">
                    <h3 class="text-[14.5px] font-semibold">{{ row.title }}</h3>
                    <p
                        class="text-[12.5px] text-muted-foreground"
                        :title="i === 2 ? notes.join('\n') : undefined"
                    >
                        {{ row.note }}
                    </p>
                    <p
                        v-if="i === 1 && problem"
                        class="text-[12.5px] text-destructive"
                        role="alert"
                    >
                        {{ problem }}
                    </p>
                </div>
                <div
                    class="flex flex-wrap items-center justify-end gap-2 max-sm:pl-11"
                >
                    <span :class="HR_CHIP[row.tone]">{{ row.chip }}</span>
                    <template v-if="i === 0 && !locked">
                        <Button
                            v-if="close.waiting.requests"
                            variant="outline"
                            :class="HR_ROW"
                            as-child
                            ><Link href="/approvals">Approvals</Link></Button
                        >
                        <Button
                            v-if="close.waiting.profiles"
                            variant="outline"
                            :class="HR_ROW"
                            as-child
                            ><Link href="/hr/payroll?tab=profiles"
                                >Profiles</Link
                            ></Button
                        >
                        <Button
                            v-if="close.waiting.tables"
                            variant="outline"
                            :class="HR_ROW"
                            as-child
                            ><Link href="/hr/payroll?tab=tables"
                                >Tables</Link
                            ></Button
                        >
                    </template>
                    <template v-else-if="i === 1">
                        <Button
                            v-if="!run"
                            :class="HR_ROW"
                            :disabled="
                                busy ||
                                !ready ||
                                !close.group ||
                                !!prepareRefusal
                            "
                            data-test="close-prepare"
                            @click="emit('prepare')"
                            >{{ busy ? 'Preparing…' : 'Prepare run' }}</Button
                        >
                        <Button
                            v-else-if="status === 'draft' && !run.draftRefusal"
                            variant="outline"
                            :class="HR_ROW"
                            :disabled="busy"
                            data-test="close-again"
                            @click="emit('again')"
                            >Prepare again</Button
                        >
                    </template>
                    <Button
                        v-else-if="i === 2 && run"
                        variant="outline"
                        :class="HR_ROW"
                        as-child
                        ><Link
                            :href="`/hr/payroll/runs/${run.id}`"
                            data-test="close-people"
                            >Open people ({{ run.people.length }})</Link
                        ></Button
                    >
                    <template v-else-if="i === 3">
                        <Button
                            v-if="canApprove"
                            :class="HR_ROW"
                            class="border-success bg-success text-white hover:bg-success/90"
                            :disabled="busy"
                            data-test="close-approve"
                            @click="emit('ask', 'approve')"
                            >Approve</Button
                        >
                        <Button
                            v-else-if="canSend"
                            :class="HR_ROW"
                            :disabled="busy"
                            data-test="close-send"
                            @click="emit('ask', 'send')"
                            >Send for approval</Button
                        >
                    </template>
                    <template v-else-if="i === 4 && run">
                        <Button
                            v-if="
                                status === 'approved' && !run.steps.lock.refusal
                            "
                            :class="HR_ROW"
                            :disabled="busy"
                            data-test="close-lock"
                            @click="emit('ask', 'lock')"
                            >Lock run</Button
                        >
                        <Button
                            v-else-if="locked"
                            variant="outline"
                            :class="HR_ROW"
                            as-child
                            ><Link :href="`/hr/payroll/runs/${run.id}#files`"
                                >Open files</Link
                            ></Button
                        >
                    </template>
                </div>
            </li>
        </ol>
        <p
            v-if="run?.lateCount"
            class="border-t border-border/60 pt-3 text-[13px]"
            data-test="close-late"
        >
            {{ run.lateCount }}
            {{ run.lateCount === 1 ? 'change' : 'changes' }} after the lock.
            <Link
                :href="`/hr/payroll/runs/${run.id}`"
                class="font-semibold text-primary hover:underline"
                >See them on the run</Link
            >
        </p>
    </section>
</template>
