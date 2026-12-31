<script setup lang="ts">
// HR-5b planner warnings, shown inside the Checks pop-up (owner, 28 Dec 2026: no more side panels); each line names the
// person, the day and the rule. Warnings only, never a refusal. Fair rotation is counts.
import { computed } from 'vue';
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
    <div class="flex flex-col gap-3 text-sm" data-test="compliance">
        <p class="sr-only">
            Warnings only. They don't stop you saving or sending the roster.
        </p>
        <p v-if="!compliance.setUp" class="text-muted-foreground">
            No limits set yet. Set the opening hours, doctor cover and work-hour
            limits under Minimum staffing and rules.
        </p>
        <p v-else-if="count === 0" class="text-muted-foreground">
            Nothing in this week goes against the rules set.
        </p>
        <StatusBadge
            v-else
            status="compliance"
            class="w-fit"
            :label="chip"
            tone="warning"
            data-test="compliance-chip"
        />
        <template v-for="g in groups" :key="g.kind">
            <section
                v-if="compliance.warnings.some((w) => w.kind === g.kind)"
                :aria-label="g.title"
                class="flex flex-col gap-1 rounded-[14px] bg-muted/50 px-3.5 py-3"
            >
                <h3 class="flex items-center gap-2 font-semibold">
                    {{ g.title }}
                    <span
                        class="rounded-full bg-primary px-2 text-xs font-semibold text-primary-foreground tabular-nums"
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
            class="flex flex-col gap-1 rounded-[14px] bg-muted/50 px-3.5 py-3"
        >
            <h3 id="rotation-title" class="font-semibold">
                Fair rotation · {{ compliance.rotation.month }}
            </h3>
            <p class="text-xs text-muted-foreground">
                Resident doctors' shifts at {{ branch }} this month: approved
                weeks and this week as planned. Counts only.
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
        <p v-if="compliance.setUp" class="text-xs text-muted-foreground">
            Other branches and other weeks count once approved.
        </p>
    </div>
</template>
