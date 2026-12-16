<script setup lang="ts">
// HR-18 /hr/labour-cost (owner, 18 and 20 Nov 2026): read-only labour cost by branch for one month, from approved pay
// runs and locum months Finance recorded as paid. No person, role or pay group; a branch with fewer than 3 people is not
// shown. Classic only (owner, 2026-11-20).
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown, ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';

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

// Page 85 layout C (owner, 9 Dec 2026): the month's clinic total leads in the blue hero; round arrows step through the
// months the server offers (owner, 9 Dec 2026: the second month picker went; the arrows reach every month).
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_TILE =
    'relative flex min-w-0 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:min-w-40';
const HERO_STEP =
    'size-11 rounded-full text-white hover:bg-white/15 hover:text-white disabled:text-white/40 sm:size-8';
const monthValues = computed(() =>
    props.labourCost.months.map((m) => m.value).sort(),
);
const monthAt = (step: number) => {
    const at = monthValues.value.indexOf(props.labourCost.month);

    return at < 0 ? null : (monthValues.value[at + step] ?? null);
};
const olderMonth = computed(() => monthAt(-1));
const newerMonth = computed(() => monthAt(1));
// Bar heights only: the shown totals are display strings such as "RM 101,790.50".
const ringgit = (text: string | null) =>
    text === null ? 0 : Number(text.replace(/[^0-9.]/g, '')) || 0;
const trendTop = computed(() =>
    Math.max(
        0,
        ...props.labourCost.trend.map((p) =>
            p.state === 'shown' ? ringgit(p.total) : 0,
        ),
    ),
);
const barHeight = (p: { state: string; total: string | null }) =>
    p.state === 'shown' && trendTop.value > 0
        ? Math.max(6, Math.round((ringgit(p.total) / trendTop.value) * 100))
        : 0;

const NOT_SHOWN = 'Not shown';
const amount = (value: string | null | undefined) => value ?? NOT_SHOWN;
const muted = (value: string | null | undefined) =>
    value == null ? 'text-muted-foreground font-normal' : '';
</script>

<template>
    <Head title="Labour cost" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-[14px] leading-[1.45] [&>:not(header)]:mx-5"
        data-test="hr-labour-cost"
    >
        <PageHeader eyebrow="Human Capital" title="Labour cost" class="mx-5">
            <template #title-extra>
                <HrHubTabs hub="pay" current="labour-cost" />
            </template>
        </PageHeader>
        <!-- Owner, 9 Dec 2026: every note folds away in one place, as on Payroll. -->
        <details
            class="group rounded-[26px] bg-card text-sm shadow-card ring-1 ring-foreground/[0.04]"
            data-test="labour-cost-about"
        >
            <summary
                class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-[26px] px-4 font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
            >
                About labour cost
                <ChevronDown
                    class="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                    aria-hidden="true"
                />
            </summary>
            <div class="flex flex-col gap-2 px-4 pb-4">
                <p class="text-[13px] text-muted-foreground">
                    Pay, employer contributions and locum pay by branch for one
                    month. Read only; it changes nothing.
                </p>
                <p class="text-[13px] text-muted-foreground">
                    Management report: an estimate until the clinic's pay policy
                    and the accountant's confirmation are in. A month with no
                    approved pay run shows nothing, not RM 0.00.
                </p>
                <!-- prettier-ignore -->
                <p
                    class="text-[13px] text-muted-foreground"
                    data-test="labour-cost-how"
                >
                    <span class="font-semibold text-foreground">How this is counted.</span>
                    From approved pay runs and locum months Finance recorded as
                    paid. Staff count at their primary branch on the month's
                    last day; locum pay counts at the branch of each paid shift.
                    An estimate until the pay rules are
                    checked against current law. The Director's and HR
                    Manager's own pay is kept outside KPJaya.
                </p>
                <SyntheticNote />
            </div>
        </details>

        <section
            :class="HERO"
            aria-label="The month at a glance"
            data-test="labour-cost-hero"
        >
            <span
                aria-hidden="true"
                class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
            ></span>
            <div class="relative flex min-w-0 flex-1 flex-col gap-1">
                <div class="flex flex-wrap items-center gap-x-1 gap-y-2">
                    <Button
                        variant="ghost"
                        size="icon"
                        :class="HERO_STEP"
                        :disabled="!olderMonth"
                        aria-label="Previous month"
                        @click="olderMonth && chooseMonth(olderMonth)"
                        ><ChevronLeft class="size-5" aria-hidden="true"
                    /></Button>
                    <h2 class="text-[16px] font-semibold">
                        {{ labourCost.monthLabel }}
                    </h2>
                    <Button
                        variant="ghost"
                        size="icon"
                        :class="HERO_STEP"
                        :disabled="!newerMonth"
                        aria-label="Next month"
                        @click="newerMonth && chooseMonth(newerMonth)"
                        ><ChevronRight class="size-5" aria-hidden="true"
                    /></Button>
                    <StatusBadge
                        status="estimate"
                        label="Estimate"
                        tone="neutral"
                        class="ml-1 bg-white/20! text-white!"
                        data-test="labour-cost-estimate"
                    />
                </div>
                <p class="text-[13px] opacity-85">Clinic total</p>
                <p
                    v-if="labourCost.total"
                    class="text-[32px] leading-tight font-bold tracking-[-0.02em] tabular-nums lg:text-[38px]"
                >
                    {{ amount(labourCost.total.total)
                    }}<span
                        v-if="labourCost.total.total == null"
                        class="sr-only"
                    >
                        (withheld to protect privacy)</span
                    >
                </p>
                <p
                    v-else
                    class="text-[24px] leading-tight font-bold tracking-[-0.02em]"
                >
                    {{ labourCost.totalHidden ? NOT_SHOWN : 'No pay recorded' }}
                </p>
                <p v-if="labourCost.total" class="text-[13px] opacity-90">
                    {{ labourCost.total.people }}
                    {{
                        labourCost.total.people === 1
                            ? 'person paid'
                            : 'people paid'
                    }}
                </p>
            </div>
            <dl
                v-if="labourCost.total"
                class="relative grid grid-cols-2 gap-3 lg:flex"
                data-test="labour-cost-hero-tiles"
            >
                <div :class="HERO_TILE">
                    <dt class="text-[12px] opacity-85">Pay</dt>
                    <dd
                        class="text-[17px] font-bold whitespace-nowrap tabular-nums lg:text-[20px]"
                    >
                        {{ amount(labourCost.total.pay) }}
                    </dd>
                </div>
                <div :class="HERO_TILE">
                    <dt class="text-[12px] opacity-85">
                        Employer contributions
                    </dt>
                    <dd
                        class="text-[17px] font-bold whitespace-nowrap tabular-nums lg:text-[20px]"
                    >
                        {{ amount(labourCost.total.employer) }}
                    </dd>
                </div>
                <div :class="HERO_TILE">
                    <dt class="text-[12px] opacity-85">Locum pay</dt>
                    <dd
                        class="text-[17px] font-bold whitespace-nowrap tabular-nums lg:text-[20px]"
                    >
                        {{ amount(labourCost.total.locum) }}
                    </dd>
                </div>
            </dl>
        </section>

        <div
            class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_320px] xl:items-start"
        >
            <div class="flex min-w-0 flex-col gap-3">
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

                <template v-else>
                    <p
                        v-if="
                            labourCost.rows.some((row) => row.state === 'few')
                        "
                        class="hidden text-sm text-muted-foreground lg:block"
                        data-test="labour-cost-few-note"
                    >
                        Branches with fewer than 3 people are not shown.
                    </p>
                    <div class="hidden lg:block">
                        <OperationalTable
                            :label="`Labour cost by branch, ${labourCost.monthLabel}`"
                            :columns="6"
                            min-width="880px"
                        >
                            <template #head>
                                <tr>
                                    <th scope="col">Branch</th>
                                    <th scope="col" class="text-right">
                                        People paid
                                    </th>
                                    <th scope="col" class="text-right">Pay</th>
                                    <th scope="col" class="text-right">
                                        Employer contributions
                                    </th>
                                    <th scope="col" class="text-right">
                                        Locum pay
                                    </th>
                                    <th scope="col" class="text-right">
                                        Total
                                    </th>
                                </tr>
                            </template>
                            <template #body>
                                <tr
                                    v-for="row in labourCost.rows"
                                    :key="row.branch"
                                    data-test="labour-cost-row"
                                >
                                    <th scope="row" class="font-medium">
                                        {{ row.branch }}
                                    </th>
                                    <template v-if="row.state === 'shown'">
                                        <td class="text-right tabular-nums">
                                            {{ row.people }}
                                        </td>
                                        <td
                                            class="text-right whitespace-nowrap tabular-nums"
                                            :class="muted(row.pay)"
                                        >
                                            {{ amount(row.pay)
                                            }}<span
                                                v-if="row.pay == null"
                                                class="sr-only"
                                            >
                                                (withheld to protect
                                                privacy)</span
                                            >
                                        </td>
                                        <td
                                            class="text-right whitespace-nowrap tabular-nums"
                                            :class="muted(row.employer)"
                                        >
                                            {{ amount(row.employer)
                                            }}<span
                                                v-if="row.employer == null"
                                                class="sr-only"
                                            >
                                                (withheld to protect
                                                privacy)</span
                                            >
                                        </td>
                                        <td
                                            class="text-right whitespace-nowrap tabular-nums"
                                            :class="muted(row.locum)"
                                        >
                                            {{ amount(row.locum)
                                            }}<span
                                                v-if="row.locum == null"
                                                class="sr-only"
                                            >
                                                (withheld to protect
                                                privacy)</span
                                            >
                                        </td>
                                        <td
                                            class="text-right font-semibold whitespace-nowrap tabular-nums"
                                            :class="muted(row.total)"
                                        >
                                            {{ amount(row.total)
                                            }}<span
                                                v-if="row.total == null"
                                                class="sr-only"
                                            >
                                                (withheld to protect
                                                privacy)</span
                                            >
                                        </td>
                                    </template>
                                    <template v-else-if="row.state === 'few'">
                                        <td
                                            class="text-right text-muted-foreground"
                                            data-test="labour-cost-hidden"
                                        >
                                            <span aria-hidden="true">—</span
                                            ><span class="sr-only">{{
                                                hiddenText[row.state]
                                            }}</span>
                                        </td>
                                        <td colspan="4"></td>
                                    </template>
                                    <td
                                        v-else
                                        colspan="5"
                                        class="text-muted-foreground"
                                        data-test="labour-cost-hidden"
                                    >
                                        {{ hiddenText[row.state] }}
                                    </td>
                                </tr>
                                <tr
                                    v-if="labourCost.total"
                                    class="border-t-2"
                                    data-test="labour-cost-total"
                                >
                                    <th scope="row" class="font-semibold">
                                        Clinic total
                                    </th>
                                    <td
                                        class="text-right font-semibold tabular-nums"
                                    >
                                        {{ labourCost.total.people }}
                                    </td>
                                    <td
                                        class="text-right font-semibold whitespace-nowrap tabular-nums"
                                        :class="muted(labourCost.total.pay)"
                                    >
                                        {{ amount(labourCost.total.pay)
                                        }}<span
                                            v-if="labourCost.total.pay == null"
                                            class="sr-only"
                                        >
                                            (withheld to protect privacy)</span
                                        >
                                    </td>
                                    <td
                                        class="text-right font-semibold whitespace-nowrap tabular-nums"
                                        :class="
                                            muted(labourCost.total.employer)
                                        "
                                    >
                                        {{ amount(labourCost.total.employer)
                                        }}<span
                                            v-if="
                                                labourCost.total.employer ==
                                                null
                                            "
                                            class="sr-only"
                                        >
                                            (withheld to protect privacy)</span
                                        >
                                    </td>
                                    <td
                                        class="text-right font-semibold whitespace-nowrap tabular-nums"
                                        :class="muted(labourCost.total.locum)"
                                    >
                                        {{ amount(labourCost.total.locum)
                                        }}<span
                                            v-if="
                                                labourCost.total.locum == null
                                            "
                                            class="sr-only"
                                        >
                                            (withheld to protect privacy)</span
                                        >
                                    </td>
                                    <td
                                        class="text-right font-semibold whitespace-nowrap tabular-nums"
                                        :class="muted(labourCost.total.total)"
                                    >
                                        {{ amount(labourCost.total.total)
                                        }}<span
                                            v-if="
                                                labourCost.total.total == null
                                            "
                                            class="sr-only"
                                        >
                                            (withheld to protect privacy)</span
                                        >
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </div>

                    <ul class="flex flex-col gap-2 lg:hidden">
                        <li
                            v-for="row in labourCost.rows"
                            :key="row.branch"
                            class="rounded-[26px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                        >
                            <h3 class="font-semibold">{{ row.branch }}</h3>
                            <dl
                                v-if="row.state === 'shown'"
                                class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1"
                            >
                                <dt class="text-muted-foreground">
                                    People paid
                                </dt>
                                <dd class="text-right tabular-nums">
                                    {{ row.people }}
                                </dd>
                                <dt class="text-muted-foreground">Pay</dt>
                                <!-- prettier-ignore -->
                                <dd class="text-right tabular-nums" :class="muted(row.pay)">
                                    {{ amount(row.pay) }}<span v-if="row.pay == null" class="sr-only">
                                        (withheld to protect privacy)</span>
                                </dd>
                                <dt class="text-muted-foreground">
                                    Employer contributions
                                </dt>
                                <dd
                                    class="text-right tabular-nums"
                                    :class="muted(row.employer)"
                                >
                                    {{ amount(row.employer)
                                    }}<span
                                        v-if="row.employer == null"
                                        class="sr-only"
                                    >
                                        (withheld to protect privacy)</span
                                    >
                                </dd>
                                <dt class="text-muted-foreground">Locum pay</dt>
                                <dd
                                    class="text-right tabular-nums"
                                    :class="muted(row.locum)"
                                >
                                    {{ amount(row.locum)
                                    }}<span
                                        v-if="row.locum == null"
                                        class="sr-only"
                                    >
                                        (withheld to protect privacy)</span
                                    >
                                </dd>
                                <dt class="font-medium">Total</dt>
                                <dd
                                    class="text-right font-semibold tabular-nums"
                                    :class="muted(row.total)"
                                >
                                    {{ amount(row.total)
                                    }}<span
                                        v-if="row.total == null"
                                        class="sr-only"
                                    >
                                        (withheld to protect privacy)</span
                                    >
                                </dd>
                            </dl>
                            <p v-else class="mt-1 text-muted-foreground">
                                {{ hiddenText[row.state] }}
                            </p>
                        </li>
                        <li
                            v-if="labourCost.total"
                            class="rounded-[26px] bg-card p-4 text-sm shadow-card ring-2 ring-primary/20"
                        >
                            <h3 class="font-semibold">Clinic total</h3>
                            <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1">
                                <dt class="text-muted-foreground">
                                    People paid
                                </dt>
                                <dd class="text-right tabular-nums">
                                    {{ labourCost.total.people }}
                                </dd>
                                <dt class="text-muted-foreground">Pay</dt>
                                <dd
                                    class="text-right tabular-nums"
                                    :class="muted(labourCost.total.pay)"
                                >
                                    {{ amount(labourCost.total.pay)
                                    }}<span
                                        v-if="labourCost.total.pay == null"
                                        class="sr-only"
                                    >
                                        (withheld to protect privacy)</span
                                    >
                                </dd>
                                <dt class="text-muted-foreground">
                                    Employer contributions
                                </dt>
                                <dd
                                    class="text-right tabular-nums"
                                    :class="muted(labourCost.total.employer)"
                                >
                                    {{ amount(labourCost.total.employer)
                                    }}<span
                                        v-if="labourCost.total.employer == null"
                                        class="sr-only"
                                    >
                                        (withheld to protect privacy)</span
                                    >
                                </dd>
                                <dt class="text-muted-foreground">Locum pay</dt>
                                <dd
                                    class="text-right tabular-nums"
                                    :class="muted(labourCost.total.locum)"
                                >
                                    {{ amount(labourCost.total.locum)
                                    }}<span
                                        v-if="labourCost.total.locum == null"
                                        class="sr-only"
                                    >
                                        (withheld to protect privacy)</span
                                    >
                                </dd>
                                <dt class="font-medium">Total</dt>
                                <dd
                                    class="text-right font-semibold tabular-nums"
                                    :class="muted(labourCost.total.total)"
                                >
                                    {{ amount(labourCost.total.total)
                                    }}<span
                                        v-if="labourCost.total.total == null"
                                        class="sr-only"
                                    >
                                        (withheld to protect privacy)</span
                                    >
                                </dd>
                            </dl>
                        </li>
                    </ul>

                    <!-- prettier-ignore -->
                    <p v-if="labourCost.someHidden" class="text-sm text-muted-foreground" data-test="labour-cost-some-hidden">
                        Some figures are not shown so no one person's pay can be worked out.
                        Every figure shown covers no one or at least 3 people.
                    </p>
                    <p
                        v-if="labourCost.totalHidden"
                        class="text-sm text-muted-foreground"
                        data-test="labour-cost-total-hidden"
                    >
                        The clinic total covers fewer than 3 people, so it is
                        not shown.
                    </p>
                    <ul
                        class="flex flex-col gap-1 text-sm text-muted-foreground"
                    >
                        <li
                            v-if="labourCost.locumCorrections"
                            data-test="labour-cost-corrections"
                        >
                            Locum corrections not tied to a branch are counted
                            in the clinic total only.
                        </li>
                        <li
                            v-if="labourCost.unassigned > 0"
                            data-test="labour-cost-unassigned"
                        >
                            {{ labourCost.unassigned }}
                            {{
                                labourCost.unassigned === 1
                                    ? 'person had'
                                    : 'people had'
                            }}
                            no primary branch on the month's last day, counted
                            in the clinic total only.
                        </li>
                        <li
                            v-if="labourCost.waiting > 0"
                            data-test="labour-cost-waiting"
                        >
                            {{ labourCost.waiting }}
                            {{
                                labourCost.waiting === 1
                                    ? 'pay run is'
                                    : 'pay runs are'
                            }}
                            not approved yet and not counted.
                        </li>
                        <li
                            v-if="labourCost.unreadable > 0"
                            role="status"
                            class="text-foreground"
                            data-test="labour-cost-unreadable"
                        >
                            {{ labourCost.unreadable }}
                            {{
                                labourCost.unreadable === 1
                                    ? 'amount could not be read'
                                    : 'amounts could not be read'
                            }}, so these figures are incomplete.
                        </li>
                    </ul>
                </template>
            </div>
            <section
                class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                aria-labelledby="labour-trend-title"
                data-test="labour-cost-trend"
            >
                <h2 id="labour-trend-title" class="text-[15px] font-semibold">
                    Clinic total, last three months
                </h2>
                <dl class="grid grid-cols-3 items-end gap-3">
                    <div
                        v-for="point in labourCost.trend"
                        :key="point.month"
                        class="flex flex-col gap-1.5"
                    >
                        <div class="flex h-24 items-end" aria-hidden="true">
                            <span
                                class="block w-full rounded-[8px]"
                                :class="
                                    point.month === labourCost.month
                                        ? 'bg-primary'
                                        : 'bg-primary/35'
                                "
                                :style="{
                                    height: barHeight(point)
                                        ? `${barHeight(point)}%`
                                        : '4px',
                                }"
                                :data-empty="!barHeight(point) || undefined"
                            ></span>
                        </div>
                        <dt
                            class="text-[12.5px]"
                            :class="
                                point.month === labourCost.month
                                    ? 'font-semibold text-foreground'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ point.label }}
                        </dt>
                        <dd
                            class="text-[13px] font-semibold tabular-nums"
                            :class="
                                point.total === null
                                    ? 'font-normal text-muted-foreground'
                                    : ''
                            "
                        >
                            {{
                                point.state === 'shown'
                                    ? point.total
                                    : point.state === 'none'
                                      ? 'No pay recorded'
                                      : 'Not shown'
                            }}
                        </dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>
</template>
