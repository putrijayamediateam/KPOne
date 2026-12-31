<script setup lang="ts">
// The week or month of the attendance card (Director, HR Manager): one branch, one row per person. On screen only.
import { computed } from 'vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import PeriodSwitch from '@/components/hr/roster/PeriodSwitch.vue';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { useSummaryTab } from '@/composables/hr/useSummaryTab';
import { HR_TABLE } from '@/lib/hr-ui';
import GoToDay from './GoToDay.vue';
import type { SummaryTabData } from './types';

const props = defineProps<{ data: SummaryTabData }>();

const { visit, branchOptions } = useSummaryTab(props);
// Page 79 layout C (owner, 8 Dec 2026): two to four branches are pills, more stay a list.
const branchPills = computed(
    () => props.data.branches.length > 1 && props.data.branches.length <= 4,
);
const FIGURES = [
    ['Rostered', 'rostered'],
    ['Worked', 'worked'],
    ['Late', 'late'],
    ['Left early', 'leftEarly'],
    ['No clock-in', 'noClockIn'],
    ['No clock-out', 'noClockOut'],
    ['Overtime', 'overtime'],
] as const;
</script>

<template>
    <div class="flex flex-col gap-3.5" data-test="summary-tab">
        <EmptyState
            v-if="!data.branch"
            title="No active branch."
            description="Add a branch first."
        />
        <template v-else>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <PolicyTabs
                    v-if="branchPills"
                    :model-value="String(data.branch.id)"
                    :options="
                        data.branches.map((b) => ({
                            value: String(b.id),
                            label: b.name,
                        }))
                    "
                    label="Branch"
                    remember="hr-attendance-summary-branch"
                    data-test="summary-branch-pills"
                    @update:model-value="(v: string) => visit({ branch: v })"
                />
                <div v-else class="grid gap-1">
                    <Label for="summary-branch" class="sr-only">Branch</Label>
                    <OperationalSelect
                        id="summary-branch"
                        :model-value="data.branch.id"
                        :options="branchOptions"
                        label="Branch"
                        class="min-w-48"
                        @update:model-value="(v) => visit({ branch: v })"
                    />
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <PeriodSwitch
                        :period="data.period ?? 'month'"
                        @previous="visit({ date: data.prevDate })"
                        @next="visit({ date: data.nextDate })"
                        @current="visit({ date: undefined })"
                    />
                    <GoToDay
                        :date="data.date ?? ''"
                        @go="(d) => visit({ date: d })"
                    />
                </div>
            </div>
            <p
                v-if="!data.settingsReady"
                class="text-[13px] text-muted-foreground"
            >
                Attendance is not set up yet, so late and early counts are not
                worked out.
            </p>
            <EmptyState
                v-if="data.rows.length === 0"
                title="Nobody to show for this period."
                description="Nobody is assigned to this branch or clocked in here in this period. Choose another branch or period."
            />
            <template v-else>
                <div class="hidden lg:block">
                    <OperationalTable
                        label="Attendance summary"
                        :columns="8"
                        min-width="860px"
                        fit
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Staff</th>
                                <th
                                    v-for="[label, key] in FIGURES"
                                    :key="key"
                                    scope="col"
                                    class="!text-right"
                                >
                                    {{ label }}
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="r in data.rows"
                                :key="r.userId"
                                data-test="summary-row"
                            >
                                <th scope="row" class="text-left font-semibold">
                                    {{ r.person }}
                                    <span
                                        v-if="r.otherBranch"
                                        class="block text-xs font-normal text-muted-foreground"
                                        >Includes time at another branch</span
                                    >
                                </th>
                                <td
                                    v-for="[, key] in FIGURES"
                                    :key="key"
                                    class="text-right tabular-nums"
                                >
                                    {{ r[key] }}
                                </td>
                            </tr>
                            <tr
                                v-if="data.total"
                                class="font-semibold"
                                data-test="summary-total"
                            >
                                <th scope="row" class="text-left">Total</th>
                                <td
                                    v-for="[, key] in FIGURES"
                                    :key="key"
                                    class="text-right tabular-nums"
                                >
                                    {{ data.total[key] }}
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </div>
                <ul class="flex flex-col gap-2 lg:hidden">
                    <li
                        v-for="r in data.rows"
                        :key="r.userId"
                        class="rounded-[14px] bg-muted/60 p-4 text-sm"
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
                <p
                    v-if="data.rows.some((r) => r.otherBranch)"
                    class="text-xs text-muted-foreground"
                >
                    Figures include time worked at other branches. The period
                    runs up to today.
                </p>
            </template>
        </template>
    </div>
</template>
