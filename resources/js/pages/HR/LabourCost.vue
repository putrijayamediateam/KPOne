<script setup lang="ts">
// HR-18 /hr/labour-cost (owner, 18 and 20 Nov 2026): read-only labour cost by branch for one month, from approved pay
// runs and locum months Finance recorded as paid. No person, role or pay group; a branch with fewer than 3 people is not
// shown. Look of the HR prototype (owner, 28 Dec 2026).
import { Head, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import CsvButton from '@/components/hr/CsvButton.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { HR_CARD, HR_H2, HR_TABLE } from '@/lib/hr-ui';

// A null amount is withheld so no one person's pay can be worked out (every shown figure covers 0 or at least 3 people).
type Amounts = {
    people: number;
    pay: string | null;
    employer: string | null;
    locum: string | null;
    total: string | null;
};
type Row = {
    branch: string;
    state: 'shown' | 'few' | 'none';
} & Partial<Amounts>;

const props = defineProps<{
    labourCost: {
        month: string;
        monthLabel: string;
        months: { value: string; label: string }[];
        rows: Row[];
        total: Amounts | null;
        totalHidden: boolean;
        someHidden: boolean;
        runs: number;
        waiting: number;
        unassigned: number;
        locumCorrections: boolean;
        unreadable: number;
        trend: {
            month: string;
            label: string;
            state: 'shown' | 'hidden' | 'none';
            total: string | null;
        }[];
    };
}>();

const chooseMonth = (value: string | number) =>
    router.get(
        '/hr/labour-cost',
        { month: String(value) },
        { preserveScroll: true, preserveState: true },
    );

const hiddenText: Record<string, string> = {
    few: 'Fewer than 3 people: not shown',
    none: 'No pay recorded',
};

const HERO =
    'flex flex-wrap items-center gap-x-6 gap-y-4 rounded-[24px] bg-[linear-gradient(135deg,#072a66,#0b4fb8_60%,#1b72ec)] px-5 py-5 text-white sm:px-6';
const HERO_TILE =
    'flex w-full items-baseline justify-between gap-3 rounded-[16px] bg-white/12 px-4 py-2.5 sm:block sm:w-auto sm:min-w-44 sm:flex-1';
const ARROW =
    'inline-flex min-h-11 cursor-pointer items-center px-3 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:opacity-35 lg:min-h-9';
const monthValues = computed(() =>
    props.labourCost.months.map((m) => m.value).sort(),
);
const monthAt = (step: number) => {
    const at = monthValues.value.indexOf(props.labourCost.month);

    return at < 0 ? null : (monthValues.value[at + step] ?? null);
};
const olderMonth = computed(() => monthAt(-1));
const newerMonth = computed(() => monthAt(1));
const NOT_SHOWN = 'Not shown';
const amount = (value: string | null | undefined) => value ?? NOT_SHOWN;
const peopleWords = (count: number) =>
    `${count} ${count === 1 ? 'person' : 'people'} paid`;
// The clinic total is the last row of the table, never a branch of its own.
type Line = Row & { isTotal?: true };
const lines = computed<Line[]>(() => {
    const { rows, total } = props.labourCost;

    return total
        ? [
              ...rows,
              {
                  branch: 'Clinic total',
                  state: 'shown',
                  isTotal: true,
                  ...total,
              },
          ]
        : rows;
});
const figures = (row: Line) => [row.pay, row.employer, row.locum, row.total];
</script>

<template>
    <Head title="Labour cost" />
    <header class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1
                    class="text-[26px] leading-tight font-bold tracking-[-0.02em]"
                >
                    Labour cost
                </h1>
                <p class="mt-2 text-[13px] text-muted-foreground">
                    Pay, employer contributions and locum pay by branch for one
                    month.
                </p>
            </div>
            <CsvButton
                report="labour-cost"
                :query="{ month: labourCost.month }"
            />
        </div>
        <HrHubTabs hub="pay" current="labour-cost" section="labour-cost" />
    </header>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-labour-cost"
    >
        <nav
            aria-label="Month"
            class="flex w-fit overflow-hidden rounded-full border border-border bg-card"
            data-test="labour-cost-month"
        >
            <button
                type="button"
                :class="ARROW"
                :disabled="!olderMonth"
                aria-label="Previous month"
                @click="olderMonth && chooseMonth(olderMonth)"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
            </button>
            <span
                class="inline-flex min-w-32 items-center justify-center px-1 text-[13.5px] font-semibold"
                aria-live="polite"
                >{{ labourCost.monthLabel }}</span
            >
            <button
                type="button"
                :class="ARROW"
                :disabled="!newerMonth"
                aria-label="Next month"
                @click="newerMonth && chooseMonth(newerMonth)"
            >
                <ChevronRight class="size-4" aria-hidden="true" />
            </button>
        </nav>

        <EmptyState
            v-if="
                labourCost.runs === 0 &&
                !labourCost.total &&
                !labourCost.totalHidden
            "
            title="No approved pay run for this month yet."
            description="Labour cost shows once a pay run is approved or a locum month is recorded as paid."
            data-test="labour-cost-empty"
        />
        <section
            v-else
            :class="HERO"
            aria-label="The month at a glance"
            data-test="labour-cost-hero"
        >
            <div class="min-w-0 flex-1 basis-64">
                <p
                    class="flex flex-wrap items-center gap-2 text-[13px] text-white/80"
                >
                    Clinic total
                    <StatusBadge
                        status="estimate"
                        label="Estimate"
                        tone="neutral"
                        class="bg-white/20! text-white!"
                        data-test="labour-cost-estimate"
                    />
                </p>
                <p
                    class="my-0.5 text-[29px] leading-tight font-bold tracking-tight tabular-nums sm:text-[33px]"
                >
                    {{ amount(labourCost.total?.total)
                    }}<span v-if="!labourCost.total?.total" class="sr-only">
                        (withheld to protect privacy)</span
                    >
                </p>
                <p v-if="labourCost.total" class="text-[13px] text-white/80">
                    {{ peopleWords(labourCost.total.people) }}
                </p>
            </div>
            <dl
                v-if="labourCost.total"
                class="flex flex-wrap gap-2.5 max-sm:w-full"
                data-test="labour-cost-hero-tiles"
            >
                <div :class="HERO_TILE">
                    <dt class="text-[12.5px] text-white/80">Pay</dt>
                    <dd
                        class="text-[17px] font-bold whitespace-nowrap tabular-nums"
                    >
                        {{ amount(labourCost.total.pay) }}
                    </dd>
                </div>
                <div :class="HERO_TILE">
                    <dt class="text-[12.5px] text-white/80">
                        Employer contributions
                    </dt>
                    <dd
                        class="text-[17px] font-bold whitespace-nowrap tabular-nums"
                    >
                        {{ amount(labourCost.total.employer) }}
                    </dd>
                </div>
                <div :class="HERO_TILE">
                    <dt class="text-[12.5px] text-white/80">Locum pay</dt>
                    <dd
                        class="text-[17px] font-bold whitespace-nowrap tabular-nums"
                    >
                        {{ amount(labourCost.total.locum) }}
                    </dd>
                </div>
            </dl>
        </section>

        <section
            v-if="lines.some((row) => row.state !== 'none')"
            :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
            aria-labelledby="labour-branches"
        >
            <div>
                <h2 id="labour-branches" :class="HR_H2">
                    Labour cost by branch
                </h2>
                <p
                    v-if="labourCost.rows.some((row) => row.state === 'few')"
                    class="text-[13px] text-muted-foreground"
                    data-test="labour-cost-few-note"
                >
                    Branches with fewer than 3 people are not shown.
                </p>
            </div>
            <OperationalTable
                class="hidden lg:block"
                :class="HR_TABLE"
                :label="`Labour cost by branch, ${labourCost.monthLabel}`"
                :columns="6"
                fit
                min-width="760px"
            >
                <template #head>
                    <tr>
                        <th scope="col">Branch</th>
                        <th scope="col" class="text-right">People paid</th>
                        <th scope="col" class="text-right">Pay</th>
                        <th scope="col" class="text-right">
                            Employer contributions
                        </th>
                        <th scope="col" class="text-right">Locum pay</th>
                        <th scope="col" class="text-right">Total</th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="row in lines"
                        :key="row.branch"
                        :class="row.isTotal && 'font-semibold'"
                        :data-test="
                            row.isTotal
                                ? 'labour-cost-total'
                                : 'labour-cost-row'
                        "
                    >
                        <th scope="row" class="font-semibold">
                            {{ row.branch }}
                        </th>
                        <template v-if="row.state === 'shown'">
                            <td class="text-right tabular-nums">
                                {{ row.people }}
                            </td>
                            <td
                                v-for="(value, at) in figures(row)"
                                :key="at"
                                class="text-right whitespace-nowrap tabular-nums"
                                :class="
                                    value == null
                                        ? 'font-normal text-muted-foreground'
                                        : at === 3 && 'font-semibold'
                                "
                            >
                                {{ amount(value)
                                }}<span v-if="value == null" class="sr-only">
                                    (withheld to protect privacy)</span
                                >
                            </td>
                        </template>
                        <td
                            v-else
                            colspan="5"
                            class="text-right text-muted-foreground"
                            data-test="labour-cost-hidden"
                        >
                            {{ hiddenText[row.state] }}
                        </td>
                    </tr>
                </template>
            </OperationalTable>

            <ul class="flex flex-col divide-y divide-border lg:hidden">
                <li
                    v-for="row in lines"
                    :key="row.branch"
                    class="py-3 first:pt-0 last:pb-0"
                >
                    <div class="flex items-baseline justify-between gap-3">
                        <h3 class="font-semibold">{{ row.branch }}</h3>
                        <p
                            v-if="row.state === 'shown'"
                            class="text-[15px] font-semibold tabular-nums"
                        >
                            {{ amount(row.total) }}
                        </p>
                    </div>
                    <p
                        v-if="row.state !== 'shown'"
                        class="text-[13px] text-muted-foreground"
                    >
                        {{ hiddenText[row.state] }}
                    </p>
                    <template v-else>
                        <p class="text-[13px] text-muted-foreground">
                            {{ peopleWords(row.people ?? 0) }}
                        </p>
                        <dl
                            class="mt-1.5 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-[13px]"
                        >
                            <dt class="text-muted-foreground">Pay</dt>
                            <dd class="text-right tabular-nums">
                                {{ amount(row.pay) }}
                            </dd>
                            <dt class="text-muted-foreground">
                                Employer contributions
                            </dt>
                            <dd class="text-right tabular-nums">
                                {{ amount(row.employer) }}
                            </dd>
                            <dt class="text-muted-foreground">Locum pay</dt>
                            <dd class="text-right tabular-nums">
                                {{ amount(row.locum) }}
                            </dd>
                        </dl>
                    </template>
                </li>
            </ul>
        </section>

        <section
            :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
            aria-labelledby="labour-trend-title"
            data-test="labour-cost-trend"
        >
            <h2 id="labour-trend-title" :class="HR_H2">
                Clinic total, last three months
            </h2>
            <dl class="grid gap-2.5 sm:grid-cols-3">
                <div
                    v-for="point in labourCost.trend"
                    :key="point.month"
                    class="rounded-[14px] bg-muted px-4 py-2.5 max-sm:flex max-sm:items-baseline max-sm:justify-between"
                >
                    <dt class="text-[12.5px] text-muted-foreground">
                        {{ point.label }}
                    </dt>
                    <dd
                        class="tabular-nums"
                        :class="
                            point.total === null
                                ? 'text-[14px] text-muted-foreground'
                                : 'text-[16px] font-semibold'
                        "
                    >
                        {{
                            point.state === 'none'
                                ? 'No pay recorded'
                                : amount(point.total)
                        }}
                    </dd>
                </div>
            </dl>
        </section>

        <ul
            class="flex flex-col gap-1 px-1 text-[13px] text-muted-foreground"
            aria-label="Notes"
        >
            <li
                v-if="labourCost.unreadable > 0"
                role="status"
                class="font-semibold text-foreground"
                data-test="labour-cost-unreadable"
            >
                {{ labourCost.unreadable }}
                {{
                    labourCost.unreadable === 1
                        ? 'amount could not be read'
                        : 'amounts could not be read'
                }}, so these figures are incomplete.
            </li>
            <li v-if="labourCost.waiting > 0" data-test="labour-cost-waiting">
                {{ labourCost.waiting }}
                {{ labourCost.waiting === 1 ? 'pay run is' : 'pay runs are' }}
                not approved yet and not counted.
            </li>
            <!-- prettier-ignore -->
            <li v-if="labourCost.someHidden" data-test="labour-cost-some-hidden">
                Some figures are not shown so no one person's pay can be worked out.
                Every figure shown covers no one or at least 3 people.
            </li>
            <!-- prettier-ignore -->
            <li v-if="labourCost.totalHidden" data-test="labour-cost-total-hidden">
                The clinic total covers fewer than 3 people, so it is not shown.
            </li>
            <li
                v-if="labourCost.locumCorrections"
                data-test="labour-cost-corrections"
            >
                Locum corrections not tied to a branch are counted in the clinic
                total only.
            </li>
            <li
                v-if="labourCost.unassigned > 0"
                data-test="labour-cost-unassigned"
            >
                {{ labourCost.unassigned }}
                {{ labourCost.unassigned === 1 ? 'person had' : 'people had' }}
                no primary branch on the month's last day, counted in the clinic
                total only.
            </li>
            <!-- prettier-ignore -->
            <li data-test="labour-cost-how">
                Management report from approved pay runs and paid locum months: an estimate until the pay rules are checked against current law.
                A month with no approved pay run shows nothing, not RM 0.00. The Director's and HR Manager's own pay is kept outside KPJaya.
            </li>
        </ul>
    </div>
</template>
