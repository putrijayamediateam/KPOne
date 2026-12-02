<script setup lang="ts">
// HR-7b one payroll run (HR-PLAN 16.4, 16.5 and 16.9, with Daniel's early look). Draft: prepare again, MTD, manual
// lines and Send. Sent: someone other than the preparer approves or returns it. Approved: the approver locks it. Errors
// stop sending; warnings never do. KPOne pays nothing and files nothing.
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AccountantNote from '@/components/hr/payroll/AccountantNote.vue';
import NetPayLine from '@/components/hr/payroll/NetPayLine.vue';
import RmInput from '@/components/hr/payroll/RmInput.vue';
import { on, runWords } from '@/components/hr/payroll/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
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
import { usePayrollRunPage } from '@/composables/hr/usePayrollRunPage';
import type { PayrollRunPageProps } from '@/composables/hr/usePayrollRunPage';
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
    current,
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
    statusTone,
} = usePayrollRunPage(props);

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
            : 'Someone other than the preparer',
    },
    {
        label: 'Locked',
        done: props.run.status === 'locked',
        note: props.run.lockedAt ? on(props.run.lockedAt) : 'Not locked yet',
    },
]);
const strip = computed(() => [
    { label: 'People', value: String(props.run.people.length) },
    { label: 'Earnings', value: myr(props.run.total.earnings) },
    { label: 'Deductions', value: myr(props.run.total.deduction) },
    { label: 'Net', value: myr(props.run.total.net) },
]);
</script>

<template>
    <Head title="Payroll run" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 pb-5 text-[14px] leading-[1.45] [&>:not(header)]:mx-5"
        data-test="hr-payroll-run"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <Link
                href="/hr/payroll?tab=runs"
                class="inline-flex min-h-11 items-center text-[13px] text-muted-foreground hover:underline lg:min-h-0"
                >← Payroll runs</Link
            >
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <h1 class="text-[13px] font-semibold">
                {{
                    `${run.group} · ${run.month}${run.kind === 'adjustment' ? ' · adjustment' : ''}`
                }}
            </h1>
            <span
                class="rounded-full bg-warning-wash px-2.5 py-1 text-xs font-semibold text-warning"
                >KPOne makes no payment and files nothing.</span
            >
        </header>
        <div class="flex flex-col gap-1">
            <p class="text-[12.5px] text-muted-foreground">
                A payroll run works out each person's pay from approved records.
                Someone other than the preparer approves it.
            </p>
            <AccountantNote />
        </div>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
            <StatusBadge
                :status="run.status"
                :label="runWords[run.status]"
                :tone="statusTone"
            />
            <span class="text-muted-foreground"
                >Prepared by {{ run.preparedBy
                }}<template v-if="run.sentBy">
                    · sent by {{ run.sentBy }}</template
                ><template v-if="run.approvedBy">
                    · approved by {{ run.approvedBy }}</template
                ><template v-if="run.lockedAt">
                    · locked {{ on(run.lockedAt) }}</template
                ><template v-if="run.payDay">
                    · pay day {{ run.payDay }}</template
                ></span
            >
        </div>

        <ErrorState v-if="failure && !asking" :message="failure" />

        <p
            v-if="run.draftRefusal"
            id="draft-refusal"
            class="text-sm text-muted-foreground"
            data-test="run-draft-refusal"
        >
            {{ run.draftRefusal }}
        </p>

        <div
            class="grid items-start gap-4 xl:grid-cols-[15rem_minmax(0,1fr)] 2xl:grid-cols-[13.5rem_minmax(0,1fr)_17rem]"
            data-test="run-layout"
        >
            <!-- Left: where the run is (read only; it follows the run's status). -->
            <aside
                class="rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                aria-labelledby="run-steps-heading"
                data-test="run-progress"
            >
                <h2 id="run-steps-heading" class="mb-2 text-base font-semibold">
                    Run steps
                </h2>
                <ol class="flex flex-col">
                    <li
                        v-for="step in progress"
                        :key="step.label"
                        class="flex min-h-11 items-start gap-3 py-2"
                    >
                        <span
                            class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full border text-xs font-semibold"
                            :class="
                                step.done
                                    ? 'border-success bg-success-wash text-success'
                                    : 'border-input text-muted-foreground'
                            "
                            aria-hidden="true"
                            >{{ step.done ? '✓' : '' }}</span
                        >
                        <span class="min-w-0">
                            <span
                                class="block text-sm"
                                :class="step.done ? 'font-medium' : ''"
                                >{{ step.label }}</span
                            >
                            <span class="block text-xs text-muted-foreground">{{
                                step.note
                            }}</span>
                        </span>
                    </li>
                </ol>
            </aside>

            <!-- Right: the figures that are not in the table, the checks and the actions. -->
            <aside
                class="flex flex-col gap-4 max-xl:order-2 xl:col-start-1 xl:row-start-2 2xl:col-start-3 2xl:row-start-1"
                data-test="run-side"
            >
                <section
                    class="rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    aria-labelledby="run-employer-heading"
                >
                    <h2
                        id="run-employer-heading"
                        class="mb-1 text-base font-semibold"
                    >
                        Employer pays
                    </h2>
                    <p
                        v-if="!run.employerPays.length"
                        class="text-sm text-muted-foreground"
                    >
                        No employer contributions in this run.
                    </p>
                    <ul v-else class="flex flex-col" data-test="run-employer">
                        <li
                            v-for="row in run.employerPays"
                            :key="row.scheme"
                            class="flex min-h-8 items-center justify-between gap-3 text-sm"
                        >
                            <span class="text-muted-foreground">{{
                                row.label
                            }}</span>
                            <span
                                class="font-medium whitespace-nowrap tabular-nums"
                                >{{ myr(row.amountSen) }}</span
                            >
                        </li>
                    </ul>
                    <div
                        class="mt-2 flex items-baseline justify-between gap-3 border-t pt-2"
                        data-test="run-total-cost"
                    >
                        <span class="text-sm font-semibold">Total cost</span>
                        <span
                            class="text-xl font-semibold whitespace-nowrap tabular-nums"
                            >{{ myr(run.totalCostSen) }}</span
                        >
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Gross pay plus employer contributions. Refunds are not
                        part of it.
                    </p>
                </section>
                <section
                    class="rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    aria-labelledby="run-checks-heading"
                >
                    <h2
                        id="run-checks-heading"
                        class="mb-1 text-base font-semibold"
                    >
                        Checks
                    </h2>
                    <ul class="flex flex-col text-sm">
                        <li class="flex min-h-8 items-center gap-2">
                            <span
                                class="size-2 shrink-0 rounded-full"
                                :class="
                                    run.errorCount
                                        ? 'bg-destructive'
                                        : 'bg-success'
                                "
                                aria-hidden="true"
                            />{{
                                run.errorCount === 1
                                    ? '1 error stops sending'
                                    : run.errorCount
                                      ? `${run.errorCount} errors stop sending`
                                      : 'No errors'
                            }}
                        </li>
                        <li class="flex min-h-8 items-center gap-2">
                            <span
                                class="size-2 shrink-0 rounded-full"
                                :class="
                                    warningCount ? 'bg-warning' : 'bg-success'
                                "
                                aria-hidden="true"
                            />{{
                                warningCount === 1
                                    ? '1 warning'
                                    : warningCount
                                      ? `${warningCount} warnings`
                                      : 'No warnings'
                            }}
                        </li>
                    </ul>
                </section>
                <div
                    class="flex flex-wrap items-center gap-2 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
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
                        <p
                            v-if="run.sendRefusal && !run.draftRefusal"
                            id="send-refusal"
                            class="text-sm text-destructive"
                        >
                            {{ run.sendRefusal }}
                        </p>
                    </template>
                    <template v-else>
                        <Button
                            v-if="
                                run.status === 'sent' &&
                                !run.steps.approve.refusal
                            "
                            variant="outline"
                            class="max-lg:min-h-11"
                            data-test="run-approve"
                            @click="asking = 'approve'"
                            >Approve</Button
                        >
                        <Button
                            v-if="
                                run.status === 'approved' &&
                                !run.steps.lock.refusal
                            "
                            class="max-lg:min-h-11"
                            data-test="run-lock"
                            @click="asking = 'lock'"
                            >Lock run</Button
                        >
                        <Button
                            v-if="
                                run.status !== 'locked' &&
                                !run.steps.return.refusal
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
                        <p
                            v-if="
                                run.status === 'sent' &&
                                run.steps.approve.refusal
                            "
                            class="text-sm text-muted-foreground"
                        >
                            {{ run.steps.approve.refusal }}
                        </p>
                        <p
                            v-if="
                                run.status === 'approved' &&
                                run.steps.lock.refusal
                            "
                            class="text-sm text-muted-foreground"
                        >
                            {{ run.steps.lock.refusal }}
                        </p>
                        <p
                            v-if="run.status === 'locked'"
                            class="text-sm text-muted-foreground"
                        >
                            Locked. Each person's payslip is ready on My HR
                            details.
                        </p>
                    </template>
                </div>
            </aside>

            <div
                class="flex min-w-0 flex-col gap-4 max-xl:order-3 xl:col-start-2 xl:row-span-2 xl:row-start-1 2xl:row-span-1"
            >
                <section
                    class="grid grid-cols-2 gap-3 md:grid-cols-4"
                    aria-label="Run totals"
                    data-test="run-strip"
                >
                    <div
                        v-for="tile in strip"
                        :key="tile.label"
                        class="rounded-[26px] bg-card px-4 py-3 shadow-card ring-1 ring-foreground/[0.04]"
                    >
                        <span
                            class="block text-lg font-semibold whitespace-nowrap tabular-nums"
                            >{{ tile.value }}</span
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            tile.label
                        }}</span>
                    </div>
                </section>
                <p
                    v-if="
                        run.status === 'draft' &&
                        run.people.some((p) => p.warnings.length)
                    "
                    class="text-sm text-muted-foreground"
                >
                    Warnings don't stop you sending.
                </p>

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
                    class="grid gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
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

                <EmptyState
                    v-if="!run.people.length"
                    title="Nobody is in this run."
                    :description="
                        run.kind === 'adjustment'
                            ? 'Add a difference line for someone in the locked run.'
                            : 'Only staff with a confirmed pay profile in this pay group are in a run.'
                    "
                />

                <!-- 1024 px and wider: a table with a sticky person column (Daniel). -->
                <div
                    v-if="run.people.length"
                    class="hidden overflow-x-auto rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04] lg:block"
                    data-test="run-table"
                >
                    <table
                        class="w-full min-w-[50rem] text-[13px] lg:min-w-0 [&_td]:px-1.5 [&_th]:px-1.5"
                    >
                        <thead class="bg-muted/50 text-left">
                            <tr>
                                <th
                                    scope="col"
                                    class="sticky left-0 z-10 bg-card-quiet px-3 py-2 font-medium"
                                >
                                    Person
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2 text-right font-medium"
                                >
                                    Earnings
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2 text-right font-medium"
                                >
                                    Deductions
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2 text-right font-medium"
                                >
                                    Refunds
                                </th>
                                <th
                                    scope="col"
                                    class="py-2 pr-2 pl-2 text-right font-medium"
                                >
                                    Employee contributions
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2 text-right font-medium"
                                >
                                    MTD
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2 text-right font-medium"
                                >
                                    Net
                                </th>
                                <th
                                    v-if="anyCheck"
                                    scope="col"
                                    class="px-3 py-2 font-medium"
                                >
                                    To check
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in run.people"
                                :key="p.id"
                                class="border-t tabular-nums"
                                data-test="run-person"
                            >
                                <th
                                    scope="row"
                                    class="sticky left-0 bg-card px-3 py-2 text-left font-normal"
                                >
                                    <Button
                                        variant="link"
                                        class="h-auto p-0 text-left"
                                        :aria-label="`Lines for ${p.name}`"
                                        @click="openPerson(p)"
                                        >{{ p.name }}</Button
                                    >
                                    <span
                                        v-if="p.role"
                                        class="block text-xs font-normal text-muted-foreground"
                                        >{{ p.role }}</span
                                    >
                                </th>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(p.totals.earnings) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(p.totals.deduction) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(p.totals.refund) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(p.totals.employee) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(p.totals.mtd) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right font-semibold whitespace-nowrap"
                                >
                                    {{ myr(p.totals.net) }}
                                </td>
                                <td v-if="anyCheck" class="px-3 py-2">
                                    <div class="flex flex-wrap gap-1">
                                        <StatusBadge
                                            v-for="e in p.errors"
                                            :key="e"
                                            status="error"
                                            :label="e"
                                            tone="danger"
                                        />
                                        <StatusBadge
                                            v-for="w in p.warnings"
                                            :key="w"
                                            status="warning"
                                            :label="w"
                                            tone="warning"
                                        />
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 font-semibold tabular-nums">
                                <th
                                    scope="row"
                                    class="sticky left-0 bg-card px-3 py-2 text-left"
                                >
                                    Total
                                </th>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(run.total.earnings) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(run.total.deduction) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(run.total.refund) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(run.total.employee) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(run.total.mtd) }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right whitespace-nowrap"
                                >
                                    {{ myr(run.total.net) }}
                                </td>
                                <td v-if="anyCheck" class="px-3 py-2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Below 1024 px: one card per person. -->
                <ul
                    v-if="run.people.length"
                    class="flex flex-col gap-3 lg:hidden"
                >
                    <li
                        v-for="p in run.people"
                        :key="p.id"
                        class="flex flex-col gap-2 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="run-person-card"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h3 class="font-semibold break-words">
                                    {{ p.name }}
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
                                    [
                                        'Employee contributions',
                                        p.totals.employee,
                                    ],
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
                            <StatusBadge
                                v-for="e in p.errors"
                                :key="e"
                                status="error"
                                :label="e"
                                tone="danger"
                            />
                            <StatusBadge
                                v-for="w in p.warnings"
                                :key="w"
                                status="warning"
                                :label="w"
                                tone="warning"
                            />
                        </div>
                        <Button
                            variant="outline"
                            class="min-h-11 self-start"
                            :aria-label="`Lines for ${p.name}`"
                            @click="openPerson(p)"
                            >Lines</Button
                        >
                    </li>
                    <li
                        class="flex justify-between rounded-xl border bg-muted/40 p-4 font-semibold tabular-nums"
                    >
                        <span>Total net</span
                        ><span>{{ myr(run.total.net) }}</span>
                    </li>
                </ul>
            </div>
        </div>

        <Sheet
            :open="panel.person !== null"
            @update:open="(v: boolean) => !v && (panel.person = null)"
        >
            <SheetContent
                class="w-full overflow-y-auto sm:max-w-lg"
                data-test="run-lines"
            >
                <SheetHeader>
                    <SheetTitle>{{ current?.name }}</SheetTitle>
                    <SheetDescription
                        >Every line with where it came from. Net
                        {{ myr(current?.totals.net ?? 0) }}.</SheetDescription
                    >
                </SheetHeader>
                <div v-if="current" class="flex flex-col gap-4 px-4 pb-6">
                    <ErrorState v-if="failure" :message="failure" />
                    <template v-for="s in sections" :key="s.key">
                        <div
                            v-if="shownLines(current.lines, s.key).length"
                            class="flex flex-col gap-1"
                        >
                            <h4 class="text-sm font-semibold">{{ s.label }}</h4>
                            <ul class="flex flex-col gap-1 text-sm">
                                <li
                                    v-for="(l, i) in shownLines(
                                        current.lines,
                                        s.key,
                                    )"
                                    :key="i"
                                    class="flex justify-between gap-3"
                                >
                                    <span class="min-w-0 break-words">{{
                                        l.explanation
                                    }}</span>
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
                        </div>
                    </template>
                    <NetPayLine :totals="current.totals" />

                    <form
                        v-if="run.canEdit && current.needsMtd"
                        class="flex flex-col gap-2 border-t pt-4"
                        @submit.prevent="saveMtd"
                    >
                        <Label for="run-mtd">MTD (PCB) for this run</Label>
                        <RmInput
                            id="run-mtd"
                            v-model="panel.mtd"
                            describedby="run-mtd-help"
                            :invalid="!!errors.mtd"
                        />
                        <p
                            id="run-mtd-help"
                            class="text-xs text-muted-foreground"
                        >
                            KPOne works out MTD when the pay profile has MTD
                            details and the year's MTD schedule is checked. A
                            figure saved here replaces it for this run; leave it
                            empty to use the worked-out figure.
                        </p>
                        <InputError :message="errors.mtd" />
                        <Button
                            type="submit"
                            variant="outline"
                            class="self-start max-lg:min-h-11"
                            :disabled="busy || !!run.draftRefusal"
                            data-test="run-mtd-save"
                            >Save MTD</Button
                        >
                    </form>

                    <div
                        v-if="run.canEdit"
                        class="flex flex-col gap-3 border-t pt-4"
                    >
                        <h4 class="text-sm font-semibold">Manual lines</h4>
                        <ul
                            v-if="manualLines.length"
                            class="flex flex-col gap-1 text-sm"
                        >
                            <li
                                v-for="(l, i) in manualLines"
                                :key="i"
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="min-w-0 break-words"
                                    >{{ l.explanation }} ·
                                    {{ myr(l.amountSen) }}</span
                                >
                                <Button
                                    variant="outline"
                                    class="min-h-11 lg:min-h-8"
                                    :aria-label="`Remove manual line ${i + 1}`"
                                    :disabled="busy || !!run.draftRefusal"
                                    @click="removeManual(i)"
                                    >Remove</Button
                                >
                            </li>
                        </ul>
                        <form
                            class="flex flex-col gap-2"
                            @submit.prevent="addManual"
                        >
                            <div class="grid gap-1.5">
                                <Label for="manual-type"
                                    ><span id="manual-type-label"
                                        >Pay item type *</span
                                    ></Label
                                >
                                <OperationalSelect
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
                                <OperationalSelect
                                    id="manual-reason"
                                    v-model="manual.reason"
                                    labelledby="manual-reason-label"
                                    label="Why"
                                    placeholder="Choose a reason"
                                    trigger-class="max-lg:h-11"
                                    :options="run.options.manualReasons"
                                    :invalid="!!errors.reason_code"
                                />
                                <InputError :message="errors.reason_code" />
                            </div>
                            <InputError :message="errors.worker_id" />
                            <Button
                                type="submit"
                                variant="outline"
                                class="self-start max-lg:min-h-11"
                                :disabled="busy || !!run.draftRefusal"
                                data-test="run-manual-add"
                                >Add line</Button
                            >
                        </form>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <OperationalConfirmDialog
            :open="asking !== null"
            :title="dialog.title"
            :description="dialog.description"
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
