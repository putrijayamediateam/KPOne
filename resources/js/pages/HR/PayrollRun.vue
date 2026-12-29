<script setup lang="ts">
// HR-7b one payroll run (HR-PLAN 16.4, 16.5 and 16.9, with Daniel's early look). Draft: prepare again, MTD, manual
// lines and Send. The HR Manager approves it in one press, or
// sends it to the Director. Approved: it is locked. Errors
// stop sending; warnings never do. KPJaya pays nothing and files nothing.
import { Head, Link } from '@inertiajs/vue3';
import { ChevronDown, Plus, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import AccountantNote from '@/components/hr/payroll/AccountantNote.vue';
import ExportsTab from '@/components/hr/payroll/ExportsTab.vue';
import NetPayLine from '@/components/hr/payroll/NetPayLine.vue';
import RmInput from '@/components/hr/payroll/RmInput.vue';
import { on, runTone, runWords } from '@/components/hr/payroll/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { usePayrollRunPage } from '@/composables/hr/usePayrollRunPage';
import type { PayrollRunPageProps } from '@/composables/hr/usePayrollRunPage';
import { dots, HR_CARD, HR_CHIP, HR_H2, HR_NOTE } from '@/lib/hr-ui';
import { myr } from '@/types/billing';

const props = defineProps<PayrollRunPageProps>();
const {
    errors,
    failure,
    busy,
    post,
    sections,
    shownLines,
    mtdNote,
    panel,
    openPerson,
    current: liveCurrent,
    saveMtd,
    manual,
    addManual,
    manualLines,
    removeManual,
    asking,
    returnReason,
    addLate,
    removeLate,
    lateOnlyOvertime,
    startAdjustment,
    confirm,
    dialog,
} = usePayrollRunPage(props);

// Lines panel (owner picked B, 9 Dec): the MTD change and the manual line form stay folded until asked for, and
// open by themselves when the server sends an error for one of their fields.
const mtdOpen = ref(false);
const addOpen = ref(false);
watch(
    () => panel.person,
    () => {
        mtdOpen.value = false;
        addOpen.value = false;
    },
);
watch(errors, (e) => {
    if (e.mtd) {
        mtdOpen.value = true;
    }

    if (e.item_type_id || e.amount || e.reason_code || e.worker_id) {
        addOpen.value = true;
    }
});
const linePill = (active: boolean) =>
    active
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';

// Layout only: these read what the page already has; no figure is worked out here.
const anyCheck = computed(() =>
    props.run.people.some((p) => p.errors.length || p.warnings.length),
);
const warningCount = computed(() =>
    props.run.people.reduce((n, p) => n + p.warnings.length, 0),
);
const progress = computed(() => [
    {
        label: 'Prepared',
        done: true,
        note: `By ${props.run.preparedBy}`,
    },
    {
        label: 'Sent for approval',
        done: props.run.status !== 'draft',
        note: props.run.sentBy ? `By ${props.run.sentBy}` : 'Not sent yet',
    },
    {
        label: 'Approved',
        done: props.run.status === 'approved' || props.run.status === 'locked',
        note: props.run.approvedBy
            ? `By ${props.run.approvedBy}`
            : 'The HR Manager or the Director',
    },
    {
        label: 'Locked',
        done: props.run.status === 'locked',
        note: props.run.lockedAt ? on(props.run.lockedAt) : 'Not locked yet',
    },
]);
// Net pay leads; these are the tiles under it. Total cost is the server's figure.
const strip = computed(() => [
    { label: 'People', value: String(props.run.people.length) },
    { label: 'Earnings', value: myr(props.run.total.earnings) },
    { label: 'Deductions', value: myr(props.run.total.deduction) },
    { label: 'Total cost', value: myr(props.run.totalCostSen) },
]);
const runTitle = computed(
    () =>
        `${props.run.group} · ${props.run.month}${props.run.kind === 'adjustment' ? ' · adjustment' : ''}`,
);
// One short chip per person in the table, so it fits at 1366 px; the full list is in its tooltip, the lines and the cards.
const checkChip = (p: { errors: string[]; warnings: string[] }) => {
    const all = [...p.errors, ...p.warnings];

    return {
        label: `${all.length} to check`,
        tone: p.errors.length ? HR_CHIP.red : HR_CHIP.amber,
        title: all.join('\n'),
    };
};
// Owner, 9 Dec 2026: the name reads first and the working ("10.00% of RM 3,100.00") sits small underneath.
const lineParts = (text: string) => {
    const at = text.indexOf(' · ');

    return at < 0
        ? { name: text, detail: '' }
        : {
              name: text.slice(0, at),
              detail: text.slice(at + 3).replace(' (to the nearest sen)', ''),
          };
};
const SHEET_CARD = 'flex flex-col gap-1 rounded-[14px] bg-muted/50 px-4 py-3';
// Owner, 9 Dec 2026: a row opens from anywhere in it (as useRowLink does); this one opens the person's lines.
// The pop-up keeps showing the last person while it closes, so no empty band flashes.
const lastShown = ref<typeof liveCurrent.value>(null);
watch(liveCurrent, (v) => v && (lastShown.value = v), { immediate: true });
const current = computed(() => liveCurrent.value ?? lastShown.value);
const openFromRow = (
    event: MouseEvent,
    p: Parameters<typeof openPerson>[0],
) => {
    if (
        (event.target as HTMLElement | null)?.closest(
            'a, button, input, select, textarea, label, summary, [role="button"]',
        ) ||
        window.getSelection?.()?.toString()
    ) {
        return;
    }

    openPerson(p);
};
// The pop-up itself takes the focus, so a folded section does not open with a ring around it.
const focusPopup = (event: Event) => {
    event.preventDefault();
    (event.currentTarget as HTMLElement | null)?.focus();
};
// The HR Manager may approve a draft straight away; it is sent and approved in one press.
const canApprove = computed(
    () =>
        !props.run.steps.approve.refusal &&
        (props.run.status === 'sent' ||
            (props.run.status === 'draft' && !props.run.sendRefusal)),
);
const TILE = 'min-w-0 rounded-[12px] bg-muted/60 px-3.5 py-2.5';
const ROW =
    'flex min-h-10 items-center justify-between gap-3 border-t border-border/60 text-[13.5px]';
</script>

<template>
    <Head title="Payroll run" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 px-4 py-5 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-payroll-run"
    >
        <header class="flex min-w-0 flex-col gap-2">
            <BackLink href="/hr/payroll?tab=runs" label="Payroll" />
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1
                        class="text-[26px] leading-tight font-bold tracking-[-0.02em]"
                    >
                        {{ runTitle }}
                    </h1>
                    <p class="text-[13px] text-muted-foreground">
                        {{
                            dots(
                                'Payroll run',
                                run.payDay !== null && `pay day ${run.payDay}`,
                                'KPJaya makes no payment and files nothing.',
                            )
                        }}
                    </p>
                </div>
                <div
                    v-if="run.status !== 'locked'"
                    class="flex flex-wrap items-center gap-2"
                    data-test="run-steps"
                >
                    <template v-if="run.status === 'draft'">
                        <Button
                            variant="outline"
                            class="max-lg:min-h-11"
                            :disabled="busy || !!run.draftRefusal"
                            data-test="run-again"
                            @click="post('again', {})"
                            >Prepare again</Button
                        >
                        <Button
                            :variant="canApprove ? 'outline' : 'default'"
                            class="max-lg:min-h-11"
                            :disabled="
                                busy || !!run.sendRefusal || !!run.draftRefusal
                            "
                            :aria-describedby="
                                run.sendRefusal ? 'send-refusal' : undefined
                            "
                            data-test="run-send"
                            @click="asking = 'send'"
                            >Send for approval</Button
                        >
                    </template>
                    <Button
                        v-if="
                            run.status !== 'draft' && !run.steps.return.refusal
                        "
                        variant="outline"
                        class="max-lg:min-h-11"
                        data-test="run-return"
                        @click="
                            returnReason = '';
                            asking = 'return';
                        "
                        >Return to draft</Button
                    >
                    <Button
                        v-if="canApprove"
                        class="border-success bg-success text-white hover:bg-success/90 max-lg:min-h-11"
                        :disabled="busy"
                        data-test="run-approve"
                        @click="asking = 'approve'"
                        >Approve</Button
                    >
                    <Button
                        v-if="
                            run.status === 'approved' && !run.steps.lock.refusal
                        "
                        class="max-lg:min-h-11"
                        :disabled="busy"
                        data-test="run-lock"
                        @click="asking = 'lock'"
                        >Lock run</Button
                    >
                </div>
            </div>
        </header>

        <ErrorState v-if="failure && !asking" :message="failure" />

        <p
            v-if="run.draftRefusal"
            id="draft-refusal"
            :class="HR_NOTE"
            data-test="run-draft-refusal"
        >
            {{ run.draftRefusal }}
        </p>
        <p
            v-else-if="run.status === 'draft' && run.sendRefusal"
            id="send-refusal"
            class="text-[13px] text-destructive"
        >
            {{ run.sendRefusal }}
        </p>
        <p
            v-if="run.status === 'sent' && run.steps.approve.refusal"
            :class="HR_NOTE"
        >
            {{ run.steps.approve.refusal }}
        </p>
        <p
            v-if="run.status === 'approved' && run.steps.lock.refusal"
            :class="HR_NOTE"
        >
            {{ run.steps.lock.refusal }}
        </p>

        <div
            class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_17rem]"
            data-test="run-layout"
        >
            <!-- Right: the figures that are not in the table, and the checks. -->
            <aside
                class="flex flex-col gap-4 max-xl:order-last xl:col-start-2 xl:row-start-1"
                data-test="run-side"
            >
                <section
                    :class="HR_CARD"
                    class="p-[18px]"
                    aria-labelledby="run-employer-heading"
                >
                    <h2 id="run-employer-heading" :class="HR_H2" class="pb-2.5">
                        Employer pays
                    </h2>
                    <p
                        v-if="!run.employerPays.length"
                        class="pb-2 text-[13px] text-muted-foreground"
                    >
                        No employer contributions in this run.
                    </p>
                    <ul v-else data-test="run-employer">
                        <li
                            v-for="row in run.employerPays"
                            :key="row.scheme"
                            :class="ROW"
                        >
                            <span>{{ row.label }}</span>
                            <span class="whitespace-nowrap tabular-nums">{{
                                myr(row.amountSen)
                            }}</span>
                        </li>
                    </ul>
                    <div
                        :class="ROW"
                        class="font-semibold"
                        data-test="run-total-cost"
                    >
                        <span
                            title="Gross pay plus employer contributions. Refunds are not part of it."
                            >Total cost</span
                        >
                        <span class="whitespace-nowrap tabular-nums">{{
                            myr(run.totalCostSen)
                        }}</span>
                    </div>
                </section>
                <section
                    :class="HR_CARD"
                    class="p-[18px]"
                    aria-labelledby="run-checks-heading"
                >
                    <h2 id="run-checks-heading" :class="HR_H2" class="pb-2.5">
                        Checks
                    </h2>
                    <ul>
                        <li
                            :class="[
                                ROW,
                                run.errorCount &&
                                    'font-semibold text-destructive',
                            ]"
                        >
                            {{
                                run.errorCount === 1
                                    ? '1 error stops sending'
                                    : run.errorCount
                                      ? `${run.errorCount} errors stop sending`
                                      : 'No errors'
                            }}
                        </li>
                        <li :class="ROW">
                            {{
                                warningCount === 1
                                    ? '1 warning'
                                    : warningCount
                                      ? `${warningCount} warnings`
                                      : 'No warnings'
                            }}
                        </li>
                    </ul>
                </section>
            </aside>

            <div
                class="flex min-w-0 flex-col gap-4 xl:col-start-1 xl:row-start-1"
            >
                <section
                    :class="HR_CARD"
                    class="flex flex-col gap-3 p-[18px]"
                    aria-labelledby="run-net-heading"
                    data-test="run-hero"
                >
                    <div class="flex items-center gap-2">
                        <h2 id="run-net-heading" :class="HR_H2">Net pay</h2>
                        <span :class="HR_CHIP[runTone[run.status]]">{{
                            runWords[run.status]
                        }}</span>
                    </div>
                    <p
                        class="rounded-[14px] bg-[linear-gradient(150deg,#0a5fd6,#1a6fe6)] px-[18px] py-3.5 text-[29px] leading-tight font-bold tracking-tight text-white tabular-nums"
                    >
                        {{ myr(run.total.net) }}
                    </p>
                    <dl
                        class="grid grid-cols-2 gap-2.5 lg:grid-cols-4"
                        aria-label="Run totals"
                        data-test="run-strip"
                    >
                        <div
                            v-for="tile in strip"
                            :key="tile.label"
                            :class="TILE"
                        >
                            <dt class="text-[12.5px] text-muted-foreground">
                                {{ tile.label }}
                            </dt>
                            <dd
                                class="text-[15px] font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ tile.value }}
                            </dd>
                        </div>
                    </dl>
                    <!-- Where the run is: read only, it follows the run's status. -->
                    <ol
                        class="grid grid-cols-2 gap-2.5 lg:grid-cols-4"
                        aria-label="Run steps"
                        data-test="run-progress"
                    >
                        <li
                            v-for="(step, i) in progress"
                            :key="step.label"
                            class="flex min-w-0 flex-col items-center justify-center rounded-[14px] border px-2 py-2.5 text-center"
                            :class="
                                step.done
                                    ? 'border-primary bg-primary/[0.09]'
                                    : 'border-border'
                            "
                        >
                            <span class="text-[14px] font-semibold"
                                ><template v-if="step.done"
                                    ><span aria-hidden="true">✓ </span
                                    ><span class="sr-only"
                                        >Done:
                                    </span></template
                                ><template v-else>{{ i + 1 }}. </template
                                >{{ step.label }}</span
                            >
                            <span class="text-[12.5px] text-muted-foreground">{{
                                step.note
                            }}</span>
                        </li>
                    </ol>
                    <p
                        v-if="
                            run.status === 'draft' &&
                            run.people.some((p) => p.warnings.length)
                        "
                        :class="HR_NOTE"
                    >
                        Warnings don't stop you sending.
                    </p>
                </section>

                <div v-if="run.files" id="files" class="scroll-mt-20">
                    <ExportsTab :runs="[run.files]" single />
                </div>

                <p
                    v-if="run.lateHoursUnknown > 0"
                    class="text-sm text-muted-foreground"
                    data-test="run-late-hours-unknown"
                >
                    Hours changed after this lock can't be checked for
                    {{
                        run.lateHoursUnknown === 1
                            ? '1 person paid by the hour'
                            : `${run.lateHoursUnknown} people paid by the hour`
                    }}: add any correction as a manual line on an adjustment
                    run.
                </p>

                <section
                    v-if="run.late.length"
                    :class="HR_CARD"
                    class="grid gap-3 p-[18px]"
                    aria-labelledby="run-late-heading"
                    data-test="run-late"
                >
                    <div class="grid gap-1">
                        <span
                            class="inline-flex w-fit items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                        >
                            <span
                                class="size-2 rounded-full bg-muted-foreground"
                                aria-hidden="true"
                            /><template v-if="lateOnlyOvertime"
                                >Late overtime</template
                            ><template v-else>Late changes</template>
                        </span>
                        <h2 id="run-late-heading" class="font-semibold">
                            <template v-if="lateOnlyOvertime"
                                >Approved after this run was locked</template
                            ><template v-else
                                >Changed after this run was locked</template
                            >
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="lateOnlyOvertime">{{
                                run.kind === 'regular'
                                    ? 'This overtime is in this month but was approved after the lock, so this run does not pay it. Pay is worked out on an adjustment run.'
                                    : 'Overtime approved after the locked run. Nothing is added unless you add it here.'
                            }}</template
                            ><template v-else>{{
                                run.kind === 'regular'
                                    ? 'These changes are in this month but came after the lock, so this run does not include them. They are worked out on an adjustment run.'
                                    : 'Changes made after the locked run. Nothing is added or taken unless you add it here.'
                            }}</template>
                        </p>
                    </div>

                    <div
                        v-if="run.lateAdjustment"
                        class="flex flex-wrap items-center gap-2"
                        data-test="run-late-next"
                    >
                        <template v-if="run.lateAdjustment.id === null">
                            <p class="text-sm">
                                Start an adjustment run to add these.
                            </p>
                            <Button
                                variant="outline"
                                class="min-h-11 lg:min-h-9"
                                :disabled="busy"
                                data-test="run-late-start"
                                @click="startAdjustment"
                            >
                                Start adjustment run
                            </Button>
                        </template>
                        <template v-else-if="run.lateAdjustment.draft">
                            <p class="text-sm">
                                An adjustment run for this month is open: add
                                these there.
                            </p>
                            <Button
                                variant="outline"
                                class="min-h-11 lg:min-h-9"
                                as-child
                            >
                                <Link
                                    :href="`/hr/payroll/runs/${run.lateAdjustment.id}`"
                                    data-test="run-late-open"
                                    >Open adjustment run</Link
                                >
                            </Button>
                        </template>
                        <p v-else class="text-sm text-muted-foreground">
                            An adjustment run for this month is waiting for
                            approval. Once it is locked, start another to add
                            these.
                        </p>
                    </div>

                    <!-- 1024 px and wider: a table. -->
                    <div class="hidden overflow-x-auto lg:block">
                        <table
                            class="w-full text-sm"
                            data-test="run-late-table"
                        >
                            <thead class="text-left text-muted-foreground">
                                <tr>
                                    <th
                                        scope="col"
                                        class="py-2 pr-3 font-medium"
                                    >
                                        Person
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-3 font-medium"
                                    >
                                        What changed
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-3 font-medium"
                                    >
                                        For
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-3 font-medium"
                                    >
                                        Change
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-3 font-medium"
                                    >
                                        Decided on
                                    </th>
                                    <th scope="col" class="py-2 font-medium">
                                        <span class="sr-only"
                                            >Status or action</span
                                        >
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in run.late"
                                    :key="`${item.kind}:${item.id}`"
                                    class="border-t align-middle"
                                    data-test="run-late-item"
                                >
                                    <td
                                        class="py-2 pr-3 font-medium break-words"
                                    >
                                        {{ item.name }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
                                            data-test="run-late-kind"
                                            ><span
                                                class="size-2 rounded-full bg-muted-foreground"
                                                aria-hidden="true"
                                            />{{ item.kindLabel }}</span
                                        >
                                    </td>
                                    <td class="py-2 pr-3 whitespace-nowrap">
                                        {{ item.date }}
                                    </td>
                                    <td
                                        class="py-2 pr-3"
                                        data-test="run-late-change"
                                    >
                                        {{ item.change }}
                                    </td>
                                    <td class="py-2 pr-3 whitespace-nowrap">
                                        {{
                                            item.approvedAt
                                                ? on(item.approvedAt)
                                                : '—'
                                        }}
                                    </td>
                                    <td class="py-2">
                                        <div
                                            class="flex flex-wrap items-center justify-end gap-2"
                                        >
                                            <template
                                                v-if="
                                                    run.kind === 'adjustment' &&
                                                    run.canEdit &&
                                                    item.state === 'waiting'
                                                "
                                            >
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    :disabled="busy"
                                                    data-test="run-late-add"
                                                    @click="addLate(item)"
                                                >
                                                    Add to this adjustment<span
                                                        class="sr-only"
                                                    >
                                                        : {{ item.name }},
                                                        {{ item.kindLabel }},
                                                        {{ item.date }}</span
                                                    >
                                                </Button>
                                            </template>
                                            <template
                                                v-else-if="
                                                    item.state === 'here'
                                                "
                                            >
                                                <span
                                                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                                                    data-test="run-late-added"
                                                    ><span
                                                        class="size-2 rounded-full bg-success"
                                                        aria-hidden="true"
                                                    />Added to this
                                                    adjustment</span
                                                >
                                                <Button
                                                    v-if="run.canEdit"
                                                    variant="ghost"
                                                    size="sm"
                                                    :disabled="busy"
                                                    data-test="run-late-remove"
                                                    @click="removeLate(item)"
                                                >
                                                    Take off<span
                                                        class="sr-only"
                                                    >
                                                        : {{ item.name }},
                                                        {{ item.kindLabel }},
                                                        {{ item.date }}</span
                                                    >
                                                </Button>
                                            </template>
                                            <span
                                                v-else-if="
                                                    item.state === 'elsewhere'
                                                "
                                                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                                                data-test="run-late-elsewhere"
                                                ><span
                                                    class="size-2 rounded-full bg-muted-foreground"
                                                    aria-hidden="true"
                                                />On an adjustment run</span
                                            >
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Below 1024 px: one card per item. -->
                    <ul class="grid gap-2 lg:hidden">
                        <li
                            v-for="item in run.late"
                            :key="`${item.kind}:${item.id}`"
                            class="grid gap-2 rounded-lg border p-3"
                            data-test="run-late-card"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium break-words">{{
                                    item.name
                                }}</span>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                                    ><span
                                        class="size-2 rounded-full bg-muted-foreground"
                                        aria-hidden="true"
                                    />{{ item.kindLabel }}</span
                                >
                            </div>
                            <span class="text-sm">{{ item.change }}</span>
                            <span class="text-sm text-muted-foreground"
                                >For {{ item.date
                                }}<template v-if="item.approvedAt">
                                    · decided on
                                    {{ on(item.approvedAt) }}</template
                                ></span
                            >
                            <Button
                                v-if="
                                    run.kind === 'adjustment' &&
                                    run.canEdit &&
                                    item.state === 'waiting'
                                "
                                variant="outline"
                                class="min-h-11"
                                :disabled="busy"
                                @click="addLate(item)"
                            >
                                Add to this adjustment<span class="sr-only">
                                    : {{ item.name }}, {{ item.kindLabel }},
                                    {{ item.date }}</span
                                >
                            </Button>
                            <div
                                v-else-if="item.state === 'here'"
                                class="flex flex-wrap items-center gap-2"
                            >
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                                    ><span
                                        class="size-2 rounded-full bg-success"
                                        aria-hidden="true"
                                    />Added to this adjustment</span
                                >
                                <Button
                                    v-if="run.canEdit"
                                    variant="ghost"
                                    class="min-h-11"
                                    :disabled="busy"
                                    @click="removeLate(item)"
                                >
                                    Take off<span class="sr-only">
                                        : {{ item.name }}, {{ item.kindLabel }},
                                        {{ item.date }}</span
                                    >
                                </Button>
                            </div>
                            <span
                                v-else-if="item.state === 'elsewhere'"
                                class="inline-flex w-fit items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                                data-test="run-late-elsewhere"
                                ><span
                                    class="size-2 rounded-full bg-muted-foreground"
                                    aria-hidden="true"
                                />On an adjustment run</span
                            >
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <EmptyState
            v-if="!run.people.length"
            title="Nobody is in this run."
            :description="
                run.kind === 'adjustment'
                    ? 'Add a difference line for someone in the locked run.'
                    : 'Only staff with a confirmed pay profile in this pay group are in a run.'
            "
        />

        <section
            v-if="run.people.length"
            :class="HR_CARD"
            class="p-[18px]"
            aria-labelledby="run-people-heading"
        >
            <h2 id="run-people-heading" :class="HR_H2">People</h2>
            <p class="pb-2 text-[13px] text-muted-foreground">
                Click a person to see the lines.
            </p>
            <!-- 1024 px and wider: a table with a sticky person column (Daniel). -->
            <div class="hidden overflow-x-auto lg:block" data-test="run-table">
                <table class="w-full text-[13.5px]">
                    <thead class="text-left text-muted-foreground">
                        <tr>
                            <th
                                scope="col"
                                class="sticky left-0 z-10 bg-card py-2 pr-2 pl-3 align-top font-semibold"
                            >
                                Person
                            </th>
                            <th
                                scope="col"
                                class="px-2 py-2 align-top font-semibold"
                            >
                                Earnings
                            </th>
                            <th
                                scope="col"
                                class="px-2 py-2 align-top font-semibold"
                            >
                                Deductions
                            </th>
                            <th
                                scope="col"
                                class="px-2 py-2 align-top font-semibold"
                            >
                                Refunds
                            </th>
                            <th
                                scope="col"
                                class="px-2 py-2 align-top font-semibold"
                            >
                                Employee contributions
                            </th>
                            <th
                                scope="col"
                                class="px-2 py-2 align-top font-semibold"
                            >
                                MTD
                            </th>
                            <th
                                scope="col"
                                class="px-2 py-2 align-top font-semibold"
                            >
                                Net
                            </th>
                            <th
                                v-if="anyCheck"
                                scope="col"
                                class="px-2 py-2 align-top font-semibold"
                            >
                                To check
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="p in run.people"
                            :key="p.id"
                            class="group cursor-pointer border-t tabular-nums hover:bg-muted/40"
                            data-test="run-person"
                            @click="openFromRow($event, p)"
                        >
                            <th
                                scope="row"
                                class="sticky left-0 bg-card py-2.5 pr-2 pl-3 text-left font-normal group-hover:bg-linear-to-r group-hover:from-muted/40 group-hover:to-muted/40"
                            >
                                <!-- Owner, 9 Dec 2026: the whole row opens the person; the name stays a button only for the keyboard. -->
                                <button
                                    type="button"
                                    class="cursor-pointer rounded-sm text-left font-semibold text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :aria-label="`Lines for ${p.name}`"
                                    @click="openPerson(p)"
                                >
                                    {{ p.name }}
                                </button>
                                <span
                                    v-if="p.role"
                                    class="block text-xs font-normal text-muted-foreground"
                                    >{{ p.role }}</span
                                >
                            </th>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(p.totals.earnings) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(p.totals.deduction) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(p.totals.refund) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(p.totals.employee) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(p.totals.mtd) }}
                            </td>
                            <td
                                class="px-2 py-2.5 font-semibold whitespace-nowrap"
                            >
                                {{ myr(p.totals.net) }}
                            </td>
                            <td v-if="anyCheck" class="px-2 py-2.5">
                                <span
                                    v-if="p.errors.length || p.warnings.length"
                                    :class="checkChip(p).tone"
                                    :title="checkChip(p).title"
                                    >{{ checkChip(p).label }}</span
                                >
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t font-semibold tabular-nums">
                            <th
                                scope="row"
                                class="sticky left-0 bg-card py-2.5 pr-2 pl-3 text-left"
                            >
                                Total
                            </th>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(run.total.earnings) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(run.total.deduction) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(run.total.refund) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(run.total.employee) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(run.total.mtd) }}
                            </td>
                            <td class="px-2 py-2.5 whitespace-nowrap">
                                {{ myr(run.total.net) }}
                            </td>
                            <td v-if="anyCheck" class="px-2 py-2.5"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Below 1024 px: one card per person. -->
            <ul class="flex flex-col gap-3 lg:hidden">
                <li
                    v-for="p in run.people"
                    :key="p.id"
                    class="flex cursor-pointer flex-col gap-2 rounded-[14px] border border-border/70 p-3.5"
                    data-test="run-person-card"
                    @click="openFromRow($event, p)"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="font-semibold break-words">
                                <button
                                    type="button"
                                    class="cursor-pointer rounded-sm text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :aria-label="`Lines for ${p.name}`"
                                    @click="openPerson(p)"
                                >
                                    {{ p.name }}
                                </button>
                            </h3>
                            <span
                                v-if="p.role"
                                class="block text-xs text-muted-foreground"
                                >{{ p.role }}</span
                            >
                        </div>
                        <span
                            class="font-semibold whitespace-nowrap tabular-nums"
                            >Net {{ myr(p.totals.net) }}</span
                        >
                    </div>
                    <dl
                        class="flex flex-col text-sm tabular-nums"
                        data-test="run-person-lines"
                    >
                        <div
                            v-for="line in [
                                ['Earnings', p.totals.earnings],
                                ['Deductions', p.totals.deduction],
                                ['Refunds', p.totals.refund],
                                ['Employee contributions', p.totals.employee],
                                ['MTD', p.totals.mtd],
                            ]"
                            :key="String(line[0])"
                            class="flex items-baseline justify-between gap-3 border-b border-foreground/5 py-1 last:border-0"
                        >
                            <dt class="text-muted-foreground">
                                {{ line[0] }}
                            </dt>
                            <dd class="text-right whitespace-nowrap">
                                {{ myr(line[1] as number) }}
                            </dd>
                        </div>
                    </dl>
                    <div
                        v-if="p.errors.length || p.warnings.length"
                        class="flex flex-wrap gap-1"
                    >
                        <span
                            v-for="e in p.errors"
                            :key="e"
                            :class="HR_CHIP.red"
                            class="!whitespace-normal"
                            >{{ e }}</span
                        >
                        <span
                            v-for="w in p.warnings"
                            :key="w"
                            :class="HR_CHIP.amber"
                            class="!whitespace-normal"
                            >{{ w }}</span
                        >
                    </div>
                </li>
                <li
                    class="flex justify-between rounded-[14px] bg-muted/60 px-3.5 py-3 font-semibold tabular-nums"
                >
                    <span>Total net</span><span>{{ myr(run.total.net) }}</span>
                </li>
            </ul>
        </section>

        <div class="px-1"><AccountantNote /></div>

        <HrFormDialog
            :open="panel.person !== null"
            title="Pay lines"
            :hero="{
                label: current?.name ?? '',
                value: myr(current?.totals.net ?? 0),
                detail: dots(current?.role, 'net pay', run.month),
            }"
            width="sm:max-w-[560px]"
            data-test="run-lines"
            class="outline-none"
            @open-auto-focus="focusPopup"
            @update:open="(v: boolean) => !v && (panel.person = null)"
        >
            <div v-if="current" class="flex flex-col gap-3">
                <ErrorState v-if="failure" :message="failure" />
                <template v-for="s in sections" :key="s.key">
                    <component
                        :is="s.key === 'employer' ? 'details' : 'section'"
                        v-if="shownLines(current.lines, s.key).length"
                        :class="[SHEET_CARD, 'group']"
                    >
                        <component
                            :is="s.key === 'employer' ? 'summary' : 'div'"
                            class="flex items-center justify-between gap-3 text-sm font-semibold"
                            :class="
                                s.key === 'employer' &&
                                'min-h-8 cursor-pointer list-none text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden'
                            "
                        >
                            <h4 class="flex items-center gap-1">
                                {{ s.label }}
                                <ChevronDown
                                    v-if="s.key === 'employer'"
                                    class="size-4 transition-transform group-open:rotate-180"
                                    aria-hidden="true"
                                />
                            </h4>
                            <span class="whitespace-nowrap tabular-nums">{{
                                myr(current.totals[s.key])
                            }}</span>
                        </component>
                        <ul class="flex flex-col text-sm">
                            <li
                                v-for="(l, i) in shownLines(
                                    current.lines,
                                    s.key,
                                )"
                                :key="i"
                                class="flex justify-between gap-3 py-1"
                            >
                                <span class="min-w-0 break-words"
                                    >{{ lineParts(l.explanation).name
                                    }}<span
                                        v-if="lineParts(l.explanation).detail"
                                        class="block text-xs text-muted-foreground"
                                        >{{
                                            lineParts(l.explanation).detail
                                        }}</span
                                    ></span
                                >
                                <span
                                    class="shrink-0 whitespace-nowrap tabular-nums"
                                    >{{ myr(l.amountSen) }}</span
                                >
                            </li>
                        </ul>
                        <p
                            v-if="s.key === 'mtd' && mtdNote(current.lines)"
                            class="text-xs text-muted-foreground"
                            data-test="run-mtd-note"
                        >
                            {{ mtdNote(current.lines) }}
                        </p>
                    </component>
                </template>
                <div
                    v-if="current.errors.length || current.warnings.length"
                    class="flex flex-wrap items-center gap-1.5 text-sm"
                    data-test="run-lines-checks"
                >
                    <span class="font-semibold">To check</span>
                    <span
                        v-for="e in current.errors"
                        :key="e"
                        :class="HR_CHIP.red"
                        class="!whitespace-normal"
                        >{{ e }}</span
                    >
                    <span
                        v-for="w in current.warnings"
                        :key="w"
                        :class="HR_CHIP.amber"
                        class="!whitespace-normal"
                        >{{ w }}</span
                    >
                </div>
                <details class="group text-sm" data-test="run-lines-sum">
                    <summary
                        class="flex min-h-8 cursor-pointer list-none items-center gap-1 text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                    >
                        How net pay is worked out
                        <ChevronDown
                            class="size-4 transition-transform group-open:rotate-180"
                            aria-hidden="true"
                        />
                    </summary>
                    <NetPayLine :totals="current.totals" />
                </details>

                <!-- Owner picked B (9 Dec): the MTD change and manual lines open in place only when needed. -->
                <section
                    v-if="run.canEdit && current.needsMtd"
                    :class="SHEET_CARD"
                >
                    <button
                        type="button"
                        class="flex min-h-11 items-center justify-between gap-2 text-left text-sm font-medium text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        :aria-expanded="mtdOpen"
                        aria-controls="run-mtd-form"
                        data-test="run-mtd-toggle"
                        @click="mtdOpen = !mtdOpen"
                    >
                        Change MTD for this run
                        <ChevronDown
                            class="size-4 transition-transform"
                            :class="mtdOpen && 'rotate-180'"
                            aria-hidden="true"
                        />
                    </button>
                    <form
                        v-show="mtdOpen"
                        id="run-mtd-form"
                        class="flex flex-col gap-2 pb-1"
                        @submit.prevent="saveMtd"
                    >
                        <Label for="run-mtd">MTD (PCB) for this run</Label>
                        <div class="flex flex-wrap items-center gap-2">
                            <RmInput
                                id="run-mtd"
                                v-model="panel.mtd"
                                describedby="run-mtd-help"
                                :invalid="!!errors.mtd"
                            />
                            <Button
                                type="submit"
                                variant="ghost"
                                class="text-primary max-lg:min-h-11"
                                :disabled="busy || !!run.draftRefusal"
                                data-test="run-mtd-save"
                                >Save MTD</Button
                            >
                        </div>
                        <!-- prettier-ignore -->
                        <p id="run-mtd-help" class="text-xs text-muted-foreground">
                                KPJaya works out MTD when the pay profile has MTD
                                details and the year's MTD schedule is checked. A
                                figure saved here replaces it for this run; leave it
                                empty to use the worked-out figure.
                            </p>
                        <InputError :message="errors.mtd" />
                    </form>
                </section>
                <section v-if="run.canEdit" :class="SHEET_CARD">
                    <h4 class="text-sm font-semibold">Manual lines</h4>
                    <ul
                        v-if="manualLines.length"
                        class="flex flex-col gap-1 text-sm"
                    >
                        <li
                            v-for="(l, i) in manualLines"
                            :key="i"
                            class="flex items-center justify-between gap-2 rounded-[12px] bg-muted px-3 py-1"
                        >
                            <span class="min-w-0 break-words"
                                >{{ l.explanation }} ·
                                {{ myr(l.amountSen) }}</span
                            >
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-11 shrink-0 rounded-full lg:size-8"
                                :aria-label="`Remove manual line ${i + 1}`"
                                :disabled="busy || !!run.draftRefusal"
                                @click="removeManual(i)"
                                ><X class="size-4" aria-hidden="true"
                            /></Button>
                        </li>
                    </ul>
                    <button
                        type="button"
                        class="flex min-h-11 items-center gap-1.5 self-start text-sm font-medium text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        :aria-expanded="addOpen"
                        aria-controls="run-manual-form"
                        data-test="run-manual-toggle"
                        @click="addOpen = !addOpen"
                    >
                        <Plus class="size-4" aria-hidden="true" />Add a manual
                        line
                    </button>
                    <form
                        v-show="addOpen"
                        id="run-manual-form"
                        class="flex flex-col gap-3 pb-1"
                        @submit.prevent="addManual"
                    >
                        <div class="grid gap-1.5">
                            <Label for="manual-type"
                                ><span id="manual-type-label"
                                    >Pay item type *</span
                                ></Label
                            >
                            <div
                                v-if="run.options.itemTypes.length <= 5"
                                id="manual-type"
                                class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                                role="group"
                                aria-labelledby="manual-type-label"
                            >
                                <SlidingPill />
                                <Button
                                    v-for="t in run.options.itemTypes"
                                    :key="t.value"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                    :class="
                                        linePill(
                                            manual.type === String(t.value),
                                        )
                                    "
                                    :aria-pressed="
                                        manual.type === String(t.value)
                                    "
                                    @click="manual.type = String(t.value)"
                                    >{{ t.label }}</Button
                                >
                            </div>
                            <OperationalSelect
                                v-else
                                id="manual-type"
                                v-model="manual.type"
                                labelledby="manual-type-label"
                                label="Pay item type"
                                placeholder="Choose a type"
                                trigger-class="max-lg:h-11"
                                :options="run.options.itemTypes"
                                :invalid="!!errors.item_type_id"
                            />
                            <InputError :message="errors.item_type_id" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="manual-amount">Amount *</Label>
                            <RmInput
                                id="manual-amount"
                                v-model="manual.amount"
                                :invalid="!!errors.amount"
                            />
                            <InputError :message="errors.amount" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="manual-reason"
                                ><span id="manual-reason-label"
                                    >Why *</span
                                ></Label
                            >
                            <div
                                id="manual-reason"
                                class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                                role="group"
                                aria-labelledby="manual-reason-label"
                            >
                                <SlidingPill />
                                <Button
                                    v-for="r in run.options.manualReasons"
                                    :key="r.value"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="min-h-11 rounded-full sm:min-h-8"
                                    :class="
                                        linePill(
                                            manual.reason === String(r.value),
                                        )
                                    "
                                    :aria-pressed="
                                        manual.reason === String(r.value)
                                    "
                                    @click="manual.reason = String(r.value)"
                                    >{{ r.label }}</Button
                                >
                            </div>
                            <InputError :message="errors.reason_code" />
                        </div>
                        <InputError :message="errors.worker_id" />
                        <Button
                            type="submit"
                            variant="ghost"
                            class="self-start text-primary max-lg:min-h-11"
                            :disabled="busy || !!run.draftRefusal"
                            data-test="run-manual-add"
                            ><Plus class="size-4" aria-hidden="true" />Add
                            line</Button
                        >
                    </form>
                </section>
            </div>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="panel.person = null"
                    >Close</Button
                >
                <Button v-if="current?.payslipId" as-child>
                    <Link
                        :href="`/hr/payslips/${current.payslipId}`"
                        data-test="run-lines-payslip"
                        >Open payslip</Link
                    >
                </Button>
            </template>
        </HrFormDialog>

        <OperationalConfirmDialog
            :open="asking !== null"
            :title="dialog.title"
            :description="dialog.description"
            :hero="{
                label: 'Payroll run',
                value: run.month,
                detail: `${run.group} · net ${myr(run.total.net)}`,
            }"
            :confirm-label="dialog.label"
            processing-label="Saving…"
            :processing="busy"
            :error="failure"
            @update:open="(v: boolean) => !v && (asking = null)"
            @confirm="confirm"
        >
            <div v-if="asking === 'return'" class="grid gap-1.5">
                <Label for="run-return-reason"
                    ><span id="run-return-reason-label"
                        >Why it goes back *</span
                    ></Label
                >
                <OperationalSelect
                    id="run-return-reason"
                    v-model="returnReason"
                    labelledby="run-return-reason-label"
                    label="Why it goes back"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:h-11"
                    :options="run.options.returnReasons"
                    :invalid="!!errors.reason"
                />
                <InputError :message="errors.reason" />
            </div>
        </OperationalConfirmDialog>
    </div>
</template>
