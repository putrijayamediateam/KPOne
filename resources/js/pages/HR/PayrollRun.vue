<script setup lang="ts">
// HR-7b one payroll run (HR-PLAN 16.4, 16.5 and 16.9): the same steps as the Payroll page, for any month and for an
// adjustment run, then what changed after the lock. KPJaya pays nothing and files nothing.
import { Head, Link } from '@inertiajs/vue3';
import BackLink from '@/components/BackLink.vue';
import AccountantNote from '@/components/hr/payroll/AccountantNote.vue';
import MonthSteps from '@/components/hr/payroll/MonthSteps.vue';
import { on } from '@/components/hr/payroll/types';
import { Button } from '@/components/ui/button';
import { usePayrollRunPage } from '@/composables/hr/usePayrollRunPage';
import type { PayrollRunPageProps } from '@/composables/hr/usePayrollRunPage';
import { dots, HR_CARD } from '@/lib/hr-ui';

const props = defineProps<PayrollRunPageProps>();
const { busy, addLate, removeLate, lateOnlyOvertime, startAdjustment } =
    usePayrollRunPage(props);
</script>

<template>
    <Head title="Payroll run" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 px-4 py-5 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-payroll-run"
    >
        <header class="flex min-w-0 flex-col gap-2">
            <BackLink href="/hr/payroll?tab=runs" label="Payroll" />
            <h1 class="text-[26px] leading-tight font-bold tracking-[-0.02em]">
                {{ run.group }} · {{ run.month
                }}<template v-if="run.kind === 'adjustment'">
                    · adjustment</template
                >
            </h1>
            <p class="text-[13px] text-muted-foreground">
                {{
                    dots(
                        `Prepared by ${run.preparedBy}`,
                        run.sentBy && `sent by ${run.sentBy}`,
                        run.approvedBy && `approved by ${run.approvedBy}`,
                        run.lockedAt && `locked ${on(run.lockedAt)}`,
                        run.payDay !== null && `pay day ${run.payDay}`,
                    )
                }}
            </p>
        </header>

        <MonthSteps :run="run" :month-label="run.month" />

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
            }}: add any correction as a manual line on an adjustment run.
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
                    /><template v-if="lateOnlyOvertime">Late overtime</template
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
                    <p class="text-sm">Start an adjustment run to add these.</p>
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
                        An adjustment run for this month is open: add these
                        there.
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
                    An adjustment run for this month is waiting for approval.
                    Once it is locked, start another to add these.
                </p>
            </div>

            <!-- 1024 px and wider: a table. -->
            <div class="hidden overflow-x-auto lg:block">
                <table class="w-full text-sm" data-test="run-late-table">
                    <thead class="text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Person
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                What changed
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                For
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Change
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Decided on
                            </th>
                            <th scope="col" class="py-2 font-medium">
                                <span class="sr-only">Status or action</span>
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
                            <td class="py-2 pr-3 font-medium break-words">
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
                            <td class="py-2 pr-3" data-test="run-late-change">
                                {{ item.change }}
                            </td>
                            <td class="py-2 pr-3 whitespace-nowrap">
                                {{
                                    item.approvedAt ? on(item.approvedAt) : '—'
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
                                    <template v-else-if="item.state === 'here'">
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                                            data-test="run-late-added"
                                            ><span
                                                class="size-2 rounded-full bg-success"
                                                aria-hidden="true"
                                            />Added to this adjustment</span
                                        >
                                        <Button
                                            v-if="run.canEdit"
                                            variant="ghost"
                                            size="sm"
                                            :disabled="busy"
                                            data-test="run-late-remove"
                                            @click="removeLate(item)"
                                        >
                                            Take off<span class="sr-only">
                                                : {{ item.name }},
                                                {{ item.kindLabel }},
                                                {{ item.date }}</span
                                            >
                                        </Button>
                                    </template>
                                    <span
                                        v-else-if="item.state === 'elsewhere'"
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

        <div class="px-1"><AccountantNote /></div>
    </div>
</template>
