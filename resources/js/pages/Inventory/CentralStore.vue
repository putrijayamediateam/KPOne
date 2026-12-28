<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryEmpty from '@/components/inventory/InventoryEmpty.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { quantityWithUnit } from '@/lib/inventory-words';
import { formatDate } from '@/lib/presentation';
import { trimQuantity } from '@/lib/supplier-terms';

// STK-47 and STK-60 (design note STK-47-60-DESIGN.md revision 2 with Daniel's conditions): the central store, read
// only, with the weekly request day. No cost or value is shown here.
type Tone = 'neutral' | 'success' | 'warning' | 'danger';
type StoreRow = {
    skuPublicId: string;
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
    days?: number | null;
};
type BranchRow = {
    skuPublicId: string;
    skuCode: string;
    itemName: string;
    stockUnit: string;
    shortAnywhere: boolean;
    storeUsable: string;
    branches: BranchCell[];
};
type RequestLine = {
    skuPublicId: string;
    name: string;
    unit: string;
    quantity: string;
    storeHas: string;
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
    items: string;
    by: string | null;
    href: string;
    branchId: number;
    lockVersion: number;
    canDecide: boolean;
    canDispatch: boolean;
    lines: RequestLine[];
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
        canDispatch: boolean;
        canBuy: boolean;
        storeLocationPublicId: string | null;
        storeProducts: Array<{
            skuPublicId: string;
            name: string;
            unit: string;
            usable: string;
        }>;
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

// Page 10 (owner, 22 Dec 2026): the prototype's plain chips.
const statusWords: Record<RequestRow['status'], string> = {
    requested: 'Waiting',
    approved: 'Approved',
    dispatched: 'Sent',
    received_with_differences: 'Received, short',
};
const statusChip: Record<RequestRow['status'], string> = {
    requested:
        'bg-[#fff4dc] text-[#8a5a00] dark:bg-warning/15 dark:text-warning',
    approved:
        'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-primary/15 dark:text-primary',
    dispatched:
        'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-success/15 dark:text-success',
    received_with_differences:
        'bg-[#fdecec] text-[#c7141f] dark:bg-destructive/15 dark:text-destructive',
};
// "Wed 23 Dec 2026" -> "23 Dec", like the prototype.
const shortDate = (value: string) => value.split(' ').slice(1, 3).join(' ');

// Page 10: Approve and Reject on the row, through the same routes as Transfer stock; the server checks everything again.
const deciding = ref(false);
const rejecting = ref<RequestRow | null>(null);
const rejectReason = ref('');
const decide = (row: RequestRow, action: 'approve' | 'reject', extra = {}) =>
    router.post(
        `/inventory/stock-requests/${row.publicId}/${action}`,
        {
            expected_branch_id: row.branchId,
            lock_version: row.lockVersion,
            ...extra,
        },
        {
            preserveScroll: true,
            onStart: () => (deciding.value = true),
            onFinish: () => (deciding.value = false),
            onSuccess: () => (rejecting.value = null),
        },
    );
const approve = (row: RequestRow) => decide(row, 'approve');
const startReject = (row: RequestRow) => {
    rejectReason.value = '';
    rejecting.value = row;
};

const levelWords = (cell: BranchCell, unit: string): string =>
    cell.level === null
        ? `${quantity(cell.usable, unit)} · no level`
        : `${trimQuantity(cell.usable)} of level ${trimQuantity(cell.level)}`;

// UI parity (prototype "Send to branches"): whole numbers, "tablets", red when a branch has under two thirds of its target days.
const whole = (value: string) => trimQuantity(value);
const plural = (unit: string) =>
    quantityWithUnit('2', unit).replace(/^2\s*/, '');
const shortDays = (cell: BranchCell) =>
    typeof cell.days === 'number' &&
    cell.days < ((props.store.targetDays ?? 21) * 2) / 3;
// Page 10 (owner, 23 Dec 2026, "yes buat"): the Central store makes transfer DOs itself, as the prototype does.
const BOX =
    'h-11 w-20 min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-right text-[13px] tabular-nums lg:h-[34px] dark:border-white/25';
const sending = ref(false);
const sendError = ref('');
const send = (
    branchId: number,
    lines: Array<{ sku_public_id: string; quantity: string }>,
    request: RequestRow | null,
    done: () => void,
) =>
    router.post(
        '/inventory/central-store/send',
        {
            branch_id: branchId,
            request_public_id: request?.publicId ?? null,
            lock_version: request?.lockVersion ?? null,
            idempotency_key: crypto.randomUUID(),
            lines,
            tab: props.store.filters.tab,
        },
        {
            preserveScroll: true,
            onStart: () => {
                sending.value = true;
                sendError.value = '';
            },
            onFinish: () => (sending.value = false),
            onSuccess: done,
            onError: (errors) =>
                (sendError.value = Object.values(errors).join(' ')),
        },
    );

// Send to branches: every top-up is a box to change; the numbers stay while you page through the list.
const edits = reactive<Record<string, string>>({});
const seen = reactive<Record<string, BranchRow>>({});
watch(
    () => props.store.branchStock.rows,
    (rows) => rows.forEach((row) => (seen[row.skuPublicId] = row)),
    { immediate: true },
);
const cellKey = (row: BranchRow, branchId: number) =>
    `${row.skuPublicId}:${branchId}`;
const planValue = (row: BranchRow, cell: BranchCell) =>
    edits[cellKey(row, cell.branchId)] ?? whole(cell.topUp ?? '0');
const planLines = (branchId: number) =>
    Object.values(seen)
        .map((row) => {
            const cell = row.branches.find((c) => c.branchId === branchId);

            return {
                sku_public_id: row.skuPublicId,
                quantity: cell
                    ? String(Number(planValue(row, cell)) || 0)
                    : '0',
            };
        })
        .filter((line) => Number(line.quantity) > 0);
const planRemaining = (row: BranchRow) => {
    const sent = row.branches.reduce(
        (sum, cell) => sum + (Number(planValue(row, cell)) || 0),
        0,
    );

    return Math.round((Number(row.storeUsable) - sent) * 1000) / 1000;
};
const branchButtons = computed(() =>
    props.store.branchStock.branches.map((branch) => ({
        ...branch,
        count: planLines(branch.id).length,
    })),
);
const createDoFor = (branchId: number) =>
    send(branchId, planLines(branchId), null, () =>
        Object.keys(seen).forEach((sku) => (edits[`${sku}:${branchId}`] = '0')),
    );

// The DO pop-up: a new transfer DO, or a branch's request approved (or sent) with its numbers checked.
type DoLine = {
    skuPublicId: string;
    name: string;
    unit: string;
    has: string;
    quantity: string;
    asked?: string;
};
const doForm = ref<{
    request: RequestRow | null;
    branchId: number | '';
    lines: DoLine[];
} | null>(null);
const productOf = (skuPublicId: string) =>
    props.store.storeProducts.find((p) => p.skuPublicId === skuPublicId);
const newTransferDo = () => {
    sendError.value = '';
    doForm.value = { request: null, branchId: '', lines: [] };
};
const openRequestDo = (row: RequestRow) => {
    sendError.value = '';
    doForm.value = {
        request: row,
        branchId: row.branchId,
        lines: row.lines.map((line) => ({
            skuPublicId: line.skuPublicId,
            name: line.name,
            unit: line.unit,
            has: line.storeHas,
            asked: whole(line.quantity),
            quantity: String(
                Math.min(
                    Number(line.quantity),
                    Math.floor(Number(line.storeHas)),
                ),
            ),
        })),
    };
};
const addProduct = (skuPublicId: string | number) => {
    const product = productOf(String(skuPublicId));

    if (doForm.value && product) {
        doForm.value.lines.push({
            skuPublicId: product.skuPublicId,
            name: product.name,
            unit: product.unit,
            has: product.usable,
            quantity: '',
        });
    }
};
const addOptions = computed(() =>
    props.store.storeProducts
        .filter(
            (p) =>
                !doForm.value?.lines.some(
                    (l) => l.skuPublicId === p.skuPublicId,
                ),
        )
        .map((p) => ({ value: p.skuPublicId, label: p.name })),
);
const branchOptions = computed(() =>
    props.store.branchStock.branches.map((b) => ({
        value: b.id,
        label: b.name,
    })),
);
const saveDo = () => {
    const form = doForm.value;

    if (!form || form.branchId === '') {
        sendError.value = 'Pick a branch.';

        return;
    }

    send(
        Number(form.branchId),
        form.lines.map((line) => ({
            sku_public_id: line.skuPublicId,
            quantity: String(Number(line.quantity) || 0),
        })),
        form.request,
        () => (doForm.value = null),
    );
};

// Review in plan: the request beside what the branch has and what the suggestion says, on Send to branches.
const reviewId = ref(
    typeof window === 'undefined'
        ? null
        : new URLSearchParams(window.location.search).get('review'),
);
const reviewing = computed(
    () =>
        props.store.requests
            .flatMap((group) => group.rows)
            .find((row) => row.publicId === reviewId.value) ?? null,
);
const reviewInPlan = (row: RequestRow) =>
    router.get('/inventory/central-store', {
        tab: 'branches',
        review: row.publicId,
    });
const reviewCell = (line: RequestLine) => {
    const cell = seen[line.skuPublicId]?.branches.find(
        (c) => c.branchId === reviewing.value?.branchId,
    );

    return cell
        ? `${whole(cell.topUp ?? '0')} suggested · ${cell.days === null || cell.days === undefined ? 'no use yet' : `has ${cell.days} days`}`
        : 'No suggestion';
};

// Buy for Central store: what the store lacks for this request goes to a new draft PO, the Suggested order way.
const lacking = (row: RequestRow) =>
    row.lines.filter((line) => Number(line.storeHas) < Number(line.quantity));
const buyForStore = (row: RequestRow) =>
    router.get('/inventory/purchase-orders', {
        location: props.store.storeLocationPublicId,
        lines: lacking(row).map(
            (line) =>
                `${line.skuPublicId}:${(Number(line.quantity) - Number(line.storeHas)).toFixed(3)}`,
        ),
    });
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
        <PageHeader title="Inventory" hide-branch> </PageHeader>
        <InventoryHubTabs
            hub="movement"
            current="transfer"
            :sub="store.filters.tab === 'requests' ? 'central' : 'central-send'"
        />

        <!-- UI parity (owner, 20 Dec 2026): the prototype's "Request day" card. This week per branch stays as one small line. -->
        <section
            class="flex flex-wrap items-start justify-between gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            aria-label="This week"
            data-testid="central-store-hero"
        >
            <div class="min-w-0 flex-1">
                <h2
                    class="text-base font-bold"
                    data-testid="central-store-request-day"
                >
                    Request day: {{ store.requestDay.name }}
                </h2>
                <p class="text-xs text-muted-foreground">
                    Branches send store requests on
                    {{ store.requestDay.name }}. A request on another day still
                    goes through, with a warning. KPJaya reminds the requesters
                    the day before.
                </p>
                <ul
                    v-if="store.thisWeek.length"
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs"
                    aria-label="Store requests this week"
                >
                    <li class="text-muted-foreground">
                        {{ store.thisWeek[0].weekOf }}:
                    </li>
                    <li
                        v-for="card in store.thisWeek"
                        :key="card.branchId"
                        class="inline-flex items-center gap-1.5"
                        data-testid="central-store-week-card"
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
                            ><span class="font-medium">{{ card.branch }}</span>
                            {{ firstLower(weekWords(card))
                            }}<template v-if="card.rejected"
                                >; its latest request was rejected, it can send
                                another</template
                            ></span
                        >
                    </li>
                </ul>
            </div>
            <Button
                v-if="store.canChangeDay"
                type="button"
                variant="outline"
                class="min-h-11 rounded-full border-primary/40 text-primary lg:min-h-9"
                data-testid="central-store-change-day"
                @click="openSheet"
                >Change day</Button
            >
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
            <div
                class="flex flex-wrap items-start justify-between gap-2 px-1 pt-2"
            >
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Central store stock</h2>
                    <p class="text-xs text-muted-foreground">
                        Usable stock only. Recalled, expired or quarantined
                        stock is shown apart. A batch held at a branch still
                        counts as usable here, because branch holds don't apply
                        at the store. Cover is at the branches' combined use
                        over the last {{ store.lookBackDays }} days.
                    </p>
                </div>
                <Link
                    href="/inventory/central-store?tab=branches"
                    class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-[13px] font-semibold hover:bg-muted/50"
                    >Back to Send to branches</Link
                >
            </div>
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

        <!-- UI parity (owner, 20 Dec 2026): the prototype's "Send to branches" table: Central store, To each branch with
             the suggested top-up and the days it already has, Remaining at HQ. -->
        <section
            v-if="store.filters.tab === 'branches'"
            aria-label="Send to branches"
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Send to branches</h2>
                    <p class="text-xs text-muted-foreground">
                        Suggested: bring each branch up to
                        {{ store.targetDays ?? 21 }} days of stock from its own
                        use. Store request day: {{ store.requestDay.name }}.
                    </p>
                </div>
                <Button
                    v-if="store.canDispatch"
                    type="button"
                    class="inline-flex h-9 min-h-0 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3.5 py-0 text-[13px] font-semibold text-[#006ae0] hover:bg-primary/10"
                    data-testid="central-store-new-do"
                    @click="newTransferDo"
                    >+ New transfer DO</Button
                >
                <form class="relative" role="search" @submit.prevent="visit()">
                    <label class="sr-only" for="central-store-search"
                        >Search medicine or SKU</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="central-store-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search medicine or SKU"
                        class="h-9 w-56 rounded-full bg-card pl-9"
                    />
                    <Button type="submit" class="sr-only">Search</Button>
                </form>
            </div>
            <div
                v-if="reviewing"
                class="flex flex-col gap-2 rounded-[14px] bg-[#e8f0fe] p-3 dark:bg-primary/15"
                data-testid="central-store-review"
            >
                <p
                    class="text-[13px] font-semibold text-[#1a4fa0] dark:text-primary"
                >
                    Checking {{ reviewing.number }} from {{ reviewing.to }}
                    against the suggestion
                </p>
                <ul class="flex flex-col gap-1 text-[13px]">
                    <li
                        v-for="line in reviewing.lines"
                        :key="line.skuPublicId"
                        class="flex flex-wrap justify-between gap-x-3"
                    >
                        <span class="font-medium"
                            >{{ line.name }} ×
                            {{ quantity(line.quantity, line.unit) }}</span
                        >
                        <span class="text-[#6e6e73] dark:text-muted-foreground"
                            >{{ reviewCell(line) }} · Central store has
                            {{ whole(line.storeHas) }}</span
                        >
                    </li>
                </ul>
                <div class="flex flex-wrap justify-end gap-2">
                    <Link
                        href="/inventory/central-store?tab=requests"
                        class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                        >Back to requests</Link
                    >
                    <Button
                        v-if="reviewing.canDispatch"
                        type="button"
                        class="inline-flex h-auto min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                        @click="openRequestDo(reviewing)"
                        >{{
                            reviewing.status === 'requested'
                                ? 'Approve and create DO'
                                : 'Create DO'
                        }}</Button
                    >
                </div>
            </div>
            <div class="overflow-x-auto">
                <table
                    class="w-full text-left text-[13px]"
                    aria-label="Send to branches"
                >
                    <thead>
                        <tr>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Product
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-right text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <Link
                                    href="/inventory/central-store?tab=store"
                                    class="underline-offset-2 hover:underline"
                                    data-testid="central-store-store-link"
                                    >Central store</Link
                                >
                            </th>
                            <th
                                v-for="branch in store.branchStock.branches"
                                :key="branch.id"
                                class="px-1.5 py-[9px] text-left text-right text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                To {{ branch.name }}
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-right text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Remaining at HQ
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="store.branchStock.rows.length === 0">
                            <td
                                :colspan="store.branchStock.branches.length + 3"
                                class="px-2 py-3 text-muted-foreground"
                            >
                                No stock or reorder levels to show.
                            </td>
                        </tr>
                        <tr
                            v-for="row in store.branchStock.rows"
                            :key="row.skuCode"
                            class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                        >
                            <td class="px-1.5 py-[9px]">
                                <div class="font-semibold break-words">
                                    {{ row.itemName }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ row.skuCode }} ·
                                    {{ plural(row.stockUnit) }}
                                </div>
                            </td>
                            <td class="px-1.5 py-[9px] text-right tabular-nums">
                                {{ whole(row.storeUsable) }}
                            </td>
                            <td
                                v-for="cell in row.branches"
                                :key="cell.branchId"
                                class="px-1.5 py-[9px] text-right tabular-nums"
                                :title="levelWords(cell, row.stockUnit)"
                            >
                                <input
                                    v-if="store.canDispatch"
                                    type="number"
                                    min="0"
                                    inputmode="numeric"
                                    :value="planValue(row, cell)"
                                    :aria-label="`Quantity of ${row.itemName} to send to ${cell.branch}`"
                                    :class="BOX"
                                    @input="
                                        edits[cellKey(row, cell.branchId)] = (
                                            $event.target as HTMLInputElement
                                        ).value
                                    "
                                />
                                <span v-else class="font-medium">{{
                                    whole(cell.topUp ?? '0')
                                }}</span>
                                <div
                                    class="text-xs"
                                    :class="
                                        shortDays(cell)
                                            ? 'text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{
                                        cell.days === null ||
                                        cell.days === undefined
                                            ? 'no use yet'
                                            : `has ${cell.days} days`
                                    }}
                                </div>
                            </td>
                            <td
                                class="px-1.5 py-[9px] text-right font-semibold tabular-nums"
                                :class="
                                    planRemaining(row) < 0
                                        ? 'text-[#c7141f] dark:text-destructive'
                                        : ''
                                "
                            >
                                {{ planRemaining(row) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
            >
                <span class="mr-auto">{{
                    branchButtons
                        .map(
                            (b) =>
                                `${b.name} ${b.count} ${b.count === 1 ? 'item' : 'items'}`,
                        )
                        .join(' · ')
                }}</span>
                <template v-if="store.canDispatch">
                    <Button
                        v-for="branch in branchButtons"
                        :key="branch.id"
                        type="button"
                        :disabled="sending || branch.count === 0"
                        class="inline-flex h-9 min-h-0 items-center rounded-full border-0 px-3.5 py-0 text-[13px] font-semibold shadow-none disabled:opacity-100"
                        :class="
                            branch.count
                                ? 'bg-[#006ae0] text-white hover:bg-[#006ae0]/90'
                                : 'bg-black/[0.06] text-muted-foreground dark:bg-white/10'
                        "
                        data-testid="central-store-create-do"
                        @click="createDoFor(branch.id)"
                        >Create DO for {{ branch.name
                        }}{{ branch.count ? ` (${branch.count})` : '' }}</Button
                    >
                </template>
                <span v-else
                    >To send, approve the branch's request under Requests from
                    branches, or move stock on Transfer stock.</span
                >
            </div>
            <p v-if="sendError && !doForm" class="text-[13px] text-destructive">
                {{ sendError }}
            </p>
            <CompactPagination
                v-if="store.branchStock.lastPage > 1"
                :current-page="store.branchStock.page"
                :last-page="store.branchStock.lastPage"
                :total="store.branchStock.total"
                @change="(page) => visit({ page })"
            />
        </section>

        <!-- UI parity (owner, 20 Dec 2026): the prototype's "Requests from branches" card: Request, Branch, Items, By, Date, Status. -->
        <section
            v-if="store.filters.tab === 'requests'"
            aria-label="Requests from branches"
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
        >
            <div>
                <h2 class="text-base font-bold">Requests from branches</h2>
                <p class="text-xs text-muted-foreground">
                    Branches ask the Central store for stock. Open a request to
                    approve, send or receive it on Transfer stock.
                </p>
            </div>
            <InventoryEmpty
                v-if="store.requests.length === 0"
                good
                title="No open requests to the store."
            />
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead>
                        <tr>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Request
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Branch
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Items
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                By
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Date
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Status
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <span class="sr-only">Actions</span>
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
                                class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                data-testid="central-store-request"
                            >
                                <td
                                    class="px-1.5 py-[9px] font-semibold whitespace-nowrap"
                                >
                                    {{ row.number }}
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    {{ group.branch }}
                                </td>
                                <td class="px-1.5 py-[9px] text-xs">
                                    {{
                                        row.items ||
                                        `${row.lineCount} ${row.lineCount === 1 ? 'line' : 'lines'}`
                                    }}
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    {{ row.by ?? '—' }}
                                </td>
                                <td class="px-1.5 py-[9px] whitespace-nowrap">
                                    {{ shortDate(row.requestedOn) }}
                                </td>
                                <td class="px-1.5 py-[9px] whitespace-nowrap">
                                    <span
                                        class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="statusChip[row.status]"
                                        >{{ statusWords[row.status] }}</span
                                    >
                                </td>
                                <td
                                    class="px-1.5 py-[9px] text-right whitespace-nowrap"
                                >
                                    <span
                                        class="inline-flex flex-wrap justify-end gap-1.5"
                                    >
                                        <Button
                                            v-if="
                                                row.canDispatch ||
                                                (row.canDecide &&
                                                    row.status === 'requested')
                                            "
                                            type="button"
                                            :disabled="deciding || sending"
                                            class="inline-flex h-auto min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                                            data-testid="central-store-approve"
                                            @click="
                                                row.canDispatch
                                                    ? openRequestDo(row)
                                                    : approve(row)
                                            "
                                            >{{
                                                row.status === 'approved'
                                                    ? 'Create DO'
                                                    : 'Approve'
                                            }}</Button
                                        >
                                        <Button
                                            v-if="row.canDispatch"
                                            type="button"
                                            class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                            data-testid="central-store-review-plan"
                                            @click="reviewInPlan(row)"
                                            >Review in plan</Button
                                        >
                                        <Button
                                            v-if="row.canDecide"
                                            type="button"
                                            :disabled="deciding"
                                            class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                            data-testid="central-store-reject"
                                            @click="startReject(row)"
                                            >Reject</Button
                                        >
                                        <Button
                                            v-if="
                                                store.canBuy &&
                                                row.status !== 'dispatched' &&
                                                lacking(row).length
                                            "
                                            type="button"
                                            class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                            data-testid="central-store-buy"
                                            @click="buyForStore(row)"
                                            >Buy for Central store</Button
                                        >
                                        <Link
                                            v-if="
                                                !row.canDispatch &&
                                                !row.canDecide
                                            "
                                            :href="row.href"
                                            class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                            >Open</Link
                                        >
                                    </span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p
                v-if="store.requestsMore > 0"
                class="text-sm text-muted-foreground"
                data-testid="central-store-requests-more"
            >
                Showing the 100 oldest open requests, and
                {{ store.requestsMore }} more.
            </p>
        </section>

        <!-- Page 10 (owner, 23 Dec 2026): New transfer DO, or Approve (or Create DO for) a branch's request. -->
        <Dialog
            :open="doForm !== null"
            @update:open="(open) => !open && (doForm = null)"
        >
            <DialogContent
                v-if="doForm"
                class="sm:max-w-[560px]"
                data-testid="central-store-do-dialog"
            >
                <DialogHeader>
                    <DialogTitle>{{
                        doForm.request
                            ? `${doForm.request.status === 'requested' ? 'Approve' : 'Send'} ${doForm.request.number}`
                            : 'New transfer DO'
                    }}</DialogTitle>
                    <DialogDescription>{{
                        doForm.request
                            ? 'Adjust quantities if needed, then create the DO. The branch can see what was sent.'
                            : 'Select a branch and the products to send from the Central store.'
                    }}</DialogDescription>
                </DialogHeader>
                <div v-if="!doForm.request" class="grid gap-1 text-[13px]">
                    <span id="do-branch-label" class="font-medium">Branch</span>
                    <OperationalSelect
                        v-model="doForm.branchId"
                        :options="branchOptions"
                        label="Branch"
                        labelledby="do-branch-label"
                        placeholder="Pick a branch"
                        trigger-class="h-11 rounded-[10px] border-0 !border-[1px] border-solid border-[#8a8a93] !bg-card px-2.5 text-[13px] font-normal shadow-none data-[size=default]:h-11 lg:h-[34px] lg:data-[size=default]:h-[34px] dark:border-white/25"
                    />
                </div>
                <p v-else class="text-[13px]">
                    To
                    <span class="font-semibold">{{ doForm.request.to }}</span>
                </p>
                <ul
                    class="flex flex-col gap-1 rounded-[14px] bg-black/[0.03] p-2 dark:bg-white/5"
                >
                    <li
                        v-if="doForm.lines.length === 0"
                        class="px-1 py-2 text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                    >
                        Add the products to send.
                    </li>
                    <li
                        v-for="(line, index) in doForm.lines"
                        :key="line.skuPublicId"
                        class="flex items-center gap-2 rounded-[10px] bg-card px-2.5 py-2"
                    >
                        <span class="min-w-0 flex-1 text-[13px]">
                            <span class="block font-semibold">{{
                                line.name
                            }}</span>
                            <span
                                class="block text-xs text-[#6e6e73] dark:text-muted-foreground"
                                >{{
                                    line.asked ? `Asked ${line.asked} · ` : ''
                                }}Central store has
                                {{ quantity(line.has, line.unit) }}</span
                            >
                        </span>
                        <input
                            v-model="line.quantity"
                            type="number"
                            min="0"
                            inputmode="numeric"
                            :aria-label="`Quantity of ${line.name} to send`"
                            :class="BOX"
                        />
                        <span
                            class="w-14 text-xs text-[#6e6e73] dark:text-muted-foreground"
                            >{{ plural(line.unit) }}</span
                        >
                        <button
                            v-if="!doForm.request"
                            type="button"
                            class="inline-flex size-11 items-center justify-center rounded-full text-muted-foreground hover:bg-muted lg:size-8"
                            :aria-label="`Remove ${line.name}`"
                            @click="doForm.lines.splice(index, 1)"
                        >
                            ×
                        </button>
                    </li>
                </ul>
                <div v-if="!doForm.request" class="grid gap-1 text-[13px]">
                    <span id="do-add-label" class="sr-only">Add a product</span>
                    <OperationalSelect
                        :model-value="''"
                        :options="addOptions"
                        label="Add a product"
                        labelledby="do-add-label"
                        placeholder="Add a product…"
                        trigger-class="h-11 rounded-[10px] border-0 !border-[1px] border-solid border-[#8a8a93] !bg-card px-2.5 text-[13px] font-normal shadow-none data-[size=default]:h-11 lg:h-[34px] lg:data-[size=default]:h-[34px] dark:border-white/25"
                        data-testid="central-store-do-add"
                        @update:model-value="addProduct"
                    />
                </div>
                <p v-if="sendError" class="text-[13px] text-destructive">
                    {{ sendError }}
                </p>
                <p class="text-xs text-[#6e6e73] dark:text-muted-foreground">
                    Batches leave first expiry first. Held batches never go out.
                </p>
                <div class="grid grid-cols-[1fr_2fr] gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        @click="doForm = null"
                        >Cancel</Button
                    >
                    <Button
                        type="button"
                        class="rounded-full bg-[#006ae0] text-white hover:bg-[#006ae0]/90"
                        :disabled="sending"
                        data-testid="central-store-do-save"
                        @click="saveDo"
                        >{{
                            doForm.request?.status === 'requested'
                                ? 'Approve and create DO'
                                : 'Create DO'
                        }}</Button
                    >
                </div>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="rejecting !== null"
            @update:open="(open) => !open && (rejecting = null)"
        >
            <DialogContent
                class="sm:max-w-[420px]"
                data-testid="central-store-reject-dialog"
            >
                <DialogHeader>
                    <DialogTitle>Reject {{ rejecting?.number }}</DialogTitle>
                    <DialogDescription
                        >The branch sees your reason.</DialogDescription
                    >
                </DialogHeader>
                <label class="grid gap-1 text-[13px]">
                    <span class="font-medium">Reason</span>
                    <textarea
                        v-model="rejectReason"
                        rows="3"
                        maxlength="300"
                        class="w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#6e6e73] bg-card px-2.5 py-2 text-[13px] dark:border-white/25"
                    />
                </label>
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        @click="rejecting = null"
                        >Back</Button
                    >
                    <Button
                        type="button"
                        variant="destructive"
                        class="rounded-full"
                        :disabled="deciding || rejectReason.trim() === ''"
                        @click="
                            rejecting &&
                            decide(rejecting, 'reject', {
                                reason: rejectReason.trim(),
                            })
                        "
                        >Reject</Button
                    >
                </div>
            </DialogContent>
        </Dialog>

        <!-- Owner, 22 Dec 2026 ("fix bagi sama mcm prototype"): a centred pop-up, not a side panel. -->
        <Dialog v-model:open="sheetOpen">
            <DialogContent
                class="max-h-[calc(100dvh-2rem)] gap-0 overflow-y-auto rounded-[22px] p-0 sm:max-w-md"
                data-testid="central-store-day-sheet"
            >
                <DialogHeader class="px-5 pt-4 pb-3">
                    <DialogTitle class="text-[19px] font-bold"
                        >Store request day</DialogTitle
                    >
                    <DialogDescription
                        >This only reminds and warns. It never blocks a
                        request.</DialogDescription
                    >
                </DialogHeader>
                <form
                    id="central-store-day-form"
                    class="flex flex-1 flex-col gap-3 px-5 pb-4"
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
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-5 py-3"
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
            </DialogContent>
        </Dialog>
    </main>
</template>
