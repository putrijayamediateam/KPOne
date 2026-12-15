<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';

/**
 * Inventory rebuild, Menu 6 (owner, 15 Dec 2026): the prototype's "Self pay vs panel" tab (Director and Finance
 * Officer). The medicine lines of the month split by who pays for the visit, with a plain forecast: the average
 * monthly sales of the last three full months. Every figure comes from MedicineSalesReportService.
 */
type Payer = 'self_pay' | 'panel' | 'other';
type PayerRow = {
    payer: Payer;
    salesSen: number;
    lines: number;
    costSen: number;
    profitSen: number;
    incompleteLines: number;
};
type Report = {
    banner: string;
    filters: { month: string; branch: string; rank: string };
    months: { value: string; label: string }[];
    monthLabel: string;
    branches: { id: string; name: string }[];
    scopeLabel: string;
    summary: { salesSen: number; payers: PayerRow[] };
    forecast: {
        basis: string[];
        payers: { payer: Payer; monthlySen: number }[];
    };
    refused?: string[];
};

const props = defineProps<{ report: Report }>();

const NBSP = ' ';
const MINUS = '−';
const money = (sen: number): string => {
    const abs = Math.abs(sen);
    const ringgit = String(Math.trunc(abs / 100)).replace(
        /\B(?=(\d{3})+(?!\d))/g,
        ',',
    );

    return `${sen < 0 ? MINUS : ''}RM${NBSP}${ringgit}.${String(abs % 100).padStart(2, '0')}`;
};
const NAMES: Record<Payer, string> = {
    self_pay: 'Self pay',
    panel: 'Panel',
    other: 'No visit',
};

// Both payers always show, so a month with no Panel sales reads RM 0.00, not a missing row.
const rows = computed(() =>
    (['self_pay', 'panel', 'other'] as Payer[])
        .map(
            (payer) =>
                props.report.summary.payers.find((p) => p.payer === payer) ??
                (payer === 'other'
                    ? null
                    : {
                          payer,
                          salesSen: 0,
                          lines: 0,
                          costSen: 0,
                          profitSen: 0,
                          incompleteLines: 0,
                      }),
        )
        .filter((row): row is PayerRow => row !== null),
);
const share = (sen: number) =>
    props.report.summary.salesSen > 0
        ? Math.round((sen * 100) / props.report.summary.salesSen)
        : 0;
const forecastTotal = computed(() =>
    props.report.forecast.payers.reduce((sum, p) => sum + p.monthlySen, 0),
);
const basisText = computed(() => props.report.forecast.basis.join(', '));

const month = ref(props.report.filters.month);
const branch = ref(props.report.filters.branch);
const apply = () =>
    router.get(
        '/inventory/payer-mix',
        { month: month.value, branch: branch.value },
        { preserveScroll: true },
    );

const BAR: Record<Payer, string> = {
    self_pay: 'bg-primary',
    panel: 'bg-primary/45',
    other: 'bg-muted-foreground/40',
};
</script>

<template>
    <Head title="Self pay vs panel" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader title="Sales & cost" :description="report.scopeLabel">
        </PageHeader>
        <InventoryHubTabs hub="sales" current="payer" />

        <form
            class="flex min-w-0 flex-wrap items-end gap-2 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Self pay vs panel filters"
            data-testid="payer-filters"
            @submit.prevent="apply"
        >
            <label class="grid min-w-0 flex-1 basis-48 gap-1 text-sm"
                >Month
                <select
                    v-model="month"
                    class="h-11 rounded-full border border-input bg-card px-4 lg:h-9"
                >
                    <option
                        v-for="option in report.months"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </label>
            <label class="grid min-w-0 flex-1 basis-48 gap-1 text-sm"
                >Branch
                <select
                    v-model="branch"
                    class="h-11 rounded-full border border-input bg-card px-4 lg:h-9"
                >
                    <option
                        v-for="option in report.branches"
                        :key="option.id"
                        :value="option.id"
                    >
                        {{ option.name }}
                    </option>
                    <option value="all">All branches</option>
                </select>
            </label>
            <Button
                type="submit"
                variant="outline"
                class="h-11 rounded-full bg-card px-5 lg:h-9"
                >Apply</Button
            >
            <p
                class="w-full text-[12.5px] font-medium text-muted-foreground"
                data-testid="payer-banner"
            >
                {{ report.banner }} Medicine lines only, by who pays for the
                visit. Profit counts only lines with a cost.
            </p>
        </form>

        <p
            v-if="report.refused?.length"
            role="alert"
            class="rounded-xl bg-destructive/10 p-3 text-sm font-medium text-destructive"
        >
            {{ report.refused.join(' ') }} Showing the default view instead.
        </p>

        <!-- Menu 6 (owner pick C, 15 Dec 2026): a split bar for the share, then one card per payer, then the forecast. -->
        <section
            class="grid gap-2 rounded-2xl bg-card p-4 shadow-card"
            aria-label="Share of medicine sales"
            data-testid="payer-share"
        >
            <div class="flex h-4 w-full overflow-hidden rounded-full bg-muted">
                <span
                    v-for="row in rows"
                    :key="row.payer"
                    :class="BAR[row.payer]"
                    :style="{ width: `${share(row.salesSen)}%` }"
                />
            </div>
            <ul class="flex flex-wrap gap-4 text-[12.5px]">
                <li
                    v-for="row in rows"
                    :key="row.payer"
                    class="flex items-center gap-1.5"
                >
                    <span
                        class="size-2.5 rounded-full"
                        :class="BAR[row.payer]"
                        aria-hidden="true"
                    />
                    {{ NAMES[row.payer] }} {{ share(row.salesSen) }}%
                </li>
            </ul>
        </section>

        <ul class="grid gap-3 sm:grid-cols-2" data-testid="payer-cards">
            <li
                v-for="row in rows"
                :key="row.payer"
                class="grid gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="text-[15px] font-semibold">
                        {{ NAMES[row.payer] }}
                    </h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >{{ share(row.salesSen) }}% of sales ·
                        {{ row.lines }} lines</span
                    >
                </div>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ money(row.salesSen) }}
                </p>
                <dl class="grid grid-cols-2 gap-1 text-[12.5px]">
                    <dt class="text-muted-foreground">Cost</dt>
                    <dd class="text-right tabular-nums">
                        {{ money(row.costSen) }}
                    </dd>
                    <dt class="text-muted-foreground">Gross profit</dt>
                    <dd class="text-right tabular-nums">
                        {{ money(row.profitSen) }}
                    </dd>
                </dl>
                <p
                    v-if="row.incompleteLines"
                    class="text-[12.5px] text-warning-strong"
                >
                    {{ row.incompleteLines }} lines have no cost yet.
                </p>
            </li>
        </ul>

        <section
            class="grid gap-1 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="payer-forecast"
        >
            <h2 class="text-[15px] font-semibold">Next 3 months, a month</h2>
            <p class="text-2xl font-semibold tabular-nums">
                {{ money(forecastTotal) }}
            </p>
            <p class="text-[12.5px] text-muted-foreground">
                <template
                    v-for="(p, index) in report.forecast.payers"
                    :key="p.payer"
                    >{{ index ? ' · ' : '' }}{{ NAMES[p.payer] }}
                    {{ money(p.monthlySen) }}</template
                >
            </p>
        </section>
        <p class="text-[12.5px] text-muted-foreground">
            The forecast is the average monthly sales of {{ basisText }}. It is
            a guide, not a promise.
        </p>
    </main>
</template>
