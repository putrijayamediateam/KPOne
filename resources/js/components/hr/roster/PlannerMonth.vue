<script setup lang="ts">
/**
 * HR-22e (HR-PLAN 29.6): the planner's month view for one branch. Each week that touches the month is a card with its
 * status and its shifts per person and day in short form; a station shows as a short tag with its full name for screen
 * readers. Read mostly: a shift is edited in the week view ("Open week"), and "Copy to the rest of the month" asks first.
 */
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { StatusBadge } from '@/components/ui/status';
import type {
    PlannerMonth,
    PlannerMonthWeek,
} from '@/composables/hr/useRosterPage';

const emit = defineEmits<{
    open: [week: string];
    copy: [week: PlannerMonthWeek, done: () => void];
}>();

const props = defineProps<{
    month: PlannerMonth;
    copying: string | null;
    copyError: string;
}>();
const asking = ref<PlannerMonthWeek | null>(null);
// The last week copied to may run into the next month (its Monday is in this month).
const inSentence = (label: string) => label.replace(/^Week/, 'week');
const lastLabel = (week: PlannerMonthWeek) =>
    props.month.weeks[props.month.weeks.length - 1]?.label ?? week.label;
// Keep "8:00 am" together so a narrow day column breaks after "to", not inside a time.
const tight = (time: string) => time.replace(/ (am|pm)\b/gi, '\u00a0$1');
// The station tags are short; list each one used in a week once, with its full name, under the table.
const stationKey = (week: PlannerMonthWeek) => {
    const seen = new Map<string, string>();

    for (const row of week.rows) {
        for (const cells of row.days) {
            for (const cell of cells) {
                if (cell.station && cell.stationLabel) {
                    seen.set(cell.station, cell.stationLabel);
                }
            }
        }
    }

    return [...seen.entries()];
};
const confirmOpen = ref(false);
const ask = (week: PlannerMonthWeek) => {
    asking.value = week;
    confirmOpen.value = true;
};
const confirm = () => {
    if (asking.value) {
        emit('copy', asking.value, () => {
            confirmOpen.value = false;
        });
    }
};
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4" data-test="planner-month">
        <section
            v-for="week in month.weeks"
            :key="week.start"
            class="flex min-w-0 flex-col gap-3 rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            :aria-labelledby="`week-${week.start}`"
            data-test="planner-month-week"
        >
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h3 :id="`week-${week.start}`" class="text-sm font-semibold">
                    {{ week.label }}
                </h3>
                <StatusBadge
                    v-if="week.status"
                    :status="`roster_${week.status}`"
                    :label="week.statusLabel"
                />
                <span v-else class="text-xs text-muted-foreground">{{
                    week.statusLabel
                }}</span>
                <span
                    v-if="week.approvedToo"
                    class="text-xs text-muted-foreground"
                    >The approved week stays in force until this one is
                    approved.</span
                >
                <div class="flex w-full flex-wrap gap-2 sm:ml-auto sm:w-auto">
                    <Button
                        variant="outline"
                        size="sm"
                        class="min-h-11 sm:min-h-8"
                        :aria-label="`Open ${week.label}`"
                        @click="emit('open', week.start)"
                        >Open week</Button
                    >
                    <Button
                        v-if="week.canCopy"
                        variant="outline"
                        size="sm"
                        class="min-h-11 sm:min-h-8"
                        :aria-label="`Copy ${week.label} to the rest of the month`"
                        data-test="copy-to-month"
                        @click="ask(week)"
                        ><span class="sm:hidden">Copy to rest of month</span
                        ><span class="hidden sm:inline"
                            >Copy to the rest of the month</span
                        ></Button
                    >
                </div>
            </div>

            <p
                v-if="week.rows.length === 0"
                class="text-sm text-muted-foreground"
            >
                No shifts.
            </p>
            <div v-if="week.rows.length > 0" class="hidden lg:block">
                <table class="w-full table-fixed border-collapse text-sm">
                    <caption class="sr-only">
                        Shifts in the
                        {{
                            week.label
                        }}
                    </caption>
                    <thead>
                        <tr class="border-b text-left text-xs">
                            <th scope="col" class="w-44 py-2 pr-3 font-medium">
                                Staff
                            </th>
                            <th
                                v-for="day in week.days"
                                :key="day.date"
                                scope="col"
                                class="px-2 py-2 font-medium"
                                :class="
                                    day.inMonth ? '' : 'text-muted-foreground'
                                "
                            >
                                {{ day.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in week.rows"
                            :key="row.staffUserId"
                            class="border-b align-top last:border-b-0"
                        >
                            <th scope="row" class="py-2 pr-3 text-left">
                                <span class="block font-medium">{{
                                    row.name
                                }}</span>
                                <span
                                    v-if="row.role"
                                    class="block text-xs font-normal text-muted-foreground"
                                    >{{ row.role }}</span
                                >
                            </th>
                            <td
                                v-for="(cells, i) in row.days"
                                :key="i"
                                class="px-2 py-2"
                            >
                                <span v-if="cells.length === 0" class="sr-only"
                                    >No shift</span
                                >
                                <span
                                    v-for="(cell, j) in cells"
                                    :key="j"
                                    class="flex flex-wrap items-center gap-x-1 tabular-nums"
                                    ><span>{{ tight(cell.time) }}</span
                                    ><template v-if="cell.station">
                                        <span
                                            class="rounded border px-1 text-xs text-muted-foreground"
                                            aria-hidden="true"
                                            :title="cell.stationLabel ?? ''"
                                            >{{ cell.station }}</span
                                        ><span class="sr-only"
                                            >, {{ cell.stationLabel }}</span
                                        ></template
                                    ><span
                                        v-if="cell.onCall"
                                        class="text-xs text-muted-foreground"
                                        >On call</span
                                    ></span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p
                    v-if="stationKey(week).length > 0"
                    class="mt-2 text-xs text-muted-foreground"
                    data-test="station-key"
                >
                    <template
                        v-for="([short, full], i) in stationKey(week)"
                        :key="short"
                        ><template v-if="i > 0"> · </template
                        ><span class="font-medium">{{ short }}</span>
                        {{ full }}</template
                    >
                </p>
            </div>
            <!-- Below 1024 px: one card per person, only the days with a shift, so nothing scrolls sideways (TABLE-RULE). -->
            <ul
                v-if="week.rows.length > 0"
                class="flex flex-col gap-2 lg:hidden"
                data-test="planner-month-cards"
            >
                <li
                    v-for="row in week.rows"
                    :key="row.staffUserId"
                    class="rounded-[18px] bg-background p-3 text-sm"
                >
                    <p class="font-medium">
                        {{ row.name
                        }}<span
                            v-if="row.role"
                            class="ml-2 text-xs font-normal text-muted-foreground"
                            >{{ row.role }}</span
                        >
                    </p>
                    <dl class="mt-1 flex flex-col gap-1">
                        <template v-for="(cells, i) in row.days" :key="i">
                            <div
                                v-if="cells.length > 0"
                                class="flex flex-wrap items-baseline gap-x-3"
                            >
                                <dt class="w-24 text-xs text-muted-foreground">
                                    {{ week.days[i]?.label }}
                                </dt>
                                <dd class="min-w-0 tabular-nums">
                                    <span
                                        v-for="(cell, j) in cells"
                                        :key="j"
                                        class="mr-2 inline-flex flex-wrap items-center gap-x-1"
                                        ><span>{{ tight(cell.time) }}</span
                                        ><span
                                            v-if="cell.station"
                                            class="rounded border px-1 text-xs text-muted-foreground"
                                            >{{
                                                cell.stationLabel ??
                                                cell.station
                                            }}</span
                                        ><span
                                            v-if="cell.onCall"
                                            class="text-xs text-muted-foreground"
                                            >On call</span
                                        ></span
                                    >
                                </dd>
                            </div>
                        </template>
                    </dl>
                </li>
            </ul>
        </section>

        <OperationalConfirmDialog
            v-model:open="confirmOpen"
            title="Copy to the rest of the month?"
            description="A week with no roster gets a new draft; a week with a draft gets the shifts added. Weeks waiting for approval or already approved are not changed. Each week is still sent for approval on its own."
            :hero="{
                label: 'Week to copy',
                value: asking?.label,
                detail: asking
                    ? `To every later week of ${month.label}, up to the ${inSentence(lastLabel(asking))}`
                    : '',
            }"
            confirm-label="Copy"
            processing-label="Copying…"
            :processing="copying !== null"
            :error="copyError"
            @confirm="confirm"
        />
    </div>
</template>
