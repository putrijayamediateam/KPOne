<script setup lang="ts">
import ReportPages from '@/components/reports/ReportPages.vue';
import { OperationalTable } from '@/components/ui/table';
import { formatDate } from '@/lib/presentation';
import { localTime } from '@/lib/report-cells';
import { myr, myrNoBreak } from '@/types/billing';
import type { InvoiceReportResult } from '@/types/reports';

// Invoice detail (owner, 28 Dec 2026, Reports idea 9): who pays each invoice and what is still owed. Pay later and due
// now share one "Still owed" figure, with the pay-later part named under it.
defineProps<{ result: InvoiceReportResult; busy: boolean }>();
const emit = defineEmits<{ page: [page: number] }>();

type Money = {
    panelSen: number;
    panelAdjustmentSen: number;
    deferredSen: number;
    dueSen: number;
};

const quiet = (sen: number) => (sen === 0 ? '—' : myr(sen));
// PCA-3 (Daniel): the Panel adjustment reads as one signed form everywhere: + or a real minus.
const adjusted = (sen: number) =>
    sen > 0 ? `+${myrNoBreak(sen)}` : myrNoBreak(sen);
const owed = (row: Money) => row.deferredSen + row.dueSen;
const owedNote = (row: Money) =>
    row.deferredSen === 0
        ? ''
        : row.dueSen === 0
          ? 'Pay later'
          : `${myr(row.deferredSen)} pay later, ${myr(row.dueSen)} due now`;
</script>

<template>
    <section
        aria-labelledby="invoice-detail-rows"
        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
    >
        <h2
            id="invoice-detail-rows"
            class="mb-2 flex flex-wrap items-center gap-2 text-[17px] font-semibold tracking-tight"
        >
            Invoice detail
            <span class="text-[13px] font-normal text-muted-foreground"
                >{{ result.count }}
                {{ result.count === 1 ? 'invoice' : 'invoices' }}</span
            >
        </h2>
        <OperationalTable
            label="Invoice detail"
            :columns="8"
            fit
            class="rounded-none border-0 tabular-nums shadow-none max-xl:[&_td]:px-1! max-xl:[&_td]:text-[13px]! max-xl:[&_th]:px-1! [&_thead]:bg-transparent"
            min-width="680px"
            :empty="!result.rows.length"
            empty-message="No finalised invoices match these filters."
        >
            <template #head>
                <tr class="text-xs text-muted-foreground">
                    <th class="font-medium">Finalised</th>
                    <th class="font-medium">Patient</th>
                    <th class="font-medium">Invoice</th>
                    <th class="font-medium">Paid by</th>
                    <th class="text-right font-medium">Invoice total</th>
                    <th class="text-right font-medium">Patient paid</th>
                    <th class="text-right font-medium">Panel</th>
                    <th class="text-right font-medium">Still owed</th>
                </tr>
            </template>
            <template #body>
                <tr
                    v-for="row in result.rows"
                    :key="row.invoiceNumber"
                    class="align-top"
                >
                    <td class="whitespace-nowrap">
                        <span class="block">{{
                            formatDate(row.finalizedAt.slice(0, 10))
                        }}</span
                        ><span class="block text-xs text-muted-foreground">{{
                            localTime(row.finalizedAt)
                        }}</span>
                    </td>
                    <td>
                        <span class="block font-medium wrap-anywhere">{{
                            row.patientName
                        }}</span
                        ><span class="block text-xs text-muted-foreground">{{
                            row.patientNumber
                        }}</span>
                    </td>
                    <td>
                        <span class="block">{{ row.invoiceNumber }}</span
                        ><span
                            class="block text-xs whitespace-nowrap text-muted-foreground"
                            ><span class="max-xl:sr-only">Visit </span
                            >{{ row.visitNumber }}</span
                        >
                    </td>
                    <td>
                        <span
                            v-for="method in row.methods"
                            :key="method.id"
                            class="block"
                            >{{
                                row.methods.length > 1
                                    ? `${method.name} ${myrNoBreak(method.amountSen)}`
                                    : method.name
                            }}</span
                        ><span
                            v-if="!row.methods.length"
                            class="text-muted-foreground"
                            >{{ row.panelSen ? 'Panel only' : '—' }}</span
                        >
                    </td>
                    <td class="text-right font-semibold whitespace-nowrap">
                        {{ myr(row.netSen) }}
                    </td>
                    <td class="text-right whitespace-nowrap">
                        {{ quiet(row.receivedSen) }}
                    </td>
                    <td class="text-right">
                        <span class="whitespace-nowrap">{{
                            quiet(row.panelSen)
                        }}</span
                        ><span
                            v-if="row.panelAdjustmentSen"
                            class="block text-xs text-muted-foreground"
                            >includes
                            {{ adjusted(row.panelAdjustmentSen) }}
                            adjusted</span
                        >
                    </td>
                    <td class="text-right">
                        <span class="whitespace-nowrap">{{
                            quiet(owed(row))
                        }}</span
                        ><span
                            v-if="owedNote(row)"
                            class="block text-xs text-muted-foreground"
                            >{{ owedNote(row) }}</span
                        >
                    </td>
                </tr>
                <tr
                    class="border-t-2 align-top font-semibold"
                    data-testid="report-total-row"
                >
                    <td colspan="4">
                        {{ result.pages > 1 ? 'Total, all invoices' : 'Total' }}
                        <span
                            class="block text-[13px] font-normal text-muted-foreground"
                            >{{
                                result.methods.length
                                    ? result.methods
                                          .map(
                                              (method) =>
                                                  `${method.name} ${myr(method.amountSen)}`,
                                          )
                                          .join(' · ')
                                    : 'No linked receipts.'
                            }}</span
                        >
                    </td>
                    <td class="text-right whitespace-nowrap">
                        {{ myr(result.totals.netSen) }}
                    </td>
                    <td class="text-right whitespace-nowrap">
                        {{ myr(result.totals.receivedSen) }}
                    </td>
                    <td class="text-right">
                        <span class="whitespace-nowrap">{{
                            myr(result.totals.panelSen)
                        }}</span
                        ><span
                            v-if="result.totals.panelAdjustmentSen"
                            class="block text-xs font-normal text-muted-foreground"
                            >includes
                            {{ adjusted(result.totals.panelAdjustmentSen) }}
                            adjusted</span
                        >
                    </td>
                    <td class="text-right">
                        <span class="whitespace-nowrap">{{
                            myr(owed(result.totals))
                        }}</span
                        ><span
                            v-if="owedNote(result.totals)"
                            class="block text-xs font-normal text-muted-foreground"
                            >{{ owedNote(result.totals) }}</span
                        >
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
