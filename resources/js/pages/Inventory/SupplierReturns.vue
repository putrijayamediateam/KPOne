<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ScanBarcode } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import { formatDate, formatDateTime } from '@/lib/presentation';
import {
    rmToSen,
    supplierReturnActionLabels,
    supplierReturnHistoryLabels,
    supplierReturnReasonLabels,
    supplierReturnRejectLabels,
    supplierReturnStateLabels,
} from '@/lib/supplier-returns';
import type { SupplierReturnAction } from '@/lib/supplier-returns';

type Lot = {
    id: number;
    received_quantity: string;
    committed_quantity: string;
    on_hand: string;
    returnable: string;
    outcome: string;
    sku_code: string;
    item?: string | null;
    stock_unit: string;
    batch_number: string;
    expiry_date: string;
    location: string;
    supplier: string;
    delivery_reference: string;
};
type HistoryRow = {
    id: number;
    action: string;
    state: string;
    actor_user_id: number;
    actor_name?: string | null;
    reason_code: string | null;
    reference: string | null;
    credit_amount_sen: number | null;
    lock_version: number;
    created_at: string;
    at_local?: string;
};
type ReturnRow = {
    id: number;
    return_number: string;
    quantity: string;
    base_unit: string;
    reason: string;
    supplier_reference: string | null;
    requester_user_id: number;
    state: string;
    lock_version: number;
    sku_code: string;
    item?: string | null;
    batch_number: string;
    expiry_date: string;
    location: string;
    supplier: string;
    delivery_reference: string;
    history: HistoryRow[];
    canDecide: boolean;
    canDispatch: boolean;
    canCredit: boolean;
    canCancel: boolean;
    requestedByYou: boolean;
};
type Page<T> = { rows: T[]; total: number; page: number; lastPage: number };
type GroupLine = {
    id: number;
    return_number: string;
    quantity: string;
    base_unit: string;
    reason: string;
    sku_code: string;
    item?: string | null;
    batch_number: string;
    expiry_date: string;
};
type GroupRow = {
    id: number;
    groupNumber: string;
    supplier: string;
    deliveryReference: string;
    createdAt: string;
    state: string;
    lockVersion: number;
    lines: GroupLine[];
    history: {
        action: string;
        state: string;
        reasonCode: string | null;
        reference: string | null;
        creditAmountSen: number | null;
        createdAt: string;
    }[];
    canDecide: boolean;
    canDispatch: boolean;
    canCredit: boolean;
    canCancel: boolean;
    requestedByYou: boolean;
};
type Delivery = {
    id: number;
    delivery_reference: string;
    received_at: string;
    supplier: string;
    lots: number;
};
type DeliveryLot = {
    id: number;
    sku_code: string;
    item?: string | null;
    stock_unit: string;
    batch_number: string;
    expiry_date: string;
    returnable: string;
};
const props = defineProps<{
    returns: {
        branchId: number;
        branchName: string;
        q: string;
        canRequest: boolean;
        canApprove: boolean;
        reasons: string[];
        rejectReasons: string[];
        returns: Page<ReturnRow>;
        lots: Page<Lot>;
        groups: Page<GroupRow>;
        deliveries: Delivery[];
        delivery: number | null;
        deliveryLots: DeliveryLot[];
        maxGroupLines: number;
    };
}>();

const q = ref(props.returns.q);
const open = ref(false);
const label = ref('');
const endpoint = ref('');
const operation = ref<'request' | SupplierReturnAction>('request');
const history = ref<ReturnRow | null>(null);
// Port (demo SupplierReturns): the list picks the return shown in the middle card (open, done or all on this page).
const selectedReturnId = ref<number | null>(null);
const multiOpen = ref(false);
const scanOpen = ref(false);
const lotsOpen = ref(false);
// Page 7 (owner, 23 Dec 2026): pick the stock and fill the return in the same small pop-up.
const picked = ref<Lot | null>(null);
watch(lotsOpen, (isOpen) => {
    if (!isOpen) {
        picked.value = null;
    }
});
// UI parity (owner, 18 Dec 2026): the prototype's Returns table; Open shows the chosen return in a centred pop-up.
const returnOpen = ref(false);
const openReturn = (id: number) => {
    selectedReturnId.value = id;
    returnOpen.value = true;
};
// Page 7 (owner, 23 Dec 2026): the prototype's "Name · 15 Dec" and its status chip colours.
const shortDay = (local?: string) =>
    local?.split(' ').slice(0, 2).join(' ') ?? '';
const qty = (value: string) => String(Number(value));
const returnChip = (state: string) =>
    ({
        awaiting_approval:
            'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300',
        approved:
            'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/15 dark:text-blue-300',
        dispatched:
            'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/15 dark:text-blue-300',
        credited:
            'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/15 dark:text-green-300',
        rejected:
            'bg-[#fdecec] text-[#c7141f] dark:bg-red-500/15 dark:text-red-300',
    })[state] ?? 'bg-muted text-muted-foreground';
// One line per product: "Name × 10 capsule (batch)" or, for several lots of it, "Name: 3 lots (b1, b2, b3)".
const groupItems = (lines: GroupLine[]) => {
    const byItem = new Map<string, GroupLine[]>();
    lines.forEach((line) => {
        const key = line.item || line.sku_code;
        byItem.set(key, [...(byItem.get(key) ?? []), line]);
    });

    return [...byItem.entries()].map(([name, list]) => ({
        name,
        text:
            list.length === 1
                ? `${name} × ${qty(list[0].quantity)} ${list[0].base_unit} (${list[0].batch_number})`
                : `${name}: ${list.length} lots (${list.map((l) => l.batch_number).join(', ')})`,
        detail: list
            .map(
                (l) =>
                    `${l.sku_code} × ${qty(l.quantity)} ${l.base_unit} · batch ${l.batch_number} · expires ${formatDate(l.expiry_date)} · ${supplierReturnReasonLabels[l.reason] ?? l.reason}`,
            )
            .join('\n'),
    }));
};
const returnBy = (row: ReturnRow) => {
    const first = row.history[0];
    const name = row.requestedByYou ? 'You' : (first?.actor_name ?? '');

    return [name, shortDay(first?.at_local)].filter(Boolean).join(' · ');
};
const currentReturn = computed(
    () =>
        props.returns.returns.rows.find(
            (row) => row.id === selectedReturnId.value,
        ) ??
        props.returns.returns.rows[0] ??
        null,
);
// Steps: Requested, Approved, Dispatch, Credit note reference, each Done, Now or Later from the return's state.
const returnSteps = (row: ReturnRow) => {
    const order = ['awaiting_approval', 'approved', 'dispatched', 'credited'];
    const at = order.indexOf(row.state);
    const entry = (action: string) =>
        row.history.find((step) => step.action === action);
    const detail = (action: string, fallback: string) => {
        const step = entry(action);

        return step
            ? [
                  step.actor_name ?? 'Staff member',
                  step.at_local ?? step.created_at,
                  step.reference ? `ref ${step.reference}` : null,
                  step.credit_amount_sen !== null
                      ? `credit RM ${(step.credit_amount_sen / 100).toFixed(2)}`
                      : null,
              ]
                  .filter(Boolean)
                  .join(' · ')
            : fallback;
    };
    const closed = row.state === 'rejected' || row.state === 'cancelled';
    const status = (index: number): 'Done' | 'Now' | 'Later' =>
        closed
            ? index === 0
                ? 'Done'
                : 'Later'
            : index < at + 1 && index <= at
              ? 'Done'
              : index === at + 1
                ? 'Now'
                : 'Later';

    return [
        {
            label: 'Requested',
            detail: detail('requested', '—'),
            status: status(0),
        },
        {
            label: closed
                ? (supplierReturnStateLabels[row.state] ?? 'Closed')
                : 'Approved',
            detail: detail(
                closed ? row.state : 'approved',
                'Finance Officer or Director',
            ),
            status: status(1),
        },
        {
            label: 'Dispatch',
            detail: detail('dispatched', 'CA Supervisor'),
            status: status(2),
        },
        {
            label: 'Credit note reference',
            detail: detail('credit_recorded', 'Finance Officer or Director'),
            status: status(3),
        },
    ];
};
const returnFacts = (row: ReturnRow): [string, string][] => [
    ['Supplier', row.supplier],
    ['Delivery', row.delivery_reference],
    ['Lot', `${row.batch_number} · exp ${formatDate(row.expiry_date)}`],
    ['Location', row.location],
    ['Quantity', `${row.quantity} ${row.base_unit}`],
    ['Reason', supplierReturnReasonLabels[row.reason] ?? row.reason],
    ['Supplier reference', row.supplier_reference ?? '—'],
];
const isGroup = ref(false);
const activeGroup = ref<GroupRow | null>(null);
const groupTitle = (action: SupplierReturnAction, lots: number): string =>
    ({
        approved: `Approve all ${lots} lots?`,
        rejected: `Reject all ${lots} lots?`,
        dispatched: `Dispatch all ${lots} lots?`,
        credit_recorded: `Record one credit note for ${lots} lots`,
        cancelled: `Cancel this return of ${lots} lots?`,
    })[action];
// Totals per stock unit, so lots of different SKUs are never added across units.
const groupTotals = computed(() => {
    const totals = new Map<string, number>();

    for (const line of activeGroup.value?.lines ?? []) {
        totals.set(
            line.base_unit,
            (totals.get(line.base_unit) ?? 0) +
                Math.round(Number(line.quantity) * 1000),
        );
    }

    return [...totals].map(
        ([unit, milli]) => `${(milli / 1000).toFixed(3)} ${unit}`,
    );
});
const form = useForm({
    expected_branch_id: props.returns.branchId,
    retry_key: '',
    lock_version: 0,
    receipt_lot_id: 0,
    unit: '',
    quantity: '',
    reason: 'damaged',
    supplier_reference: '',
    reason_code: '',
    reference: '',
    credit_amount_rm: '',
});

// Server field names (credit_amount_sen, state) differ from the form's own fields.
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);
function scanned(sku: { sku_code: string }) {
    q.value = sku.sku_code;
    search();
}
function search(
    page = 1,
    lots = 1,
    groups = 1,
    delivery = selectedDelivery.value,
) {
    router.get(
        '/inventory/supplier-returns',
        {
            q: q.value,
            page,
            lots_page: lots,
            groups_page: groups,
            delivery: delivery || undefined,
        },
        { preserveScroll: true },
    );
}

// STK-17: several lots from one delivery, sent for approval together.
const selectedDelivery = ref<number | ''>(props.returns.delivery ?? '');
const groupHistory = ref<number | null>(null);
type GroupDraft = { include: boolean; quantity: string; reason: string };
const blankDrafts = () =>
    Object.fromEntries(
        props.returns.deliveryLots.map((lot) => [
            lot.id,
            { include: false, quantity: lot.returnable, reason: 'damaged' },
        ]),
    ) as Record<number, GroupDraft>;
const drafts = ref<Record<number, GroupDraft>>(blankDrafts());
// Keep what was ticked and typed when the same delivery comes back (for example after a refusal), so each
// line's error shows beside it; start again only when another delivery is chosen.
watch(
    () => props.returns.deliveryLots,
    (lots, previous) => {
        const sameDelivery =
            props.returns.delivery !== null &&
            lots.length > 0 &&
            previous?.some((lot) => lot.id === lots[0].id);
        const fresh = blankDrafts();
        drafts.value = sameDelivery
            ? Object.fromEntries(
                  lots.map((lot) => [
                      lot.id,
                      drafts.value[lot.id] ?? fresh[lot.id],
                  ]),
              )
            : fresh;
    },
);
const chosenCount = computed(
    () => Object.values(drafts.value).filter((draft) => draft.include).length,
);
const groupForm = useForm({
    expected_branch_id: props.returns.branchId,
    retry_key: crypto.randomUUID(),
    goods_receipt_id: 0,
    supplier_reference: '',
});
const groupErrors = computed(
    () => groupForm.errors as Record<string, string | undefined>,
);
function chooseDelivery() {
    search(
        props.returns.returns.page,
        props.returns.lots.page,
        props.returns.groups.page,
        selectedDelivery.value,
    );
}
function lineError(index: number): string | undefined {
    return (
        groupErrors.value[`lines.${index}.quantity`] ??
        groupErrors.value[`lines.${index}.receipt_lot_id`] ??
        groupErrors.value[`lines.${index}.reason`]
    );
}
// Keep batch codes such as SYN-MULTI-ABC on one line on a phone (non-breaking hyphens).
const unbroken = (code: string) => code.replaceAll('-', '\u2011');
const lotError = (lotId: number): string | undefined =>
    drafts.value[lotId]?.include ? lineError(chosenIndex(lotId)) : undefined;
const chosenIndex = (lotId: number) =>
    props.returns.deliveryLots
        .filter((lot) => drafts.value[lot.id]?.include)
        .findIndex((lot) => lot.id === lotId);
function submitGroup() {
    groupForm
        .transform((data) => ({
            expected_branch_id: data.expected_branch_id,
            retry_key: data.retry_key,
            goods_receipt_id: Number(selectedDelivery.value),
            supplier_reference: data.supplier_reference,
            lines: props.returns.deliveryLots
                .filter((lot) => drafts.value[lot.id]?.include)
                .map((lot) => ({
                    receipt_lot_id: lot.id,
                    unit: lot.stock_unit,
                    quantity: drafts.value[lot.id].quantity,
                    reason: drafts.value[lot.id].reason,
                })),
        }))
        .post('/inventory/supplier-return-groups', {
            preserveScroll: true,
            preserveState: true,
            onError: () =>
                nextTick(() =>
                    document
                        .querySelector<HTMLElement>(
                            '#multi-heading ~ form [aria-invalid="true"], #multi-heading ~ form [role="alert"]',
                        )
                        ?.scrollIntoView({ block: 'center' }),
                ),
            onSuccess: () => {
                multiOpen.value = false;
                groupForm.reset();
                groupForm.retry_key = crypto.randomUUID();
                selectedDelivery.value = '';
            },
        });
}
function showGroupAction(group: GroupRow, action: SupplierReturnAction) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.returns.branchId;
    form.retry_key = crypto.randomUUID();
    form.lock_version = group.lockVersion;
    label.value = `${group.groupNumber} · ${group.lines.length} lots · ${group.supplier} · delivery ${group.deliveryReference}`;
    operation.value = action;
    endpoint.value = `/inventory/supplier-return-groups/${group.id}/${action}`;
    isGroup.value = true;
    activeGroup.value = group;
    open.value = true;
}
function showRequest(lot: Lot) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.returns.branchId;
    form.retry_key = crypto.randomUUID();
    form.receipt_lot_id = lot.id;
    form.unit = lot.stock_unit;
    form.quantity = lot.returnable;
    form.quantity = qty(lot.returnable);
    operation.value = 'request';
    endpoint.value = '/inventory/supplier-returns';
    picked.value = lot;
}
function showAction(row: ReturnRow, action: SupplierReturnAction) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.returns.branchId;
    form.retry_key = crypto.randomUUID();
    form.lock_version = row.lock_version;
    label.value = `${row.return_number} · ${row.sku_code} · batch ${row.batch_number} · ${row.quantity} ${row.base_unit} · ${row.supplier}`;
    operation.value = action;
    endpoint.value = `/inventory/supplier-returns/${row.id}/${action}`;
    isGroup.value = false;
    activeGroup.value = null;
    open.value = true;
}
function submit() {
    form.transform((data) => {
        if (operation.value === 'request') {
            return {
                expected_branch_id: data.expected_branch_id,
                retry_key: data.retry_key,
                receipt_lot_id: data.receipt_lot_id,
                unit: data.unit,
                quantity: data.quantity,
                reason: data.reason,
                supplier_reference: data.supplier_reference,
            };
        }

        const common = {
            expected_branch_id: data.expected_branch_id,
            retry_key: data.retry_key,
            lock_version: data.lock_version,
        };

        if (operation.value === 'rejected') {
            return { ...common, reason_code: data.reason_code };
        }

        if (operation.value === 'dispatched') {
            return { ...common, reference: data.reference };
        }

        if (operation.value === 'credit_recorded') {
            return {
                ...common,
                reference: data.reference,
                credit_amount_sen: rmToSen(data.credit_amount_rm),
            };
        }

        return common;
    }).post(endpoint.value, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            lotsOpen.value = false;
        },
    });
}
const page = usePage();
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        open.value = false;
        history.value = null;
        form.reset();
        form.clearErrors();
    },
);
</script>

<template>
    <Head title="Supplier returns" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="returns.branchName"
        >
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="suppliers" sub="returns" />
        <!-- Owner, 21 Dec 2026 (prototype): "Return several lots from one delivery" first, as a table; the form opens
             from its button. -->
        <section
            class="flex flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="groups-heading"
            data-testid="return-groups-card"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 id="groups-heading" class="text-base font-bold">
                        Return several lots from one delivery
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        One request can return up to
                        {{ returns.maxGroupLines }} lots that came on the same
                        delivery. Finance approves, rejects or the store
                        dispatches all lots together.
                    </p>
                </div>
                <button
                    v-if="returns.canRequest"
                    type="button"
                    class="inline-flex min-h-11 items-center rounded-full bg-[#006ae0] px-4 text-[13px] font-semibold text-white hover:bg-[#006ae0]/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    data-testid="group-new"
                    @click="multiOpen = true"
                >
                    Request return
                </button>
            </div>
            <p
                v-if="returns.groups.rows.length === 0"
                class="py-2 text-[13px] text-muted-foreground"
            >
                No multi-lot return yet.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[760px] border-collapse text-[13px]">
                    <thead>
                        <tr
                            class="text-left text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                        >
                            <th class="px-1.5 py-[9px] font-medium">No.</th>
                            <th class="px-1.5 py-[9px] font-medium">
                                Supplier
                            </th>
                            <th class="px-1.5 py-[9px] font-medium">Lots</th>
                            <th class="px-1.5 py-[9px] font-medium">Status</th>
                            <th class="px-1.5 py-[9px] font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template
                            v-for="group in returns.groups.rows"
                            :key="group.id"
                        >
                            <tr
                                class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                :data-testid="`return-group-${group.id}`"
                            >
                                <td
                                    class="px-1.5 py-[9px] font-semibold whitespace-nowrap"
                                >
                                    {{ group.groupNumber }}
                                </td>
                                <td
                                    class="px-1.5 py-[9px]"
                                    :title="`Delivery ${group.deliveryReference} · ${group.lines.length} ${group.lines.length === 1 ? 'lot' : 'lots'}, moved together`"
                                >
                                    {{ group.supplier }}
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    <ul
                                        class="space-y-0.5"
                                        :aria-label="`Lots in ${group.groupNumber}`"
                                    >
                                        <li
                                            v-for="entry in groupItems(
                                                group.lines,
                                            )"
                                            :key="entry.name"
                                            :title="entry.detail"
                                        >
                                            {{ entry.text }}
                                        </li>
                                    </ul>
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                        :class="returnChip(group.state)"
                                        :title="
                                            group.state ===
                                                'awaiting_approval' &&
                                            group.requestedByYou
                                                ? 'You requested this return, so a Finance Officer or Director must approve it.'
                                                : undefined
                                        "
                                        >{{
                                            supplierReturnStateLabels[
                                                group.state
                                            ] ?? group.state
                                        }}</span
                                    >
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    <div
                                        class="flex flex-wrap justify-end gap-1.5"
                                    >
                                        <button
                                            v-if="group.canDecide"
                                            type="button"
                                            class="inline-flex min-h-11 items-center rounded-full bg-primary px-3 py-[5px] text-xs font-semibold text-primary-foreground hover:bg-primary/90 lg:min-h-0"
                                            @click="
                                                showGroupAction(
                                                    group,
                                                    'approved',
                                                )
                                            "
                                        >
                                            Approve all lots
                                        </button>
                                        <button
                                            v-if="group.canDecide"
                                            type="button"
                                            class="inline-flex min-h-11 items-center rounded-full border border-primary/35 px-3 py-[5px] text-xs font-semibold text-primary hover:bg-primary/10 lg:min-h-0"
                                            @click="
                                                showGroupAction(
                                                    group,
                                                    'rejected',
                                                )
                                            "
                                        >
                                            Reject all lots
                                        </button>
                                        <button
                                            v-if="group.canDispatch"
                                            type="button"
                                            class="inline-flex min-h-11 items-center rounded-full bg-primary px-3 py-[5px] text-xs font-semibold text-primary-foreground hover:bg-primary/90 lg:min-h-0"
                                            @click="
                                                showGroupAction(
                                                    group,
                                                    'dispatched',
                                                )
                                            "
                                        >
                                            Dispatch all lots
                                        </button>
                                        <button
                                            v-if="group.canCredit"
                                            type="button"
                                            class="inline-flex min-h-11 items-center rounded-full border border-primary/35 px-3 py-[5px] text-xs font-semibold text-primary hover:bg-primary/10 lg:min-h-0"
                                            @click="
                                                showGroupAction(
                                                    group,
                                                    'credit_recorded',
                                                )
                                            "
                                        >
                                            Record credit note
                                        </button>
                                        <button
                                            v-if="group.canCancel"
                                            type="button"
                                            class="inline-flex min-h-11 items-center rounded-full border border-input px-3 py-[5px] text-xs font-semibold hover:bg-accent lg:min-h-0"
                                            @click="
                                                showGroupAction(
                                                    group,
                                                    'cancelled',
                                                )
                                            "
                                        >
                                            Cancel
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex min-h-11 items-center rounded-full border border-input px-3 py-[5px] text-xs font-semibold hover:bg-accent lg:min-h-0"
                                            @click="
                                                groupHistory =
                                                    groupHistory === group.id
                                                        ? null
                                                        : group.id
                                            "
                                        >
                                            {{
                                                groupHistory === group.id
                                                    ? 'Hide history'
                                                    : 'History'
                                            }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="groupHistory === group.id">
                                <td colspan="5" class="px-2 pb-2.5">
                                    <ol
                                        class="space-y-1 border-l-2 pl-3 text-xs"
                                    >
                                        <li
                                            v-for="(
                                                step, index
                                            ) in group.history"
                                            :key="index"
                                        >
                                            {{
                                                supplierReturnHistoryLabels[
                                                    step.action
                                                ] ?? step.action
                                            }}
                                            ·
                                            {{ formatDateTime(step.createdAt) }}
                                            <span v-if="step.reasonCode">
                                                ·
                                                {{
                                                    supplierReturnRejectLabels[
                                                        step.reasonCode
                                                    ] ?? step.reasonCode
                                                }}</span
                                            >
                                            <span v-if="step.reference">
                                                · ref {{ step.reference }}</span
                                            >
                                            <span
                                                v-if="
                                                    step.creditAmountSen !==
                                                    null
                                                "
                                            >
                                                · credit RM
                                                {{
                                                    (
                                                        step.creditAmountSen /
                                                        100
                                                    ).toFixed(2)
                                                }}</span
                                            >
                                        </li>
                                    </ol>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div
                v-if="returns.groups.lastPage > 1"
                class="flex flex-wrap gap-2"
            >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="returns.groups.page <= 1"
                    @click="
                        search(
                            returns.returns.page,
                            returns.lots.page,
                            returns.groups.page - 1,
                        )
                    "
                >
                    Previous
                </button>
                <span class="self-center text-sm"
                    >Page {{ returns.groups.page }} of
                    {{ returns.groups.lastPage }}</span
                >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="returns.groups.page >= returns.groups.lastPage"
                    @click="
                        search(
                            returns.returns.page,
                            returns.lots.page,
                            returns.groups.page + 1,
                        )
                    "
                >
                    Next
                </button>
            </div>
        </section>

        <!-- Page review 66 (owner pick 9 Dec 2026, layout B): list | the chosen return, with its steps and actions. -->
        <div class="flex flex-col gap-4">
            <section
                class="flex w-full min-w-0 flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-labelledby="returns-heading"
                data-testid="returns-table-card"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="returns-heading" class="text-base font-bold">
                            Returns to supplier
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Start one with Stock adjustment › Stock out ›
                            Returned to supplier. Finance approves, the store
                            sends it, Finance records the credit note.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <form role="search" @submit.prevent="search()">
                            <label class="sr-only" for="returns-search"
                                >Search SKU, batch, supplier, return or delivery
                                reference</label
                            >
                            <input
                                id="returns-search"
                                v-model="q"
                                maxlength="100"
                                type="search"
                                placeholder="Search"
                                class="h-9 w-40 rounded-full border border-input bg-card px-3 text-[13px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            />
                        </form>
                        <button
                            type="button"
                            class="inline-flex size-9 items-center justify-center rounded-full border border-input bg-card hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :aria-expanded="scanOpen"
                            aria-controls="returns-scan"
                            aria-label="Scan a barcode to search"
                            data-testid="scan-bar"
                            @click="scanOpen = !scanOpen"
                        >
                            <ScanBarcode class="size-4" aria-hidden="true" />
                        </button>
                        <button
                            v-if="returns.canRequest"
                            type="button"
                            class="inline-flex min-h-11 items-center rounded-full border border-primary/35 bg-card px-4 text-sm font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                            data-testid="lots-open"
                            @click="lotsOpen = true"
                        >
                            Return from received stock
                        </button>
                    </div>
                    <div v-show="scanOpen" id="returns-scan">
                        <ScanInput
                            context="search"
                            refocus-key="supplier-returns"
                            @found="scanned"
                        />
                    </div>
                </div>
                <p
                    v-if="returns.returns.rows.length === 0"
                    class="text-muted-foreground"
                >
                    No supplier returns yet.
                </p>
                <div v-else class="overflow-x-auto">
                    <table
                        class="w-full min-w-[820px] border-collapse text-[13px]"
                        aria-label="Supplier returns"
                    >
                        <thead>
                            <tr
                                class="text-left text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <th class="px-1.5 py-[9px] font-medium">
                                    Return
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">
                                    Supplier
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">
                                    Items
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">Why</th>
                                <th class="px-1.5 py-[9px] font-medium">By</th>
                                <th class="px-1.5 py-[9px] font-medium">
                                    Status
                                </th>
                                <th class="px-1.5 py-[9px]">
                                    <span class="sr-only">Open</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in returns.returns.rows"
                                :key="row.id"
                                class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                :data-testid="`return-${row.id}`"
                            >
                                <td
                                    class="px-1.5 py-[9px] font-semibold whitespace-nowrap"
                                >
                                    {{ row.return_number }}
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    {{ row.supplier }}
                                </td>
                                <td
                                    class="px-1.5 py-[9px]"
                                    :title="`${row.sku_code} · expires ${formatDate(row.expiry_date)} · delivery ${row.delivery_reference}`"
                                >
                                    {{ row.item || row.sku_code }} ×
                                    {{ qty(row.quantity) }}
                                    {{ row.base_unit }} ({{ row.batch_number }})
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    {{
                                        supplierReturnReasonLabels[
                                            row.reason
                                        ] ?? row.reason
                                    }}
                                </td>
                                <td class="px-1.5 py-[9px] whitespace-nowrap">
                                    {{ returnBy(row) }}
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                        :class="returnChip(row.state)"
                                        >{{
                                            supplierReturnStateLabels[
                                                row.state
                                            ] ?? row.state
                                        }}</span
                                    >
                                </td>
                                <td
                                    class="px-1.5 py-[9px] text-right whitespace-nowrap"
                                >
                                    <!-- Run test fix (owner, 21 Dec 2026): the prototype decides in the row. -->
                                    <template v-if="row.canDecide">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            class="mr-1.5 min-h-11 rounded-full px-3 text-xs lg:h-auto lg:min-h-0 lg:py-[5px]"
                                            @click="showAction(row, 'rejected')"
                                            >Reject</Button
                                        >
                                        <Button
                                            type="button"
                                            size="sm"
                                            class="mr-1.5 min-h-11 rounded-full px-3 text-xs lg:h-auto lg:min-h-0 lg:py-[5px]"
                                            @click="showAction(row, 'approved')"
                                            >Approve</Button
                                        >
                                    </template>
                                    <Button
                                        v-else-if="row.canDispatch"
                                        type="button"
                                        size="sm"
                                        class="mr-1.5 min-h-11 rounded-full px-3 text-xs lg:h-auto lg:min-h-0 lg:py-[5px]"
                                        @click="showAction(row, 'dispatched')"
                                        >Dispatch</Button
                                    >
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="min-h-11 rounded-full px-3 text-xs lg:h-auto lg:min-h-0 lg:py-[5px]"
                                        :aria-label="`Open ${row.return_number}`"
                                        @click="openReturn(row.id)"
                                        >Open</Button
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-if="returns.returns.lastPage > 1"
                    class="mt-1 flex flex-wrap items-center gap-2 px-1"
                >
                    <button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                        :disabled="returns.returns.page <= 1"
                        @click="
                            search(returns.returns.page - 1, returns.lots.page)
                        "
                    >
                        Previous
                    </button>
                    <span class="self-center text-xs"
                        >Page {{ returns.returns.page }} of
                        {{ returns.returns.lastPage }}</span
                    >
                    <button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                        :disabled="
                            returns.returns.page >= returns.returns.lastPage
                        "
                        @click="
                            search(returns.returns.page + 1, returns.lots.page)
                        "
                    >
                        Next
                    </button>
                </div>
            </section>
            <!-- UI parity: the chosen return opens in a centred pop-up; its content keeps its indentation. -->
            <!-- prettier-ignore -->
            <div v-show="returnOpen" class="fixed inset-0 z-50 overflow-y-auto bg-black/40 p-4 sm:p-8" role="dialog" aria-modal="true" aria-label="Supplier return" data-testid="return-popup" @keydown.esc="returnOpen = false" @click.self="returnOpen = false"><div class="mx-auto flex max-w-3xl flex-col gap-2"><div class="flex justify-end"><Button type="button" variant="outline" size="sm" class="min-h-11 rounded-full bg-card lg:min-h-8" @click="returnOpen = false">Close</Button></div>
            <section
                class="flex min-w-0 flex-col gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-label="Selected return"
            >
                <template v-if="currentReturn">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="text-[17px] font-semibold">
                            {{ currentReturn.return_number }} ·
                            {{ currentReturn.sku_code }}
                        </h2>
                        <span
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold"
                            >{{
                                supplierReturnStateLabels[
                                    currentReturn.state
                                ] ?? currentReturn.state
                            }}</span
                        >
                    </div>
                    <ol
                        class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4"
                        aria-label="Steps"
                        data-testid="return-steps"
                    >
                        <li
                            v-for="(step, index) in returnSteps(currentReturn)"
                            :key="step.label"
                            class="flex min-w-0 items-start gap-2.5 rounded-xl px-3 py-2.5"
                            :class="
                                step.status === 'Done'
                                    ? 'bg-success-wash'
                                    : step.status === 'Now'
                                      ? 'bg-warning-wash'
                                      : 'bg-muted/50'
                            "
                        >
                            <span
                                class="flex size-6 shrink-0 items-center justify-center rounded-full bg-card text-xs font-semibold"
                                aria-hidden="true"
                                >{{ index + 1 }}</span
                            >
                            <span class="min-w-0 flex-1 text-[12px]">
                                <span
                                    class="flex flex-wrap items-baseline gap-x-1.5 text-[13px] font-medium"
                                    >{{ step.label }}
                                    <span
                                        class="text-xs font-semibold"
                                        :class="
                                            step.status === 'Done'
                                                ? 'text-success'
                                                : step.status === 'Now'
                                                  ? 'text-warning'
                                                  : 'text-muted-foreground'
                                        "
                                        >{{ step.status }}</span
                                    ></span
                                >
                                <span
                                    class="block wrap-anywhere text-muted-foreground"
                                    >{{ step.detail }}</span
                                >
                            </span>
                        </li>
                    </ol>
                    <dl
                        class="grid gap-x-6 sm:grid-cols-2"
                        data-testid="return-facts"
                    >
                        <div
                            v-for="fact in returnFacts(currentReturn)"
                            :key="fact[0]"
                            class="flex items-baseline justify-between gap-3 border-b py-2.5 text-[14px]"
                        >
                            <dt class="text-muted-foreground">{{ fact[0] }}</dt>
                            <dd class="text-right font-medium">
                                {{ fact[1] }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="
                            currentReturn.state === 'awaiting_approval' &&
                            currentReturn.requestedByYou
                        "
                        class="text-[12.5px] text-muted-foreground"
                    >
                        You requested this return, so a Finance Officer or
                        Director must approve it.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="currentReturn.canDecide"
                            class="min-h-11 rounded-full px-[22px] font-semibold lg:min-h-9"
                            @click="showAction(currentReturn, 'approved')"
                            >Approve</Button
                        >
                        <Button
                            v-if="currentReturn.canDispatch"
                            class="min-h-11 rounded-full px-[22px] font-semibold lg:min-h-9"
                            @click="showAction(currentReturn, 'dispatched')"
                            >Dispatch to supplier</Button
                        >
                        <Button
                            v-if="currentReturn.canCredit"
                            class="min-h-11 rounded-full px-[22px] font-semibold lg:min-h-9"
                            @click="
                                showAction(currentReturn, 'credit_recorded')
                            "
                            >Record credit note</Button
                        >
                        <button
                            v-if="currentReturn.canDecide"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2"
                            @click="showAction(currentReturn, 'rejected')"
                        >
                            Reject
                        </button>
                        <button
                            v-if="currentReturn.canCancel"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2"
                            @click="showAction(currentReturn, 'cancelled')"
                        >
                            Cancel
                        </button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        The approver is never the person who asked. You may
                        cancel your own request until it is dispatched.
                    </p>
                </template>
                <p v-else class="text-muted-foreground">
                    No return is selected.
                </p>
            </section>
            </div></div>
        </div>

        <Dialog v-model:open="multiOpen">
            <DialogContent class="confirm-card form-card sm:max-w-[720px]"
                ><DialogTitle
                    >Return several lots from one delivery</DialogTitle
                >
                <ConfirmHero
                    label="Supplier return"
                    :value="
                        chosenCount
                            ? `${chosenCount} ${chosenCount === 1 ? 'lot' : 'lots'}`
                            : 'Several lots'
                    "
                    :detail="`One delivery, one credit note · up to ${returns.maxGroupLines} lots`"
                />
                <div class="form-panel">
                    <DialogDescription>
                        Choose a delivery, tick the lots to send back and set
                        each quantity. The lots are approved, dispatched and
                        closed with one credit note together. Up to
                        {{ returns.maxGroupLines }} lots.
                    </DialogDescription>
                    <div class="flex flex-wrap items-end gap-2">
                        <label
                            class="grid min-w-0 basis-full gap-1 text-sm sm:flex-1 sm:basis-auto"
                            ><span class="text-[13px] font-semibold"
                                >Delivery</span
                            ><select
                                v-model="selectedDelivery"
                                class="min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-2 text-foreground"
                                data-testid="group-delivery"
                            >
                                <option value="">Choose a delivery</option>
                                <option
                                    v-for="delivery in returns.deliveries"
                                    :key="delivery.id"
                                    :value="delivery.id"
                                >
                                    {{ delivery.supplier }} · delivery
                                    {{ delivery.delivery_reference }} ·
                                    {{ formatDate(delivery.received_at) }} ·
                                    {{ delivery.lots }}
                                    {{ delivery.lots === 1 ? 'lot' : 'lots' }}
                                </option>
                            </select></label
                        >
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                            :disabled="selectedDelivery === ''"
                            @click="chooseDelivery"
                        >
                            Show lots
                        </button>
                    </div>
                    <form
                        v-if="
                            returns.delivery !== null &&
                            returns.delivery === selectedDelivery &&
                            returns.deliveryLots.length > 0
                        "
                        id="supplier-return-group"
                        class="space-y-3"
                        @submit.prevent="submitGroup"
                    >
                        <fieldset
                            v-for="lot in returns.deliveryLots"
                            :key="lot.id"
                            class="grid items-start gap-2 rounded-[10px] bg-card-quiet p-3 sm:grid-cols-[minmax(0,1fr)_10rem_14rem]"
                        >
                            <legend class="sr-only">
                                {{ lot.sku_code }} batch {{ lot.batch_number }}
                            </legend>
                            <label
                                class="-m-2 flex min-h-11 w-[calc(100%+1rem)] cursor-pointer items-center gap-3 p-2 text-sm sm:w-auto"
                                :data-testid="`lot-pick-${lot.id}`"
                                ><input
                                    v-model="drafts[lot.id].include"
                                    type="checkbox"
                                    class="size-5 shrink-0"
                                /><span
                                    >{{ lot.sku_code }} · batch
                                    {{ unbroken(lot.batch_number) }} (expires
                                    <span class="whitespace-nowrap">{{
                                        formatDate(lot.expiry_date)
                                    }}</span
                                    >) · can return {{ lot.returnable }}
                                    {{ lot.stock_unit }}</span
                                ></label
                            >
                            <label class="grid gap-2 text-[13px] font-medium"
                                ><span>Quantity ({{ lot.stock_unit }})</span
                                ><input
                                    v-model="drafts[lot.id].quantity"
                                    inputmode="decimal"
                                    :disabled="!drafts[lot.id].include"
                                    :aria-invalid="
                                        lotError(lot.id) ? 'true' : undefined
                                    "
                                    :aria-describedby="
                                        lotError(lot.id)
                                            ? `lot-error-${lot.id}`
                                            : undefined
                                    "
                                    :class="[
                                        'min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-foreground disabled:opacity-50',
                                        lotError(lot.id)
                                            ? 'border-destructive ring-1 ring-destructive'
                                            : '',
                                    ]"
                            /></label>
                            <label class="grid gap-2 text-[13px] font-medium"
                                ><span>Reason</span
                                ><select
                                    v-model="drafts[lot.id].reason"
                                    :disabled="!drafts[lot.id].include"
                                    class="min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-2 text-foreground disabled:opacity-50"
                                >
                                    <option
                                        v-for="reason in returns.reasons"
                                        :key="reason"
                                        :value="reason"
                                    >
                                        {{
                                            supplierReturnReasonLabels[
                                                reason
                                            ] ?? reason
                                        }}
                                    </option>
                                </select></label
                            >
                            <InputError
                                :id="`lot-error-${lot.id}`"
                                class="sm:col-span-3"
                                :message="lotError(lot.id)"
                            />
                        </fieldset>
                        <label class="block text-sm"
                            ><span
                                >Supplier return authorisation (optional)</span
                            ><input
                                v-model="groupForm.supplier_reference"
                                maxlength="100"
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                        /></label>
                        <InputError
                            :message="
                                groupErrors.supplier_reference ??
                                groupErrors.lines ??
                                groupErrors.retry_key ??
                                groupErrors.goods_receipt_id
                            "
                        />
                    </form>
                    <p
                        v-else-if="
                            returns.delivery !== null &&
                            returns.deliveryLots.length === 0
                        "
                        class="text-sm text-muted-foreground"
                    >
                        Nothing from this delivery can be returned now.
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        @click="multiOpen = false"
                        >Cancel</Button
                    ><Button
                        v-if="
                            returns.delivery !== null &&
                            returns.delivery === selectedDelivery &&
                            returns.deliveryLots.length > 0
                        "
                        type="submit"
                        form="supplier-return-group"
                        :disabled="
                            groupForm.processing ||
                            chosenCount === 0 ||
                            chosenCount > returns.maxGroupLines
                        "
                    >
                        Send {{ chosenCount }}
                        {{ chosenCount === 1 ? 'lot' : 'lots' }} for approval
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="lotsOpen">
            <DialogContent
                class="confirm-card form-card sm:max-w-[640px]"
                data-testid="return-stock-popup"
                ><DialogTitle>Return to supplier</DialogTitle>
                <ConfirmHero
                    :label="
                        picked
                            ? `Batch ${picked.batch_number}`
                            : 'Supplier return'
                    "
                    :value="
                        picked ? picked.item || picked.sku_code : 'Pick a batch'
                    "
                    :detail="
                        picked
                            ? `${picked.supplier} · up to ${qty(picked.returnable)} ${picked.stock_unit}`
                            : `${returns.lots.total} you can return`
                    "
                />
                <div v-if="!picked" class="form-body">
                    <div class="form-panel">
                        <DialogDescription>
                            {{
                                picked
                                    ? 'Finance approves before anything leaves the branch.'
                                    : `Received stock you can return (${returns.lots.total}). Pick one.`
                            }}
                        </DialogDescription>
                        <p
                            v-if="returns.lots.rows.length === 0"
                            class="text-[13px] text-muted-foreground"
                        >
                            No returnable stock from verified deliveries at this
                            branch.
                        </p>
                        <table
                            v-else
                            class="w-full border-collapse text-[13px]"
                        >
                            <thead>
                                <tr
                                    class="text-left text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    <th class="px-1.5 py-[9px] font-medium">
                                        Product
                                    </th>
                                    <th class="px-1.5 py-[9px] font-medium">
                                        Batch
                                    </th>
                                    <th class="px-1.5 py-[9px] font-medium">
                                        Supplier
                                    </th>
                                    <th
                                        class="px-1.5 py-[9px] text-right font-medium"
                                    >
                                        Can return
                                    </th>
                                    <th class="px-1.5 py-[9px]">
                                        <span class="sr-only">Pick</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="lot in returns.lots.rows"
                                    :key="lot.id"
                                    class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                    :data-testid="`return-lot-${lot.id}`"
                                >
                                    <td
                                        class="px-1.5 py-[9px]"
                                        :title="lot.sku_code"
                                    >
                                        {{ lot.item || lot.sku_code }}
                                        <span
                                            v-if="lot.outcome === 'quarantined'"
                                            class="ml-1 rounded-full bg-[#fff4dc] px-2 py-0.5 text-xs font-semibold text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300"
                                            >Quarantined</span
                                        >
                                    </td>
                                    <td
                                        class="px-1.5 py-[9px] whitespace-nowrap"
                                    >
                                        {{ lot.batch_number }}
                                        <span
                                            class="block text-xs text-[#6e6e73] dark:text-muted-foreground"
                                            >Exp
                                            {{
                                                formatDate(lot.expiry_date)
                                            }}</span
                                        >
                                    </td>
                                    <td class="px-1.5 py-[9px]">
                                        {{ lot.supplier }}
                                        <span
                                            class="block text-xs text-[#6e6e73] dark:text-muted-foreground"
                                            >DO
                                            {{ lot.delivery_reference }}</span
                                        >
                                    </td>
                                    <td
                                        class="px-1.5 py-[9px] text-right whitespace-nowrap"
                                        :title="`Received ${qty(lot.received_quantity)} · on hand ${qty(lot.on_hand)}`"
                                    >
                                        {{ qty(lot.returnable) }}
                                        {{ lot.stock_unit }}
                                    </td>
                                    <td class="px-1.5 py-[9px] text-right">
                                        <button
                                            type="button"
                                            class="inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 disabled:opacity-50 lg:min-h-0"
                                            :disabled="
                                                Number(lot.returnable) <= 0
                                            "
                                            @click="showRequest(lot)"
                                        >
                                            Return
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div
                            v-if="returns.lots.lastPage > 1"
                            class="flex items-center justify-end gap-2 text-[13px]"
                        >
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="rounded-full"
                                :disabled="returns.lots.page <= 1"
                                @click="
                                    search(
                                        returns.returns.page,
                                        returns.lots.page - 1,
                                    )
                                "
                                >Previous</Button
                            >
                            <span
                                >Page {{ returns.lots.page }} of
                                {{ returns.lots.lastPage }}</span
                            >
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                class="rounded-full"
                                :disabled="
                                    returns.lots.page >= returns.lots.lastPage
                                "
                                @click="
                                    search(
                                        returns.returns.page,
                                        returns.lots.page + 1,
                                    )
                                "
                                >Next</Button
                            >
                        </div>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="lotsOpen = false"
                            >Close</Button
                        >
                    </div>
                </div>
                <form v-else @submit.prevent="submit">
                    <div class="form-panel">
                        <DialogDescription>
                            {{
                                picked
                                    ? 'Finance approves before anything leaves the branch.'
                                    : `Received stock you can return (${returns.lots.total}). Pick one.`
                            }}
                        </DialogDescription>
                        <div
                            class="rounded-[10px] bg-[#f5f9ff] px-3 py-2.5 text-[13px] dark:bg-blue-500/10"
                            data-testid="return-picked"
                        >
                            <p class="font-semibold">
                                {{ picked.item || picked.sku_code }} · batch
                                {{ picked.batch_number }}
                            </p>
                            <p
                                class="text-[#6e6e73] dark:text-muted-foreground"
                            >
                                {{ picked.supplier }} · DO
                                {{ picked.delivery_reference }} · expires
                                {{ formatDate(picked.expiry_date) }} · up to
                                {{ qty(picked.returnable) }}
                                {{ picked.stock_unit }}
                            </p>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block text-[13px]"
                                ><span class="block font-medium"
                                    >Quantity ({{ form.unit }})</span
                                ><input
                                    v-model="form.quantity"
                                    inputmode="decimal"
                                    required
                                    :aria-invalid="!!form.errors.quantity"
                                    class="mt-1 h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] lg:h-[34px] dark:border-white/25"
                            /></label>
                            <div class="text-[13px]">
                                <span
                                    id="return-reason-label"
                                    class="block font-medium"
                                    >Reason</span
                                >
                                <OperationalSelect
                                    v-model="form.reason"
                                    label="Reason"
                                    labelledby="return-reason-label"
                                    trigger-class="mt-1 h-11 rounded-[10px] border-0 !border-[1px] border-solid border-[#8a8a93] !bg-card px-2.5 text-[13px] font-normal shadow-none data-[size=default]:h-11 lg:h-[34px] lg:data-[size=default]:h-[34px] dark:border-white/25"
                                    :options="
                                        returns.reasons.map((reason) => ({
                                            value: reason,
                                            label:
                                                supplierReturnReasonLabels[
                                                    reason
                                                ] ?? reason,
                                        }))
                                    "
                                />
                            </div>
                        </div>
                        <InputError :message="form.errors.quantity" />
                        <InputError :message="form.errors.reason" />
                        <label class="block text-[13px]"
                            ><span class="font-medium"
                                >Supplier return ref. (optional)</span
                            ><input
                                v-model="form.supplier_reference"
                                maxlength="100"
                                class="mt-1 h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] lg:h-[34px] dark:border-white/25"
                        /></label>
                        <InputError :message="form.errors.supplier_reference" />
                        <InputError
                            :message="
                                form.errors.receipt_lot_id ??
                                form.errors.unit ??
                                form.errors.expected_branch_id
                            "
                        />
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="picked = null"
                            >Back</Button
                        >
                        <Button
                            type="submit"
                            :disabled="form.processing"
                            data-testid="return-send"
                            >Send for approval</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="open">
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>{{
                    operation === 'request'
                        ? 'Request supplier return'
                        : isGroup && activeGroup
                          ? groupTitle(operation, activeGroup.lines.length)
                          : supplierReturnActionLabels[operation]
                }}</DialogTitle>
                <ConfirmHero
                    :label="
                        isGroup
                            ? 'Supplier return, several lots'
                            : 'Supplier return'
                    "
                    :value="label.split(' · ')[0]"
                    :detail="label.split(' · ').slice(1).join(' · ')"
                    :destructive="
                        operation === 'rejected' || operation === 'cancelled'
                    "
                />
                <form @submit.prevent="submit">
                    <div class="form-panel">
                        <DialogDescription class="sr-only">{{
                            label
                        }}</DialogDescription>
                        <div
                            v-if="isGroup && activeGroup"
                            class="space-y-1 rounded-[10px] bg-card-quiet p-3 text-sm"
                            data-testid="group-confirm-lots"
                        >
                            <p class="font-medium">
                                This applies to all
                                {{ activeGroup.lines.length }} lots:
                            </p>
                            <ul class="space-y-0.5">
                                <li
                                    v-for="line in activeGroup.lines"
                                    :key="line.id"
                                >
                                    {{ line.quantity }} {{ line.base_unit }} ·
                                    {{ line.sku_code }} · batch
                                    {{ unbroken(line.batch_number) }}
                                </li>
                            </ul>
                            <p class="font-medium">
                                Total: {{ groupTotals.join(' + ') }}
                            </p>
                        </div>
                        <template v-if="operation === 'request'">
                            <label class="block text-sm"
                                ><span>Quantity ({{ form.unit }})</span
                                ><input
                                    v-model="form.quantity"
                                    inputmode="decimal"
                                    required
                                    class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                            /></label>
                            <InputError :message="form.errors.quantity" />
                            <label class="block text-sm"
                                ><span>Reason</span
                                ><select
                                    v-model="form.reason"
                                    class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-2 text-foreground"
                                >
                                    <option
                                        v-for="reason in returns.reasons"
                                        :key="reason"
                                        :value="reason"
                                    >
                                        {{
                                            supplierReturnReasonLabels[
                                                reason
                                            ] ?? reason
                                        }}
                                    </option>
                                </select></label
                            >
                            <InputError :message="form.errors.reason" />
                            <label class="block text-sm"
                                ><span
                                    >Supplier return authorisation
                                    (optional)</span
                                ><input
                                    v-model="form.supplier_reference"
                                    maxlength="100"
                                    class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                            /></label>
                            <InputError
                                :message="form.errors.supplier_reference"
                            />
                        </template>
                        <template v-else-if="operation === 'rejected'">
                            <label class="block text-sm"
                                ><span>Why are you rejecting it?</span
                                ><select
                                    v-model="form.reason_code"
                                    class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-2 text-foreground"
                                    aria-describedby="reject-reason-hint"
                                >
                                    <option value="" disabled>
                                        Choose a reason
                                    </option>
                                    <option
                                        v-for="reason in returns.rejectReasons"
                                        :key="reason"
                                        :value="reason"
                                    >
                                        {{
                                            supplierReturnRejectLabels[
                                                reason
                                            ] ?? reason
                                        }}
                                    </option>
                                </select></label
                            >
                            <p
                                v-if="form.reason_code === ''"
                                id="reject-reason-hint"
                                class="text-sm text-muted-foreground"
                            >
                                Pick a reason to continue.
                            </p>
                            <InputError :message="form.errors.reason_code" />
                        </template>
                        <template
                            v-else-if="
                                operation === 'dispatched' ||
                                operation === 'credit_recorded'
                            "
                        >
                            <label class="block text-sm"
                                ><span>{{
                                    operation === 'dispatched'
                                        ? 'Return delivery note or courier reference'
                                        : 'Supplier credit-note reference'
                                }}</span
                                ><input
                                    v-model="form.reference"
                                    maxlength="200"
                                    required
                                    class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                            /></label>
                            <InputError :message="form.errors.reference" />
                            <template v-if="operation === 'credit_recorded'">
                                <label class="block text-sm"
                                    ><span
                                        >Credit amount in RM (optional,
                                        reference only)</span
                                    ><input
                                        v-model="form.credit_amount_rm"
                                        inputmode="decimal"
                                        class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                                /></label>
                                <InputError
                                    :message="errors.credit_amount_sen"
                                />
                                <p
                                    v-if="isGroup"
                                    class="text-sm text-muted-foreground"
                                >
                                    One credit note for every lot in this
                                    return: enter the total amount.
                                </p>
                            </template>
                            <p
                                v-if="operation === 'dispatched'"
                                class="text-sm text-warning-strong"
                            >
                                This takes the quantity out of this branch's
                                stock now. It can't be undone.
                            </p>
                        </template>
                        <p
                            v-else-if="operation === 'cancelled'"
                            class="text-sm"
                        >
                            The return is closed without any stock change.
                        </p>
                        <InputError
                            :message="
                                form.errors.lock_version ??
                                errors.state ??
                                form.errors.retry_key ??
                                form.errors.receipt_lot_id ??
                                form.errors.expected_branch_id
                            "
                        />
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button
                            :variant="
                                operation === 'rejected' ||
                                operation === 'cancelled'
                                    ? 'destructive'
                                    : 'default'
                            "
                            type="submit"
                            :disabled="
                                form.processing ||
                                (operation === 'rejected' &&
                                    form.reason_code === '')
                            "
                        >
                            {{
                                operation === 'request'
                                    ? 'Send for approval'
                                    : supplierReturnActionLabels[operation]
                            }}
                        </Button>
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </main>
</template>
