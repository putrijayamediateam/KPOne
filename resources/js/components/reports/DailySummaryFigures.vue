<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { OperationalTable } from '@/components/ui/table';
import { formatDate } from '@/lib/presentation';
import { myr } from '@/types/billing';
import type { ReportResult } from '@/types/reports';

// Daily summary (owner, 28 Dec 2026, Reports ideas 7 and 8): four figures first and the rest behind one button; one net
// figure per column, and a press on a day for how it was made. Every figure is the server's own; nothing is added here.
const props = defineProps<{ result: ReportResult; busy: boolean }>();
const emit = defineEmits<{ page: [page: number] }>();

const R = '(receipt date, MYR)';
const P = '(payout date, MYR)';
const CASH = `Cash net ${R}`;
const NON_CASH = `Non-cash net ${R}`;
const TOTAL = `Total received (Cash + Non-cash) ${R}`;
const PANEL = 'Panel approved (invoice finalisation date, MYR)';
const DUE =
    'Due approved pay-later outstanding (invoice finalisation date, MYR)';
const REFUNDED = `Refunded after completion ${P}`;
const ADJUSTMENTS = 'Panel claim adjustments (confirmation date, MYR)';

const GROUPS: { head: string; lines: [string, string][] }[] = [
    {
        head: 'Cash',
        lines: [
            ['Original', `Cash original ${R}`],
            ['Reversed', `Cash reversed ${R}`],
            ['Net', CASH],
        ],
    },
    {
        head: 'Non-cash',
        lines: [
            ['Original', `Non-cash original ${R}`],
            ['Reversed', `Non-cash reversed ${R}`],
            ['Net', NON_CASH],
        ],
    },
    {
        head: 'Total receipts',
        lines: [
            ['Original', `Total original receipts ${R}`],
            ['Reversed', `Total reversed receipts ${R}`],
            ['Received', TOTAL],
        ],
    },
    {
        head: 'Refunds',
        lines: [
            ['Cash paid', `Cash refunds paid ${P}`],
            [
                'Cash reversed, refund recorded',
                `Cash reversed, refund recorded ${R}`,
            ],
            ['Non-cash paid', `Non-cash refunds paid ${P}`],
            ['After completion', REFUNDED],
        ],
    },
    {
        head: 'Panel and pay later',
        lines: [
            ['Panel approved', PANEL],
            ['Panel claim adjustments', ADJUSTMENTS],
            ['Pay later still owed', DUE],
        ],
    },
];
// Below the xl width there is no room for Refunded: it stays in the day's details and in Show all figures.
const COLUMNS: {
    head: string;
    name: string;
    quiet?: boolean;
    wide?: boolean;
}[] = [
    { head: 'Cash', name: CASH },
    { head: 'Non-cash', name: NON_CASH },
    { head: 'Total received', name: TOTAL },
    { head: 'Panel approved', name: PANEL, quiet: true },
    { head: 'Pay later owed', name: DUE, quiet: true },
    { head: 'Refunded', name: REFUNDED, quiet: true, wide: true },
];

const sen = (value: string | undefined) => Math.round(Number(value) * 100) || 0;
const totalSen = (name: string) => sen(props.result.totals[name]);
const cellSen = (row: string[], name: string) =>
    sen(row[props.result.columns.indexOf(name)]);
// Panel claim adjustments always carry their sign: + or a real minus, zero plain.
const money = (name: string, value: number) =>
    name === ADJUSTMENTS && value > 0 ? `+${myr(value)}` : myr(value);

const tiles = computed(() => [
    {
        label: 'Total received',
        value: totalSen(TOTAL),
        note: `${myr(totalSen(`Total reversed receipts ${R}`))} reversed`,
        hot: true,
    },
    { label: 'Cash', value: totalSen(CASH), note: 'Net of reversals' },
    {
        label: 'Non-cash',
        value: totalSen(NON_CASH),
        note: 'Every other payment method',
    },
    {
        label: 'Panel approved',
        value: totalSen(PANEL),
        note: `${myr(totalSen(DUE))} pay later still owed`,
    },
]);

const showAll = ref(false);
const breakdown = ref<'panel' | 'due' | null>(null);
const breakdownRows = computed(() =>
    breakdown.value === 'panel'
        ? (props.result.breakdowns?.panel ?? []).map((item) => ({
              name: item.name,
              count: item.invoices,
              amount: item.amount,
          }))
        : (props.result.breakdowns?.due ?? []).map((item) => ({
              name: item.label,
              count: item.bills,
              amount: item.amount,
          })),
);
const counted = (count: number) => {
    const word = breakdown.value === 'panel' ? 'invoice' : 'bill';

    return `${count} ${word}${count === 1 ? '' : 's'}`;
};
const breakdownCount = computed(() =>
    breakdownRows.value.reduce((sum, item) => sum + item.count, 0),
);

const open = ref<string | null>(null);
watch(
    () => props.result,
    () => (open.value = null),
);

const PILL =
    'inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-full bg-muted px-4 text-[13px] font-medium hover:bg-muted/70 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11';
</script>

<template>
    <section
        aria-label="Totals"
        class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
    >
        <dl class="grid grid-cols-2 gap-2.5 xl:grid-cols-4">
            <div
                v-for="tile in tiles"
                :key="tile.label"
                class="min-w-0 rounded-xl px-4 py-3"
                :class="
                    tile.hot
                        ? 'bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))]'
                        : 'bg-muted/50'
                "
            >
                <dt class="text-[12.5px] text-muted-foreground">
                    {{ tile.label }}
                </dt>
                <dd
                    class="mt-0.5 text-xl font-semibold tracking-tight whitespace-nowrap tabular-nums max-sm:text-[17px]"
                >
                    {{ myr(tile.value) }}
                </dd>
                <dd class="text-xs text-muted-foreground">{{ tile.note }}</dd>
            </div>
        </dl>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <button
                type="button"
                :class="PILL"
                :aria-expanded="showAll"
                @click="showAll = !showAll"
            >
                {{ showAll ? 'Hide figures' : 'Show all figures'
                }}<ChevronDown
                    class="size-4 transition-transform"
                    :class="showAll ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
            <button
                v-for="item in [
                    { key: 'panel' as const, label: 'Panel by Panel' },
                    { key: 'due' as const, label: 'Pay later by week' },
                ]"
                :key="item.key"
                type="button"
                :class="PILL"
                :aria-expanded="breakdown === item.key"
                @click="breakdown = breakdown === item.key ? null : item.key"
            >
                {{ item.label
                }}<ChevronDown
                    class="size-4 transition-transform"
                    :class="breakdown === item.key ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
        </div>
        <div
            v-if="showAll"
            class="mt-4 grid gap-x-8 gap-y-4 sm:grid-cols-2 xl:grid-cols-5"
            data-testid="all-figures"
        >
            <dl
                v-for="group in GROUPS"
                :key="group.head"
                class="grid content-start gap-1 text-[13px] tabular-nums"
            >
                <dt class="font-semibold">{{ group.head }}</dt>
                <dd
                    v-for="[label, name] in group.lines"
                    :key="name"
                    class="flex justify-between gap-3"
                >
                    <span class="text-muted-foreground">{{ label }}</span
                    ><span class="whitespace-nowrap">{{
                        money(name, totalSen(name))
                    }}</span>
                </dd>
            </dl>
        </div>
        <ul
            v-if="breakdown"
            class="mt-4 max-w-xl divide-y text-sm tabular-nums"
            :aria-label="
                breakdown === 'panel' ? 'Panel by Panel' : 'Pay later by week'
            "
            data-testid="report-breakdown"
        >
            <li
                v-for="(item, i) in breakdownRows"
                :key="i"
                class="grid grid-cols-[1fr_auto_8rem] gap-4 py-2"
            >
                <span class="min-w-0 font-medium wrap-anywhere">{{
                    item.name
                }}</span
                ><span class="text-muted-foreground">{{
                    counted(item.count)
                }}</span
                ><span class="text-right whitespace-nowrap">{{
                    myr(sen(item.amount))
                }}</span>
            </li>
            <li
                v-if="breakdownRows.length"
                class="grid grid-cols-[1fr_auto_8rem] gap-4 border-t-2 py-2 font-semibold"
                data-testid="breakdown-total-row"
            >
                <span>Total</span
                ><span class="font-normal text-muted-foreground">{{
                    counted(breakdownCount)
                }}</span
                ><span class="text-right whitespace-nowrap">{{
                    myr(totalSen(breakdown === 'panel' ? PANEL : DUE))
                }}</span>
            </li>
            <li v-else class="py-2 text-muted-foreground">
                Nothing in this period.
            </li>
        </ul>
    </section>

    <section
        aria-labelledby="daily-summary-days"
        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
    >
        <h2
            id="daily-summary-days"
            class="mb-2 flex flex-wrap items-center gap-2 text-[17px] font-semibold tracking-tight"
        >
            Daily summary
            <span class="text-[13px] font-normal text-muted-foreground"
                >{{ result.count }}
                {{ result.count === 1 ? 'day' : 'days' }}</span
            >
        </h2>
        <OperationalTable
            label="Daily summary"
            :columns="COLUMNS.length + 2"
            fit
            class="rounded-none border-0 tabular-nums shadow-none max-xl:[&_td]:px-1.5! max-xl:[&_th]:px-1.5! [&_thead]:bg-transparent"
            min-width="760px"
            :empty="!result.rows.length"
            empty-message="Nothing in this period."
        >
            <template #head>
                <tr class="text-xs text-muted-foreground">
                    <th class="p-2 text-left font-medium">Date</th>
                    <th
                        v-for="column in COLUMNS"
                        :key="column.name"
                        class="p-2 text-right font-medium whitespace-nowrap"
                        :class="column.wide ? 'max-xl:hidden' : ''"
                    >
                        {{ column.head }}
                    </th>
                    <th class="w-10" aria-label="Details"></th>
                </tr>
            </template>
            <template #body>
                <template v-for="row in result.rows" :key="row[0]">
                    <tr
                        class="cursor-pointer border-b"
                        @click="open = open === row[0] ? null : row[0]"
                    >
                        <td class="p-2 font-medium whitespace-nowrap">
                            {{ formatDate(row[0]) }}
                        </td>
                        <td
                            v-for="column in COLUMNS"
                            :key="column.name"
                            class="p-2 text-right whitespace-nowrap"
                            :class="{
                                'font-semibold': column.name === TOTAL,
                                'max-xl:hidden': column.wide,
                            }"
                        >
                            {{
                                column.quiet && !cellSen(row, column.name)
                                    ? '—'
                                    : myr(cellSen(row, column.name))
                            }}<span
                                v-if="
                                    column.name === PANEL &&
                                    cellSen(row, ADJUSTMENTS)
                                "
                                class="block text-xs text-muted-foreground"
                                >{{
                                    money(
                                        ADJUSTMENTS,
                                        cellSen(row, ADJUSTMENTS),
                                    )
                                }}
                                adjusted</span
                            >
                        </td>
                        <td class="text-right">
                            <button
                                type="button"
                                class="inline-flex size-8 cursor-pointer items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:size-11"
                                :aria-expanded="open === row[0]"
                                :aria-label="`Details for ${formatDate(row[0])}`"
                            >
                                <ChevronDown
                                    class="size-4 text-muted-foreground transition-transform"
                                    :class="open === row[0] ? 'rotate-180' : ''"
                                    aria-hidden="true"
                                />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="open === row[0]" class="border-b bg-muted/40">
                        <td :colspan="COLUMNS.length + 2" class="px-4 py-3">
                            <div
                                class="grid gap-x-8 gap-y-4 sm:grid-cols-2 xl:grid-cols-5"
                            >
                                <dl
                                    v-for="group in GROUPS"
                                    :key="group.head"
                                    class="grid content-start gap-1 text-[13px]"
                                >
                                    <dt class="font-semibold">
                                        {{ group.head }}
                                    </dt>
                                    <dd
                                        v-for="[label, name] in group.lines"
                                        :key="name"
                                        class="flex justify-between gap-3"
                                    >
                                        <span class="text-muted-foreground">{{
                                            label
                                        }}</span
                                        ><span class="whitespace-nowrap">{{
                                            money(name, cellSen(row, name))
                                        }}</span>
                                    </dd>
                                </dl>
                            </div>
                        </td>
                    </tr>
                </template>
                <tr
                    class="border-t-2 font-semibold"
                    data-testid="report-total-row"
                >
                    <td class="p-2 whitespace-nowrap">
                        {{ result.pages > 1 ? 'Total, all days' : 'Total' }}
                    </td>
                    <td
                        v-for="column in COLUMNS"
                        :key="column.name"
                        class="p-2 text-right whitespace-nowrap"
                        :class="column.wide ? 'max-xl:hidden' : ''"
                    >
                        {{ myr(totalSen(column.name)) }}
                    </td>
                </tr>
            </template>
        </OperationalTable>
        <nav
            v-if="result.pages > 1"
            class="mt-3 flex items-center justify-between gap-3 text-[13px] text-muted-foreground tabular-nums"
            aria-label="Report pages"
        >
            <Button
                variant="outline"
                class="rounded-full"
                :disabled="busy || result.page <= 1"
                @click="emit('page', result.page - 1)"
                >Previous</Button
            >
            Page {{ result.page }} of {{ result.pages }}
            <Button
                variant="outline"
                class="rounded-full"
                :disabled="busy || result.page >= result.pages"
                @click="emit('page', result.page + 1)"
                >Next</Button
            >
        </nav>
    </section>
</template>
