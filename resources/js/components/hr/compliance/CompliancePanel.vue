<script setup lang="ts">
// HR-5b planner warnings (HR-PLAN 12.6, Daniel's early look): a worded chip in warning tone opens the list in a side
// panel; each line names the person, the day and the rule. Warnings only, never a refusal. Fair rotation is counts.
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { StatusBadge } from '@/components/ui/status';

export type Compliance = {
    setUp: boolean;
    warnings: { kind: string; count: number; message: string }[];
    rotation: {
        month: string;
        rows: {
            name: string;
            weekends: number;
            holidays: number;
            nights: number;
        }[];
    };
};

const props = defineProps<{ compliance: Compliance; branch: string }>();
const open = ref(false);
// The chip counts breaches; merged lines carry their count (Daniel, HR-5b).
const count = computed(() =>
    props.compliance.warnings.reduce((n, w) => n + (w.count ?? 1), 0),
);
const chip = computed(() =>
    count.value === 1
        ? '1 compliance warning'
        : `${count.value} compliance warnings`,
);
const groupCount = (kind: string) =>
    props.compliance.warnings
        .filter((w) => w.kind === kind)
        .reduce((n, w) => n + (w.count ?? 1), 0);
const groups: { kind: string; title: string }[] = [
    { kind: 'coverage', title: 'Doctor cover' },
    { kind: 'days_in_row', title: 'Days in a row' },
    { kind: 'rest', title: 'Rest between shifts' },
    { kind: 'hours', title: 'Planned hours' },
];
</script>

<template>
    <div class="flex flex-wrap items-center gap-2" data-test="compliance">
        <template v-if="compliance.setUp">
            <StatusBadge
                v-if="count > 0"
                status="compliance"
                :label="chip"
                tone="warning"
                data-test="compliance-chip"
            />
            <span v-else class="text-sm text-muted-foreground"
                >No compliance warnings</span
            >
        </template>
        <span v-else class="text-sm text-muted-foreground"
            >Compliance rules are not set up yet.</span
        >
        <Button
            variant="outline"
            size="sm"
            class="max-lg:min-h-11"
            data-test="compliance-open"
            @click="open = true"
            >{{ count > 0 ? 'Show warnings' : 'Fair rotation' }}</Button
        >
    </div>

    <Sheet v-model:open="open">
        <SheetContent
            class="w-full gap-0 overflow-y-auto sm:max-w-lg"
            data-test="compliance-sheet"
        >
            <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                <SheetTitle>Compliance · {{ branch }}</SheetTitle>
                <SheetDescription class="sr-only"
                    >Warnings only. They don't stop you saving or sending the
                    roster. Other branches and other weeks count only once
                    approved.</SheetDescription
                >
            </SheetHeader>
            <div class="flex flex-1 flex-col gap-3 px-4 pb-4 text-sm">
                <!-- Owner picked A (9 Dec 2026): a blue band, each group in a soft box with its count. -->
                <div
                    class="rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                    data-test="compliance-band"
                >
                    <p class="text-[12.5px] text-white/85">
                        Compliance · {{ branch }}
                    </p>
                    <p class="text-xl font-extrabold">
                        {{
                            !compliance.setUp
                                ? 'Rules not set up yet'
                                : count > 0
                                  ? chip
                                  : 'No compliance warnings'
                        }}
                    </p>
                    <p class="mt-1.5 flex flex-wrap gap-1.5">
                        <span
                            v-for="c in [
                                'Warnings only',
                                'They don\'t stop you saving or sending',
                                'Other branches count once approved',
                            ]"
                            :key="c"
                            class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                            >{{ c }}</span
                        >
                    </p>
                </div>
                <p
                    v-if="!compliance.setUp"
                    class="rounded-[18px] bg-muted/50 px-4 py-3 text-muted-foreground"
                >
                    Director or HR Manager set the opening hours, doctor cover
                    and work-hour limits under Minimum staffing.
                </p>
                <p
                    v-else-if="count === 0"
                    class="rounded-[18px] bg-muted/50 px-4 py-3 text-muted-foreground"
                >
                    Nothing in this week goes against the rules set.
                </p>
                <template v-for="g in groups" :key="g.kind">
                    <section
                        v-if="
                            compliance.warnings.some((w) => w.kind === g.kind)
                        "
                        :aria-label="g.title"
                        class="flex flex-col gap-1 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <h3 class="flex items-center gap-2 font-semibold">
                            {{ g.title }}
                            <span
                                class="rounded-full bg-primary px-2 text-[11px] font-semibold text-primary-foreground tabular-nums"
                                >{{ groupCount(g.kind) }}</span
                            >
                        </h3>
                        <ul class="flex flex-col" data-test="compliance-list">
                            <li
                                v-for="w in compliance.warnings.filter(
                                    (x) => x.kind === g.kind,
                                )"
                                :key="w.message"
                                class="border-b border-border/60 py-1.5 break-words last:border-0"
                            >
                                {{ w.message }}
                            </li>
                        </ul>
                    </section>
                </template>
                <section
                    aria-labelledby="rotation-title"
                    data-test="rotation"
                    class="flex flex-col gap-1 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <h3 id="rotation-title" class="font-semibold">
                        Fair rotation · {{ compliance.rotation.month }}
                    </h3>
                    <p class="text-xs text-muted-foreground">
                        Resident doctors' shifts at {{ branch }} this month:
                        approved weeks and this week as planned. Counts only.
                    </p>
                    <p
                        v-if="!compliance.rotation.rows.length"
                        class="mt-1 text-muted-foreground"
                    >
                        No resident doctor shifts this month yet.
                    </p>
                    <table v-else class="mt-1 w-full table-fixed text-left">
                        <caption class="sr-only">
                            Fair rotation counts
                        </caption>
                        <thead>
                            <tr class="text-xs text-muted-foreground">
                                <th scope="col" class="py-1.5 pr-2 font-normal">
                                    Doctor
                                </th>
                                <th
                                    scope="col"
                                    class="w-[4.5rem] py-1.5 pr-2 text-right font-normal"
                                >
                                    Weekends
                                </th>
                                <th
                                    scope="col"
                                    class="w-[4.5rem] py-1.5 pr-2 text-right font-normal"
                                >
                                    Public holidays
                                </th>
                                <th
                                    scope="col"
                                    class="w-12 py-1.5 text-right font-normal"
                                >
                                    Nights
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="r in compliance.rotation.rows"
                                :key="r.name"
                                class="border-t border-border/60"
                            >
                                <th
                                    scope="row"
                                    class="truncate py-1.5 pr-2 font-normal"
                                    :title="r.name"
                                >
                                    {{ r.name }}
                                </th>
                                <td class="py-1.5 pr-2 text-right tabular-nums">
                                    {{ r.weekends }}
                                </td>
                                <td class="py-1.5 pr-2 text-right tabular-nums">
                                    {{ r.holidays }}
                                </td>
                                <td class="py-1.5 text-right tabular-nums">
                                    {{ r.nights }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-test="compliance-foot"
            >
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 flex-1"
                    @click="open = false"
                    >Close</Button
                >
            </div>
        </SheetContent>
    </Sheet>
</template>
