<script setup lang="ts">
import type { ReportColumn } from '@/components/inventory/InventoryReportCard.vue';

/** Owner, 21 Dec 2026 (prototype): an extra table of a report, as a white card under the report. */
defineProps<{
    title: string;
    note?: string;
    cols: ReportColumn[];
    rows: string[][];
    emptyText?: string;
}>();
</script>

<template>
    <section
        class="flex min-w-0 flex-col gap-2 rounded-[18px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
        data-testid="inventory-report-table"
    >
        <div>
            <h2 class="text-base font-semibold">{{ title }}</h2>
            <p v-if="note" class="text-xs text-muted-foreground">{{ note }}</p>
        </div>
        <div v-if="rows.length" class="overflow-x-auto">
            <table class="w-full border-collapse text-[13px]">
                <thead>
                    <tr class="text-left text-muted-foreground">
                        <th
                            v-for="col in cols"
                            :key="col.h"
                            class="border-b border-border px-2 py-2 font-medium"
                            :class="col.right ? 'text-right' : ''"
                        >
                            {{ col.h }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(row, r) in rows"
                        :key="r"
                        class="border-b border-border/60 last:border-0"
                    >
                        <td
                            v-for="(cell, c) in row"
                            :key="c"
                            class="px-2 py-2.5 tabular-nums"
                            :class="[
                                cols[c]?.right ? 'text-right' : '',
                                c === 0 ? 'font-semibold' : '',
                            ]"
                        >
                            {{ cell }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else class="py-1 text-[13px] text-muted-foreground">
            {{ emptyText ?? 'Nothing here for this period.' }}
        </p>
    </section>
</template>
