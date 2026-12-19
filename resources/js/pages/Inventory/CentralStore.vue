<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Info, Search } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { quantityWithUnit } from '@/lib/inventory-words';
import { formatDate } from '@/lib/presentation';
import { trimQuantity } from '@/lib/supplier-terms';

// STK-47 and STK-60 (design note STK-47-60-DESIGN.md revision 2 with Daniel's conditions): the central store, read
// only, with the weekly request day. No cost or value is shown here.
type Tone = 'neutral' | 'success' | 'warning' | 'danger';
type StoreRow = {
    skuCode: string;
    itemName: string;
    stockUnit: string;
    usable: string;
    notUsable: string;
    nearestExpiry: string | null;
    locations: Array<{ name: string; usable: string }>;
    used30: string;
    coverWeeks: string | null;
    coverTone: Tone;
};
type BranchCell = {
    branchId: number;
    branch: string;
    usable: string;
    level: string | null;
    below: boolean;
    // Owner, 18 Dec 2026: what tops the branch up to its target days of use.
    topUp?: string;
};
type BranchRow = {
    skuCode: string;
    itemName: string;
    stockUnit: string;
    shortAnywhere: boolean;
    branches: BranchCell[];
};
type RequestRow = {
    publicId: string;
    number: string;
    status:
        'requested' | 'approved' | 'dispatched' | 'received_with_differences';
    requestedOn: string;
    from: string;
    to: string;
    lineCount: number;
    href: string;
};
type WeekCard = {
    branchId: number;
    branch: string;
    weekOf: string;
    sent: boolean;
    sentOn: string | null;
    sentBy: string | null;
    rejected: boolean;
    tone: 'success' | 'neutral' | 'warning';
};
type Paged<T> = { rows: T[]; page: number; lastPage: number; total: number };

const props = defineProps<{
    store: {
        stores: Array<{ name: string }>;
        requestDay: { weekday: number; name: string };
        canChangeDay: boolean;
        settingLockVersion: number;
        lookBackDays: number;
        targetDays?: number;
        filters: { tab: 'store' | 'branches' | 'requests'; q: string };
        thisWeek: WeekCard[];
        storeStock: Paged<StoreRow>;
        branchStock: Paged<BranchRow> & {
            branches: Array<{ id: number; name: string }>;
        };
        requests: Array<{ branch: string; rows: RequestRow[] }>;
        requestsMore: number;
    };
}>();

const q = ref(props.store.filters.q);
const visit = (query: { tab?: string; page?: number } = {}) =>
    router.get(
        '/inventory/central-store',
        {
            tab: query.tab ?? props.store.filters.tab,
            q: q.value || undefined,
            page: query.page ?? 1,
        },
        { preserveScroll: true, preserveState: true },
    );

const tabs = computed(() => [
    {
        value: 'branches',
        label: 'Branch stock',
        count: props.store.branchStock.total,
    },
    {
        value: 'store',
        label: 'Store stock',
        count: props.store.storeStock.total,
    },
]);
// Owner, 19 Dec 2026: Requests from branches is its own Central store pill now, so the view switch shows only on Send to
// branches (Branch stock, the prototype's table, and the store's own stock).

// Page 50: the notes for each view sit behind "About this view".
const aboutOpen = ref(false);
const storeNames = computed(() =>
    props.store.stores.map((s) => s.name).join(', '),
);
const aboutText = computed(() => {
    if (props.store.filters.tab === 'branches') {
        return `Each branch's usable stock against its reorder level, so the store sees who is short before they ask. "Send" tops a branch up to ${props.store.targetDays ?? 21} days of its own use over the last ${props.store.lookBackDays} days.`;
    }

    if (props.store.filters.tab === 'requests') {
        return 'Approve, send and receive stay on the Transfers tab of the Inventory page. A request shows there for its own branch (its 50 newest requests), so switch to that branch to act on it. Requests from a branch that is no longer active are listed under Other branches.';
    }

    return `Usable stock only. Recalled, expired or quarantined stock is shown apart. A batch held at a branch still counts as usable here, because branch holds don't apply at the store. Cover is at the branches' combined use over the last ${props.store.lookBackDays} days.`;
});

// Page 50 (owner pick B): "388 tablets", not "388 tablet".
const quantity = (value: string, unit: string) => quantityWithUnit(value, unit);
const firstLower = (text: string) =>
    text.charAt(0).toLowerCase() + text.slice(1);

// Cover in words with its tone: less than 1 week destructive, 1 to 2 weeks warning, never colour alone.
const coverWords = (row: StoreRow): string => {
    if (row.coverWeeks === null) {
        return `No use in ${props.store.lookBackDays} days`;
    }

    if (row.coverTone === 'danger') {
        return 'Less than 1 week';
    }

    return `${row.coverWeeks} ${row.coverWeeks === '1.0' ? 'week' : 'weeks'}`;
};

const weekWords = (card: WeekCard): string =>
    card.sent
        ? `Sent ${card.sentOn}${card.sentBy ? ` by ${card.sentBy}` : ''}`
        : 'Not sent yet';

const statusWords: Record<RequestRow['status'], string> = {
    requested: 'Waiting for approval',
    approved: 'Approved',
    dispatched: 'Dispatched',
    received_with_differences: 'Received with differences',
};
const statusTone: Record<RequestRow['status'], Tone> = {
    requested: 'warning',
    approved: 'neutral',
    dispatched: 'neutral',
    received_with_differences: 'warning',
};

const levelWords = (cell: BranchCell, unit: string): string =>
    cell.level === null
        ? `${quantity(cell.usable, unit)} · no level`
        : `${trimQuantity(cell.usable)} of level ${trimQuantity(cell.level)}`;

// The request-day sheet: one setting, weekday radios only (revision 2 drops the cut-off time).
const sheetOpen = ref(false);
const saving = ref(false);
const form = reactive({
    weekday: props.store.requestDay.weekday,
    key: crypto.randomUUID(),
});
const errors = ref<Record<string, string>>({});
const days = [
    { value: 1, label: 'Monday' },
    { value: 2, label: 'Tuesday' },
    { value: 3, label: 'Wednesday' },
    { value: 4, label: 'Thursday' },
    { value: 5, label: 'Friday' },
    { value: 6, label: 'Saturday' },
    { value: 7, label: 'Sunday' },
];
const openSheet = () => {
    form.weekday = props.store.requestDay.weekday;
    form.key = crypto.randomUUID();
    errors.value = {};
    sheetOpen.value = true;
};
const generalError = computed(
    () =>
        errors.value.lock_version ?? errors.value.idempotency_key ?? undefined,
);
const saveDay = () =>
    router.put(
        '/inventory/central-store/request-day',
        {
            request_weekday: form.weekday,
            lock_version: props.store.settingLockVersion,
            idempotency_key: form.key,
        },
        {
            preserveScroll: true,
            onStart: () => (saving.value = true),
            onFinish: () => (saving.value = false),
            onSuccess: () => (sheetOpen.value = false),
            onError: (bag) => (errors.value = bag as Record<string, string>),
        },
    );
</script>

<template>
    <Head title="Central store" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <!-- Page 50 (owner pick C, 8 Dec 2026); Menu 2 (15 Dec 2026): a second-row tab of Transfer stock. -->
        <PageHeader title="Inventory"> </PageHeader>
        <InventoryHubTabs
            hub="movement"
            current="transfer"
            :sub="store.filters.tab === 'requests' ? 'central' : 'central-send'"
        />

        <!-- Page 50 (owner pick B, 9 Dec 2026): one slim blue card holds the request day, this week per branch, the
             view pills, the search and About; each view is one line a row. -->
        <section
            class="flex flex-col gap-2 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-2.5 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="This week"
            data-testid="central-store-hero"
        >
            <div
                class="flex flex-wrap items-center gap-x-2 gap-y-1.5 px-1 text-[12.5px]"
            >
                <span v-if="storeNames" class="text-muted-foreground"
                    >{{ storeNames }} ·</span
                >
                <span
                    class="text-[13px] font-semibold"
                    data-testid="central-store-request-day"
                    >Request day: {{ store.requestDay.name }}</span
                >
                <Button
                    v-if="store.canChangeDay"
                    type="button"
                    variant="outline"
                    class="min-h-11 rounded-full bg-card px-3 lg:min-h-7"
                    data-testid="central-store-change-day"
                    @click="openSheet"
                    >Change</Button
                >
                <template v-if="store.thisWeek.length">
                    <span class="text-muted-foreground max-sm:w-full"
                        ><span class="max-sm:hidden">· </span
                        >{{ store.thisWeek[0].weekOf }}:</span
                    >
                    <ul class="contents" aria-label="Store requests this week">
                        <li
                            v-for="(card, index) in store.thisWeek"
                            :key="card.branchId"
                            class="inline-flex items-center gap-1.5 max-sm:w-full"
                            data-testid="central-store-week-card"
                        >
                            <span
                                v-if="index > 0"
                                class="text-muted-foreground max-sm:hidden"
                                aria-hidden="true"
                                >·</span
                            >
                            <span
                                class="size-2 shrink-0 rounded-full"
                                :class="
                                    card.tone === 'success'
                                        ? 'bg-success'
                                        : card.tone === 'warning'
                                          ? 'bg-warning'
                                          : 'bg-muted-foreground/50'
                                "
                                aria-hidden="true"
                            />
                            <span
                                ><span class="font-medium">{{
                                    card.branch
                                }}</span>
                                {{ firstLower(weekWords(card))
                                }}<template v-if="card.rejected"
                                    >; its latest request was rejected, it can
                                    send another</template
                                ></span
                            >
                        </li>
                    </ul>
                </template>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <OperationalTabs
                    v-if="store.filters.tab !== 'requests'"
                    :model-value="store.filters.tab"
                    :tabs="tabs"
                    label="Central store views"
                    variant="pill"
                    wrap
                    @update:model-value="(tab) => visit({ tab })"
                />
                <form
                    v-if="store.filters.tab !== 'requests'"
                    class="relative min-w-[14rem] flex-1"
                    role="search"
                    @submit.prevent="visit()"
                >
                    <label class="sr-only" for="central-store-search"
                        >Search medicine or SKU</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="central-store-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search medicine or SKU"
                        class="h-11 rounded-full bg-background pl-10 lg:h-8"
                    />
                    <Button type="submit" class="sr-only">Search</Button>
                </form>
                <button
                    type="button"
                    class="ms-auto inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-[12.5px] whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    :aria-expanded="aboutOpen"
                    aria-controls="central-store-about"
                    @click="aboutOpen = !aboutOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ aboutOpen ? 'Hide' : 'About this view' }}
                </button>
            </div>
            <section
                v-show="aboutOpen"
                id="central-store-about"
                class="flex flex-col gap-2 rounded-xl bg-card/70 px-4 py-3 text-[12.5px]"
                aria-label="About this view"
                data-testid="central-store-about"
            >
                <p class="leading-relaxed">{{ aboutText }}</p>
                <p class="text-muted-foreground">
                    Stock only: no patient details and no cost. Nothing is
                    approved, sent or received on this page.
                </p>
            </section>
        </section>
        <EmptyState
            v-if="store.filters.tab === 'store' && !store.stores.length"
            title="No central store yet"
            description="The central store is a stock location with no branch. Set one up in Stock setup."
        />
        <!-- Store stock: one line a medicine, cover on the right. -->
        <section
            v-if="store.filters.tab === 'store' && store.stores.length"
            aria-label="Store stock"
            class="flex flex-col gap-2 rounded-2xl bg-card px-3.5 py-2 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <ul class="text-sm" aria-label="Store stock">
                <li
                    v-if="store.storeStock.rows.length === 0"
                    class="px-1 py-2 text-muted-foreground"
                >
                    The store holds no stock.
                </li>
                <li
                    v-for="row in store.storeStock.rows"
                    :key="row.skuCode"
                    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-border/60 px-1 py-2.5 last:border-b-0"
                >
                    <div class="min-w-0">
                        <p class="break-words">
                            <span class="font-medium">{{ row.itemName }}</span
                            ><span
                                class="ml-1.5 text-xs text-muted-foreground"
                                >{{ row.skuCode }}</span
                            >
                        </p>
                        <p
                            class="text-[13px] text-muted-foreground tabular-nums"
                        >
                            {{ quantity(row.usable, row.stockUnit) }}
                            usable<template v-if="row.notUsable !== '0.000'">
                                ·
                                {{ quantity(row.notUsable, row.stockUnit) }}
                                held or expired</template
                            >
                            ·
                            {{
                                row.nearestExpiry
                                    ? `expires ${formatDate(row.nearestExpiry)}`
                                    : 'no expiry date'
                            }}<template v-if="row.locations.length > 1">
                                ·
                                {{
                                    row.locations
                                        .map(
                                            (l) =>
                                                `${l.name} ${trimQuantity(l.usable)}`,
                                        )
                                        .join(' · ')
                                }}</template
                            >
                        </p>
                    </div>
                    <StatusBadge
                        status="cover"
                        :tone="row.coverTone"
                        :label="coverWords(row)"
                        dot
                    />
                </li>
            </ul>
            <CompactPagination
                v-if="store.storeStock.lastPage > 1"
                :current-page="store.storeStock.page"
                :last-page="store.storeStock.lastPage"
                :total="store.storeStock.total"
                @change="(page) => visit({ page })"
            />
        </section>

        <!-- Branch stock: one line a medicine, each branch against its level; short anywhere first. -->
        <section
            v-if="store.filters.tab === 'branches'"
            aria-label="Branch stock"
            class="flex flex-col gap-2 rounded-2xl bg-card px-3.5 py-2 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <!-- UI parity (owner, 18 Dec 2026): the prototype's "Send to branches" table, a column per branch. -->
            <div class="overflow-x-auto">
                <table
                    class="w-full text-left text-[13px]"
                    aria-label="Branch stock"
                >
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th
                                v-for="branch in store.branchStock.branches"
                                :key="branch.id"
                                class="px-2 py-2 text-right font-medium"
                            >
                                {{ branch.name }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="store.branchStock.rows.length === 0">
                            <td
                                :colspan="store.branchStock.branches.length + 1"
                                class="px-2 py-3 text-muted-foreground"
                            >
                                No stock or reorder levels to show.
                            </td>
                        </tr>
                        <tr
                            v-for="row in store.branchStock.rows"
                            :key="row.skuCode"
                            class="border-b last:border-b-0"
                        >
                            <td class="px-2 py-2.5">
                                <div class="font-semibold break-words">
                                    {{ row.itemName }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ row.skuCode }} · {{ row.stockUnit }}
                                </div>
                                <StatusBadge
                                    v-if="row.shortAnywhere"
                                    status="below_level"
                                    tone="warning"
                                    label="Below level"
                                    dot
                                />
                            </td>
                            <td
                                v-for="cell in row.branches"
                                :key="cell.branchId"
                                class="px-2 py-2.5 text-right tabular-nums"
                                :class="
                                    cell.below
                                        ? 'font-medium text-warning-strong'
                                        : ''
                                "
                            >
                                {{ levelWords(cell, row.stockUnit) }}
                                <div
                                    v-if="cell.topUp && Number(cell.topUp) > 0"
                                    class="text-xs font-semibold text-primary"
                                >
                                    send {{ trimQuantity(cell.topUp) }}
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <CompactPagination
                v-if="store.branchStock.lastPage > 1"
                :current-page="store.branchStock.page"
                :last-page="store.branchStock.lastPage"
                :total="store.branchStock.total"
                @change="(page) => visit({ page })"
            />
        </section>

        <!-- Requests to the store: grouped by branch, oldest first; the whole row opens the request. -->
        <section
            v-if="store.filters.tab === 'requests'"
            aria-label="Requests to the store"
            class="flex flex-col gap-3 rounded-2xl bg-card px-3.5 py-3 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <p
                v-if="store.requests.length === 0"
                class="px-1 text-sm text-muted-foreground"
            >
                No open requests to the store.
            </p>
            <!-- UI parity (owner, 18 Dec 2026): the prototype's "Requests from branches" table, Open per row. -->
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-2 py-2 font-medium">Request</th>
                            <th class="px-2 py-2 font-medium">Branch</th>
                            <th class="px-2 py-2 font-medium">To</th>
                            <th class="px-2 py-2 font-medium">Items</th>
                            <th class="px-2 py-2 font-medium">Date</th>
                            <th class="px-2 py-2 font-medium">Status</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Open</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template
                            v-for="group in store.requests"
                            :key="group.branch"
                        >
                            <tr
                                v-for="row in group.rows"
                                :key="row.publicId"
                                class="border-b last:border-b-0"
                                data-testid="central-store-request"
                            >
                                <td
                                    class="px-2 py-2.5 font-semibold whitespace-nowrap"
                                >
                                    {{ row.number }}
                                </td>
                                <td class="px-2 py-2.5">{{ group.branch }}</td>
                                <td class="px-2 py-2.5">{{ row.to }}</td>
                                <td class="px-2 py-2.5 text-xs tabular-nums">
                                    {{ row.lineCount }}
                                    {{ row.lineCount === 1 ? 'line' : 'lines' }}
                                </td>
                                <td class="px-2 py-2.5 whitespace-nowrap">
                                    {{ row.requestedOn }}
                                </td>
                                <td class="px-2 py-2.5">
                                    <StatusBadge
                                        :status="row.status"
                                        :tone="statusTone[row.status]"
                                        :label="statusWords[row.status]"
                                    />
                                </td>
                                <td class="px-2 py-2.5 text-right">
                                    <Link
                                        :href="row.href"
                                        class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-[13px] font-semibold hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        >Open</Link
                                    >
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p
                v-if="store.requestsMore > 0"
                class="px-1 text-sm text-muted-foreground"
                data-testid="central-store-requests-more"
            >
                Showing the 100 oldest open requests, and
                {{ store.requestsMore }} more.
            </p>
        </section>

        <Sheet v-model:open="sheetOpen">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-md"
                data-testid="central-store-day-sheet"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>Store request day</SheetTitle>
                    <SheetDescription
                        >This only reminds and warns. It never blocks a
                        request.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="central-store-day-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="saveDay"
                >
                    <!-- What the chosen day means; follows the pills, saved only on Save. -->
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        aria-live="polite"
                        data-testid="central-store-day-preview"
                    >
                        <p class="text-base font-semibold">
                            Requests every
                            {{
                                days.find((day) => day.value === form.weekday)
                                    ?.label
                            }}
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            Store requesters get a reminder that day
                        </p>
                        <p class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Requests on other days show a warning</span
                            >
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Never blocks</span
                            >
                        </p>
                    </div>
                    <fieldset
                        class="flex min-w-0 flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <legend class="sr-only">Request day</legend>
                        <h3 class="text-sm font-semibold" aria-hidden="true">
                            Request day
                        </h3>
                        <div
                            class="relative grid grid-cols-4 rounded-[18px] bg-muted p-[3px]"
                            data-testid="central-store-day-pills"
                        >
                            <SlidingPill />
                            <label
                                v-for="day in days"
                                :key="day.value"
                                class="flex min-h-11 cursor-pointer items-center justify-center rounded-full px-1 text-center text-sm text-muted-foreground has-checked:bg-card has-checked:text-foreground has-checked:shadow-card has-focus-visible:ring-2 has-focus-visible:ring-ring sm:min-h-9"
                                ><input
                                    v-model="form.weekday"
                                    type="radio"
                                    name="request_weekday"
                                    class="sr-only"
                                    :value="day.value"
                                />{{ day.label }}</label
                            >
                        </div>
                        <InputError :message="errors.request_weekday" />
                    </fieldset>
                    <InputError :message="generalError" />
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-testid="central-store-day-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        :disabled="saving"
                        @click="sheetOpen = false"
                        >Cancel</Button
                    ><Button
                        type="submit"
                        form="central-store-day-form"
                        class="min-h-11 flex-[2]"
                        :disabled="saving"
                        >Save</Button
                    >
                </div>
            </SheetContent>
        </Sheet>
    </main>
</template>
