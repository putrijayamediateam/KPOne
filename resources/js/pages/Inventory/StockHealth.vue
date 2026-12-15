<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Info, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import CsvDownloadButton from '@/components/inventory/CsvDownloadButton.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { OperationalTabs } from '@/components/ui/tabs';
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
    canDownload?: boolean;
    health: {
        branchName: string;
        periods: number[];
        holdingDays: number;
        holdingLookBackDays: number;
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
        // STK-66b: only people who can count see the Count button.
        canCount?: boolean;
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
// Page 45 (owner pick B, 9 Dec 2026): the three groups are pill tabs with blue counts; All shows every row.
const groupTabs = computed(() => [
    { value: 'all', label: 'All' },
    {
        value: 'no_use',
        label: `Not used in ${props.health.filters.days} days`,
        count: props.health.summary.noUse,
    },
    {
        value: 'slow',
        label: 'Too much on hand',
        count: props.health.summary.slow,
    },
    {
        value: 'expiry_loss',
        label: 'Lost to expiry',
        count: props.health.summary.expiryLoss,
    },
]);
const chooseGroup = (value: string) => {
    show.value = value === 'all' ? null : (value as Group);
    visit();
};
// Page 45 (owner pick C): how the figures are worked out opens on request.
const helpOpen = ref(false);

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
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <!-- Page 45 (owner pick C, 8 Dec 2026; groups as tabs, pick B 9 Dec): a tab of the Stock hub; the blue card holds the groups and the period. -->
        <PageHeader title="Sales & cost" :description="health.branchName">
            <template v-if="canDownload" #actions>
                <CsvDownloadButton
                    kind="stock-health"
                    :query="{
                        days: health.filters.days,
                        q: health.filters.q,
                        show: health.filters.show,
                        move: health.filters.move,
                    }"
                />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="sales" current="health" />

        <section
            class="grid gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-2.5 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center lg:gap-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Stock health summary and period"
            data-testid="stock-health-hero"
        >
            <OperationalTabs
                :model-value="show ?? 'all'"
                :tabs="groupTabs"
                label="Stock health groups"
                variant="pill"
                wrap
                class="min-w-0"
                data-testid="stock-health-summary"
                @update:model-value="chooseGroup"
            />
            <!-- Owner, 9 Dec 2026: no "Period" heading and a slimmer card; the days name the choice. -->
            <div class="lg:justify-self-end">
                <div
                    class="relative inline-flex w-fit max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Period"
                    data-testid="stock-health-period"
                >
                    <SlidingPill remember="inventory-stock-health-period" />
                    <button
                        v-for="period in health.periods"
                        :key="period"
                        type="button"
                        :aria-pressed="days === period"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                        :class="
                            days === period
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        @click="choosePeriod(period)"
                    >
                        {{ period }} days
                    </button>
                </div>
            </div>
        </section>

        <form
            class="flex flex-col gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            role="search"
            @submit.prevent="visit()"
        >
            <div class="flex flex-wrap items-center gap-2">
                <!-- Daniel: the period and movement apply at once; a search runs on Enter. -->
                <div class="relative min-w-[14rem] flex-1">
                    <label for="stock-health-search" class="sr-only"
                        >Search medicine, SKU or location</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="stock-health-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search medicine, SKU or location"
                        class="h-11 rounded-full pl-10 lg:h-9"
                    />
                </div>
                <div
                    class="relative inline-flex max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-1"
                    role="group"
                    aria-label="Movement"
                    data-testid="stock-health-movement"
                >
                    <SlidingPill remember="inventory-stock-health-movement" />
                    <button
                        v-for="option in moveOptions"
                        :key="option.label"
                        type="button"
                        :aria-pressed="move === option.value"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            move === option.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        @click="chooseMove(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <Button
                    type="button"
                    variant="ghost"
                    class="min-h-11 gap-1.5 rounded-full px-3 text-[13px] text-muted-foreground hover:text-foreground lg:min-h-9"
                    :aria-expanded="helpOpen"
                    aria-controls="stock-health-method"
                    @click="helpOpen = !helpOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ helpOpen ? 'Hide' : "How it's worked out" }}
                </Button>
                <Button type="submit" class="sr-only">Search</Button>
            </div>
            <p
                class="text-[12.5px] text-muted-foreground"
                data-testid="stock-health-movement-hint"
            >
                Based on how often it was dispensed at this branch in the last
                {{ health.movementDays ?? 90 }} days, whichever period you
                choose.
            </p>
            <section
                v-show="helpOpen"
                id="stock-health-method"
                class="grid gap-x-6 gap-y-1.5 rounded-xl bg-muted/60 px-4 py-3 text-[12.5px] sm:grid-cols-2"
                aria-label="How it's worked out"
                data-testid="stock-health-method"
            >
                <p>
                    <strong>Used</strong> is what was dispensed or used in a
                    treatment room in the period.
                </p>
                <p>
                    <strong>Days on hand</strong> is the usable stock now ÷ the
                    average use a day.
                </p>
                <p>
                    <strong>Turnover</strong> is used ÷ the average stock held.
                </p>
                <p>
                    <strong>Expiry loss</strong> is the stock written off as
                    expired ÷ (used + all write-offs).
                </p>
                <p class="sm:col-span-2" data-testid="holding-definition">
                    <strong>Days of stock</strong> = usable stock now ÷ the
                    average use a day over the last
                    {{ health.holdingLookBackDays }} days.
                    <strong>Too much on hand</strong> is more than
                    {{ health.holdingDays }} days of stock, whichever period you
                    choose.
                </p>
                <p class="text-muted-foreground sm:col-span-2">
                    Quantities only. Money figures are on Stock value.
                </p>
            </section>
        </form>

        <section
            class="flex flex-col rounded-2xl bg-card px-3.5 pt-3 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Stock health by SKU"
        >
            <p
                v-if="health.rows.length === 0"
                class="mx-2.5 my-2 text-sm text-muted-foreground"
            >
                {{
                    show === null
                        ? 'No stock was held or used at this branch in the period.'
                        : 'Nothing in this group for the period.'
                }}
            </p>
            <template v-else>
                <!-- Page 45 (owner pick B, 9 Dec 2026): one plain line a row and its next steps beside it. -->
                <ul aria-label="Stock health by SKU" class="text-sm">
                    <li
                        v-for="row in health.rows"
                        :key="row.key"
                        class="flex flex-col gap-2 border-b border-border/60 px-2.5 py-2.5 last:border-0 lg:flex-row lg:items-center lg:justify-between lg:gap-4"
                    >
                        <div class="min-w-0">
                            <div class="flex min-w-0 items-center gap-2">
                                <p
                                    class="min-w-0 truncate font-medium max-lg:whitespace-normal"
                                    :title="row.itemName"
                                >
                                    {{ row.itemName }}
                                </p>
                                <span
                                    v-if="row.movement === 'fast'"
                                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-success-wash px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-success"
                                    data-testid="movement-chip"
                                    ><span
                                        class="size-1.5 rounded-full bg-current"
                                        aria-hidden="true"
                                    ></span
                                    >Fast at {{ health.branchName }}</span
                                >
                                <span
                                    v-else-if="row.movement === 'slow'"
                                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-warning-wash px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-warning"
                                    data-testid="movement-chip"
                                    ><span
                                        class="size-1.5 rounded-full bg-current"
                                        aria-hidden="true"
                                    ></span
                                    >Slow at {{ health.branchName }}</span
                                >
                            </div>
                            <p
                                class="text-[13px] text-muted-foreground tabular-nums"
                                data-testid="stock-health-line"
                            >
                                {{ row.skuCode }} · {{ row.location }} ·
                                <span
                                    >on hand
                                    {{ quantity(row.onHand, row.stockUnit)
                                    }}<template
                                        v-if="row.usable !== row.onHand"
                                    >
                                        · usable
                                        {{
                                            quantity(row.usable, row.stockUnit)
                                        }}</template
                                    ></span
                                ><template v-if="row.noUse"
                                    >,
                                    <span
                                        class="font-medium text-warning"
                                        data-testid="no-use"
                                        >none used in
                                        {{ health.filters.days }} days</span
                                    ></template
                                ><template v-else
                                    ><template v-if="Number(row.used) > 0"
                                        >, used {{ trimQuantity(row.used) }} in
                                        {{ health.filters.days }} days</template
                                    >
                                    ·
                                    <span v-if="row.daysOnHand === null"
                                        >no usable stock</span
                                    ><span
                                        v-else-if="row.daysOnHand > 365"
                                        class="font-medium text-warning"
                                        :title="
                                            plural(
                                                row.daysOnHand,
                                                'day',
                                                'days',
                                            )
                                        "
                                        data-testid="over-a-year"
                                        >More than 1 year of stock</span
                                    ><span
                                        v-else
                                        :class="{
                                            'font-medium text-warning':
                                                row.slow,
                                        }"
                                        >{{
                                            plural(
                                                row.daysOnHand,
                                                'day',
                                                'days',
                                            )
                                        }}
                                        of stock</span
                                    ><template
                                        v-if="
                                            row.turnover !== null &&
                                            Number(row.used) > 0
                                        "
                                    >
                                        · turnover {{ row.turnover }}</template
                                    ></template
                                ><span
                                    v-if="
                                        Number(row.expiryLossPercent ?? 0) > 0
                                    "
                                    class="font-medium text-destructive"
                                >
                                    ·
                                    {{ quantity(row.expired, row.stockUnit) }}
                                    expired ({{ row.expiryLossPercent }}%)</span
                                >
                            </p>
                        </div>
                        <div
                            class="flex shrink-0 flex-wrap gap-2"
                            data-testid="stock-health-actions"
                        >
                            <ActionLink
                                v-if="health.canCount"
                                :href="`/inventory/counts?q=${encodeURIComponent(row.skuCode)}`"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-8"
                                :aria-label="`Count ${row.itemName} at ${row.location}`"
                                >Count</ActionLink
                            >
                            <ActionLink
                                v-if="row.expiryLoss"
                                :href="`/inventory/writeoffs?q=${encodeURIComponent(row.skuCode)}`"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-8"
                                :aria-label="`Write off expired ${row.itemName} at ${row.location}`"
                                >Write off expired</ActionLink
                            >
                            <ActionLink
                                :href="`/inventory/branch-replenishment?q=${encodeURIComponent(row.skuCode)}`"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-8"
                                :aria-label="`Offer ${row.itemName} at ${row.location} to another branch`"
                                >Offer to a branch</ActionLink
                            >
                        </div>
                    </li>
                </ul>
                <p class="mx-2.5 mt-2 text-xs text-muted-foreground">
                    Sorted longest on hand first; stock with no use in the
                    period comes first of all.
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
    </main>
</template>
