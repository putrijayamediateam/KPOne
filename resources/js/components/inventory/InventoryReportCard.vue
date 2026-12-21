<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { ref } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Owner, 21 Dec 2026 (card A, "Ikut prototype sebijik"): every inventory report is the prototype's white card: title,
 * period and branch line, Download CSV, the period filter (This month, Last month, Last 30 days, Choose dates) and one
 * plain table. Extra tables of the same report follow as InventoryReportTable cards.
 */
export type ReportPeriod = {
    key: string;
    from: string;
    to: string;
    label: string;
};
export type ReportColumn = { h: string; right?: boolean };

const props = defineProps<{
    title: string;
    scope: string;
    period?: ReportPeriod | null;
    downloadHref?: string | null;
    cols: ReportColumn[];
    rows: string[][];
    /** Run test fix (21 Dec 2026): an optional link per cell, beside rows (null for plain text). */
    links?: (string | null)[][];
    emptyText?: string;
    keep?: Record<string, string | number | null | undefined>;
    /** A file name to download the table shown, built in the browser, for a report with no server download. */
    csvName?: string;
    /** No table: the report's own content goes in the default slot (the Dashboard). */
    bare?: boolean;
}>();

const PERIODS = [
    { key: 'month', label: 'This month' },
    { key: 'last', label: 'Last month' },
    { key: '30', label: 'Last 30 days' },
    { key: 'pick', label: 'Choose dates' },
];
const from = ref(props.period?.from ?? '');
const to = ref(props.period?.to ?? '');
const picking = ref(props.period?.key === 'pick');

function go(query: Record<string, string>): void {
    router.get(
        window.location.pathname,
        { ...(props.keep ?? {}), ...query },
        { preserveScroll: true, preserveState: false },
    );
}
function choose(key: string): void {
    if (key === 'pick') {
        picking.value = true;

        return;
    }

    go({ period: key });
}
// A cell that starts like a formula is quoted with a leading apostrophe, so a spreadsheet never runs it.
const cell = (v: string): string =>
    `"${(/^[=+\-@\t\r]/.test(v) ? `'${v}` : v).replace(/"/g, '""')}"`;
function downloadCsv(): void {
    const lines = [props.cols.map((c) => c.h), ...props.rows].map((r) =>
        r.map((v) => cell(v.replace(/\u00a0/g, ' '))).join(','),
    );
    const a = document.createElement('a');
    a.href = URL.createObjectURL(
        new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv' }),
    );
    a.download = props.csvName ?? 'report.csv';
    a.click();
    URL.revokeObjectURL(a.href);
}
function pick(): void {
    if (from.value && to.value) {
        go({ period: 'pick', from: from.value, to: to.value });
    }
}
</script>

<template>
    <section
        class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
        data-testid="inventory-report-card"
    >
        <div class="flex flex-wrap items-center justify-between gap-2.5">
            <div class="min-w-0">
                <h2 class="text-base font-semibold">{{ title }}</h2>
                <p class="text-xs text-muted-foreground">
                    <template v-if="period">{{ period.label }} · </template
                    >{{ scope }}
                </p>
            </div>
            <slot name="download">
                <button
                    v-if="csvName && !downloadHref"
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-border px-3.5 text-[13px] font-semibold hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="downloadCsv"
                >
                    <Download class="size-3.5" aria-hidden="true" />Download CSV
                </button>
                <a
                    v-else-if="downloadHref"
                    :href="downloadHref"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-border px-3.5 text-[13px] font-semibold hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    ><Download class="size-3.5" aria-hidden="true" />Download
                    CSV</a
                ></slot
            >
        </div>
        <div v-if="period" class="flex flex-wrap items-center gap-2">
            <div
                role="group"
                aria-label="Period"
                class="relative flex w-fit flex-wrap gap-0.5 rounded-full bg-muted p-[3px]"
            >
                <SlidingPill remember="inventory-report-period" />
                <button
                    v-for="option in PERIODS"
                    :key="option.key"
                    type="button"
                    :aria-pressed="
                        (picking ? 'pick' : period.key) === option.key
                    "
                    class="inline-flex min-h-8 items-center rounded-full px-3 text-xs font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        (picking ? 'pick' : period.key) === option.key
                            ? 'bg-card text-foreground shadow-card'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="choose(option.key)"
                >
                    {{ option.label }}
                </button>
            </div>
            <template v-if="picking">
                <label
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                    ><span>From</span>
                    <input
                        v-model="from"
                        type="date"
                        class="h-8 rounded-[10px] border border-border bg-card px-2 text-[13px] text-foreground"
                        @change="pick"
                /></label>
                <label
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                    ><span>To</span>
                    <input
                        v-model="to"
                        type="date"
                        class="h-8 rounded-[10px] border border-border bg-card px-2 text-[13px] text-foreground"
                        @change="pick"
                /></label>
            </template>
            <span class="text-xs text-muted-foreground"
                >Branch follows the branch picker at the top.</span
            >
        </div>
        <div v-if="!bare && rows.length" class="overflow-x-auto">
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
                            <Link
                                v-if="links?.[r]?.[c]"
                                :href="links[r][c] as string"
                                class="font-medium text-primary hover:underline"
                                >{{ cell }}</Link
                            >
                            <template v-else>{{ cell }}</template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else-if="!bare" class="py-2 text-[13px] text-muted-foreground">
            {{ emptyText ?? 'Nothing to show for this period.' }}
        </p>
        <slot />
        <p class="text-xs text-muted-foreground">
            Focused on the reports the clinic uses most. More can be added
            later.
        </p>
    </section>
</template>
