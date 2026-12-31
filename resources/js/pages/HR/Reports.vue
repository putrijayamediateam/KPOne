<script setup lang="ts">
// /hr/reports (owner, 28 Dec 2026, HR prototype): attendance, overtime, leave, training and claims totals for a period,
// each a tab beside Labour cost.
import { Head, router } from '@inertiajs/vue3';
import CsvButton from '@/components/hr/CsvButton.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import PeriodBar from '@/components/insights/PeriodBar.vue';
import { OperationalTable } from '@/components/ui/table';
import { HR_CARD, HR_TABLE, hrDate } from '@/lib/hr-ui';

// The first cell of a row is the person or the claim type.
const props = defineProps<{
    hrReport: {
        report: string;
        title: string;
        from: string;
        to: string;
        note: string | null;
        columns: string[];
        rows: string[][];
    };
}>();

const show = (range: { from: string; to: string }) =>
    router.get(
        '/hr/reports',
        { report: props.hrReport.report, ...range },
        { preserveScroll: true, preserveState: true },
    );
</script>

<template>
    <Head :title="hrReport.title" />
    <header class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1
                    class="text-[26px] leading-tight font-bold tracking-[-0.02em]"
                >
                    {{ hrReport.title }}
                </h1>
                <p class="mt-2 text-[13px] text-muted-foreground">
                    {{ hrDate(hrReport.from) }} to {{ hrDate(hrReport.to) }} ·
                    all branches
                </p>
            </div>
            <CsvButton
                :report="hrReport.report"
                :query="{ from: hrReport.from, to: hrReport.to }"
            />
        </div>
        <HrHubTabs hub="pay" current="labour-cost" :section="hrReport.report" />
    </header>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-report"
    >
        <PeriodBar :from="hrReport.from" :to="hrReport.to" @change="show" />
        <section
            :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
            :aria-label="hrReport.title"
        >
            <p
                v-if="!hrReport.rows.length"
                class="py-8 text-center text-muted-foreground"
                data-test="hr-report-empty"
            >
                Nothing to show for this period.
            </p>
            <template v-else>
                <OperationalTable
                    class="hidden lg:block"
                    :class="HR_TABLE"
                    :label="hrReport.title"
                    :columns="hrReport.columns.length"
                    fit
                    min-width="640px"
                >
                    <template #head>
                        <tr>
                            <th
                                v-for="(column, at) in hrReport.columns"
                                :key="column"
                                scope="col"
                                :class="at > 0 && 'text-right'"
                            >
                                {{ column }}
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr v-for="(row, line) in hrReport.rows" :key="line">
                            <th scope="row" class="font-semibold">
                                {{ row[0] }}
                            </th>
                            <td
                                v-for="(value, at) in row.slice(1)"
                                :key="at"
                                class="text-right whitespace-nowrap tabular-nums"
                                :class="
                                    ['leave', 'claims'].includes(
                                        hrReport.report,
                                    ) &&
                                    at === row.length - 2 &&
                                    'font-semibold'
                                "
                            >
                                {{ value }}
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
                <ul class="flex flex-col divide-y divide-border lg:hidden">
                    <li
                        v-for="(row, line) in hrReport.rows"
                        :key="line"
                        class="py-3 first:pt-0 last:pb-0"
                    >
                        <h2 class="font-semibold">{{ row[0] }}</h2>
                        <dl
                            class="mt-1.5 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-[13px]"
                        >
                            <template
                                v-for="(value, at) in row.slice(1)"
                                :key="at"
                            >
                                <dt class="text-muted-foreground">
                                    {{ hrReport.columns[at + 1] }}
                                </dt>
                                <dd class="text-right tabular-nums">
                                    {{ value }}
                                </dd>
                            </template>
                        </dl>
                    </li>
                </ul>
            </template>
            <p v-if="hrReport.note" class="text-[13px] text-muted-foreground">
                {{ hrReport.note }}
            </p>
        </section>
    </div>
</template>
