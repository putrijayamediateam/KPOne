<script setup lang="ts">
import ReportPages from '@/components/reports/ReportPages.vue';
import { OperationalTable } from '@/components/ui/table';
import type { ReportResult } from '@/types/reports';

// Stock movement (owner, 28 Dec 2026, Reports idea 11): whole numbers, a dash for nothing, and the unit beside the
// closing quantity. A part quantity still shows its decimals, and the CSV keeps all three.
const props = defineProps<{ result: ReportResult; busy: boolean }>();
const emit = defineEmits<{ page: [page: number] }>();

const COLUMNS = [
    { head: 'Opening', name: 'Opening quantity' },
    { head: 'Received', name: 'Received quantity' },
    { head: 'Dispensed', name: 'Dispensed quantity' },
    { head: 'Adjusted', name: 'Adjusted quantity (net)' },
    { head: 'Transferred', name: 'Transferred quantity (net)' },
];

const at = (row: string[], name: string) =>
    row[props.result.columns.indexOf(name)];
const quantity = (value: string) =>
    Number(value)
        .toLocaleString('en-MY', { maximumFractionDigits: 3 })
        .replace('-', '−');
const quiet = (value: string) => (Number(value) === 0 ? '—' : quantity(value));
</script>

<template>
    <section
        aria-labelledby="stock-movement-rows"
        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
    >
        <h2
            id="stock-movement-rows"
            class="mb-2 flex flex-wrap items-center gap-2 text-[17px] font-semibold tracking-tight"
        >
            Stock movement
            <span class="text-[13px] font-normal text-muted-foreground"
                >{{ result.count }}
                {{ result.count === 1 ? 'item' : 'items' }}</span
            >
        </h2>
        <OperationalTable
            label="Stock movement"
            :columns="COLUMNS.length + 2"
            fit
            class="rounded-none border-0 tabular-nums shadow-none max-xl:[&_td]:px-1.5! max-xl:[&_th]:px-1.5! [&_thead]:bg-transparent"
            min-width="680px"
            :empty="!result.rows.length"
            empty-message="No stock moved at this branch up to the end of this period."
        >
            <template #head>
                <tr class="text-xs text-muted-foreground">
                    <th class="font-medium">Item</th>
                    <th
                        v-for="column in COLUMNS"
                        :key="column.name"
                        class="text-right font-medium"
                    >
                        {{ column.head }}
                    </th>
                    <th class="text-right font-medium">Closing</th>
                </tr>
            </template>
            <template #body>
                <tr v-for="row in result.rows" :key="at(row, 'SKU')">
                    <td>
                        <span class="block font-medium wrap-anywhere">{{
                            at(row, 'Item')
                        }}</span
                        ><span class="block text-xs text-muted-foreground">{{
                            at(row, 'SKU')
                        }}</span>
                    </td>
                    <td
                        v-for="column in COLUMNS"
                        :key="column.name"
                        class="text-right whitespace-nowrap"
                    >
                        {{ quiet(at(row, column.name)) }}
                    </td>
                    <td class="text-right whitespace-nowrap">
                        <span class="font-semibold"
                            >{{ quantity(at(row, 'Closing quantity'))
                            }}<span class="font-normal text-muted-foreground">{{
                                ` ${at(row, 'Stock unit')}`
                            }}</span></span
                        >
                    </td>
                </tr>
            </template>
        </OperationalTable>
        <!-- The server refuses the whole report when an item does not add up, so this can only be true. -->
        <p
            v-if="
                result.rows.length &&
                result.rows.every((row) => at(row, 'Reconciles') === 'Yes')
            "
            class="mt-3 text-[13px] text-muted-foreground"
        >
            ✓ Every item adds up: opening + received − dispensed + adjusted +
            transferred = closing.
        </p>
        <ReportPages
            :page="result.page"
            :pages="result.pages"
            :busy="busy"
            @page="emit('page', $event)"
        />
    </section>
</template>
