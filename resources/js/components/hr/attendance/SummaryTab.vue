<script setup lang="ts">
// HR-3b Summary tab (Director, HR Manager): one branch, one week or month, one row per person. On screen only.
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { OperationalTabs } from '@/components/ui/tabs';
import { useSummaryTab } from '@/composables/hr/useSummaryTab';
import type { SummaryTabData } from './types';

const props = defineProps<{ data: SummaryTabData }>();

const { visit, branchOptions, periods } = useSummaryTab(props);
// Page 79 layout C (owner, 8 Dec 2026): two to four branches are pills, more stay a list.
const branchPills = computed(
    () => props.data.branches.length > 1 && props.data.branches.length <= 4,
);
</script>

<template>
    <section
        aria-labelledby="summary-title"
        class="flex flex-col gap-4"
        data-test="summary-tab"
    >
        <h2 id="summary-title" class="sr-only">Attendance summary</h2>
        <EmptyState
            v-if="!data.branch"
            title="No active branch."
            description="Add a branch first."
        />
        <template v-else>
            <div class="flex flex-wrap items-end gap-3">
                <div
                    v-if="branchPills && data.branch"
                    class="relative inline-flex w-fit max-w-full flex-wrap rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Branch"
                    data-test="summary-branch-pills"
                >
                    <SlidingPill remember="hr-attendance-summary-branch" />
                    <Button
                        v-for="b in data.branches"
                        :key="b.id"
                        variant="ghost"
                        size="sm"
                        class="min-h-11 rounded-full sm:min-h-8"
                        :class="
                            b.id === data.branch.id
                                ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="b.id === data.branch.id"
                        @click="visit({ branch: b.id })"
                        >{{ b.name }}</Button
                    >
                </div>
                <div v-else class="grid gap-1">
                    <Label for="summary-branch">Branch</Label>
                    <OperationalSelect
                        id="summary-branch"
                        :model-value="data.branch.id"
                        :options="branchOptions"
                        label="Branch"
                        class="min-w-48"
                        @update:model-value="(v) => visit({ branch: v })"
                    />
                </div>
                <div class="grid gap-1">
                    <span class="text-sm font-medium">Period</span>
                    <OperationalTabs
                        :model-value="data.period ?? 'month'"
                        :tabs="periods"
                        label="Period"
                        class="max-sm:[&>button]:h-11"
                        @update:model-value="
                            (v: string) => visit({ period: v })
                        "
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="summary-date">{{
                        data.period === 'week' ? 'Week of' : 'Month of'
                    }}</Label>
                    <div class="flex items-center gap-2">
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-11 rounded-full text-primary sm:size-8"
                            :aria-label="
                                data.period === 'week'
                                    ? 'Previous week'
                                    : 'Previous month'
                            "
                            @click="visit({ date: data.prevDate })"
                            ><ChevronLeft class="size-4" aria-hidden="true"
                        /></Button>
                        <DateField
                            id="summary-date"
                            :model-value="data.date ?? ''"
                            @change="
                                (value: string) =>
                                    visit({
                                        date: value,
                                    })
                            "
                            :echo="false"
                        />
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-11 rounded-full text-primary sm:size-8"
                            :aria-label="
                                data.period === 'week'
                                    ? 'Next week'
                                    : 'Next month'
                            "
                            @click="visit({ date: data.nextDate })"
                            ><ChevronRight class="size-4" aria-hidden="true"
                        /></Button>
                    </div>
                </div>
            </div>
            <h3 class="text-base font-semibold" data-test="summary-period">
                {{ data.branch.name }} · {{ data.periodLabel }}
            </h3>
            <p v-if="!data.settingsReady" class="text-sm text-muted-foreground">
                Attendance is not set up yet, so late and early counts are not
                worked out.
            </p>
            <EmptyState
                v-if="data.rows.length === 0"
                title="Nobody to show for this period."
                description="Nobody is assigned to this branch or clocked in here in this period. Choose another branch or period."
            />
            <template v-else>
                <p
                    v-if="data.rows.some((r) => r.otherBranch)"
                    class="text-xs text-muted-foreground"
                >
                    Figures include time worked at other branches. The period
                    runs up to today.
                </p>
                <div class="hidden lg:block">
                    <OperationalTable
                        label="Attendance summary"
                        :columns="5"
                        min-width="720px"
                        fit
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Person</th>
                                <th scope="col" class="text-right">
                                    Rostered and worked
                                </th>
                                <th scope="col" class="text-right">
                                    Late and left early
                                </th>
                                <th scope="col" class="text-right">
                                    No clock-in and no clock-out
                                </th>
                                <th
                                    scope="col"
                                    class="text-right"
                                    data-priority="low"
                                >
                                    Overtime approved
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="r in data.rows"
                                :key="r.userId"
                                data-test="summary-row"
                            >
                                <th scope="row" class="text-left font-medium">
                                    {{ r.person }}
                                    <span
                                        v-if="r.otherBranch"
                                        class="block text-xs font-normal text-muted-foreground"
                                        >Includes time at another branch</span
                                    >
                                </th>
                                <td class="text-right tabular-nums">
                                    {{ r.rostered }}
                                    <p class="text-xs text-muted-foreground">
                                        {{ r.worked }} worked
                                    </p>
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ r.late }} late
                                    <p>{{ r.leftEarly }} left early</p>
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ r.noClockIn }} no clock-in
                                    <p>{{ r.noClockOut }} no clock-out</p>
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ r.overtime }}
                                </td>
                            </tr>
                            <tr
                                v-if="data.total"
                                class="font-semibold"
                                data-test="summary-total"
                            >
                                <th scope="row" class="text-left">Total</th>
                                <td class="text-right tabular-nums">
                                    {{ data.total.rostered }}
                                    <p class="text-xs text-muted-foreground">
                                        {{ data.total.worked }} worked
                                    </p>
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ data.total.late }} late
                                    <p>{{ data.total.leftEarly }} left early</p>
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ data.total.noClockIn }} no clock-in
                                    <p>
                                        {{ data.total.noClockOut }} no clock-out
                                    </p>
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ data.total.overtime }}
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </div>
                <ul class="flex flex-col gap-2 lg:hidden">
                    <li
                        v-for="r in data.rows"
                        :key="r.userId"
                        class="rounded-xl border bg-card p-4 text-sm"
                    >
                        <p class="font-semibold">{{ r.person }}</p>
                        <p
                            v-if="r.otherBranch"
                            class="text-xs text-muted-foreground"
                        >
                            Includes time at another branch
                        </p>
                        <dl
                            class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1"
                        >
                            <dt class="text-muted-foreground">Rostered</dt>
                            <dd class="tabular-nums">{{ r.rostered }}</dd>
                            <dt class="text-muted-foreground">Worked</dt>
                            <dd class="tabular-nums">{{ r.worked }}</dd>
                            <dt class="text-muted-foreground">Late</dt>
                            <dd class="tabular-nums">{{ r.late }}</dd>
                            <dt class="text-muted-foreground">Left early</dt>
                            <dd class="tabular-nums">{{ r.leftEarly }}</dd>
                            <dt class="text-muted-foreground">No clock-in</dt>
                            <dd class="tabular-nums">{{ r.noClockIn }}</dd>
                            <dt class="text-muted-foreground">No clock-out</dt>
                            <dd class="tabular-nums">{{ r.noClockOut }}</dd>
                            <dt class="text-muted-foreground">Overtime</dt>
                            <dd class="tabular-nums">{{ r.overtime }}</dd>
                        </dl>
                    </li>
                </ul>
            </template>
        </template>
    </section>
</template>
