<script setup lang="ts">
import { computed } from 'vue';
import ReportPages from '@/components/reports/ReportPages.vue';
import { OperationalTable } from '@/components/ui/table';
import { formatDate } from '@/lib/presentation';
import { localTime } from '@/lib/report-cells';
import { myr } from '@/types/billing';
import type { ReportResult } from '@/types/reports';

// Receipt detail (owner, 28 Dec 2026, Reports idea 9): one net amount per receipt, with what was taken, reversed or
// refunded under it only when there is any. Every figure is the server's own.
const props = defineProps<{ result: ReportResult; busy: boolean }>();
const emit = defineEmits<{ page: [page: number] }>();

const sen = (value: string | undefined) => Math.round(Number(value) * 100) || 0;
const totalSen = (name: string) => sen(props.result.totals[name]);
const rows = computed(() =>
    props.result.rows.map((row) => {
        const cell = (name: string) =>
            row[props.result.columns.indexOf(name)] ?? '';
        const method = cell('Payment method (receipt snapshot)');
        const kind = cell('Classification (current)');

        return {
            key: cell('Row'),
            at: cell('Local receipt date/time'),
            patient: cell('Patient name (current)'),
            patientNumber: cell('KPJaya patient number'),
            invoice: cell('Invoice number(s)'),
            visit: cell('Visit number(s)'),
            method,
            // "Cash" under "Cash" says nothing new.
            kind: kind === method ? '' : kind,
            posted: cell('Status') === 'Posted',
            taken: sen(cell('Original receipt (MYR)')),
            reversed: sen(cell('Reversed (MYR)')),
            net: sen(cell('Net received (MYR)')),
            refunded: sen(cell('Refunded after completion (MYR)')),
        };
    }),
);
const totals = computed(() =>
    [
        ['Cash', 'Cash net received (MYR)'],
        ['Non-cash', 'Non-cash net received (MYR)'],
        ['Taken', 'Original receipts (MYR)'],
        ['Reversed', 'Reversed receipts (MYR)'],
        ['Refunded after completion', 'Refunded after completion (MYR)'],
    ].map(([label, name]) => `${label} ${myr(totalSen(name))}`),
);
</script>

<template>
    <section
        aria-labelledby="receipt-detail-rows"
        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
    >
        <h2
            id="receipt-detail-rows"
            class="mb-2 flex flex-wrap items-center gap-2 text-[17px] font-semibold tracking-tight"
        >
            Receipt detail
            <span class="text-[13px] font-normal text-muted-foreground"
                >{{ result.count }}
                {{ result.count === 1 ? 'receipt' : 'receipts' }}</span
            >
        </h2>
        <OperationalTable
            label="Receipt detail"
            :columns="6"
            fit
            class="rounded-none border-0 tabular-nums shadow-none max-xl:[&_td]:px-1.5! max-xl:[&_th]:px-1.5! [&_thead]:bg-transparent"
            min-width="680px"
            :empty="!result.rows.length"
            empty-message="Nothing in this period."
        >
            <template #head>
                <tr class="text-xs text-muted-foreground">
                    <th class="font-medium">Received</th>
                    <th class="font-medium">Patient</th>
                    <th class="font-medium">Invoice</th>
                    <th class="font-medium">Method</th>
                    <th class="font-medium">Status</th>
                    <th class="text-right font-medium">Net received</th>
                </tr>
            </template>
            <template #body>
                <tr v-for="row in rows" :key="row.key" class="align-top">
                    <td class="whitespace-nowrap">
                        <span class="block">{{
                            formatDate(row.at.slice(0, 10))
                        }}</span
                        ><span class="block text-xs text-muted-foreground">{{
                            localTime(row.at)
                        }}</span>
                    </td>
                    <td>
                        <span class="block font-medium wrap-anywhere">{{
                            row.patient
                        }}</span
                        ><span class="block text-xs text-muted-foreground">{{
                            row.patientNumber
                        }}</span>
                    </td>
                    <td>
                        <span class="block">{{ row.invoice }}</span
                        ><span class="block text-xs text-muted-foreground"
                            >Visit {{ row.visit }}</span
                        >
                    </td>
                    <td>
                        <span class="block">{{ row.method }}</span
                        ><span
                            v-if="row.kind"
                            class="block text-xs text-muted-foreground"
                            >{{ row.kind }}</span
                        >
                    </td>
                    <td>
                        <span
                            class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :class="
                                row.posted
                                    ? 'bg-muted text-muted-foreground'
                                    : 'bg-destructive/10 text-destructive'
                            "
                            >{{ row.posted ? 'Posted' : 'Reversed' }}</span
                        >
                    </td>
                    <td class="text-right">
                        <span class="block font-semibold whitespace-nowrap">{{
                            myr(row.net)
                        }}</span
                        ><span
                            v-if="row.reversed"
                            class="block text-xs text-muted-foreground"
                            >{{ myr(row.taken) }} taken,
                            {{ myr(row.reversed) }} reversed</span
                        ><span
                            v-if="row.refunded"
                            class="block text-xs text-muted-foreground"
                            >{{ myr(row.refunded) }} refunded after
                            completion</span
                        >
                    </td>
                </tr>
                <tr
                    class="border-t-2 font-semibold"
                    data-testid="report-total-row"
                >
                    <td colspan="5">
                        {{ result.pages > 1 ? 'Total, all receipts' : 'Total' }}
                        <span
                            class="block text-[13px] font-normal text-muted-foreground"
                            >{{ totals.join(' · ') }}</span
                        >
                    </td>
                    <td class="text-right whitespace-nowrap">
                        {{ myr(totalSen('Net received (MYR)')) }}
                    </td>
                </tr>
            </template>
        </OperationalTable>
        <ReportPages
            :page="result.page"
            :pages="result.pages"
            :busy="busy"
            @page="emit('page', $event)"
        />
    </section>
</template>
