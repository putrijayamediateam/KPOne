<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { trimQuantity } from '@/lib/supplier-terms';

type Row = {
    key: string;
    skuCode: string;
    itemName: string;
    location: string;
    locationCode: string;
    stockUnit: string;
    onHand: string;
    usable: string;
    used: string;
    averageOnHand: string;
    daysOnHand: number | null;
    noUse: boolean;
    /** CL3: the summary groups this row is in (same rules as the counts). */
    slow?: boolean;
    expiryLoss?: boolean;
    turnover: string | null;
    expired: string;
    expiryLossPercent: string | null;
    /** Fast / Slow moving from the ABC class of dispensing at this branch in the last 90 days; normal has no chip. */
    movement?: 'fast' | 'normal' | 'slow' | null;
};

const props = defineProps<{
    health: {
        branchName: string;
        periods: number[];
        slowDays: number;
        filters: {
            days: number;
            q: string;
            show?: 'no_use' | 'slow' | 'expiry_loss' | null;
            move?: 'fast' | 'slow' | null;
        };
        movementDays?: number;
        summary: { slow: number; noUse: number; expiryLoss: number };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const q = ref(props.health.filters.q);
const days = ref(props.health.filters.days);
type Group = 'no_use' | 'slow' | 'expiry_loss';
const show = ref<Group | null>(props.health.filters.show ?? null);
const move = ref<'fast' | 'slow' | null>(props.health.filters.move ?? null);
const moveOptions: { value: 'fast' | 'slow' | null; label: string }[] = [
    { value: null, label: 'All' },
    { value: 'fast', label: 'Fast moving' },
    { value: 'slow', label: 'Slow moving' },
];
const chooseMove = (value: 'fast' | 'slow' | null) => {
    move.value = value;
    visit();
};
const visit = (page = 1) =>
    router.get(
        '/inventory/stock-health',
        {
            q: q.value || undefined,
            days: days.value,
            page,
            show: show.value ?? undefined,
            move: move.value ?? undefined,
        },
        { preserveScroll: true },
    );
// CL3 (demo): a summary tile filters the whole list to its group; pressing it again shows all.
const chooseGroup = (group: Group) => {
    show.value = show.value === group ? null : group;
    visit();
};
// CL3 (demo): a row opens to the next steps for that stock (browser state only).
const openKey = ref<string | null>(null);
const page = usePage();
const canSeeMovementReport = computed(() =>
    page.props.auth.permissions.includes('reports.stock_movement.view.branch'),
);

const choosePeriod = (period: number) => {
    days.value = period;
    visit();
};

const quantity = (value: string, unit: string) =>
    `${trimQuantity(value)} ${unit}`;
const plural = (count: number, one: string, many: string) =>
    `${count} ${count === 1 ? one : many}`;
</script>

<template>
    <Head title="Stock health" />
    <main
        class="mx-auto flex w-full max-w-[1600px] flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <BackLink href="/inventory" label="Inventory" />
        <PageHeader
            title="Stock health"
            :description="`${health.branchName} · How long stock lasts, how often it is used up, and how much is lost to expiry. Quantities only; nothing changes from this page.`"
        />

        <!-- CL3 (demo Stock health): the list on the left, what the columns mean on the right (below on a phone). -->
        <div class="flex flex-wrap items-start gap-4">
            <div class="flex min-w-0 flex-[999_1_640px] flex-col gap-3">
                <ul
                    class="grid grid-cols-3 gap-2 sm:gap-3"
                    aria-label="Stock health summary"
                    data-testid="stock-health-summary"
                >
                    <li class="flex">
                        <button
                            type="button"
                            class="flex w-full flex-col gap-0.5 rounded-xl px-3 py-2.5 text-left shadow-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:flex-row sm:items-baseline sm:gap-2 sm:px-4"
                            :class="
                                show === 'no_use'
                                    ? 'bg-info-wash ring-2 ring-foreground'
                                    : 'bg-card'
                            "
                            :aria-pressed="show === 'no_use'"
                            @click="chooseGroup('no_use')"
                        >
                            <span class="text-lg font-semibold tabular-nums">
                                {{ health.summary.noUse }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                With stock but no use in the period
                            </span>
                        </button>
                    </li>
                    <li class="flex">
                        <button
                            type="button"
                            class="flex w-full flex-col gap-0.5 rounded-xl px-3 py-2.5 text-left shadow-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:flex-row sm:items-baseline sm:gap-2 sm:px-4"
                            :class="
                                show === 'slow'
                                    ? 'bg-info-wash ring-2 ring-foreground'
                                    : 'bg-card'
                            "
                            :aria-pressed="show === 'slow'"
                            @click="chooseGroup('slow')"
                        >
                            <span class="text-lg font-semibold tabular-nums">
                                {{ health.summary.slow }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                With more than {{ health.slowDays }} days on
                                hand
                            </span>
                        </button>
                    </li>
                    <li class="flex">
                        <button
                            type="button"
                            class="flex w-full flex-col gap-0.5 rounded-xl px-3 py-2.5 text-left shadow-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:flex-row sm:items-baseline sm:gap-2 sm:px-4"
                            :class="
                                show === 'expiry_loss'
                                    ? 'bg-info-wash ring-2 ring-foreground'
                                    : 'bg-card'
                            "
                            :aria-pressed="show === 'expiry_loss'"
                            @click="chooseGroup('expiry_loss')"
                        >
                            <span class="text-lg font-semibold tabular-nums">
                                {{ health.summary.expiryLoss }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                With stock lost to expiry
                            </span>
                        </button>
                    </li>
                </ul>

                <section
                    class="flex flex-col rounded-xl bg-card px-3.5 pt-4 pb-2.5 shadow-card"
                    aria-labelledby="stock-health-list-title"
                >
                    <div
                        class="mx-1.5 mb-2 flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center"
                    >
                        <h2
                            id="stock-health-list-title"
                            class="text-[17px] font-semibold"
                        >
                            Stock health
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground"
                            >{{ health.branchName }} · quantities only · last
                            {{ days }} days</span
                        >
                        <form
                            class="flex min-w-0 flex-1 flex-wrap items-center gap-2 sm:justify-end"
                            role="search"
                            @submit.prevent="visit()"
                        >
                            <!-- Daniel: the period applies at once; a search runs on Enter. -->
                            <label
                                class="w-full min-w-0 sm:w-auto sm:max-w-80 sm:flex-[1_1_220px]"
                                ><span class="sr-only"
                                    >Search SKU, item or location</span
                                >
                                <Input
                                    v-model="q"
                                    maxlength="100"
                                    placeholder="Search SKU, item or location"
                                    class="h-11 lg:h-9"
                                />
                            </label>
                            <div
                                class="flex flex-wrap items-center gap-1.5"
                                role="group"
                                aria-labelledby="stock-health-period-label"
                                data-testid="stock-health-period"
                            >
                                <span
                                    id="stock-health-period-label"
                                    class="text-[12.5px] text-muted-foreground"
                                    >Period</span
                                >
                                <button
                                    v-for="period in health.periods"
                                    :key="period"
                                    type="button"
                                    :aria-pressed="days === period"
                                    class="min-h-11 rounded-full px-3.5 text-[13px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-[38px]"
                                    :class="
                                        days === period
                                            ? 'bg-info-wash font-semibold text-foreground shadow-[inset_0_0_0_1.5px_currentColor]'
                                            : 'bg-muted text-foreground/80 hover:bg-accent'
                                    "
                                    @click="choosePeriod(period)"
                                >
                                    Last {{ period }} days
                                </button>
                            </div>
                            <div
                                class="flex flex-wrap items-center gap-1.5"
                                role="group"
                                aria-label="Movement"
                                data-testid="stock-health-movement"
                            >
                                <span
                                    class="text-[12.5px] text-muted-foreground"
                                    aria-hidden="true"
                                    >Movement</span
                                >
                                <button
                                    v-for="option in moveOptions"
                                    :key="option.label"
                                    type="button"
                                    :aria-pressed="move === option.value"
                                    class="min-h-11 rounded-full px-3.5 text-[13px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                    :class="
                                        move === option.value
                                            ? 'bg-info-wash font-semibold text-foreground shadow-[inset_0_0_0_1.5px_currentColor]'
                                            : 'bg-muted text-foreground/80 hover:bg-accent'
                                    "
                                    @click="chooseMove(option.value)"
                                >
                                    {{ option.label }}
                                </button>
                            </div>
                            <Button type="submit" class="sr-only"
                                >Search</Button
                            >
                        </form>
                    </div>

                    <p
                        class="mx-2.5 mb-2 text-[12.5px] text-muted-foreground"
                        data-testid="stock-health-movement-hint"
                    >
                        Based on how often it was dispensed at this branch in
                        the last {{ health.movementDays ?? 90 }} days, whichever
                        period you choose.
                    </p>
                    <p
                        v-if="health.rows.length === 0"
                        class="mx-2.5 mb-2 text-sm text-muted-foreground"
                    >
                        No stock was held or used at this branch in the period.
                    </p>
                    <template v-else>
                        <div
                            class="hidden items-center gap-x-3 gap-y-1 px-2.5 pb-1.5 text-[11.5px] font-semibold tracking-[0.04em] text-muted-foreground uppercase lg:grid lg:grid-cols-[minmax(200px,2fr)_90px_130px_90px_minmax(140px,1fr)]"
                            aria-hidden="true"
                        >
                            <span>SKU and location</span>
                            <span class="text-right">Used</span>
                            <span class="text-right">Days on hand</span>
                            <span class="text-right">Turnover</span>
                            <span>Expiry loss</span>
                        </div>
                        <ul aria-label="Stock health by SKU" class="text-sm">
                            <li
                                v-for="row in health.rows"
                                :key="row.key"
                                class="grid grid-cols-2 items-center gap-x-3 gap-y-1 border-b border-border/60 px-2.5 py-2.5 last:border-0 lg:min-h-12 lg:grid-cols-[minmax(200px,2fr)_90px_130px_90px_minmax(140px,1fr)] lg:py-1.5"
                            >
                                <div class="col-span-2 min-w-0 lg:col-span-1">
                                    <p class="font-medium break-words">
                                        <button
                                            type="button"
                                            class="rounded-md text-left hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            :aria-expanded="openKey === row.key"
                                            @click="
                                                openKey =
                                                    openKey === row.key
                                                        ? null
                                                        : row.key
                                            "
                                        >
                                            {{ row.itemName }}
                                        </button>
                                    </p>
                                    <span
                                        v-if="row.movement === 'fast'"
                                        class="mb-0.5 inline-flex items-center gap-1.5 rounded-full bg-success-wash px-2 py-0.5 text-xs font-semibold text-success"
                                        data-testid="movement-chip"
                                        ><span
                                            class="size-1.5 rounded-full bg-current"
                                            aria-hidden="true"
                                        ></span
                                        >Fast moving</span
                                    >
                                    <span
                                        v-else-if="row.movement === 'slow'"
                                        class="mb-0.5 inline-flex items-center gap-1.5 rounded-full bg-warning-wash px-2 py-0.5 text-xs font-semibold text-warning"
                                        data-testid="movement-chip"
                                        ><span
                                            class="size-1.5 rounded-full bg-current"
                                            aria-hidden="true"
                                        ></span
                                        >Slow moving</span
                                    >
                                    <p class="text-xs text-muted-foreground">
                                        {{ row.skuCode }} · {{ row.location }} ·
                                        <span class="tabular-nums"
                                            >on hand
                                            {{
                                                quantity(
                                                    row.onHand,
                                                    row.stockUnit,
                                                )
                                            }}
                                            <template
                                                v-if="row.usable !== row.onHand"
                                                >· usable
                                                {{
                                                    quantity(
                                                        row.usable,
                                                        row.stockUnit,
                                                    )
                                                }}</template
                                            ></span
                                        >
                                    </p>
                                </div>
                                <dl class="contents">
                                    <div class="min-w-0 lg:text-right">
                                        <dt
                                            class="text-xs text-muted-foreground lg:sr-only"
                                        >
                                            Used
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{
                                                Number(row.used) === 0
                                                    ? 'No use'
                                                    : trimQuantity(row.used)
                                            }}
                                        </dd>
                                    </div>
                                    <div class="min-w-0 lg:text-right">
                                        <dt
                                            class="text-xs text-muted-foreground lg:sr-only"
                                        >
                                            Days on hand
                                        </dt>
                                        <dd
                                            v-if="row.noUse"
                                            class="font-semibold text-warning"
                                            data-testid="no-use"
                                        >
                                            <span class="sm:hidden">No use</span
                                            ><span class="hidden sm:inline"
                                                >No use in this period</span
                                            >
                                        </dd>
                                        <dd
                                            v-else-if="row.daysOnHand === null"
                                            class="text-sm text-muted-foreground"
                                        >
                                            No usable stock
                                        </dd>
                                        <dd
                                            v-else-if="row.daysOnHand > 365"
                                            class="font-semibold text-warning"
                                            :title="
                                                plural(
                                                    row.daysOnHand,
                                                    'day',
                                                    'days',
                                                )
                                            "
                                            data-testid="over-a-year"
                                        >
                                            More than 1 year
                                            <span class="sr-only"
                                                >({{
                                                    plural(
                                                        row.daysOnHand,
                                                        'day',
                                                        'days',
                                                    )
                                                }})</span
                                            >
                                        </dd>
                                        <dd
                                            v-else
                                            class="tabular-nums"
                                            :class="{
                                                'font-semibold text-warning':
                                                    row.daysOnHand >
                                                    health.slowDays,
                                            }"
                                        >
                                            {{
                                                plural(
                                                    row.daysOnHand,
                                                    'day',
                                                    'days',
                                                )
                                            }}
                                        </dd>
                                    </div>
                                    <div class="min-w-0 lg:text-right">
                                        <dt
                                            class="text-xs text-muted-foreground lg:sr-only"
                                        >
                                            Turnover
                                        </dt>
                                        <dd
                                            v-if="row.noUse"
                                            class="text-muted-foreground"
                                        >
                                            —
                                        </dd>
                                        <dd
                                            v-else-if="row.turnover !== null"
                                            class="tabular-nums"
                                        >
                                            {{ row.turnover }} times
                                        </dd>
                                        <dd
                                            v-else
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            Not enough stock history
                                        </dd>
                                    </div>
                                    <div class="min-w-0">
                                        <dt
                                            class="text-xs text-muted-foreground lg:sr-only"
                                        >
                                            Expiry loss
                                        </dt>
                                        <dd
                                            v-if="
                                                row.expiryLossPercent !== null
                                            "
                                        >
                                            <span
                                                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums"
                                                :class="
                                                    Number(
                                                        row.expiryLossPercent,
                                                    ) > 0
                                                        ? 'bg-muted text-destructive'
                                                        : 'text-muted-foreground'
                                                "
                                                >{{ row.expiryLossPercent }}% ·
                                                {{
                                                    quantity(
                                                        row.expired,
                                                        row.stockUnit,
                                                    )
                                                }}
                                                expired</span
                                            >
                                        </dd>
                                        <dd
                                            v-else
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            No use or write-offs
                                        </dd>
                                    </div>
                                </dl>
                                <div
                                    v-if="openKey === row.key"
                                    class="col-span-full flex flex-wrap gap-2 pt-1 pb-1"
                                    data-testid="stock-health-actions"
                                >
                                    <ActionLink
                                        :href="`/inventory/counts?q=${encodeURIComponent(row.skuCode)}`"
                                        variant="outline"
                                        class="min-h-11 rounded-full lg:min-h-9"
                                        >Count this stock</ActionLink
                                    >
                                    <ActionLink
                                        v-if="row.expiryLoss"
                                        :href="`/inventory/writeoffs?q=${encodeURIComponent(row.skuCode)}`"
                                        variant="outline"
                                        class="min-h-11 rounded-full lg:min-h-9"
                                        >Write off expired stock</ActionLink
                                    >
                                    <ActionLink
                                        :href="`/inventory/branch-replenishment?q=${encodeURIComponent(row.skuCode)}`"
                                        variant="outline"
                                        class="min-h-11 rounded-full lg:min-h-9"
                                        >Can another branch use it?</ActionLink
                                    >
                                </div>
                            </li>
                        </ul>
                        <p class="mx-2.5 mt-2 text-xs text-muted-foreground">
                            Showing {{ health.rows.length }} of
                            {{ health.total }} · longest on hand first; stock
                            with no use in the period comes first of all.
                        </p>
                    </template>
                </section>
                <CompactPagination
                    v-if="health.total > 0"
                    :current-page="health.page"
                    :last-page="health.lastPage"
                    :total="health.total"
                    @change="(page) => visit(page)"
                />
            </div>

            <aside
                class="flex w-full min-w-0 flex-[1_1_280px] flex-col gap-3.5 lg:max-w-[300px]"
            >
                <section
                    class="space-y-2 rounded-xl bg-card px-4 py-[18px] text-[12.5px] shadow-card"
                    data-testid="stock-health-method"
                >
                    <h2 class="text-base font-semibold">
                        What the columns mean
                    </h2>
                    <p>
                        <strong>Used</strong> is what was dispensed or used in a
                        treatment room in the period.
                    </p>
                    <p>
                        <strong>Days on hand</strong> is the usable stock now ÷
                        the average use a day.
                    </p>
                    <p>
                        <strong>Turnover</strong> is used ÷ the average stock
                        held.
                    </p>
                    <p>
                        <strong>Expiry loss</strong> is the stock written off as
                        expired ÷ (used + all write-offs).
                    </p>
                    <p
                        class="rounded-xl bg-warning-wash px-2.5 py-2 text-warning"
                    >
                        No money figures: stock value waits for the clinic's
                        cost policy. Quantities only.
                    </p>
                </section>
                <section
                    class="space-y-2 rounded-xl bg-card px-4 py-[18px] shadow-card"
                    aria-labelledby="stock-health-related-heading"
                >
                    <h2
                        id="stock-health-related-heading"
                        class="text-[15px] font-semibold"
                    >
                        Related
                    </h2>
                    <div class="flex flex-col gap-2">
                        <ActionLink
                            href="/inventory/reorder-suggestions"
                            variant="secondary"
                            class="min-h-11 rounded-full border-0 bg-muted hover:bg-accent lg:min-h-10"
                            >Reorder suggestions</ActionLink
                        >
                        <ActionLink
                            v-if="canSeeMovementReport"
                            href="/reports/stock-movement"
                            variant="secondary"
                            class="min-h-11 rounded-full border-0 bg-muted hover:bg-accent lg:min-h-10"
                            >Stock movement report</ActionLink
                        >
                    </div>
                </section>
            </aside>
        </div>
    </main>
</template>
