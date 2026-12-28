<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed, ref, shallowRef, watch } from 'vue';
import ReportPages from '@/components/reports/ReportPages.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { OperationalTable } from '@/components/ui/table';
import { myr } from '@/types/billing';
import type { ReportResult } from '@/types/reports';

// Panel summary (owner, 28 Dec 2026, Reports idea 10): one screen. What each Panel still has to pay by age first, then
// one row per Panel; a press on a row shows its ages. Every figure is the server's own; nothing is added here.
const props = defineProps<{ result: ReportResult; busy: boolean }>();
const emit = defineEmits<{ page: [page: number] }>();

const OUTSTANDING = 'Accepted outstanding (MYR)';
const KINDS = [
    {
        label: 'Accepted, not paid',
        total: OUTSTANDING,
        ages: [
            'Claim outstanding 0-30 days (MYR)',
            'Claim outstanding 31-60 days (MYR)',
            'Claim outstanding 61-90 days (MYR)',
            'Claim outstanding over 90 days (MYR)',
        ],
    },
    {
        label: 'Not claimed yet',
        total: 'Unclaimed responsibility (MYR)',
        ages: [
            'Unclaimed 0-30 days (MYR)',
            'Unclaimed 31-60 days (MYR)',
            'Unclaimed 61-90 days (MYR)',
            'Unclaimed over 90 days (MYR)',
        ],
    },
    {
        label: 'Awaiting decision',
        total: 'Awaiting decision (MYR)',
        ages: [
            'Awaiting decision 0-30 days (MYR)',
            'Awaiting decision 31-60 days (MYR)',
            'Awaiting decision 61-90 days (MYR)',
            'Awaiting decision over 90 days (MYR)',
        ],
    },
];
const AGES = ['0 to 30 days', '31 to 60 days', '61 to 90 days', 'Over 90 days'];
// Blue, and darker means older (owner, 8 Dec 2026).
const SHADES = ['#b5d4f4', '#5aa1f0', '#007aff', '#0b4fa0'];
const INVOICES = 'Approved invoices';
const COLUMNS = [
    { head: 'Approved', name: 'Approved responsibility (MYR)' },
    { head: 'Claimed', name: 'Claimed current (MYR)' },
    { head: 'Not claimed yet', name: 'Unclaimed responsibility (MYR)' },
    { head: 'Accepted', name: 'Accepted (MYR)' },
    { head: 'Accepted, not paid', name: OUTSTANDING },
];
const MORE = [
    { label: 'Paid by the Panel', name: 'Remitted (MYR)', money: true },
    {
        label: 'Fully rejected',
        name: 'Fully rejected current (MYR)',
        money: true,
    },
    { label: 'Invoices claimed', name: 'Claimed invoices' },
    { label: 'Invoices not claimed', name: 'Unclaimed invoices' },
    { label: 'Claims awaiting decision', name: 'Awaiting decision claims' },
];

const kind = shallowRef(KINDS[0]);
const sen = (value: string | undefined) => Math.round(Number(value) * 100) || 0;
// The Total row reads the server's totals over every page, in the same column order as the rows.
const rows = computed(() => [
    ...props.result.rows.map((row) => ({
        name: row[0],
        total: false,
        at: (column: string) => row[props.result.columns.indexOf(column)],
    })),
    {
        name: props.result.pages > 1 ? 'Total, all Panels' : 'Total',
        total: true,
        at: (column: string) => props.result.totals[column],
    },
]);

const open = ref<number | null>(null);
watch(
    () => props.result,
    () => (open.value = null),
);
</script>

<template>
    <section
        aria-label="Money still to come, by age"
        class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
    >
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="font-semibold">Money still to come</h2>
            <div
                class="flex max-w-full [scrollbar-width:none] gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px] max-xl:order-last"
                role="group"
                aria-label="Show"
            >
                <SlidingPill />
                <button
                    v-for="item in KINDS"
                    :key="item.label"
                    type="button"
                    :aria-pressed="kind === item"
                    class="min-h-8 shrink-0 cursor-pointer rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11"
                    :class="
                        kind === item
                            ? 'bg-card shadow-card'
                            : 'text-muted-foreground'
                    "
                    @click="kind = item"
                >
                    {{ item.label }}
                </button>
            </div>
            <strong class="ml-auto text-lg whitespace-nowrap tabular-nums">{{
                myr(sen(result.totals[kind.total]))
            }}</strong>
        </div>
        <dl class="mt-3 grid grid-cols-2 gap-2.5 xl:grid-cols-4">
            <div
                v-for="(name, i) in kind.ages"
                :key="name"
                class="min-w-0 rounded-xl bg-muted/50 px-4 py-3"
            >
                <dt
                    class="flex items-center gap-2 text-[12.5px] text-muted-foreground"
                >
                    <span
                        class="size-2.5 rounded-full"
                        :style="{ background: SHADES[i] }"
                        aria-hidden="true"
                    />{{ AGES[i] }}
                </dt>
                <dd
                    class="mt-0.5 text-lg font-semibold whitespace-nowrap tabular-nums max-sm:text-base"
                >
                    {{ myr(sen(result.totals[name])) }}
                </dd>
            </div>
        </dl>
    </section>

    <section
        aria-labelledby="panel-summary-rows"
        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
    >
        <h2
            id="panel-summary-rows"
            class="mb-2 flex flex-wrap items-center gap-2 text-[17px] font-semibold tracking-tight"
        >
            Panel summary
            <span class="text-[13px] font-normal text-muted-foreground"
                >{{ result.count }}
                {{ result.count === 1 ? 'Panel' : 'Panels' }}</span
            >
        </h2>
        <OperationalTable
            label="Panel summary"
            :columns="COLUMNS.length + 3"
            fit
            class="rounded-none border-0 tabular-nums shadow-none max-xl:[&_td]:px-1! max-xl:[&_td]:text-[13px]! max-xl:[&_th]:px-1! [&_thead]:bg-transparent"
            min-width="680px"
            :empty="!result.rows.length"
            empty-message="No Panel invoices were finalised in this period."
        >
            <template #head>
                <tr class="text-xs text-muted-foreground">
                    <th class="font-medium">Panel</th>
                    <th class="text-right font-medium">Invoices</th>
                    <th
                        v-for="column in COLUMNS"
                        :key="column.name"
                        class="text-right font-medium"
                    >
                        {{ column.head }}
                    </th>
                    <th class="w-10" aria-label="Details"></th>
                </tr>
            </template>
            <template #body>
                <template v-for="(row, i) in rows" :key="i">
                    <tr
                        class="cursor-pointer"
                        :class="row.total ? 'border-t-2 font-semibold' : ''"
                        :data-testid="row.total ? 'report-total-row' : null"
                        @click="open = open === i ? null : i"
                    >
                        <td class="font-medium wrap-anywhere">
                            {{ row.name }}
                        </td>
                        <td class="text-right">{{ row.at(INVOICES) }}</td>
                        <td
                            v-for="column in COLUMNS"
                            :key="column.name"
                            class="text-right whitespace-nowrap"
                            :class="
                                column.name === OUTSTANDING
                                    ? 'font-semibold'
                                    : ''
                            "
                        >
                            {{ myr(sen(row.at(column.name))) }}
                        </td>
                        <td class="text-right">
                            <button
                                type="button"
                                class="inline-flex size-8 cursor-pointer items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:size-11"
                                :aria-expanded="open === i"
                                :aria-label="`Details for ${row.name}`"
                            >
                                <ChevronDown
                                    class="size-4 text-muted-foreground transition-transform"
                                    :class="open === i ? 'rotate-180' : ''"
                                    aria-hidden="true"
                                />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="open === i" class="bg-muted/40">
                        <td :colspan="COLUMNS.length + 3" class="px-4 py-3">
                            <div
                                class="grid gap-x-8 gap-y-4 sm:grid-cols-2 xl:grid-cols-4"
                            >
                                <dl
                                    v-for="item in KINDS"
                                    :key="item.label"
                                    class="grid content-start gap-1 text-[13px] font-normal"
                                >
                                    <dt class="font-semibold">
                                        {{ item.label }}
                                    </dt>
                                    <dd
                                        v-for="(name, j) in item.ages"
                                        :key="name"
                                        class="flex justify-between gap-3"
                                    >
                                        <span class="text-muted-foreground">{{
                                            AGES[j]
                                        }}</span
                                        ><span
                                            class="whitespace-nowrap"
                                            :class="
                                                j === 3 && sen(row.at(name))
                                                    ? 'font-semibold text-destructive'
                                                    : ''
                                            "
                                            >{{ myr(sen(row.at(name))) }}</span
                                        >
                                    </dd>
                                </dl>
                                <dl
                                    class="grid content-start gap-1 text-[13px] font-normal"
                                >
                                    <dt class="font-semibold">Claims</dt>
                                    <dd
                                        v-for="line in MORE"
                                        :key="line.name"
                                        class="flex justify-between gap-3"
                                    >
                                        <span class="text-muted-foreground">{{
                                            line.label
                                        }}</span
                                        ><span class="whitespace-nowrap">{{
                                            line.money
                                                ? myr(sen(row.at(line.name)))
                                                : row.at(line.name)
                                        }}</span>
                                    </dd>
                                </dl>
                            </div>
                        </td>
                    </tr>
                </template>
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
