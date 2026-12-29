<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import RfqChooseDialog from '@/components/inventory/RfqChooseDialog.vue';
import type { ChooseRfq } from '@/components/inventory/RfqChooseDialog.vue';
import RfqQuoteDialog from '@/components/inventory/RfqQuoteDialog.vue';
import type { QuoteRfq } from '@/components/inventory/RfqQuoteDialog.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import { openRow } from '@/composables/useRowLink';
import type { RfqStatus, RoundState } from '@/lib/rfq';
import type { InventoryPrefill } from '@/types/inventory-operations';

// STK-48: quote rounds. Pick the items once and one or more suppliers; KPJaya makes one RFQ per supplier.
type Round = {
    publicId: string;
    status: 'open' | 'converted' | 'cancelled';
    state: RoundState;
    items: string[];
    location: string;
    quotesIn: number;
    suppliers: number;
    quoteBy: string;
    startedOn: string;
    startedBy: string;
    rfqs: {
        publicId: string;
        number: string;
        supplier: string;
        status: RfqStatus;
        price: string | null;
        lowest: boolean;
        canChoose: boolean;
    }[];
};
type Row = Round['rfqs'][number];
type Tab = Round['status'];

const props = defineProps<{
    rfqs: {
        expectedBranchId: number;
        branchName: string;
        tab: Tab;
        can: { start: boolean; seePrices: boolean };
        counts: Record<Tab, number>;
        rounds: {
            page: number;
            lastPage: number;
            total: number;
            rows: Round[];
        };
        locations: { publicId: string; name: string }[];
        // Menu 3: Reorder suggestions' "Quote" hands over the ticked lines and their location.
        prefill?: InventoryPrefill | null;
    };
    // The round whose quote pop-up is open over the list (?round=).
    quoteRound?: {
        expectedBranchId: number;
        today: string;
        validUntilMax: string;
        round: { publicId: string };
        lines: {
            id: number;
            item: string;
            stockUnit: string;
            quantity: string;
        }[];
        rfqs: (QuoteRfq & ChooseRfq)[];
    } | null;
}>();

const tabLabel: Record<Tab, string> = {
    open: 'Open',
    converted: 'Order made',
    cancelled: 'Cancelled',
};
// Page 62 (owner pick B, 9 Dec 2026): the blue card's tiles choose the list; the choice still goes to the server as ?tab=.
const tiles = computed(() =>
    (['open', 'converted', 'cancelled'] as Tab[]).map((t) => ({
        value: t,
        label: tabLabel[t],
        count: props.rfqs.counts[t],
    })),
);
const emptyTitle: Record<Tab, string> = {
    open: 'No open quote rounds.',
    converted: 'No quote round has been made into an order yet.',
    cancelled: 'No quote round has been cancelled.',
};
const visit = (query: Record<string, string | number>) =>
    router.get('/inventory/rfqs', query, {
        preserveScroll: true,
        preserveState: true,
    });
const itemsText = (items: string[]) =>
    items.length <= 2
        ? items.join(', ')
        : `${items.slice(0, 2).join(', ')} and ${items.length - 2} more`;
const roundUrl = (round: Round) => `/inventory/rfqs/rounds/${round.publicId}`;
// "15 Dec", as the prototype writes it; another year keeps its year.
const shortDate = (value: string) =>
    value.endsWith(String(new Date().getFullYear()))
        ? value.replace(/ \d{4}$/, '')
        : value;
const rowLabel: Record<RfqStatus, string> = {
    draft: 'Not sent',
    sent: 'Sent, awaiting reply',
    quoted: 'Quoted',
    chosen: 'Chosen',
    not_chosen: 'Not chosen',
    cancelled: 'Cancelled',
};
const grey =
    'bg-black/[0.06] text-[#3a3a3c] dark:bg-white/10 dark:text-muted-foreground';
const rowChip: Record<RfqStatus, string> = {
    draft: grey,
    sent: 'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-sky-500/15 dark:text-sky-300',
    quoted: 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300',
    chosen: 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300',
    not_chosen: grey,
    cancelled: grey,
};
// The round page decides again; these only show the buttons the prototype shows.
const canQuoteRow = (round: Round, row: Row) =>
    round.status === 'open' &&
    props.rfqs.can.start &&
    props.rfqs.can.seePrices &&
    ['draft', 'sent', 'quoted'].includes(row.status);
// Pick C: "Details" under the first RFQ shows the round's facts and every RFQ number.
const details = reactive<Record<string, boolean>>({});
const roundFacts = (round: Round): [string, string][] => [
    ['Deliver to', round.location],
    ['Quote by', round.quoteBy],
    ['Started by', round.startedBy],
    ['Quotes', quotesText(round)],
    ['RFQs', round.rfqs.map((r) => r.number).join(', ')],
];
// Pick B: Enter quote and Change quote open the small quote pop-up over this list.
const page = usePage();
const openOnList = (act: 'quote' | 'choose') => {
    const query = new URLSearchParams(page.url.split('?')[1] ?? '');

    return query.get('act') === act
        ? (props.quoteRound?.rfqs.find(
              (r) => r.publicId === query.get('rfq'),
          ) ?? null)
        : null;
};
const quoting = computed(() => openOnList('quote'));
const choosing = computed(() => openOnList('choose'));
const closeQuote = () =>
    router.get(
        '/inventory/rfqs',
        { tab: props.rfqs.tab },
        { preserveScroll: true, preserveState: true, replace: true },
    );
const quotesText = (round: Round) =>
    `${round.quotesIn} of ${round.suppliers} ${round.suppliers === 1 ? 'quote' : 'quotes'} in`;

// Start a quote round.
type DraftLine = {
    key: string;
    sku: string | number;
    quantity: string;
    // A handed-over line keeps its label, so the picker shows the medicine before any search.
    option?: { value: string; label: string };
};
type DraftSupplier = { key: string; supplier: string | number };
const newLine = (): DraftLine => ({
    key: crypto.randomUUID(),
    sku: '',
    quantity: '',
});
const newSupplier = (): DraftSupplier => ({
    key: crypto.randomUUID(),
    supplier: '',
});
const startOpen = ref(false);
const busy = ref(false);
const start = reactive({
    location: '' as string | number,
    quoteBy: '',
    lines: [newLine()] as DraftLine[],
    suppliers: [newSupplier()] as DraftSupplier[],
    key: crypto.randomUUID(),
});
const errors = ref<Record<string, string>>({});
const locationOptions = computed(() =>
    props.rfqs.locations.map((l) => ({ value: l.publicId, label: l.name })),
);
const openStart = () => {
    start.location =
        props.rfqs.locations.length === 1
            ? props.rfqs.locations[0].publicId
            : '';
    start.quoteBy = '';
    start.lines = [newLine()];
    start.suppliers = [newSupplier()];
    start.key = crypto.randomUUID();
    errors.value = {};
    startOpen.value = true;
};
onMounted(() => {
    const prefill = props.rfqs.prefill;

    if (!prefill || !props.rfqs.can.start) {
        return;
    }

    openStart();
    start.location = prefill.location.publicId;
    start.lines = prefill.lines.map((line) => ({
        key: crypto.randomUUID(),
        sku: line.skuPublicId,
        quantity: line.quantity,
        option: { value: line.skuPublicId, label: line.label },
    }));
});
const general = computed(
    () =>
        Object.entries(errors.value).find(
            ([key]) =>
                !/^(lines|supplier_public_ids|destination_location_public_id$|quote_by_date$)/.test(
                    key,
                ),
        )?.[1] ?? null,
);
const summary = computed(() => {
    const suppliers = start.suppliers.filter((s) => s.supplier).length;

    return suppliers === 1
        ? 'KPJaya will make 1 RFQ.'
        : `KPJaya will make ${suppliers} RFQs, one per supplier, with the same items.`;
});
const submitStart = () => {
    errors.value = {};

    if (!start.location) {
        errors.value.destination_location_public_id =
            'Choose where the stock should go.';
    }

    if (!start.quoteBy) {
        errors.value.quote_by_date = 'Choose the date to quote by.';
    }

    start.lines.forEach((line, index) => {
        if (!line.sku) {
            errors.value[`lines.${index}.sku_public_id`] = 'Choose the item.';
        }

        if (
            !/^\d+(\.\d{1,3})?$/.test(line.quantity.trim()) ||
            Number(line.quantity) <= 0
        ) {
            errors.value[`lines.${index}.quantity`] =
                'Enter a quantity above zero.';
        }
    });
    start.suppliers.forEach((row, index) => {
        if (!row.supplier) {
            errors.value[`supplier_public_ids.${index}`] =
                'Choose the supplier.';
        }
    });

    if (Object.keys(errors.value).length) {
        return;
    }

    router.post(
        '/inventory/rfqs',
        {
            expected_branch_id: props.rfqs.expectedBranchId,
            idempotency_key: start.key,
            destination_location_public_id: start.location,
            quote_by_date: start.quoteBy,
            supplier_public_ids: start.suppliers.map((s) => s.supplier),
            lines: start.lines.map((l) => ({
                sku_public_id: l.sku,
                quantity: l.quantity.trim(),
            })),
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => (startOpen.value = false),
            onError: (bag) => {
                errors.value = bag as Record<string, string>;
                start.key = crypto.randomUUID();
            },
        },
    );
};
</script>

<template>
    <Head title="Requests for quotation" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader
            title="Inventory"
            hide-branch
            :description="rfqs.branchName"
        >
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="reorder" sub="rfqs" />

        <!-- UI parity (owner, 18 Dec 2026): the prototype's "Quotations (RFQ)" card, a table with Open per row. -->
        <section
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            data-testid="rfq-table"
        >
            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div>
                    <h2 class="text-base font-bold">Quotations (RFQ)</h2>
                    <p class="text-xs text-muted-foreground">
                        Request prices from several suppliers. The selected
                        quote becomes a draft PO. KPJaya does not send or
                        receive anything.
                    </p>
                </div>
                <Button
                    v-if="rfqs.can.start"
                    type="button"
                    variant="outline"
                    class="min-h-11 rounded-full px-4 font-semibold text-primary lg:min-h-9"
                    data-testid="rfq-start"
                    @click="openStart"
                    >+ Request quotes</Button
                >
            </div>
            <!-- Inventory page 6 (owner pick C, 23 Dec 2026): the status choice is an underline row, like the Inventory tabs. -->
            <div
                class="flex gap-[18px] border-b border-black/[0.08] dark:border-white/10"
                role="group"
                aria-label="Quote rounds by status"
            >
                <button
                    v-for="tile in tiles"
                    :key="tile.value"
                    type="button"
                    class="-mb-px min-h-11 border-b-2 py-1.5 text-[13px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-0"
                    :class="
                        rfqs.tab === tile.value
                            ? 'border-[#006ae0] font-semibold text-[#006ae0]'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="rfqs.tab === tile.value"
                    data-testid="rfq-tile"
                    @click="visit({ tab: tile.value })"
                >
                    {{ tile.label }}
                    <span class="tabular-nums">{{ tile.count }}</span>
                </button>
            </div>
            <p
                v-if="!rfqs.rounds.rows.length"
                class="py-4 text-center text-[13px] text-muted-foreground"
            >
                {{ emptyTitle[rfqs.tab] }}
            </p>
            <div v-else class="overflow-x-auto">
                <!-- Inventory page 6 (owner, 22 Dec 2026): the prototype's table, one row per supplier; the round shows once. -->
                <table
                    class="w-full min-w-[760px] border-collapse text-left text-[13px]"
                    aria-label="Quote rounds"
                >
                    <thead>
                        <tr class="text-[13px] text-[#6e6e73]">
                            <th class="px-2 py-2 font-medium">RFQ</th>
                            <th class="px-2 py-2 font-medium">Items</th>
                            <th class="px-2 py-2 font-medium">Supplier</th>
                            <th class="px-2 py-2 font-medium">Price</th>
                            <th class="px-2 py-2 font-medium">Status</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <template
                        v-for="round in rfqs.rounds.rows"
                        :key="round.publicId"
                    >
                        <tbody data-testid="rfq-round-row">
                            <template
                                v-for="(row, index) in round.rfqs"
                                :key="row.publicId"
                            >
                                <tr
                                    class="cursor-pointer align-top hover:bg-muted/40"
                                    :class="
                                        index === 0
                                            ? '[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10'
                                            : ''
                                    "
                                    data-testid="rfq-supplier-row"
                                    @click="openRow($event, roundUrl(round))"
                                >
                                    <td class="px-2 py-[9px] whitespace-nowrap">
                                        <template v-if="index === 0">
                                            <span class="block font-semibold">{{
                                                row.number
                                            }}</span>
                                            <span
                                                class="block text-xs text-[#6e6e73]"
                                                >{{
                                                    shortDate(round.startedOn)
                                                }}</span
                                            >
                                            <button
                                                type="button"
                                                class="min-h-11 text-xs font-semibold text-[#006ae0] lg:min-h-0"
                                                :aria-expanded="
                                                    !!details[round.publicId]
                                                "
                                                data-testid="rfq-details-toggle"
                                                @click.stop="
                                                    details[round.publicId] =
                                                        !details[round.publicId]
                                                "
                                            >
                                                Details
                                                {{
                                                    details[round.publicId]
                                                        ? '▴'
                                                        : '▾'
                                                }}
                                            </button>
                                        </template>
                                    </td>
                                    <td
                                        class="px-2 py-[9px] text-xs text-[#3a3a3c] dark:text-foreground/80"
                                    >
                                        <template v-if="index === 0">{{
                                            itemsText(round.items)
                                        }}</template>
                                    </td>
                                    <td class="px-2 py-[9px]">
                                        {{ row.supplier }}
                                    </td>
                                    <td class="px-2 py-[9px] tabular-nums">
                                        <template v-if="row.price"
                                            >{{ row.price
                                            }}<template v-if="row.lowest">
                                                · lowest</template
                                            ></template
                                        >
                                        <template v-else>—</template>
                                    </td>
                                    <td class="px-2 py-[9px]">
                                        <span
                                            class="inline-flex rounded-full px-[9px] py-[2px] text-xs font-semibold"
                                            :class="rowChip[row.status]"
                                            >{{ rowLabel[row.status] }}</span
                                        >
                                    </td>
                                    <td
                                        class="px-2 py-[7px] text-right whitespace-nowrap"
                                    >
                                        <Link
                                            v-if="canQuoteRow(round, row)"
                                            :href="`/inventory/rfqs?tab=${rfqs.tab}&round=${round.publicId}&act=quote&rfq=${row.publicId}`"
                                            preserve-scroll
                                            class="ml-1.5 inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:min-h-0"
                                            data-testid="rfq-row-quote"
                                            >{{
                                                row.status === 'quoted'
                                                    ? 'Change quote'
                                                    : 'Enter quote'
                                            }}</Link
                                        >
                                        <Link
                                            v-if="
                                                round.status === 'open' &&
                                                row.canChoose &&
                                                rfqs.can.start
                                            "
                                            :href="`/inventory/rfqs?tab=${rfqs.tab}&round=${round.publicId}&act=choose&rfq=${row.publicId}`"
                                            preserve-scroll
                                            class="ml-1.5 inline-flex min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white lg:min-h-0"
                                            data-testid="rfq-row-choose"
                                            >Choose</Link
                                        >
                                    </td>
                                </tr>
                                <tr
                                    v-if="
                                        index === 0 && details[round.publicId]
                                    "
                                    data-testid="rfq-details"
                                >
                                    <td colspan="6" class="px-2 pb-2">
                                        <dl
                                            class="flex flex-wrap gap-x-7 gap-y-2 rounded-xl bg-[#f5f5f7] px-3 py-2.5 dark:bg-white/5"
                                        >
                                            <div
                                                v-for="fact in roundFacts(
                                                    round,
                                                )"
                                                :key="fact[0]"
                                            >
                                                <dt
                                                    class="text-xs text-[#6e6e73]"
                                                >
                                                    {{ fact[0] }}
                                                </dt>
                                                <dd>{{ fact[1] }}</dd>
                                            </div>
                                        </dl>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </template>
                </table>
            </div>
        </section>
        <RfqQuoteDialog
            v-if="quoteRound"
            :rfq="quoting"
            :lines="quoteRound.lines"
            :expected-branch-id="quoteRound.expectedBranchId"
            :round-public-id="quoteRound.round.publicId"
            :today="quoteRound.today"
            :valid-until-max="quoteRound.validUntilMax"
            from="list"
            :server-errors="page.props.errors as Record<string, string>"
            @close="closeQuote"
        />
        <RfqChooseDialog
            v-if="quoteRound"
            :rfq="choosing"
            :expected-branch-id="quoteRound.expectedBranchId"
            :round-public-id="quoteRound.round.publicId"
            from="list"
            :server-errors="page.props.errors as Record<string, string>"
            @close="closeQuote"
        />
        <CompactPagination
            v-if="rfqs.rounds.lastPage > 1"
            :current-page="rfqs.rounds.page"
            :last-page="rfqs.rounds.lastPage"
            :total="rfqs.rounds.total"
            @change="(page) => visit({ tab: rfqs.tab, page })"
        />

        <Dialog v-model:open="startOpen">
            <!-- Run test fix (21 Dec 2026): a stray click outside, such as on a choice list, no longer closes the form and loses it. -->
            <DialogContent
                class="confirm-card form-card sm:max-w-[672px]"
                @interact-outside="(event: Event) => event.preventDefault()"
            >
                <DialogTitle>Start a quote round</DialogTitle>
                <ConfirmHero
                    label="Quote round"
                    value="New round"
                    detail="Each supplier gets its own RFQ"
                />
                <form novalidate @submit.prevent="submitStart">
                    <div class="form-panel">
                        <DialogDescription
                            >Pick the items once, then the suppliers to ask.
                            Each supplier gets its own RFQ to print and
                            send.</DialogDescription
                        >
                        <p
                            v-if="general"
                            role="alert"
                            class="text-sm text-destructive"
                        >
                            {{ general }}
                        </p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <label
                                    for="rfq-location"
                                    class="text-sm font-medium"
                                    >Deliver to</label
                                >
                                <OperationalSelect
                                    id="rfq-location"
                                    v-model="start.location"
                                    label="Deliver to"
                                    placeholder="Choose a location"
                                    trigger-class="min-h-11"
                                    :options="locationOptions"
                                    :invalid="
                                        !!errors.destination_location_public_id
                                    "
                                    describedby="rfq-location-error"
                                />
                                <InputError
                                    id="rfq-location-error"
                                    :message="
                                        errors.destination_location_public_id
                                    "
                                />
                            </div>
                            <div class="space-y-1">
                                <label
                                    for="rfq-quote-by"
                                    class="text-sm font-medium"
                                    >Please quote by</label
                                >
                                <DateField
                                    id="rfq-quote-by"
                                    v-model="start.quoteBy"
                                    class="min-h-11"
                                />
                                <InputError :message="errors.quote_by_date" />
                            </div>
                        </div>
                        <fieldset class="min-w-0 space-y-3">
                            <legend class="text-sm font-medium">Items</legend>
                            <div
                                v-for="(line, index) in start.lines"
                                :key="line.key"
                                class="grid min-w-0 gap-2 rounded-xl bg-muted/50 p-3 sm:grid-cols-[1fr_10rem_auto] sm:items-start"
                                data-testid="rfq-start-line"
                            >
                                <div class="min-w-0 space-y-1">
                                    <InventorySearchSelect
                                        :id="`rfq-sku-${index}`"
                                        v-model="line.sku"
                                        :label="`Item ${index + 1}`"
                                        :options="
                                            line.option ? [line.option] : []
                                        "
                                        kind="skus"
                                        context="operations"
                                        :expected-branch-id="
                                            rfqs.expectedBranchId
                                        "
                                    />
                                    <InputError
                                        :message="
                                            errors[
                                                `lines.${index}.sku_public_id`
                                            ]
                                        "
                                    />
                                </div>
                                <div class="space-y-1">
                                    <label
                                        :for="`rfq-quantity-${index}`"
                                        class="sr-only"
                                        >Quantity for item
                                        {{ index + 1 }}</label
                                    >
                                    <Input
                                        :id="`rfq-quantity-${index}`"
                                        v-model="line.quantity"
                                        inputmode="decimal"
                                        placeholder="Quantity"
                                        class="min-h-11"
                                    />
                                    <InputError
                                        :message="
                                            errors[`lines.${index}.quantity`]
                                        "
                                    />
                                </div>
                                <Button
                                    v-if="start.lines.length > 1"
                                    type="button"
                                    variant="ghost"
                                    class="min-h-11 rounded-full lg:min-h-9"
                                    :aria-label="`Remove item ${index + 1}`"
                                    @click="start.lines.splice(index, 1)"
                                    >Remove</Button
                                >
                            </div>
                            <Button
                                v-if="start.lines.length < 30"
                                type="button"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-9"
                                @click="start.lines.push(newLine())"
                                >Add an item</Button
                            >
                            <InputError :message="errors.lines" />
                        </fieldset>
                        <fieldset class="min-w-0 space-y-3">
                            <legend class="text-sm font-medium">
                                Suppliers
                            </legend>
                            <div
                                v-for="(row, index) in start.suppliers"
                                :key="row.key"
                                class="grid min-w-0 gap-2 sm:grid-cols-[1fr_auto] sm:items-start"
                                data-testid="rfq-start-supplier"
                            >
                                <div class="min-w-0 space-y-1">
                                    <InventorySearchSelect
                                        :id="`rfq-supplier-${index}`"
                                        v-model="row.supplier"
                                        :label="`Supplier ${index + 1}`"
                                        :options="[]"
                                        kind="suppliers"
                                        context="operations"
                                        :expected-branch-id="
                                            rfqs.expectedBranchId
                                        "
                                    />
                                    <InputError
                                        :message="
                                            errors[
                                                `supplier_public_ids.${index}`
                                            ]
                                        "
                                    />
                                </div>
                                <Button
                                    v-if="start.suppliers.length > 1"
                                    type="button"
                                    variant="ghost"
                                    class="min-h-11 rounded-full lg:min-h-9"
                                    :aria-label="`Remove supplier ${index + 1}`"
                                    @click="start.suppliers.splice(index, 1)"
                                    >Remove</Button
                                >
                            </div>
                            <Button
                                v-if="start.suppliers.length < 6"
                                type="button"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-9"
                                @click="start.suppliers.push(newSupplier())"
                                >Add a supplier</Button
                            >
                            <InputError :message="errors.supplier_public_ids" />
                        </fieldset>
                        <p
                            class="rounded-xl bg-muted/50 p-3 text-sm"
                            data-testid="rfq-start-summary"
                        >
                            {{ summary }}
                        </p>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="startOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="busy"
                            >Make the RFQs</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </main>
</template>
