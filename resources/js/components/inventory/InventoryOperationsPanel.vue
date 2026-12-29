<script setup lang="ts">
import { router, useRemember } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, Boxes, Check, X } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    shallowRef,
    watch,
    watchEffect,
} from 'vue';
import type { Ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import ReceiptPhotoPicker from '@/components/inventory/ReceiptPhotoPicker.vue';
import ReceivingReviews from '@/components/inventory/ReceivingReviews.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import StockRequestDispatchForm from '@/components/inventory/StockRequestDispatchForm.vue';
import TransferDifferences from '@/components/inventory/TransferDifferences.vue';
import TransferReceiptForm from '@/components/inventory/TransferReceiptForm.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import type { ConfirmHeroFacts } from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import {
    purchaseOrderActionAllowed,
    stockRequestActionAllowed,
} from '@/lib/inventory-operation-transitions';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { requestJson } from '@/lib/json-client';
import { formatDate } from '@/lib/presentation';
import type { ScannedSku } from '@/lib/scan';
import { formatRinggit, trimQuantity } from '@/lib/supplier-terms';
import { transferDifferenceKindLabels } from '@/lib/transfer-receipt';
import type {
    TransferDifferenceKind,
    TransferReceiptLinePayload,
} from '@/lib/transfer-receipt';
import type {
    InventoryDocument as DocumentRow,
    InventoryOperations,
    InventoryPrefill,
    InventoryTransferDifference,
    InventoryReceiptMemoryContext,
    InventoryReceiptRememberedState,
    InventoryReceiptRememberedVault,
    StoreRequestDay,
} from '@/types/inventory-operations';
import {
    consumeInventoryReceiptIntent,
    emptyInventoryReceiptRememberedVault,
    firstInventoryOperationError,
    inventoryOperationErrorContext,
    inventoryReceiptRememberContext,
    inventoryReceiptDrafts,
    inventoryReceiptSignature,
    prepareInventoryReceiptSubmission,
    restoreInventoryReceiptRememberedState,
    restoreInventoryReceiptRememberedVault,
    storeInventoryReceiptRememberedState,
    validateInventoryReceiptPayload,
} from '@/types/inventory-operations';

const props = defineProps<{
    operations: InventoryOperations;
    receiptMemoryContext: InventoryReceiptMemoryContext;
    // STK-60: the store's request day, for the off-day warning (null without a store or the request permission).
    storeDay?: StoreRequestDay | null;
    // STK-47: the Central store link, for warehouse holders only (the server checks too).
    canViewCentralStore?: boolean;
    // Page 5 (owner, 22 Dec 2026): the Delivery problems card asks to open this PO at its problem section.
    problemRequest?: { publicId: string; at: number } | null;
    // Owner, 8 Dec 2026 (page 44): the Stock page shows these blocks under its section pills. Without it, all show.
    section?: 'receive' | 'transfers';
    // Menus 2 and 3 (15 Dec 2026): on Transfer stock or Purchase orders every action returns there (the server reads `from`).
    returnTo?: 'transfers' | 'purchase-orders' | 'receiving';
    // Menu 4 (15 Dec 2026): PO receiving shows only the delivery tabs; Reorder levels stays on Purchase orders.
    receiveTabsShown?: string[];
    // Menu 3: lines handed over from Reorder suggestions; the page they are on decides the form they open.
    prefill?: InventoryPrefill | null;
    // UI parity (owner, 18 Dec 2026): Purchasing › Purchase orders is the prototype's table of every order; Open shows
    // the order, its steps and its actions in a centred pop-up.
    poTable?: boolean;
    // UI parity (owner, 19 Dec 2026): On the way as the prototype's table; a transfer opens in a pop-up.
    transferTable?: boolean;
}>();
const shows = (part: 'receive' | 'transfers') =>
    props.section === undefined || props.section === part;
const deliveryReferences = reactive<Record<string, string>>({});
// STK-62b: required delivery-order photos per order; never remembered between visits.
const receiptPhotos = reactive<Record<string, File[]>>({});
// Page 5 (owner, 22 Dec 2026): the prototype's receive boxes (10px corners, grey edge).
const receiveBox =
    'h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-[34px] dark:border-white/25';
const receiptLineReady = (lineId: string) => {
    const entry = receipt[lineId];

    return (
        !!entry &&
        entry.batchNumber.trim() !== '' &&
        entry.expiryDate !== '' &&
        Number(entry.quantity) > 0
    );
};
// Units still to come after this receipt; only a hint, the server keeps the order open for the rest.
const receiptLineShortBy = (
    lineId: string,
    outstanding: string | undefined,
) => {
    const typed = Number(receipt[lineId]?.quantity ?? '');

    if (!receiptLineReady(lineId) || outstanding === undefined) {
        return 0;
    }

    const left = Number(outstanding) - typed;

    return left > 0 ? left : 0;
};
const busy = ref(false);
const operationError = ref<string | null>(null);
const operationErrorContext = ref('Inventory operation');
const rmToSen = (value: string): number | null => {
    if (value === '') {
        return null;
    }

    const match = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(value);

    if (!match) {
        return null;
    }

    return Number(
        BigInt(match[1]) * 100n + BigInt((match[2] ?? '').padEnd(2, '0')),
    );
};
type PendingConfirmation = {
    title: string;
    description: string;
    hero: ConfirmHeroFacts;
    confirmLabel: string;
    destructive?: boolean;
    action: () => void;
};
const pendingConfirmation = shallowRef<PendingConfirmation | null>(null);
const requestConfirmation = (confirmation: PendingConfirmation) => {
    if (!busy.value) {
        pendingConfirmation.value = confirmation;
    }
};
const confirmPendingAction = () => {
    const action = pendingConfirmation.value?.action;
    pendingConfirmation.value = null;
    action?.();
};
const supplier = reactive({ code: '', name: '' });
const blankLine = () => ({
    key: crypto.randomUUID(),
    sku: '',
    quantity: '',
    estimatedUnitCostRm: '',
});
const purchaseOrder = reactive({
    supplier: '',
    destination: '',
    lines: [blankLine()],
});
const receipt = reactive<
    Record<
        string,
        {
            batchNumber: string;
            expiryDate: string;
            quantity: string;
            costTotalRm: string;
            deliveryNoteQuantity: string;
        }
    >
>({});
const receiptRememberContext = () =>
    inventoryReceiptRememberContext(props.receiptMemoryContext);
const receiptRememberKey = 'InventoryOperations:goods-receipts:v2';
const rememberedReceiptVault = useRemember<InventoryReceiptRememberedVault>(
    emptyInventoryReceiptRememberedVault(),
    receiptRememberKey,
) as Ref<InventoryReceiptRememberedVault>;
const restoredReceiptOrders = new Set<string>();
let activeReceiptContext: string | null = null;
const currentRememberedReceiptVault = () => {
    const context = receiptRememberContext();

    return context
        ? restoreInventoryReceiptRememberedVault(
              router.restore(receiptRememberKey) ??
                  rememberedReceiptVault.value,
              context,
          )
        : emptyInventoryReceiptRememberedVault();
};
const persistRememberedReceipts = (state: InventoryReceiptRememberedState) => {
    const vault = storeInventoryReceiptRememberedState(
        currentRememberedReceiptVault(),
        state,
    );

    rememberedReceiptVault.value = vault;
    router.remember(vault, receiptRememberKey);
};
const receivableReceiptLines = (): Record<string, string[]> =>
    Object.fromEntries(
        props.operations.purchaseOrders
            .filter((row) =>
                ['approved', 'partially_received'].includes(row.status),
            )
            .map((row) => [
                row.publicId,
                row.lines.map((line) => line.publicId),
            ]),
    );
const currentRememberedReceipts = (
    context: string,
    allowedLines = receivableReceiptLines(),
) =>
    restoreInventoryReceiptRememberedState(
        currentRememberedReceiptVault().contexts[context],
        context,
        allowedLines,
    );
const purchaseOrderEdits = reactive<
    Record<
        string,
        {
            supplier: string;
            destination: string;
            quantities: Record<string, string>;
            costs: Record<string, string>;
        }
    >
>({});
// STK-48: a saved estimate in RM for the draft edit form (cost-view holders only receive one).
const senToRm = (sen: number | null | undefined): string =>
    sen === null || sen === undefined
        ? ''
        : `${Math.trunc(sen / 100)}.${String(sen % 100).padStart(2, '0')}`;
const stockRequest = reactive({
    source: '',
    destination: '',
    lines: [blankLine()],
    // STK-39: one key per request, so a double press or a retry returns the request already made.
    key: crypto.randomUUID(),
});
// STK-60: a request to the store on another day than its request day warns only; Submit still sends it.
const storeOffDayWarning = computed(() =>
    props.storeDay &&
    !props.storeDay.isRequestDay &&
    props.storeDay.storeLocationPublicIds.includes(stockRequest.source)
        ? `The store's request day is ${props.storeDay.dayName}. You can still send this; the store may pack it with next ${props.storeDay.dayName}'s requests.`
        : null,
);

const dispatchBatch = reactive<Record<string, string>>({});
const reorder = reactive({
    location: '',
    sku: '',
    level: '',
    max: '',
    // STK-30b: the saved level's version (null for a new level) and one key per save attempt.
    lockVersion: null as number | null,
    key: crypto.randomUUID(),
    loading: false,
    loadFailed: false,
});
type CurrentReorderLevel = {
    reorderLevel: string;
    maxLevel: string | null;
    lockVersion: number;
} | null;
let reorderLookup = 0;
const loadReorderLevel = async () => {
    const lookup = ++reorderLookup;
    reorderErrors.max_level = undefined;
    reorder.lockVersion = null;
    reorder.key = crypto.randomUUID();
    // Never carry the previous pair's numbers over to a new pair; a failed lookup keeps Save off until one succeeds.
    reorder.level = '';
    reorder.max = '';
    reorder.loadFailed = false;

    if (!reorder.location || !reorder.sku) {
        return;
    }

    reorder.loading = true;

    try {
        const query = new URLSearchParams({
            expected_branch_id: String(props.operations.expectedBranchId),
            location_public_id: reorder.location,
            sku_public_id: reorder.sku,
        });
        const { level } = await requestJson<{ level: CurrentReorderLevel }>(
            `/inventory/reorder-levels/current?${query.toString()}`,
        );

        if (lookup !== reorderLookup) {
            return;
        }

        reorder.level = level?.reorderLevel ?? '';
        reorder.max = level?.maxLevel ?? '';
        reorder.lockVersion = level?.lockVersion ?? null;
    } catch {
        if (lookup === reorderLookup) {
            reorder.loadFailed = true;
            operationErrorContext.value = 'Reorder level action';
            operationError.value =
                'The saved reorder level could not be loaded. Choose the location and SKU again.';
        }
    } finally {
        if (lookup === reorderLookup) {
            reorder.loading = false;
        }
    }
};
watch(() => [reorder.location, reorder.sku], loadReorderLevel);
// STK-30: Daniel asked for the maximum's message under its own box as well as in the panel's banner.
const reorderErrors = reactive<{ max_level?: string }>({});
type PurchaseAction =
    'submit' | 'approve' | 'receive' | 'close' | 'short_close' | 'cancel';
const canPurchase = (row: DocumentRow, action: PurchaseAction) =>
    purchaseOrderActionAllowed(
        row.status,
        action,
        props.operations.permissions,
    ) && !needsAnotherApprover(row, action);
// STK-19: whoever raised or submitted an order never approves it, or cancels it once approved.
const needsAnotherApprover = (row: DocumentRow, action: PurchaseAction) =>
    (row.raisedByYou === true &&
        (action === 'approve' ||
            (action === 'cancel' && row.status === 'approved'))) ||
    shortCloseNeedsAnother(row, action);
// STK-21: nor closes the rest of it short.
const shortCloseNeedsAnother = (row: DocumentRow, action: PurchaseAction) =>
    row.raisedByYou === true && action === 'short_close';
const shortCloseReasons = [
    { value: 'supplier_cannot_supply', label: 'Supplier cannot supply' },
    { value: 'discontinued', label: 'Item discontinued' },
    { value: 'ordered_elsewhere', label: 'Ordered elsewhere' },
    { value: 'other', label: 'Other' },
] as const;
const shortCloseReasonLabel = (value?: string | null) =>
    shortCloseReasons.find((reason) => reason.value === value)?.label ??
    'Other';
const shortClose = reactive<{
    row: DocumentRow | null;
    reason: string;
    note: string;
}>({ row: null, reason: '', note: '' });
const shortCloseReasonError = ref('');
const shortCloseNoteError = ref('');
const openShortClose = (row: DocumentRow) => {
    if (!busy.value) {
        operationError.value = null;
        shortCloseReasonError.value = '';
        shortCloseNoteError.value = '';
        Object.assign(shortClose, { row, reason: '', note: '' });
    }
};
const submitShortClose = () => {
    const row = shortClose.row;

    if (!row) {
        return;
    }

    // Pressing Close the rest with something missing says so under that field and moves focus to it.
    shortCloseReasonError.value = shortClose.reason
        ? ''
        : 'Choose why the rest of this order will not come.';
    shortCloseNoteError.value =
        shortClose.reason === 'other' && shortClose.note.trim() === ''
            ? 'Add a note to explain why.'
            : '';

    if (shortCloseReasonError.value || shortCloseNoteError.value) {
        void nextTick(() =>
            document
                .getElementById(
                    shortCloseReasonError.value
                        ? 'short-close-reason'
                        : 'short-close-note',
                )
                ?.focus(),
        );

        return;
    }

    send(
        'post',
        `/inventory/purchase-orders/${row.publicId}/short-close`,
        {
            ...version(row),
            reason: shortClose.reason,
            note: shortClose.note.trim(),
        },
        () => (shortClose.row = null),
    );
};
// Send back (owner, 18 Dec 2026): an approver returns a submitted order to draft with a reason.
const sendBack = reactive<{ row: DocumentRow | null; reason: string }>({
    row: null,
    reason: '',
});
const sendBackError = ref('');
const openSendBack = (row: DocumentRow) => {
    if (!busy.value) {
        operationError.value = null;
        sendBackError.value = '';
        Object.assign(sendBack, { row, reason: '' });
    }
};
const submitSendBack = () => {
    const row = sendBack.row;

    if (!row) {
        return;
    }

    sendBackError.value =
        sendBack.reason.trim() === '' ? 'Say what needs fixing.' : '';

    if (sendBackError.value) {
        void nextTick(() =>
            document.getElementById('send-back-reason')?.focus(),
        );

        return;
    }

    send(
        'post',
        `/inventory/purchase-orders/${row.publicId}/send-back`,
        { ...version(row), reason: sendBack.reason.trim() },
        () => (sendBack.row = null),
    );
};
/** "Ordered 100 unit · Received 60 unit · Outstanding 40 unit" (STK-21). */
const lineProgress = (row: DocumentRow, line: DocumentRow['lines'][number]) => {
    const parts = [
        `Ordered ${lineQuantity(line.orderedQuantity, line.stockUnit)}`,
        `Received ${lineQuantity(line.receivedQuantity, line.stockUnit)}`,
    ];

    if (row.closeKind === 'short') {
        parts.push(
            `Not delivered ${lineQuantity(line.notDeliveredQuantity, line.stockUnit)}`,
        );
    } else if (['approved', 'partially_received'].includes(row.status)) {
        parts.push(
            `Outstanding ${lineQuantity(line.outstandingQuantity, line.stockUnit)}`,
        );
    }

    return parts.join(' · ');
};
// Sentence case on the purchase order chip; a short close reads "Closed short".
// Page 5 (owner, 22 Dec 2026): the prototype's chip colours for a PO's status.
const purchaseOrderChip = (row: DocumentRow) =>
    ({
        submitted:
            'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300',
        approved:
            'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-sky-500/15 dark:text-sky-300',
        partially_received:
            'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-sky-500/15 dark:text-sky-300',
        fully_received:
            'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300',
        cancelled:
            'bg-[rgba(199,20,31,0.1)] text-[#c7141f] dark:bg-red-500/15 dark:text-red-300',
    })[row.status] ??
    'bg-black/[0.06] text-[#3a3a3c] dark:bg-white/10 dark:text-muted-foreground';
// "16 Dec", as the prototype writes it; another year keeps its year.
const shortDate = (value?: string | null) =>
    value
        ? value.replace(new RegExp(` ${new Date().getFullYear()}$`), '')
        : '—';
const canPrintPurchaseOrder = () =>
    props.operations.permissions.createPurchaseOrders === true ||
    props.operations.permissions.approvePurchaseOrders === true;
const purchaseOrderStatusLabel = (row: DocumentRow) =>
    row.closeKind === 'short'
        ? 'Closed short'
        : ({
              draft: 'Draft',
              // Run test (owner, 21 Dec 2026): the prototype's words on the chip.
              submitted: 'Waiting for approval',
              approved: 'Ordered, not received',
              partially_received: 'Part received',
              fully_received: 'Received',
              closed: 'Closed',
              cancelled: 'Cancelled',
          }[row.status] ?? undefined);
// Menu 2 (owner, 15 Dec 2026): how much is usable at the source, beside each request line's quantity. The server says
// whether this person may see that place's stock (Live stock rule); a hidden or failed read shows nothing.
type SourceStock = {
    visible: boolean;
    quantity: string | null;
    unit: string | null;
    place: string | null;
};
const sourceStock = reactive<Record<string, SourceStock | 'loading'>>({});
const sourceStockKey = (sku: string) => `${stockRequest.source}|${sku}`;
watch(
    () =>
        stockRequest.lines
            .filter((line) => line.sku !== '' && stockRequest.source !== '')
            .map((line) => sourceStockKey(String(line.sku))),
    (keys) => {
        for (const key of keys) {
            if (sourceStock[key]) {
                continue;
            }

            const [location, sku] = key.split('|');
            sourceStock[key] = 'loading';
            requestJson<SourceStock>(
                `/inventory/transfers/source-stock?location=${encodeURIComponent(location)}&sku=${encodeURIComponent(sku)}`,
            )
                .then((result) => (sourceStock[key] = result))
                .catch(() => delete sourceStock[key]);
        }
    },
);
const sourceStockText = (sku: string): string | null => {
    const read = sku === '' ? undefined : sourceStock[sourceStockKey(sku)];

    return read && read !== 'loading' && read.visible
        ? `${trimQuantity(read.quantity ?? '0')} ${read.unit ?? ''} usable at ${read.place}`
        : null;
};
/** "40 unit" for a quantity in the line's stock unit, without trailing zeros. */
const lineQuantity = (value: string | null | undefined, unit?: string) =>
    `${trimQuantity(value ?? '0')}${unit ? ` ${unit}` : ''}`;
// Clean Look stage 3: the list picks the order or transfer shown beside it. Every row stays mounted (v-show), so
// typed receipt and dispatch fields survive switching between rows.
// Owner pick B, 9 Dec 2026 (page 44): Receive and order splits into pill tabs, so the next job is the first thing seen.
type ReceiveTab =
    'to_receive' | 'waiting' | 'received' | 'problems' | 'reorder';
const receiveGroups: Record<string, ReceiveTab> = {
    approved: 'to_receive',
    partially_received: 'to_receive',
    draft: 'waiting',
    submitted: 'waiting',
};
const receiveGroup = (row: DocumentRow): ReceiveTab =>
    receiveGroups[row.status] ?? 'received';
const ordersIn = (tab: ReceiveTab) =>
    props.operations.purchaseOrders.filter((row) => receiveGroup(row) === tab);
const receiveTab = ref<ReceiveTab>(
    ordersIn('to_receive').length === 0 &&
        ordersIn('waiting').length > 0 &&
        (props.receiveTabsShown?.includes('waiting') ?? true)
        ? 'waiting'
        : 'to_receive',
);
const receiveTabs = computed(() => [
    {
        value: 'to_receive',
        label: 'To receive',
        count: ordersIn('to_receive').length,
    },
    ...(ordersIn('waiting').length > 0
        ? [
              {
                  value: 'waiting',
                  label: 'Waiting for approval',
                  count: ordersIn('waiting').length,
              },
          ]
        : []),
    {
        value: 'received',
        label: 'Received',
        count: ordersIn('received').length,
    },
    { value: 'problems', label: 'Delivery problems' },
    {
        value: 'reorder',
        label: 'Reorder levels',
        count: props.operations.lowStock.length,
    },
]);
const shownReceiveTabs = computed(() =>
    props.receiveTabsShown
        ? receiveTabs.value.filter((tab) =>
              props.receiveTabsShown?.includes(tab.value),
          )
        : receiveTabs.value,
);
const listedPurchaseOrders = computed(() =>
    props.poTable
        ? props.operations.purchaseOrders
        : ordersIn(receiveTab.value),
);
const showsOrders = computed(
    () =>
        props.poTable ||
        ['to_receive', 'waiting', 'received'].includes(receiveTab.value),
);
// The prototype table's pop-up: open while an order is picked.
const poOpen = ref(false);
const transferOpen = ref(false);
const openTransferRow = (publicId: string) => {
    pickedStockRequestId.value = publicId;
    transferOpen.value = true;
};
const openPurchaseOrderRow = (publicId: string) => {
    pickedPurchaseOrderId.value = publicId;
    receiveOnly.value = false;
    poOpen.value = true;
};
// Page 5 (owner, 22 Dec 2026): Receive opens the prototype's narrow "Receive PO" pop-up, only the receipt forms.
const receiveOnly = ref(false);
// Page 5, owner pick B (22 Dec 2026): the DO quantity and total paid stay hidden until asked for, or once typed.
const receiptExtrasOpen = reactive<Record<string, boolean>>({});
const receiptExtrasShown = (lineId: string) =>
    receiptExtrasOpen[lineId] ??
    ((receipt[lineId]?.deliveryNoteQuantity ?? '') !== '' ||
        (receipt[lineId]?.costTotalRm ?? '') !== '');
// Page 5, owner pick C (22 Dec 2026): a delivery problem is written on its own row of the receive table ("Problem?"),
// not in a second form. A problem with an exception (sent back, held, short) is sent for another person's approval
// (receiving-reviews); extra good batches alone post straight away. Both use the verified receiving payload.
type ProblemLot = {
    quantity: string;
    outcome: 'rejected' | 'quarantined' | 'accepted';
    reason: string | null;
    batch_number: string;
    expiry_date: string;
};
const problemReasons = [
    'damaged',
    'wrong_item',
    'short_expiry',
    'documentation_missing',
    'other_approved',
];
const problemOutcomes = [
    { value: 'rejected', label: 'Send back' },
    { value: 'quarantined', label: 'Hold (not to use)' },
    { value: 'accepted', label: 'Good, another batch' },
];
const receiptProblems = reactive<
    Record<string, { open: boolean; short: boolean; lots: ProblemLot[] }>
>({});
const problemFor = (lineId: string) =>
    (receiptProblems[lineId] ??= { open: false, short: false, lots: [] });
const problemLot = (): ProblemLot => ({
    quantity: '',
    outcome: 'rejected',
    reason: 'damaged',
    batch_number: '',
    expiry_date: '',
});
const toggleProblem = (lineId: string) => {
    const problem = problemFor(lineId);
    problem.open = !problem.open;

    if (problem.open && !problem.lots.length) {
        problem.lots.push(problemLot());
    }
};
const problemLots = (lineId: string) =>
    receiptProblems[lineId]?.open
        ? receiptProblems[lineId].lots.filter(
              (entry) => Number(entry.quantity) > 0,
          )
        : [];
const lineHasProblem = (lineId: string) =>
    !!receiptProblems[lineId]?.open &&
    (receiptProblems[lineId].short || problemLots(lineId).length > 0);
const lineNeedsApproval = (lineId: string) =>
    !!receiptProblems[lineId]?.open &&
    (receiptProblems[lineId].short ||
        problemLots(lineId).some((entry) => entry.outcome !== 'accepted'));
const rowHasProblem = (row: DocumentRow) =>
    row.lines.some((line) => lineHasProblem(line.publicId));
const rowNeedsApproval = (row: DocumentRow) =>
    row.lines.some((line) => lineNeedsApproval(line.publicId));
/** Exact RM to sen without floating point; null for blank or not a valid amount (the server then refuses nothing). */
const exactSen = (text: string) => {
    const match = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(text);

    return match
        ? Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'))
        : null;
};
const problemKeys = reactive<Record<string, string>>({});
const problemPayloadLines = (row: DocumentRow) =>
    row.lines.flatMap((line) => {
        const entry = receipt[line.publicId];
        const counted = Number(entry?.quantity ?? '');
        const problem = receiptProblems[line.publicId];
        const extra = problemLots(line.publicId);

        if (!(counted > 0) && !lineHasProblem(line.publicId)) {
            return [];
        }

        const extraTotal = extra.reduce(
            (sum, lot) => sum + Number(lot.quantity),
            0,
        );
        const main = (counted || 0) - extraTotal;
        const mainCost = String(entry?.costTotalRm ?? '').trim();
        const lots = [
            ...(main > 0
                ? [
                      {
                          batch_number: entry?.batchNumber ?? '',
                          expiry_date: entry?.expiryDate ?? '',
                          quantity: trimQuantity(main.toFixed(3)),
                          outcome: 'accepted',
                          reason: null,
                          cost_total_sen: exactSen(mainCost),
                          unit: line.stockUnit ?? null,
                      },
                  ]
                : []),
            ...extra.map((lot) => ({
                batch_number:
                    lot.batch_number.trim() || (entry?.batchNumber ?? ''),
                expiry_date: lot.expiry_date || (entry?.expiryDate ?? ''),
                quantity: lot.quantity,
                outcome: lot.outcome,
                reason: lot.outcome === 'accepted' ? null : lot.reason,
                cost_total_sen: null,
                unit: line.stockUnit ?? null,
            })),
        ];

        return [
            {
                line_public_id: line.publicId,
                physical_quantity: entry?.quantity ?? '',
                delivery_note_quantity:
                    String(entry?.deliveryNoteQuantity ?? '').trim() || null,
                short_delivery: !!problem?.open && problem.short,
                lots,
            },
        ];
    });
const saveReceipt = (row: DocumentRow) => {
    if (!rowHasProblem(row)) {
        confirmPurchaseOrderReceipt(row);

        return;
    }

    const overCounted = row.lines.find(
        (line) =>
            problemLots(line.publicId).reduce(
                (sum, lot) => sum + Number(lot.quantity),
                0,
            ) > Number(receipt[line.publicId]?.quantity || 0),
    );

    if (overCounted) {
        operationErrorContext.value = 'Goods receipt';
        operationError.value = `${overCounted.item ?? overCounted.sku}: the problem quantities are more than the count.`;

        return;
    }

    const badCost = row.lines.find((line) => {
        const typed = String(receipt[line.publicId]?.costTotalRm ?? '').trim();

        return typed !== '' && exactSen(typed) === null;
    });

    if (badCost) {
        operationErrorContext.value = 'Goods receipt';
        operationError.value = `${badCost.item ?? badCost.sku}: enter the total paid as RM with up to 2 decimal places, for example 12.34.`;

        return;
    }

    const review = rowNeedsApproval(row);
    const key = (problemKeys[row.publicId] ??= crypto.randomUUID());
    send(
        'post',
        `/inventory/purchase-orders/${row.publicId}/${review ? 'receiving-reviews' : 'receipts'}`,
        {
            ...version(row),
            delivery_reference: deliveryReferences[row.publicId] ?? '',
            receipt_session_nonce: props.receiptMemoryContext.sessionNonce,
            ...(review
                ? { retry_key: key }
                : {
                      idempotency_key: key,
                      photos: receiptPhotos[row.publicId] ?? [],
                  }),
            lines: problemPayloadLines(row),
        } as RequestPayload,
        () => {
            delete problemKeys[row.publicId];
            row.lines.forEach((line) => delete receiptProblems[line.publicId]);
            poOpen.value = false;
        },
    );
};
// STK-9: a scan only finds and highlights the order line; it never fills or saves anything.
const receiveScanOpen = ref(false);
const scannedReceiptLine = ref<string | null>(null);
const scannedOnOrder = (row: DocumentRow) => (sku: ScannedSku) =>
    row.lines.some((line) => line.skuPublicId === sku.public_id)
        ? null
        : `SKU ${sku.sku_code} · ${sku.item_name} is not on this order. Nothing was changed.`;
const highlightScanned = (row: DocumentRow, sku: ScannedSku) => {
    scannedReceiptLine.value =
        row.lines.find((line) => line.skuPublicId === sku.public_id)
            ?.publicId ?? null;
};
const showPoDetail = computed(() => !(props.poTable && receiveOnly.value));
const openReceive = (publicId: string) => {
    openPurchaseOrderRow(publicId);
    receiveOnly.value = true;
    scrollToId(`quick-receipt-${publicId}`);
};
// Page 5 (owner, 22 Dec 2026): the Delivery problems card opens a PO's receive pop-up; each row has "Problem?".
watch(
    () => props.problemRequest,
    (request) => {
        if (request) {
            openReceive(request.publicId);
        }
    },
);
const poItems = (row: DocumentRow) =>
    row.lines
        .slice(0, 2)
        // Run test (owner, 21 Dec 2026): the prototype says the quantity too, "Salbutamol Syrup 60mL × 24 bottles".
        .map(
            (line) =>
                `${line.item ?? line.sku}${line.orderedQuantity ? ` × ${lineQuantity(line.orderedQuantity, line.stockUnit)}` : ''}`,
        )
        .join(', ') +
    (row.lines.length > 2 ? ` +${row.lines.length - 2} more` : '');
// The order's journey: each step is done once the status has passed it; the first step not done is the current one.
const journeySteps = [
    { label: 'Ordered', doneFrom: ['submitted'] },
    { label: 'Approved', doneFrom: ['approved'] },
    { label: 'Delivered', doneFrom: ['partially_received'] },
    { label: 'In stock', doneFrom: ['fully_received', 'closed'] },
];
const journeyOrder = [
    'draft',
    'submitted',
    'approved',
    'partially_received',
    'fully_received',
    'closed',
];
const purchaseOrderJourney = (row: DocumentRow) => {
    const at = journeyOrder.indexOf(row.status);
    const steps = journeySteps.map((step) => ({
        label: step.label,
        done:
            at >=
            Math.min(...step.doneFrom.map((s) => journeyOrder.indexOf(s))),
    }));
    const current = steps.findIndex((step) => !step.done);

    return steps.map((step, index) => ({
        ...step,
        current: index === current,
    }));
};
const pickedPurchaseOrderId = ref<string | null>(null);
const selectedPurchaseOrderId = computed(
    () =>
        listedPurchaseOrders.value.find(
            (row) => row.publicId === pickedPurchaseOrderId.value,
        )?.publicId ??
        listedPurchaseOrders.value[0]?.publicId ??
        null,
);
const pickedStockRequestId = ref<string | null>(null);
const selectedStockRequestId = computed(
    () =>
        props.operations.stockRequests.find(
            (row) => row.publicId === pickedStockRequestId.value,
        )?.publicId ??
        props.operations.stockRequests[0]?.publicId ??
        null,
);
// CL3: the preview marks a sheet that is not yet an order, with the same words as the PO print.
const orderStatuses = [
    'approved',
    'partially_received',
    'fully_received',
    'closed',
];
const isOrderStatus = (status: string) => orderStatuses.includes(status);
const previewBanner = (status: string) =>
    ({
        draft: 'NOT APPROVED, NOT AN ORDER',
        submitted: 'WAITING FOR APPROVAL, NOT AN ORDER',
        cancelled: 'CANCELLED, NOT AN ORDER',
    })[status] ?? 'NOT APPROVED, NOT AN ORDER';
const purchaseOrderSteps = [
    { key: 'prepared', label: 'Prepared by' },
    { key: 'submitted', label: 'Submitted by' },
    { key: 'approved', label: 'Approved by' },
];
// Layout only: browser-side tabs, tiles and a "Request stock" toggle; the server decides every action.
type TransferTab = 'all' | 'into' | 'from';
const transferTab = ref<TransferTab>('all');
const requestFormOpen = ref(false);

const scrollToId = (id: string) =>
    void nextTick(() => document.getElementById(id)?.scrollIntoView());

// STK-60: "Start a store request" (the reminder) opens the request form, with the store chosen when there is exactly one.
// Live stock's Move (STK-66b) opens the form with that medicine on the first empty line.
const pickedSkus = ref<Array<{ value: string; label: string }>>([]);
const openStoreRequest = (sku?: { value: string; label: string }) => {
    if (!props.operations.permissions.createRequests) {
        return;
    }

    requestFormOpen.value = true;

    if (sku) {
        if (!skuOptions.value.some((option) => option.value === sku.value)) {
            pickedSkus.value = [...pickedSkus.value, sku];
        }

        const line =
            stockRequest.lines.find((row) => row.sku === '') ??
            stockRequest.lines[stockRequest.lines.push(blankLine()) - 1];
        line.sku = sku.value;
    }

    if (
        props.storeDay?.storeLocationPublicIds.length === 1 &&
        !stockRequest.source
    ) {
        stockRequest.source = props.storeDay.storeLocationPublicIds[0];
    }

    scrollToId('store-request');
};

// Menu 3 (15 Dec 2026): Reorder suggestions hands over ticked lines. A transfer request brings them into the location
// that needs them; a purchase order delivers them there. The person still checks, picks the rest and sends.
const prefillLines = (prefill: InventoryPrefill) => {
    const known = new Set(skuOptions.value.map((option) => option.value));
    pickedSkus.value = [
        ...pickedSkus.value,
        ...prefill.lines
            .filter((line) => !known.has(line.skuPublicId))
            .map((line) => ({ value: line.skuPublicId, label: line.label })),
    ];

    return prefill.lines.map((line) => ({
        ...blankLine(),
        sku: line.skuPublicId,
        quantity: line.quantity,
    }));
};
const openTransferRequest = (prefill: InventoryPrefill) => {
    if (!props.operations.permissions.createRequests) {
        return;
    }

    stockRequest.lines.splice(
        0,
        stockRequest.lines.length,
        ...prefillLines(prefill),
    );
    stockRequest.destination = prefill.location.publicId;
    openStoreRequest();
};
// STK-61: "Ask for the rest" opens a new request from the same store, pre-filled with what was not sent.
const askForRest = (row: DocumentRow, lines: InventoryPrefill['lines']) => {
    if (!row.destinationPublicId) {
        return;
    }

    openTransferRequest({
        location: {
            publicId: row.destinationPublicId,
            name: row.destination ?? '',
        },
        lines,
    });
    stockRequest.source = row.sourceLocationPublicId ?? stockRequest.source;
};
const openPurchaseOrder = (prefill: InventoryPrefill) => {
    if (!props.operations.permissions.createPurchaseOrders) {
        return;
    }

    purchaseOrder.lines.splice(
        0,
        purchaseOrder.lines.length,
        ...prefillLines(prefill),
    );
    purchaseOrder.destination = prefill.location.publicId;
    poDialogOpen.value = true;
};

defineExpose({ openStoreRequest });

onMounted(() => {
    // Run test fix (21 Dec 2026): ?po=<number> (from the Receiving log or a new draft) opens that order.
    const wanted =
        props.poTable && typeof window !== 'undefined'
            ? new URLSearchParams(window.location.search).get('po')
            : null;
    const found = wanted
        ? props.operations.purchaseOrders.find(
              (row) => row.number === wanted || row.publicId === wanted,
          )
        : undefined;

    if (found) {
        openPurchaseOrderRow(found.publicId);
    }

    if (props.prefill && props.returnTo === 'purchase-orders') {
        openPurchaseOrder(props.prefill);
    } else if (props.prefill && props.returnTo === 'transfers') {
        openTransferRequest(props.prefill);
    }
});

// From My day the reminder links to #store-request; an "Open" link on the Central store page picks that stock request.
if (typeof window !== 'undefined') {
    const hash = window.location.hash;

    if (hash === '#store-request') {
        openStoreRequest();
    } else if (hash.startsWith('#stock-request-')) {
        pickedStockRequestId.value = hash.slice('#stock-request-'.length);
        // Page 10: on the On the way table, an Open from Requests from branches opens the transfer pop-up.
        transferOpen.value = props.transferTable === true;
        scrollToId(hash.slice(1));
    }
}

// Inventory page 15 (owner, 24 Dec 2026): branch staff (no Central store page) see the prototype's Incoming page, with
// "Incoming" (transfers sent to this branch) and "My requests" (this branch's store requests, Withdraw on one's own).
const staffIncoming = computed(
    () => props.transferTable === true && props.canViewCentralStore !== true,
);
// Owner pick C, 24 Dec 2026: branch staff ask the Central store from a list of what runs low here, ticked with a
// suggested quantity, plus any other product. The server checks every line.
const storeAskMode = computed(
    () =>
        staffIncoming.value &&
        (props.storeDay?.storeLocationPublicIds.length ?? 0) > 0,
);
const ownLocations = computed(() =>
    props.operations.locations.filter(
        (item) =>
            item.branchId === props.operations.expectedBranchId &&
            item.type !== 'dispensary_returns',
    ),
);
const storeAsk = reactive({
    to: '',
    ticked: {} as Record<string, boolean>,
    qty: {} as Record<string, string>,
    extra: [] as Array<{ key: string; sku: string; quantity: string }>,
    add: '',
    key: crypto.randomUUID(),
});
const lowHere = computed(() =>
    (props.storeDay?.lowStock ?? []).filter(
        (row) => row.locationPublicId === storeAsk.to,
    ),
);
const storeAskDayNote = computed(() =>
    props.storeDay && !props.storeDay.isRequestDay
        ? `Request day is ${props.storeDay.dayName}. You can still send this; HQ may pack it with ${props.storeDay.dayName}'s requests.`
        : null,
);
const trimQty = (value: string) => value.replace(/\.?0+$/, '');
watch(
    [requestFormOpen, ownLocations],
    () => {
        if (
            !storeAsk.to ||
            !ownLocations.value.some((l) => l.publicId === storeAsk.to)
        ) {
            storeAsk.to =
                props.storeDay?.lowStock?.[0]?.locationPublicId ??
                ownLocations.value.find((l) => l.type === 'dispensary')
                    ?.publicId ??
                ownLocations.value[0]?.publicId ??
                '';
        }
    },
    { immediate: true },
);
watch(
    lowHere,
    (rows) => {
        for (const row of rows) {
            if (storeAsk.ticked[row.skuPublicId] === undefined) {
                storeAsk.ticked[row.skuPublicId] = true;
                storeAsk.qty[row.skuPublicId] = trimQty(row.suggested);
            }
        }
    },
    { immediate: true },
);
watch(
    () => storeAsk.add,
    (sku) => {
        if (sku) {
            storeAsk.extra.push({
                key: crypto.randomUUID(),
                sku,
                quantity: '',
            });
            storeAsk.add = '';
        }
    },
);
const storeAskLines = computed(() => [
    ...lowHere.value
        .filter((row) => storeAsk.ticked[row.skuPublicId])
        .map((row) => ({
            sku_public_id: row.skuPublicId,
            quantity: storeAsk.qty[row.skuPublicId] ?? '',
        })),
    ...storeAsk.extra
        .filter((line) => line.sku)
        .map((line) => ({ sku_public_id: line.sku, quantity: line.quantity })),
]);
const skuLabel = (sku: string) =>
    skuOptions.value.find((option) => option.value === sku)?.label ?? sku;
const sendStoreAsk = () =>
    send(
        'post',
        '/inventory/stock-requests',
        {
            expected_branch_id: props.operations.expectedBranchId,
            source_location_public_id:
                props.storeDay?.storeLocationPublicIds[0] ?? '',
            destination_location_public_id: storeAsk.to,
            lines: storeAskLines.value,
            retry_key: storeAsk.key,
        },
        () => {
            requestFormOpen.value = false;
            storeAsk.key = crypto.randomUUID();
            storeAsk.ticked = {};
            storeAsk.qty = {};
            storeAsk.extra.splice(0);
        },
    );
const incomingView = ref<'incoming' | 'mine'>(
    typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).get('view') === 'mine'
        ? 'mine'
        : 'incoming',
);
const myRequests = computed(() =>
    props.operations.stockRequests.filter(
        (row) =>
            row.atRequesting === true &&
            ['requested', 'approved', 'rejected', 'withdrawn'].includes(
                row.status,
            ),
    ),
);
const withdrawRequest = (row: DocumentRow) =>
    send('post', `/inventory/stock-requests/${row.publicId}/withdraw`, {
        ...version(row),
    });
const transferRows = computed(() =>
    props.operations.stockRequests.filter((row) =>
        // Page 10 (owner, 23 Dec 2026, "betulkan"): On the way lists only transfers already sent, like the prototype.
        props.transferTable
            ? ['dispatched', 'received'].includes(row.status) &&
              (!staffIncoming.value || row.atDestination === true)
            : transferTab.value === 'into'
              ? row.atDestination === true
              : transferTab.value === 'from'
                ? row.atSource === true
                : true,
    ),
);
// Page 10 (owner, 22 Dec 2026): the prototype's plain status chips on On the way.
const transferChip = (row: DocumentRow): { label: string; tone: string } => {
    const short = (row.differences ?? []).filter(
        (d) => d.status === 'open',
    ).length;

    if (short > 0) {
        return {
            label: 'Received, short (HQ notified)',
            tone: 'bg-[#fdecec] text-[#c7141f] dark:bg-destructive/15 dark:text-destructive',
        };
    }

    const words: Record<string, [string, string]> = {
        requested: [
            'Waiting',
            'bg-[#fff4dc] text-[#8a5a00] dark:bg-warning/15 dark:text-warning',
        ],
        approved: [
            'Approved',
            'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-primary/15 dark:text-primary',
        ],
        dispatched: [
            'On the way',
            'bg-[#fff4dc] text-[#8a5a00] dark:bg-warning/15 dark:text-warning',
        ],
        received: [
            'Received',
            'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-success/15 dark:text-success',
        ],
        rejected: [
            'Rejected',
            'bg-[#fdecec] text-[#c7141f] dark:bg-destructive/15 dark:text-destructive',
        ],
        withdrawn: [
            'Withdrawn',
            'bg-black/5 text-[#6e6e73] dark:bg-white/10 dark:text-muted-foreground',
        ],
    };
    const [label, tone] = words[row.status] ?? [
        row.status,
        'bg-muted text-muted-foreground',
    ];

    return { label, tone };
};
// On the way (prototype parity): "Item × quantity" per line, as the prototype's Items column.
const transferItems = (row: DocumentRow) =>
    row.lines
        .map(
            (line) =>
                `${line.item ?? line.sku} × ${trimQuantity(line.dispatchedQuantity ?? line.requestedQuantity ?? '0')}`,
        )
        .join(', ');
const transferTabs = computed(() => [
    {
        key: 'all' as TransferTab,
        label: 'All',
        count: props.operations.stockRequests.length,
    },
    {
        key: 'into' as TransferTab,
        label: 'Into this branch',
        count: props.operations.stockRequests.filter(
            (r) => r.atDestination === true,
        ).length,
    },
    {
        key: 'from' as TransferTab,
        label: 'From this branch',
        count: props.operations.stockRequests.filter((r) => r.atSource === true)
            .length,
    },
]);
const transferTiles = computed(() => [
    {
        label: 'To receive',
        count: props.operations.stockRequests.filter(
            (r) => r.status === 'dispatched',
        ).length,
    },
    {
        label: 'Differences open',
        count: props.operations.stockRequests.reduce(
            (n, r) =>
                n +
                (r.differences ?? []).filter((d) => d.status === 'open').length,
            0,
        ),
    },
    {
        label: 'To dispatch',
        count: props.operations.stockRequests.filter(
            (r) => r.status === 'approved',
        ).length,
    },
]);
// CL3: every open difference across the listed transfers, newest transfer first; picking one shows its transfer.
const openTransferDifferences = computed(() =>
    props.operations.stockRequests.flatMap((row) =>
        (row.differences ?? [])
            .filter((difference) => difference.status === 'open')
            .map((difference) => ({
                publicId: difference.publicId,
                request: row.publicId,
                number: row.number,
                kind:
                    transferDifferenceKindLabels[
                        difference.kind as TransferDifferenceKind
                    ] ?? difference.kind,
                sku: difference.sku,
                quantity: difference.quantity,
                unit: difference.unit,
            })),
    ),
);
const transferQuantity = (value: string | null | undefined, unit?: string) =>
    value === null || value === undefined
        ? '—'
        : `${trimQuantity(value)}${unit ? ` ${unit}` : ''}`;
const canRequest = (
    row: DocumentRow,
    action: 'decide' | 'dispatch' | 'receive',
) =>
    stockRequestActionAllowed(
        row.status,
        action,
        props.operations.permissions,
        {
            atRequesting: row.atRequesting,
            atSource: row.atSource,
            atDestination: row.atDestination,
        },
    );

watchEffect(() => {
    const context = receiptRememberContext();

    if (context !== activeReceiptContext) {
        for (const linePublicId of Object.keys(receipt)) {
            delete receipt[linePublicId];
        }

        for (const key of Object.keys(deliveryReferences)) {
            delete deliveryReferences[key];
        }

        for (const key of Object.keys(receiptPhotos)) {
            delete receiptPhotos[key];
        }

        restoredReceiptOrders.clear();
        activeReceiptContext = context;
    }

    if (!context) {
        operationErrorContext.value = 'Goods receipt';
        operationError.value =
            'The secure receipt session is unavailable. Reload and sign in again.';

        return;
    }

    const vault = currentRememberedReceiptVault();
    const stored = vault.contexts[context];
    const restored = restoreInventoryReceiptRememberedState(
        stored,
        context,
        receivableReceiptLines(),
    );

    if (JSON.stringify(restored) !== JSON.stringify(stored)) {
        persistRememberedReceipts(restored);
    }

    const restoredDrafts = inventoryReceiptDrafts(restored);

    for (const row of props.operations.purchaseOrders) {
        purchaseOrderEdits[row.publicId] ??= {
            supplier: row.supplierPublicId ?? '',
            destination: row.destinationPublicId ?? '',
            quantities: Object.fromEntries(
                row.lines.map((line) => [
                    line.publicId,
                    line.orderedQuantity ?? '',
                ]),
            ),
            costs: Object.fromEntries(
                row.lines.map((line) => [
                    line.publicId,
                    senToRm(line.estimatedUnitSen),
                ]),
            ),
        };

        for (const line of row.lines) {
            receipt[line.publicId] ??= {
                batchNumber: '',
                expiryDate: '',
                quantity: '',
                costTotalRm: '',
                deliveryNoteQuantity: '',
            };
        }

        const restoredOrderKey = `${context}:${row.publicId}`;

        if (!restoredReceiptOrders.has(restoredOrderKey)) {
            for (const [linePublicId, values] of Object.entries(
                restoredDrafts[row.publicId] ?? {},
            )) {
                if (receipt[linePublicId]) {
                    Object.assign(receipt[linePublicId], values, {
                        costTotalRm:
                            values.costTotalSen === undefined
                                ? ''
                                : `${Math.floor(values.costTotalSen / 100)}.${String(values.costTotalSen % 100).padStart(2, '0')}`,
                    });
                }
            }

            restoredReceiptOrders.add(restoredOrderKey);
        }
    }
});

const supplierOptions = computed(() =>
    props.operations.suppliers
        .filter((item) => item.isActive)
        .map((item) => ({
            value: item.publicId,
            label: `${item.code} · ${item.name}`,
        })),
);
const locationOptions = computed(() =>
    props.operations.locations.map((item) => ({
        value: item.publicId,
        label: `${item.name} · ${item.type}`,
    })),
);
const skuOptions = computed(() => [
    ...props.operations.skus.map((item) => ({
        value: item.publicId,
        label: `${item.code} · ${item.name}`,
    })),
    ...pickedSkus.value,
]);
const batchOptions = (sku?: string) =>
    props.operations.batches
        .filter((item) => !sku || item.skuPublicId === sku)
        .map((item) => ({
            value: item.publicId,
            label: `${item.batchNumber} · ${formatDate(item.expiryDate)}`,
        }));

type RequestPayload = Parameters<typeof router.post>[1];
const send = (
    method: 'post' | 'patch' | 'put',
    url: string,
    data: RequestPayload,
    done?: () => void,
    failed?: (errors: Record<string, string>) => void,
) => {
    if (busy.value) {
        return;
    }

    operationError.value = null;
    operationErrorContext.value = inventoryOperationErrorContext(url);
    const payload =
        props.returnTo && data && !(data instanceof FormData)
            ? { ...(data as Record<string, unknown>), from: props.returnTo }
            : data;
    router[method](url, payload as RequestPayload, {
        preserveScroll: true,
        errorBag: 'inventoryOperations',
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onError: (errors) => {
            failed?.(errors);
            operationError.value =
                firstInventoryOperationError(errors) ??
                'The Inventory operation could not be completed.';
        },
        onSuccess: () => {
            operationError.value = null;
            done?.();
        },
    });
};
const version = (row: DocumentRow) => ({
    expected_branch_id: props.operations.expectedBranchId,
    lock_version: row.lockVersion,
});
// Owner, 18 Dec 2026: the weekly purchase budget warns before an approval; it never blocks.
const budget = computed(() => props.operations.purchaseBudget ?? null);
const overBudget = (row: DocumentRow) =>
    budget.value !== null &&
    (row.estimate?.totalSen ?? 0) > 0 &&
    budget.value.approvedThisWeekSen + (row.estimate?.totalSen ?? 0) >
        budget.value.weeklySen;
const budgetEditing = ref(false);
const budgetForm = reactive({ weeklyBudgetRm: '', branchTargetDays: '' });
const openBudgetEdit = () => {
    if (budget.value) {
        budgetForm.weeklyBudgetRm = (budget.value.weeklySen / 100).toFixed(2);
        budgetForm.branchTargetDays = String(budget.value.branchTargetDays);
        budgetEditing.value = true;
    }
};
const saveBudget = () =>
    send(
        'patch',
        '/inventory/planning-settings',
        {
            weekly_budget_rm: budgetForm.weeklyBudgetRm.trim(),
            branch_target_days: budgetForm.branchTargetDays.trim(),
            lock_version: budget.value?.lockVersion ?? 0,
        },
        () => (budgetEditing.value = false),
    );
const createSupplier = () =>
    send('post', '/inventory/suppliers', supplier, () =>
        Object.assign(supplier, { code: '', name: '' }),
    );
const setSupplierActive = (publicId: string, isActive: boolean) =>
    send('patch', `/inventory/suppliers/${publicId}/status`, {
        is_active: isActive,
    });
const confirmSupplierStatus = (
    publicId: string,
    name: string,
    isActive: boolean,
) =>
    requestConfirmation({
        title: isActive
            ? 'Activate this supplier?'
            : 'Deactivate this supplier?',
        hero: {
            label: 'Supplier',
            value: name,
            detail: isActive ? 'Now inactive' : 'Now active',
        },
        description: isActive
            ? 'This supplier will become available for new Purchase Orders.'
            : 'Historical orders remain unchanged, but new Purchase Orders cannot use this supplier.',
        confirmLabel: isActive ? 'Activate supplier' : 'Deactivate supplier',
        destructive: !isActive,
        action: () => setSupplierActive(publicId, isActive),
    });
const poDialogOpen = ref(false);
// Esc closes an open picker list first; only a second Esc closes the dialog.
// The picker closes its list before the dialog hears the key, so the list
// state is noted in an earlier capture-phase listener.
let listOpenAtEscape = false;
const noteListOpen = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        listOpenAtEscape = !!document.querySelector(
            '[role="combobox"][aria-expanded="true"]',
        );
    }
};
const keepDialogWhileListOpen = (event: Event) => {
    if (listOpenAtEscape) {
        event.preventDefault();
    }
};
watch(poDialogOpen, (open) => {
    if (open) {
        window.addEventListener('keydown', noteListOpen, true);
    } else {
        window.removeEventListener('keydown', noteListOpen, true);
    }
});
onBeforeUnmount(() =>
    window.removeEventListener('keydown', noteListOpen, true),
);
const createPurchaseOrder = () =>
    send(
        'post',
        '/inventory/purchase-orders',
        {
            expected_branch_id: props.operations.expectedBranchId,
            supplier_public_id: purchaseOrder.supplier,
            destination_location_public_id: purchaseOrder.destination,
            lines: purchaseOrder.lines.map((line) => ({
                sku_public_id: line.sku,
                quantity: line.quantity,
                unit_cost_sen: rmToSen(line.estimatedUnitCostRm),
            })),
        },
        () => {
            poDialogOpen.value = false;
            purchaseOrder.supplier = '';
            purchaseOrder.destination = '';
            purchaseOrder.lines.splice(
                0,
                purchaseOrder.lines.length,
                blankLine(),
            );
        },
    );
const addPurchaseOrderLine = () => purchaseOrder.lines.push(blankLine());
const removePurchaseOrderLine = (index: number) => {
    if (purchaseOrder.lines.length > 1) {
        purchaseOrder.lines.splice(index, 1);
    }
};
const updatePurchaseOrder = (row: DocumentRow) => {
    const edit = purchaseOrderEdits[row.publicId];
    send('patch', `/inventory/purchase-orders/${row.publicId}`, {
        ...version(row),
        supplier_public_id: edit.supplier,
        destination_location_public_id: edit.destination,
        lines: row.lines.map((line) => ({
            sku_public_id: line.skuPublicId,
            quantity: edit.quantities[line.publicId],
            // STK-48: a cost-view holder sends the estimate back, so saving a draft never clears it by accident.
            ...(props.operations.permissions.viewCost
                ? { unit_cost_sen: rmToSen(edit.costs[line.publicId] ?? '') }
                : {}),
        })),
    });
};
const transitionPurchaseOrder = (row: DocumentRow, action: string) =>
    send('post', `/inventory/purchase-orders/${row.publicId}/${action}`, {
        ...version(row),
        ...(action === 'cancel'
            ? { reason: 'Cancelled through Inventory Operations workspace.' }
            : {}),
    });
const orderHero = (row: DocumentRow, label: string): ConfirmHeroFacts => ({
    label,
    value: row.number,
    detail: row.supplier,
});
const confirmPurchaseOrderTransition = (row: DocumentRow, action: string) =>
    requestConfirmation({
        title: `${action === 'approve' ? 'Approve' : action === 'cancel' ? 'Cancel' : 'Close'} this order?`,
        hero: orderHero(row, 'Purchase order'),
        description:
            action === 'approve'
                ? `Approval authorizes receiving against this Purchase Order.${overBudget(row as DocumentRow) ? ` This takes the week over its purchase budget of RM ${formatRinggit(budget.value?.weeklySen ?? 0)}.` : ''}`
                : action === 'cancel'
                  ? 'Cancellation preserves the Purchase Order history and cannot be used after stock is received.'
                  : 'Closing records the fully received Purchase Order as complete.',
        confirmLabel: `${action[0].toUpperCase()}${action.slice(1)} Purchase Order`,
        destructive: action === 'cancel',
        action: () => transitionPurchaseOrder(row, action),
    });
const receiptPayload = (row: DocumentRow) =>
    row.lines.map((line) => ({
        line_public_id: line.publicId,
        quantity: receipt[line.publicId]?.quantity ?? '',
        batch_number: receipt[line.publicId]?.batchNumber ?? null,
        expiry_date: receipt[line.publicId]?.expiryDate ?? null,
        cost_total_rm: receipt[line.publicId]?.costTotalRm ?? '',
        delivery_note_quantity:
            receipt[line.publicId]?.deliveryNoteQuantity ?? '',
    }));
const receivePurchaseOrder = (row: DocumentRow) => {
    const context = receiptRememberContext();

    if (!context) {
        operationErrorContext.value = 'Goods receipt';
        operationError.value =
            'The secure receipt session is unavailable. Reload and sign in again.';

        return;
    }

    const allowedLines = receivableReceiptLines();
    const intent = prepareInventoryReceiptSubmission(
        currentRememberedReceipts(context, allowedLines),
        context,
        row.publicId,
        receiptPayload(row),
        () => crypto.randomUUID(),
    );

    if (!intent.valid) {
        operationErrorContext.value = 'Goods receipt';
        operationError.value = intent.error;

        return;
    }

    const submitted = intent.entry;
    persistRememberedReceipts(intent.state);
    send(
        'post',
        `/inventory/purchase-orders/${row.publicId}/receipts`,
        {
            ...version(row),
            idempotency_key: submitted.idempotencyKey,
            delivery_reference: deliveryReferences[row.publicId] ?? '',
            photos: receiptPhotos[row.publicId] ?? [],
            receipt_session_nonce: props.receiptMemoryContext.sessionNonce,
            lines: submitted.payload,
        },
        () => {
            const completion = consumeInventoryReceiptIntent(
                currentRememberedReceipts(context, allowedLines),
                context,
                row.publicId,
                submitted.idempotencyKey,
                submitted.signature,
            );

            if (!completion.consumed) {
                return;
            }

            persistRememberedReceipts(completion.state);

            const currentPayload = validateInventoryReceiptPayload(
                receiptPayload(row),
            );

            if (
                !currentPayload.valid ||
                inventoryReceiptSignature(currentPayload.payload) !==
                    submitted.signature
            ) {
                return;
            }

            for (const line of submitted.payload) {
                Object.assign(receipt[line.line_public_id], {
                    batchNumber: '',
                    expiryDate: '',
                    quantity: '',
                    costTotalRm: '',
                    deliveryNoteQuantity: '',
                });
            }
        },
    );
};
const confirmPurchaseOrderReceipt = (row: DocumentRow) =>
    requestConfirmation({
        title: 'Post this receipt?',
        hero: orderHero(row, 'Purchase order'),
        description:
            'This adds the received stock to the delivery location. A posted receipt cannot be changed.',
        confirmLabel: 'Post receipt',
        action: () => receivePurchaseOrder(row),
    });
const createStockRequest = () =>
    send(
        'post',
        '/inventory/stock-requests',
        {
            expected_branch_id: props.operations.expectedBranchId,
            source_location_public_id: stockRequest.source,
            destination_location_public_id: stockRequest.destination,
            lines: stockRequest.lines.map((line) => ({
                sku_public_id: line.sku,
                quantity: line.quantity,
            })),
            retry_key: stockRequest.key,
        },
        () => {
            requestFormOpen.value = false;
            stockRequest.key = crypto.randomUUID();
            stockRequest.source = '';
            stockRequest.destination = '';
            stockRequest.lines.splice(
                0,
                stockRequest.lines.length,
                blankLine(),
            );
        },
    );
const addStockRequestLine = () => stockRequest.lines.push(blankLine());
const removeStockRequestLine = (index: number) => {
    if (stockRequest.lines.length > 1) {
        stockRequest.lines.splice(index, 1);
    }
};
const decideStockRequest = (row: DocumentRow, action: 'approve' | 'reject') =>
    send('post', `/inventory/stock-requests/${row.publicId}/${action}`, {
        ...version(row),
        ...(action === 'reject'
            ? { reason: 'Rejected through Inventory Operations workspace.' }
            : {}),
    });
// STK-61: the dispatch form's own dialog confirms the changed lines; this sends what was confirmed.
const dispatchStockRequest = (
    row: DocumentRow,
    lines: Record<string, unknown>[],
) =>
    send('post', `/inventory/stock-requests/${row.publicId}/dispatch`, {
        ...version(row),
        dispatch_idempotency_key: crypto.randomUUID(),
        lines,
    } as RequestPayload);
const receiveStockRequest = (
    row: DocumentRow,
    lines: TransferReceiptLinePayload[],
    retryKey: string,
) =>
    send('post', `/inventory/stock-requests/${row.publicId}/receive`, {
        ...version(row),
        receive_idempotency_key: retryKey,
        lines,
    });
const confirmStockRequestReceipt = (
    row: DocumentRow,
    lines: TransferReceiptLinePayload[],
    differences: number,
    retryKey: string,
) =>
    requestConfirmation({
        title: 'Confirm this receipt?',
        hero: orderHero(row, 'Stock request'),
        description:
            differences === 0
                ? 'This credits the accepted quantities to the destination location exactly once.'
                : `This credits only the accepted quantities. ${differences} difference${differences === 1 ? '' : 's'} will stay open until someone who did not receive this transfer resolves them.`,
        confirmLabel: 'Confirm receipt',
        action: () => receiveStockRequest(row, lines, retryKey),
    });
const resolveTransferDifference = (
    row: DocumentRow,
    difference: InventoryTransferDifference,
    outcome: string,
    reference: string,
    retryKey: string,
) =>
    send('post', `/inventory/stock-requests/${row.publicId}/differences`, {
        ...version(row),
        retry_key: retryKey,
        difference_public_id: difference.publicId,
        outcome,
        reference,
    });
const confirmTransferDifference = (
    row: DocumentRow,
    difference: InventoryTransferDifference,
    outcome: string,
    reference: string,
    retryKey: string,
) =>
    requestConfirmation({
        title: 'Resolve this difference?',
        hero: orderHero(row, `Transfer, ${difference.kind}`),
        description:
            'The resolution is permanent and recorded against your account. Original receipt evidence is kept.',
        confirmLabel: 'Resolve difference',
        action: () =>
            resolveTransferDifference(
                row,
                difference,
                outcome,
                reference,
                retryKey,
            ),
    });
const saveReorder = () =>
    send(
        'put',
        '/inventory/reorder-levels',
        {
            expected_branch_id: props.operations.expectedBranchId,
            location_public_id: reorder.location,
            sku_public_id: reorder.sku,
            reorder_level: reorder.level,
            max_level: reorder.max,
            expected_lock_version: reorder.lockVersion,
            idempotency_key: reorder.key,
        },
        () => {
            reorderErrors.max_level = undefined;
            void loadReorderLevel();
        },
        (errors) => {
            reorderErrors.max_level = errors.max_level;

            if (errors.expected_lock_version) {
                // Someone else saved this level: show the saved numbers again so they can be checked first.
                void loadReorderLevel().then(() => {
                    operationErrorContext.value = 'Reorder level action';
                    operationError.value =
                        'Someone else changed this reorder level. The saved level is shown again; check it and save.';
                });
            }
        },
    );
</script>

<template>
    <section
        class="flex flex-col gap-4"
        aria-labelledby="inventory-operations-title"
    >
        <div :class="section !== undefined && 'sr-only'">
            <h2 id="inventory-operations-title" class="text-lg font-semibold">
                {{
                    section === 'transfers'
                        ? 'Transfers'
                        : section === 'receive'
                          ? 'Receive and order'
                          : 'Inventory operations'
                }}
            </h2>
            <p class="text-sm text-muted-foreground">
                Posted movements can't be changed.
            </p>
        </div>

        <div
            v-if="operationError"
            class="rounded-xl border border-destructive/25 bg-destructive/10 px-4 py-3 text-sm text-destructive"
            role="alert"
            aria-live="assertive"
        >
            <p class="font-medium">
                {{ operationErrorContext }} needs attention
            </p>
            <p>{{ operationError }}</p>
        </div>

        <div
            v-if="operations.permissions.manageSuppliers"
            v-show="shows('receive') && !poTable && returnTo !== 'receiving'"
            class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <h3 class="font-semibold">Suppliers</h3>
            <form
                class="mt-3 grid gap-3 md:grid-cols-[180px_1fr_auto]"
                @submit.prevent="createSupplier"
            >
                <Input
                    v-model="supplier.code"
                    aria-label="Supplier code"
                    placeholder="Supplier code"
                    required
                    maxlength="64"
                />
                <Input
                    v-model="supplier.name"
                    aria-label="Supplier name"
                    placeholder="Supplier name"
                    required
                    maxlength="200"
                />
                <Button type="submit" :disabled="busy">Add supplier</Button>
            </form>
            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                <div
                    v-for="item in operations.suppliers"
                    :key="item.publicId"
                    class="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-xl border bg-card-quiet p-2 [&_[data-slot=status-badge]]:max-w-full [&_[data-slot=status-badge]]:wrap-anywhere [&_[data-slot=status-badge]]:whitespace-normal"
                >
                    <StatusBadge
                        :status="item.isActive ? 'active' : 'inactive'"
                        :label="`${item.code} · ${item.name}`"
                    />
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="busy"
                        @click="
                            confirmSupplierStatus(
                                item.publicId,
                                item.name ?? 'Supplier',
                                !item.isActive,
                            )
                        "
                        >{{ item.isActive ? 'Deactivate' : 'Activate' }}</Button
                    >
                </div>
            </div>
        </div>

        <section
            v-if="budget && !poTable && returnTo !== 'receiving'"
            v-show="shows('receive')"
            class="flex flex-wrap items-center justify-between gap-3 rounded-[22px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            data-testid="po-weekly-budget"
        >
            <div class="min-w-0">
                <p class="text-sm text-muted-foreground">
                    Purchase budget this week (from {{ budget.weekFrom }})
                </p>
                <p
                    class="text-lg font-semibold tabular-nums"
                    :class="
                        budget.approvedThisWeekSen > budget.weeklySen
                            ? 'text-destructive'
                            : ''
                    "
                >
                    RM {{ formatRinggit(budget.approvedThisWeekSen) }} of RM
                    {{ formatRinggit(budget.weeklySen) }} approved
                </p>
                <p class="text-xs text-muted-foreground">
                    Estimated totals of orders approved since Monday. Branch
                    target: {{ budget.branchTargetDays }} days of use.
                </p>
            </div>
            <Button
                v-if="budget.canChange && !budgetEditing"
                size="sm"
                variant="secondary"
                data-testid="po-weekly-budget-change"
                @click="openBudgetEdit"
                >Change</Button
            >
            <form
                v-if="budgetEditing"
                class="flex w-full flex-wrap items-end gap-3"
                @submit.prevent="saveBudget"
            >
                <label class="grid gap-1 text-sm" for="weekly-budget-rm">
                    <span>Weekly budget (RM)</span>
                    <Input
                        id="weekly-budget-rm"
                        v-model="budgetForm.weeklyBudgetRm"
                        inputmode="decimal"
                        required
                        class="h-11 w-36 lg:h-9"
                    />
                </label>
                <label class="grid gap-1 text-sm" for="branch-target-days">
                    <span>Branch target (days)</span>
                    <Input
                        id="branch-target-days"
                        v-model="budgetForm.branchTargetDays"
                        inputmode="numeric"
                        required
                        class="h-11 w-28 lg:h-9"
                    />
                </label>
                <Button type="submit" size="sm" :disabled="busy">Save</Button>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    @click="budgetEditing = false"
                    >Cancel</Button
                >
            </form>
        </section>

        <div class="flex min-w-0 flex-col gap-4">
            <section
                v-show="shows('receive')"
                class="grid min-w-0 items-start gap-x-4 gap-y-3 bg-card shadow-card lg:grid-cols-[260px_minmax(0,1fr)] xl:grid-cols-[260px_minmax(0,1fr)_300px]"
                :class="
                    poTable
                        ? 'rounded-[18px] p-4 dark:ring-1 dark:ring-white/5'
                        : 'rounded-[26px] p-[18px] ring-1 ring-foreground/[0.04]'
                "
                data-testid="po-layout"
            >
                <div
                    class="col-span-full flex flex-wrap items-center justify-between gap-2"
                >
                    <div v-if="poTable">
                        <h3 class="text-base font-bold">Purchase orders</h3>
                        <p class="text-xs text-[#6e6e73]">
                            Use New PO to order any item at any time. The
                            suggested order is a starting point only.
                        </p>
                    </div>
                    <h3 v-else class="text-[17px] font-semibold tracking-tight">
                        Purchase orders and receiving
                    </h3>
                    <!-- Run test fix (owner, 21 Dec 2026): receiving shows deliveries only; ordering, quotes, suppliers and
                         the weekly budget card stay on Purchasing (the owner asked for the budget card to go, 18 Dec). -->
                    <div
                        v-if="
                            operations.permissions.createPurchaseOrders &&
                            returnTo !== 'receiving'
                        "
                        class="flex flex-wrap gap-2"
                    >
                        <!-- STK-48: optional quotes first; a purchase order can still be raised without one. -->
                        <ActionLink
                            v-if="!poTable"
                            href="/inventory/rfqs"
                            variant="outline"
                            class="min-h-11 rounded-full lg:min-h-9"
                            data-testid="po-rfq-link"
                            >Ask for quotes (RFQs)</ActionLink
                        >
                        <Button
                            type="button"
                            class="min-h-11 rounded-full lg:min-h-9"
                            :class="
                                poTable
                                    ? 'bg-[#006ae0] px-[18px] font-semibold text-white'
                                    : ''
                            "
                            data-testid="po-new"
                            @click="poDialogOpen = true"
                            >{{
                                poTable ? '+ New PO' : 'New purchase order'
                            }}</Button
                        >
                    </div>
                </div>
                <OperationalTabs
                    v-if="!poTable"
                    v-model="receiveTab"
                    class="col-span-full"
                    variant="pill"
                    wrap
                    label="Receive and order"
                    :tabs="shownReceiveTabs"
                    data-testid="receive-tabs"
                />
                <div
                    v-if="poTable && listedPurchaseOrders.length"
                    class="col-span-full overflow-x-auto"
                >
                    <table
                        class="w-full min-w-[860px] border-collapse text-[13px]"
                        aria-label="Purchase orders"
                        data-testid="po-table"
                    >
                        <thead>
                            <tr class="text-left text-[13px] text-[#6e6e73]">
                                <th class="px-2 py-2 font-medium">PO</th>
                                <th class="px-2 py-2 font-medium">Supplier</th>
                                <th class="px-2 py-2 font-medium">Items</th>
                                <th class="px-2 py-2 font-medium">Date</th>
                                <th class="px-2 py-2 font-medium">Status</th>
                                <th
                                    v-if="operations.permissions.viewCost"
                                    class="px-2 py-2 text-right font-medium"
                                >
                                    Amount
                                </th>
                                <th class="px-2 py-2">
                                    <span class="sr-only">Open</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in listedPurchaseOrders"
                                :key="`po-row-${row.publicId}`"
                                class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                data-testid="po-pick"
                            >
                                <td
                                    class="px-2 py-[9px] font-semibold whitespace-nowrap"
                                >
                                    {{ row.number }}
                                </td>
                                <td class="px-2 py-[9px]">
                                    {{ row.supplier }}
                                </td>
                                <td
                                    class="px-2 py-[9px] text-xs text-[#3a3a3c] dark:text-foreground/80"
                                    :title="`To ${row.destination}`"
                                >
                                    {{ poItems(row) }}
                                </td>
                                <td class="px-2 py-[9px] whitespace-nowrap">
                                    {{ shortDate(row.people?.prepared?.on) }}
                                </td>
                                <td class="px-2 py-[9px]">
                                    <span
                                        class="inline-flex rounded-full px-[9px] py-[2px] text-xs font-semibold"
                                        :class="purchaseOrderChip(row)"
                                        >{{
                                            purchaseOrderStatusLabel(row) ??
                                            row.status
                                        }}</span
                                    >
                                </td>
                                <td
                                    v-if="operations.permissions.viewCost"
                                    class="px-2 py-[9px] text-right whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        row.estimate
                                            ? `RM ${formatRinggit(row.estimate.totalSen)}`
                                            : '—'
                                    }}
                                </td>
                                <td
                                    class="px-2 py-[9px] text-right whitespace-nowrap"
                                >
                                    <!-- Run test fix (owner, 21 Dec 2026): the prototype acts in the row, not only after Open. -->
                                    <template
                                        v-if="canPurchase(row, 'approve')"
                                    >
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            class="ml-1.5 min-h-11 rounded-full border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:h-auto lg:min-h-0"
                                            data-testid="po-row-send-back"
                                            @click="openSendBack(row)"
                                            >Send back</Button
                                        >
                                        <Button
                                            type="button"
                                            size="sm"
                                            class="ml-1.5 min-h-11 rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white lg:h-auto lg:min-h-0"
                                            data-testid="po-row-approve"
                                            @click="
                                                confirmPurchaseOrderTransition(
                                                    row,
                                                    'approve',
                                                )
                                            "
                                            >Approve and order</Button
                                        >
                                    </template>
                                    <Button
                                        v-else-if="canPurchase(row, 'submit')"
                                        type="button"
                                        size="sm"
                                        class="ml-1.5 min-h-11 rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white lg:h-auto lg:min-h-0"
                                        data-testid="po-row-submit"
                                        @click="
                                            transitionPurchaseOrder(
                                                row,
                                                'submit',
                                            )
                                        "
                                        >Submit</Button
                                    >
                                    <!-- Owner, 22 Dec 2026 ("fix bagi sama mcm prototype"): Receive and count opens this PO's
                                         pop-up at its receipt form, instead of the Supplier deliveries page. -->
                                    <Button
                                        v-if="
                                            operations.permissions
                                                .receiveGoods &&
                                            [
                                                'approved',
                                                'partially_received',
                                            ].includes(row.status)
                                        "
                                        type="button"
                                        size="sm"
                                        class="ml-1.5 min-h-11 rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white lg:h-auto lg:min-h-0"
                                        data-testid="po-receive"
                                        @click.stop="openReceive(row.publicId)"
                                        >Receive and count</Button
                                    >
                                    <Button
                                        v-if="canPurchase(row, 'cancel')"
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="ml-1.5 min-h-11 rounded-full border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:h-auto lg:min-h-0"
                                        data-testid="po-row-cancel"
                                        @click="
                                            confirmPurchaseOrderTransition(
                                                row,
                                                'cancel',
                                            )
                                        "
                                        >Cancel</Button
                                    >
                                    <a
                                        v-if="canPrintPurchaseOrder()"
                                        :href="`/inventory/purchase-orders/${row.publicId}/print`"
                                        class="ml-1.5 inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:min-h-0"
                                        :aria-label="`Print purchase order ${row.number}`"
                                        data-testid="po-row-print"
                                        >Print</a
                                    >
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="ml-1.5 min-h-11 rounded-full border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:h-auto lg:min-h-0"
                                        :aria-label="`View ${row.number}`"
                                        @click="
                                            openPurchaseOrderRow(row.publicId)
                                        "
                                        >View</Button
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="poTable" class="col-span-full text-xs text-[#6e6e73]">
                    Finance or the Director approves every PO. When stock
                    arrives, staff count it: the PO quantity shows only after
                    they type their count.
                </p>
                <ul
                    v-if="!poTable && listedPurchaseOrders.length"
                    v-show="showsOrders"
                    class="flex min-w-0 flex-col gap-0.5 rounded-[22px] bg-card-quiet p-1.5 lg:row-span-2 xl:row-span-1"
                    aria-label="Purchase Orders"
                >
                    <li
                        v-for="row in listedPurchaseOrders"
                        :key="`po-pick-${row.publicId}`"
                    >
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-2.5 py-2 text-left transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedPurchaseOrderId === row.publicId
                                    ? 'bg-info-wash'
                                    : ''
                            "
                            :aria-current="
                                selectedPurchaseOrderId === row.publicId
                                    ? 'true'
                                    : undefined
                            "
                            data-testid="po-pick"
                            @click="pickedPurchaseOrderId = row.publicId"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium break-words"
                                    >{{ row.number }} · {{ row.supplier }}</span
                                >
                                <span
                                    class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] break-words text-muted-foreground"
                                    ><StatusBadge
                                        :status="row.status"
                                        :label="purchaseOrderStatusLabel(row)"
                                    /><span>{{ row.destination }}</span></span
                                >
                            </span>
                        </button>
                    </li>
                </ul>
                <p
                    v-else-if="showsOrders && !listedPurchaseOrders.length"
                    class="col-span-full rounded-[18px] bg-card-quiet px-4 py-6 text-center text-sm text-muted-foreground"
                    data-testid="receive-empty"
                >
                    {{
                        poTable
                            ? 'No purchase orders yet.'
                            : receiveTab === 'to_receive'
                              ? 'Nothing to receive. An order shows here once it is approved.'
                              : receiveTab === 'waiting'
                                ? 'No order is waiting for approval.'
                                : 'No received orders yet.'
                    }}
                </p>
                <!-- UI parity: display: contents keeps the old grid; on the PO table this is a centred pop-up. The
                     content keeps its indentation so the tests that read it stay as they are. -->
                <!-- prettier-ignore -->
                <div v-show="!poTable || poOpen" :class="poTable ? 'fixed inset-0 z-50 overflow-y-auto bg-black/40 p-4 sm:p-8' : 'contents'" :role="poTable ? 'dialog' : undefined" :aria-modal="poTable ? 'true' : undefined" aria-label="Purchase order" data-testid="po-popup" @keydown.esc="poOpen = false" @click.self="poOpen = false"><div :class="poTable ? receiveOnly ? 'mx-auto grid max-w-[760px] items-start gap-3 rounded-[22px] bg-card px-5 py-4 shadow-[0_18px_50px_rgba(0,0,0,0.18)]' : 'mx-auto grid max-w-5xl items-start gap-3 rounded-[22px] bg-card p-4 shadow-[0_18px_50px_rgba(0,0,0,0.18)] lg:grid-cols-[minmax(0,1fr)_280px]' : 'contents'"><div v-if="poTable && showPoDetail" class="flex justify-end lg:col-span-2"><button type="button" aria-label="Close" class="flex size-9 items-center justify-center rounded-full bg-black/[0.05] dark:bg-white/10" @click="poOpen = false"><X class="size-4" aria-hidden="true" /></button></div>
                <article
                    v-for="row in operations.purchaseOrders"
                    v-show="
                        showsOrders && selectedPurchaseOrderId === row.publicId
                    "
                    :key="row.publicId"
                    :class="
                        poTable
                            ? 'min-w-0 space-y-2'
                            : 'min-w-0 space-y-2 rounded-[22px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]'
                    "
                >
                    <div
                        v-show="showPoDetail"
                        class="flex flex-wrap items-center gap-2.5"
                    >
                        <span
                            class="text-[19px] font-bold tracking-tight break-words"
                            >{{ row.number }}</span
                        ><span
                            v-if="poTable"
                            class="rounded-full px-2 py-0.5 text-xs font-semibold"
                            :class="purchaseOrderChip(row)"
                            >{{ purchaseOrderStatusLabel(row) }}</span
                        ><StatusBadge
                            v-else
                            :status="row.status"
                            :label="purchaseOrderStatusLabel(row)"
                        />
                    </div>
                    <p
                        v-show="showPoDetail"
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        {{ row.supplier }} → {{ row.destination }}
                    </p>
                    <ol
                        v-if="row.status !== 'cancelled'"
                        v-show="showPoDetail"
                        class="flex flex-wrap items-center gap-x-1.5 gap-y-2 py-1 text-[13px]"
                        aria-label="Order progress"
                        data-testid="po-journey"
                    >
                        <li
                            v-for="(step, stepIndex) in purchaseOrderJourney(
                                row,
                            )"
                            :key="step.label"
                            class="flex items-center gap-1.5"
                            :aria-current="step.current ? 'step' : undefined"
                        >
                            <span
                                class="inline-flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                                :class="
                                    step.done
                                        ? 'bg-primary text-primary-foreground'
                                        : step.current
                                          ? 'bg-info-wash text-info ring-1 ring-info/40'
                                          : 'bg-muted text-muted-foreground'
                                "
                                aria-hidden="true"
                                ><Check
                                    v-if="step.done"
                                    class="size-3"
                                /><template v-else>{{
                                    stepIndex + 1
                                }}</template></span
                            ><span
                                :class="
                                    step.done || step.current
                                        ? 'text-foreground'
                                        : 'text-muted-foreground'
                                "
                                >{{ step.label
                                }}<span class="sr-only">{{
                                    step.done
                                        ? ', done'
                                        : step.current
                                          ? ', next'
                                          : ''
                                }}</span></span
                            ><span
                                v-if="stepIndex < 3"
                                class="mx-1 h-px w-5 bg-border"
                                aria-hidden="true"
                            />
                        </li>
                    </ol>
                    <p
                        v-if="row.fromRequest"
                        v-show="showPoDetail"
                        class="text-sm text-muted-foreground"
                        data-testid="po-from-request"
                    >
                        From purchase request {{ row.fromRequest }}
                    </p>
                    <p
                        v-if="row.fromRfq"
                        v-show="showPoDetail"
                        class="text-sm text-muted-foreground"
                        data-testid="po-from-rfq"
                    >
                        From quote {{ row.fromRfq }}
                    </p>
                    <div
                        v-for="line in row.lines"
                        v-show="showPoDetail"
                        :key="line.publicId"
                        class="grid min-h-11 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 border-b border-border px-1 py-2.5 last-of-type:border-0"
                        data-testid="po-line-progress"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-medium wrap-anywhere">
                                {{ line.item ?? line.sku }}
                            </p>
                            <p
                                class="text-[12.5px] wrap-anywhere text-muted-foreground"
                            >
                                <template v-if="line.item"
                                    >{{ line.sku }} · </template
                                >{{ lineProgress(row, line) }}
                            </p>
                        </div>
                        <div
                            v-if="line.estimatedUnitSen !== undefined"
                            class="text-right whitespace-nowrap tabular-nums"
                            data-testid="po-line-estimate"
                        >
                            <p
                                v-if="line.estimatedUnitSen === null"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                No price yet
                            </p>
                            <template v-else>
                                <p class="text-sm font-semibold">
                                    RM&nbsp;{{
                                        formatRinggit(line.estimatedLineSen)
                                    }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Est. RM&nbsp;{{
                                        formatRinggit(line.estimatedUnitSen)
                                    }}
                                    per {{ line.stockUnit }}
                                </p>
                            </template>
                        </div>
                    </div>
                    <div
                        v-if="row.closeKind === 'short'"
                        v-show="showPoDetail"
                        class="text-sm"
                        data-testid="po-short-closed"
                    >
                        <p>
                            Closed short:
                            {{ shortCloseReasonLabel(row.shortCloseReason)
                            }}<template v-if="row.shortCloseNote">
                                · {{ row.shortCloseNote }}</template
                            >
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            Closed short by {{ row.closedBy }} on
                            {{ row.closedOn }}
                        </p>
                    </div>
                    <form
                        v-if="
                            row.status === 'draft' &&
                            operations.permissions.createPurchaseOrders
                        "
                        v-show="showPoDetail"
                        class="grid gap-2 rounded-[18px] bg-card-quiet p-3 sm:grid-cols-2"
                        @submit.prevent="updatePurchaseOrder(row)"
                    >
                        <InventorySearchSelect
                            v-model="purchaseOrderEdits[row.publicId].supplier"
                            label="Draft supplier"
                            :options="supplierOptions"
                            kind="suppliers"
                            context="operations"
                            :expected-branch-id="operations.expectedBranchId"
                        />
                        <InventorySearchSelect
                            v-model="
                                purchaseOrderEdits[row.publicId].destination
                            "
                            label="Draft destination"
                            :options="locationOptions"
                            kind="locations"
                            context="operations"
                            :expected-branch-id="operations.expectedBranchId"
                        />
                        <label
                            v-for="line in row.lines"
                            :key="`edit-${line.publicId}`"
                            class="grid gap-1 text-xs"
                        >
                            <span>{{ line.sku }} quantity</span>
                            <Input
                                v-model="
                                    purchaseOrderEdits[row.publicId].quantities[
                                        line.publicId
                                    ]
                                "
                                :aria-label="`${line.sku} ordered quantity`"
                                inputmode="decimal"
                                required
                            />
                        </label>
                        <template v-if="operations.permissions.viewCost">
                            <label
                                v-for="line in row.lines"
                                :key="`edit-cost-${line.publicId}`"
                                class="grid gap-1 text-xs"
                            >
                                <span
                                    >{{ line.sku }} estimated cost per stock
                                    unit (RM)</span
                                >
                                <Input
                                    v-model="
                                        purchaseOrderEdits[row.publicId].costs[
                                            line.publicId
                                        ]
                                    "
                                    :aria-label="`${line.sku} estimated cost per stock unit RM`"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    step="0.01"
                                />
                            </label>
                        </template>
                        <Button
                            type="submit"
                            size="sm"
                            variant="secondary"
                            :disabled="busy"
                            >Update draft</Button
                        >
                    </form>
                    <!-- Page 5 (owner, 22 Dec 2026): the prototype's "Receive PO" layout, one table row per medicine
                         (Product, Counted, Expiry, Batch, Check), replacing the 15 Dec one-line-at-a-time panes. The
                         delivery-order quantity and the total paid stay (accepted extra fields) under each row. -->
                    <form
                        v-if="canPurchase(row, 'receive')"
                        class="flex min-w-0 flex-col gap-2.5"
                        :class="
                            showPoDetail
                                ? 'border-t border-black/[0.07] pt-3 dark:border-white/10'
                                : ''
                        "
                        data-testid="quick-receipt-panes"
                        :aria-labelledby="`quick-receipt-${row.publicId}`"
                        @submit.prevent="saveReceipt(row)"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h4
                                    :id="`quick-receipt-${row.publicId}`"
                                    :class="showPoDetail ? 'text-[15px] font-bold' : 'text-[19px] font-bold'"
                                >
                                    Receive {{ row.number }}
                                </h4>
                                <p class="text-xs text-[#6e6e73] dark:text-muted-foreground">
                                    {{ row.supplier }} · Count every box yourself,
                                    in the stock unit (tablet, capsule), not
                                    boxes.
                                </p>
                            </div>
                            <button
                                v-if="!showPoDetail"
                                type="button"
                                aria-label="Close"
                                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-black/[0.05] dark:bg-white/10"
                                @click="poOpen = false"
                            >
                                <X class="size-4" aria-hidden="true" />
                            </button>
                        </div>
                        <div class="flex flex-wrap items-start gap-2.5">
                            <ReceiptPhotoPicker
                                button
                                class="lg:pt-5"
                                :model-value="receiptPhotos[row.publicId] ?? []"
                                :label="`${row.number} quick receipt delivery order photos`"
                                @update:model-value="
                                    receiptPhotos[row.publicId] = $event
                                "
                            />
                            <label
                                class="flex min-w-0 flex-1 basis-[220px] flex-col gap-1"
                                ><span class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                                    >Delivery order (DO) or supplier invoice
                                    number</span
                                ><input
                                    v-model="deliveryReferences[row.publicId]"
                                    required
                                    maxlength="120"
                                    placeholder="e.g. DO 88412"
                                    :class="receiveBox"
                                    :aria-label="`${row.number} delivery reference`"
                            /></label>
                        </div>
                        <div class="flex justify-end">
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:min-h-0"
                                :aria-expanded="receiveScanOpen"
                                @click="receiveScanOpen = !receiveScanOpen"
                            >
                                {{ receiveScanOpen ? 'Hide scan' : 'Scan' }}
                            </button>
                        </div>
                        <ScanInput
                            v-if="receiveScanOpen"
                            context="receiving"
                            :refocus-key="`receive-${row.publicId}`"
                            :accept="scannedOnOrder(row)"
                            @found="(sku) => highlightScanned(row, sku)"
                        />
                        <table
                            class="w-full border-collapse text-[13px]"
                            :aria-label="`${row.number} medicines to receive`"
                        >
                            <thead>
                                <tr
                                    class="text-left text-[13px] text-[#6e6e73] dark:text-muted-foreground [&>th]:px-2 [&>th]:py-2 [&>th]:font-medium"
                                >
                                    <th>Product</th>
                                    <th>Counted</th>
                                    <th>Expiry</th>
                                    <th>Batch</th>
                                    <th>Check</th>
                                </tr>
                            </thead>
                            <tbody
                                v-for="line in row.lines"
                                :key="line.publicId"
                                class="[&>tr:first-child>td]:border-t [&>tr:first-child>td]:border-black/[0.07] dark:[&>tr:first-child>td]:border-white/10"
                                data-testid="quick-receipt-line"
                                :class="
                                    scannedReceiptLine === line.publicId
                                        ? 'bg-[#f5f9ff] dark:bg-white/5'
                                        : ''
                                "
                            >
                                <tr class="align-top [&>td]:px-2 [&>td]:pt-[9px]">
                                    <td class="min-w-[120px]">
                                        <span
                                            class="block font-semibold wrap-anywhere"
                                            :title="line.sku"
                                            >{{ line.item ?? line.sku }}</span
                                        >
                                        <span
                                            class="block text-xs text-[#6e6e73] dark:text-muted-foreground"
                                            >{{ lineProgress(row, line) }}</span
                                        >
                                        <button
                                            type="button"
                                            class="min-h-11 text-xs font-semibold text-[#006ae0] lg:min-h-0"
                                            :aria-expanded="receiptExtrasShown(line.publicId)"
                                            data-testid="quick-receipt-extras"
                                            @click="receiptExtrasOpen[line.publicId] = !receiptExtrasShown(line.publicId)"
                                        >
                                            {{ receiptExtrasShown(line.publicId) ? '−' : '+' }}
                                            DO quantity and price
                                        </button>
                                        <button
                                            type="button"
                                            class="block min-h-11 text-xs font-semibold lg:min-h-0"
                                            :class="
                                                receiptProblems[line.publicId]?.open
                                                    ? 'text-[#c7141f] dark:text-red-400'
                                                    : 'text-[#006ae0]'
                                            "
                                            :aria-expanded="!!receiptProblems[line.publicId]?.open"
                                            data-testid="quick-receipt-problem"
                                            @click="toggleProblem(line.publicId)"
                                        >
                                            {{ receiptProblems[line.publicId]?.open ? '− Problem' : 'Problem?' }}
                                        </button>
                                    </td>
                                    <td class="w-[88px]">
                                        <input
                                            v-model="receipt[line.publicId].quantity"
                                            :aria-label="`${line.sku} counted, quantity this receipt`"
                                            inputmode="decimal"
                                            :class="[receiveBox, 'text-right']"
                                        />
                                    </td>
                                    <td class="w-[150px]">
                                        <DateField
                                            v-model="receipt[line.publicId].expiryDate"
                                            :aria-label="`${line.sku} expiry date`"
                                        />
                                    </td>
                                    <td class="w-[120px]">
                                        <input
                                            v-model="receipt[line.publicId].batchNumber"
                                            placeholder="Batch no."
                                            :aria-label="`${line.sku} batch, received batch number`"
                                            :class="receiveBox"
                                        />
                                    </td>
                                    <td
                                        class="w-[130px] text-xs font-semibold"
                                        :class="
                                            receiptLineShortBy(
                                                line.publicId,
                                                line.outstandingQuantity,
                                            ) > 0
                                                ? 'text-[#c7141f] dark:text-red-400'
                                                : receiptLineReady(line.publicId)
                                                  ? 'text-[#1d7a3a] dark:text-emerald-400'
                                                  : 'text-[#6e6e73] dark:text-muted-foreground'
                                        "
                                    >
                                        <span
                                            v-if="lineNeedsApproval(line.publicId)"
                                            class="text-[#8a5a00] dark:text-amber-300"
                                            >Needs approval</span
                                        ><span
                                            v-else-if="
                                                receiptLineShortBy(
                                                    line.publicId,
                                                    line.outstandingQuantity,
                                                ) > 0
                                            "
                                            data-testid="quick-receipt-short"
                                            >{{
                                                lineQuantity(
                                                    String(
                                                        receiptLineShortBy(
                                                            line.publicId,
                                                            line.outstandingQuantity,
                                                        ),
                                                    ),
                                                    line.stockUnit,
                                                )
                                            }}
                                            still to come</span
                                        ><template
                                            v-else-if="receiptLineReady(line.publicId)"
                                            >Ready</template
                                        ><template v-else>Count first</template>
                                    </td>
                                </tr>
                                <tr v-if="receiptExtrasShown(line.publicId)" class="[&>td]:px-2 [&>td]:pt-1.5 [&>td]:pb-[9px]">
                                    <td />
                                    <td colspan="4">
                                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1.5 text-xs text-[#6e6e73] dark:text-muted-foreground">
                                            <label
                                                class="flex items-center gap-2"
                                                ><span
                                                    >On the DO</span
                                                ><input
                                                    v-model="
                                                        receipt[line.publicId]
                                                            .deliveryNoteQuantity
                                                    "
                                                    :aria-label="`${line.sku} quantity on the delivery order`"
                                                    inputmode="decimal"
                                                    :class="[receiveBox, 'w-[72px]!']"
                                            />{{ line.stockUnit }}</label>
                                            <label class="flex items-center gap-2"
                                                    ><span
                                                        >Total paid RM</span
                                                    ><input
                                                        v-model="
                                                            receipt[line.publicId]
                                                                .costTotalRm
                                                        "
                                                        :aria-label="`${line.sku} total paid for this batch RM`"
                                                        :aria-describedby="`${line.publicId}-cost-help`" title="Total paid for this batch (RM, optional), from the supplier invoice. Leave blank to use the order's estimate." placeholder="0.00" type="number" inputmode="decimal" :class="[receiveBox, 'w-[88px]!']" min="0" step="0.01"
                                                /></label>
                                            <p
                                                :id="`${line.publicId}-cost-help`"
                                                class="sr-only"
                                            >
                                                From the supplier invoice. Leave blank to
                                                use the order's estimate.
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="receiptProblems[line.publicId]?.open" class="[&>td]:px-2 [&>td]:pb-[9px]">
                                    <td colspan="5">
                                        <div
                                            class="flex flex-col gap-2 rounded-[14px] bg-black/[0.025] px-3 py-2.5 text-xs text-[#6e6e73] dark:bg-white/5 dark:text-muted-foreground"
                                            data-testid="quick-receipt-problem-box"
                                        >
                                            <div
                                                v-for="(entry, number) in receiptProblems[line.publicId].lots"
                                                :key="number"
                                                class="flex flex-wrap items-center gap-2"
                                            >
                                                <span>{{ number === 0 ? `Of these ${trimQuantity(receipt[line.publicId]?.quantity || '0')}:` : 'And:' }}</span>
                                                <input
                                                    v-model="entry.quantity"
                                                    inputmode="decimal"
                                                    :aria-label="`${line.sku} problem ${number + 1} quantity`"
                                                    :class="[receiveBox, 'w-[72px]!']"
                                                />
                                                <OperationalSelect
                                                    v-model="entry.outcome"
                                                    :label="`${line.sku} problem ${number + 1} what to do`"
                                                    :options="problemOutcomes"
                                                    trigger-class="w-[150px]! lg:h-[34px]! text-[13px]"
                                                />
                                                <OperationalSelect
                                                    v-if="entry.outcome !== 'accepted'"
                                                    :model-value="entry.reason ?? ''"
                                                    :label="`${line.sku} problem ${number + 1} reason`"
                                                    :options="problemReasons.map((reason) => ({ value: reason, label: formatInventoryReason(reason) }))"
                                                    trigger-class="w-[170px]! lg:h-[34px]! text-[13px]"
                                                    @update:model-value="entry.reason = String($event)"
                                                />
                                                <template v-if="entry.outcome !== 'rejected'">
                                                    <input
                                                        v-model="entry.batch_number"
                                                        maxlength="100"
                                                        placeholder="Batch (same if blank)"
                                                        :aria-label="`${line.sku} problem ${number + 1} batch`"
                                                        :class="[receiveBox, 'w-[150px]!']"
                                                    />
                                                    <DateField
                                                        v-model="entry.expiry_date"
                                                        class="w-[150px]"
                                                        :aria-label="`${line.sku} problem ${number + 1} expiry date`"
                                                    />
                                                </template>
                                                <button
                                                    type="button"
                                                    class="min-h-11 px-1 text-xs font-semibold text-[#c7141f] lg:min-h-0 dark:text-red-400"
                                                    :aria-label="`Remove problem ${number + 1}`"
                                                    @click="receiptProblems[line.publicId].lots.splice(number, 1)"
                                                >
                                                    ×
                                                </button>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                                                <button
                                                    type="button"
                                                    class="min-h-11 text-xs font-semibold text-[#006ae0] disabled:opacity-50 lg:min-h-0"
                                                    :disabled="receiptProblems[line.publicId].lots.length >= 19"
                                                    @click="receiptProblems[line.publicId].lots.push(problemLot())"
                                                >
                                                    + Another problem or batch
                                                </button>
                                                <label class="flex min-h-11 items-center gap-2 lg:min-h-0"
                                                    ><input
                                                        v-model="receiptProblems[line.publicId].short"
                                                        type="checkbox"
                                                        class="size-4"
                                                    />Short delivery: the rest will not come</label
                                                >
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p class="text-xs text-[#6e6e73] dark:text-muted-foreground">
                            Fewer than still to come? The order stays open for
                            the rest. Damaged, wrong, held or several batches:
                            press "Problem?" on that medicine. Another person
                            approves a problem before the receipt posts.
                        </p>
                        <div
                            class="flex gap-2.5 border-t border-black/[0.08] pt-3 dark:border-white/10"
                        >
                            <button
                                type="button"
                                class="flex-1 rounded-full bg-black/[0.05] px-4 py-[11px] text-sm font-semibold dark:bg-white/10"
                                @click="poOpen = false"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                class="flex-[2] rounded-full bg-[#006ae0] px-4 py-[11px] text-sm font-semibold text-white disabled:opacity-50"
                                :disabled="busy"
                                data-testid="quick-receipt-post"
                            >
                                <template v-if="rowNeedsApproval(row)"
                                    >Send for approval</template
                                ><template v-else
                                    >Save receipt ({{
                                        row.lines.filter((line) =>
                                            receiptLineReady(line.publicId),
                                        ).length
                                    }}
                                    of {{ row.lines.length }} ready)</template
                                >
                            </button>
                        </div>
                    </form>
                </article>
                <aside
                    v-for="row in operations.purchaseOrders"
                    v-show="
                        showsOrders &&
                        showPoDetail &&
                        selectedPurchaseOrderId === row.publicId
                    "
                    :key="`po-actions-${row.publicId}`"
                    class="flex min-w-0 flex-col gap-3 lg:col-start-2 xl:col-start-auto"
                    :aria-label="`${row.number} actions`"
                >
                    <section
                        v-if="row.people"
                        class="flex flex-col gap-1 rounded-[22px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
                        data-testid="po-people"
                    >
                        <h4 class="text-[15px] font-semibold">Approval</h4>
                        <dl class="flex flex-col">
                            <div
                                v-for="step in purchaseOrderSteps"
                                :key="step.key"
                                class="flex min-h-11 items-start justify-between gap-3 border-b border-border py-2 last:border-0"
                            >
                                <dt
                                    class="shrink-0 text-sm font-medium whitespace-nowrap"
                                >
                                    {{ step.label }}
                                </dt>
                                <dd class="min-w-0 text-right">
                                    <template v-if="row.people[step.key]"
                                        ><span
                                            class="block text-sm wrap-anywhere"
                                            >{{
                                                row.people[step.key]?.name
                                            }}</span
                                        ><span
                                            v-if="row.people[step.key]?.on"
                                            class="block text-[12.5px] whitespace-nowrap text-muted-foreground"
                                            >{{
                                                row.people[step.key]?.on
                                            }}</span
                                        ></template
                                    ><span
                                        v-else
                                        class="text-sm text-muted-foreground"
                                        >Not yet</span
                                    >
                                </dd>
                            </div>
                        </dl>
                        <p
                            class="text-[12.5px] text-muted-foreground"
                            data-testid="po-approval-rule"
                        >
                            The person who prepared an order never approves
                            it.<template v-if="row.raisedByYou === false">
                                You did not prepare this one.</template
                            >
                        </p>
                    </section>
                    <section
                        v-if="row.status === 'draft' && row.sentBack"
                        class="flex flex-col gap-1 rounded-[22px] bg-amber-50 p-[18px] text-amber-950 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-100 dark:ring-amber-900"
                        data-testid="po-sent-back"
                    >
                        <p class="font-semibold">
                            Sent back<template v-if="row.sentBack.name">
                                by {{ row.sentBack.name }}</template
                            ><template v-if="row.sentBack.on">
                                on {{ row.sentBack.on }}</template
                            >
                        </p>
                        <p class="text-sm">{{ row.sentBack.reason }}</p>
                        <p class="text-[12.5px]">
                            Fix the order, then submit it again.
                        </p>
                    </section>
                    <section
                        v-if="row.estimate"
                        class="flex flex-col gap-1 rounded-[22px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
                        data-testid="po-estimate"
                    >
                        <p class="flex items-baseline justify-between gap-3">
                            <span class="text-muted-foreground"
                                >Estimated total</span
                            ><span
                                class="font-bold whitespace-nowrap tabular-nums"
                                >RM&nbsp;{{
                                    formatRinggit(row.estimate.totalSen)
                                }}</span
                            >
                        </p>
                        <p
                            v-if="row.estimate.unpricedLines"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            {{
                                row.estimate.unpricedLines === 1
                                    ? '1 line has no price yet.'
                                    : `${row.estimate.unpricedLines} lines have no price yet.`
                            }}
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{
                                'KPJaya pays nothing: a matched or accepted invoice is ready to pay outside KPJaya.'
                            }}
                        </p>
                    </section>
                    <div
                        class="flex flex-wrap gap-2.5 rounded-[22px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04] empty:hidden"
                    >
                        <Button
                            v-if="canPurchase(row, 'submit')"
                            size="sm"
                            @click="transitionPurchaseOrder(row, 'submit')"
                            >Submit</Button
                        >
                        <Button
                            v-if="canPurchase(row, 'approve')"
                            size="sm"
                            @click="
                                confirmPurchaseOrderTransition(row, 'approve')
                            "
                            >Approve</Button
                        >
                        <Button
                            v-if="canPurchase(row, 'approve')"
                            size="sm"
                            variant="secondary"
                            data-testid="po-send-back"
                            @click="openSendBack(row)"
                            >Send back</Button
                        >
                        <Button
                            v-if="canPurchase(row, 'cancel')"
                            size="sm"
                            variant="secondary"
                            @click="
                                confirmPurchaseOrderTransition(row, 'cancel')
                            "
                            >Cancel</Button
                        >
                        <p
                            v-if="
                                needsAnotherApprover(row, 'approve') &&
                                purchaseOrderActionAllowed(
                                    row.status,
                                    'approve',
                                    operations.permissions,
                                )
                            "
                            class="w-full text-sm text-muted-foreground"
                        >
                            You raised or submitted this order, so a different
                            Finance Officer or Director must approve it.
                        </p>
                        <p
                            v-if="
                                needsAnotherApprover(row, 'cancel') &&
                                purchaseOrderActionAllowed(
                                    row.status,
                                    'cancel',
                                    operations.permissions,
                                )
                            "
                            class="w-full text-sm text-muted-foreground"
                        >
                            You raised or submitted this order, so a different
                            Finance Officer or Director must cancel it now that
                            it is approved.
                        </p>
                        <Button
                            v-if="canPurchase(row, 'short_close')"
                            size="sm"
                            variant="secondary"
                            class="min-h-11 lg:min-h-9"
                            @click="openShortClose(row)"
                            >Close the rest</Button
                        >
                        <p
                            v-if="
                                needsAnotherApprover(row, 'short_close') &&
                                purchaseOrderActionAllowed(
                                    row.status,
                                    'short_close',
                                    operations.permissions,
                                )
                            "
                            class="w-full text-sm text-muted-foreground"
                        >
                            You raised or submitted this order, so a different
                            Finance Officer or Director must close the rest of
                            it.
                        </p>
                        <Button
                            v-if="canPurchase(row, 'close')"
                            size="sm"
                            @click="
                                confirmPurchaseOrderTransition(row, 'close')
                            "
                            >Close</Button
                        >
                    </div>
                    <section
                        v-if="
                            operations.permissions.createPurchaseOrders ||
                            operations.permissions.approvePurchaseOrders
                        "
                        class="flex flex-col gap-2 rounded-[22px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
                        aria-label="Printable order preview"
                        data-testid="po-preview"
                    >
                        <div
                            v-if="operations.orderLetterhead"
                            class="relative overflow-hidden rounded-[10px] border border-border bg-white p-3.5 text-[12px] leading-normal text-neutral-700 [&>p:not([aria-hidden])]:relative [&>p:not([aria-hidden])]:z-10"
                        >
                            <p
                                v-if="!isOrderStatus(row.status)"
                                aria-hidden="true"
                                class="pointer-events-none absolute inset-0 z-0 flex -rotate-6 items-center justify-center px-6 text-center text-[15px] leading-tight font-extrabold text-balance text-neutral-900/[0.06]"
                            >
                                {{ previewBanner(row.status) }}
                            </p>
                            <p class="font-bold text-neutral-900 uppercase">
                                {{ operations.orderLetterhead.clinicName }}
                            </p>
                            <p>
                                {{ operations.orderLetterhead.address
                                }}<template
                                    v-if="operations.orderLetterhead.phone"
                                >
                                    · Tel:
                                    {{
                                        operations.orderLetterhead.phone
                                    }}</template
                                >
                            </p>
                            <p class="my-2 text-center font-bold underline">
                                PURCHASE ORDER
                            </p>
                            <p class="whitespace-nowrap">
                                PO No: {{ row.number }}
                            </p>
                            <p>Supplier: {{ row.supplier }}</p>
                            <p>Deliver to: {{ row.destination }}</p>
                            <p
                                class="mt-2 flex justify-between gap-2 border-t border-neutral-200 pt-2"
                            >
                                <span
                                    >Prepared by:
                                    {{
                                        row.people?.prepared?.name ?? '—'
                                    }}</span
                                ><span
                                    >Approved by:
                                    {{
                                        row.people?.approved?.name ?? '—'
                                    }}</span
                                >
                            </p>
                        </div>
                        <a
                            :href="`/inventory/purchase-orders/${row.publicId}/print`"
                            class="inline-flex min-h-11 items-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent lg:min-h-9"
                            :aria-label="`Print purchase order ${row.number}`"
                            >Print PO</a
                        >
                    </section>
                </aside>
                </div></div>
                <Dialog v-model:open="poDialogOpen">
                    <DialogContent
                        class="confirm-card form-card sm:max-w-[768px]"
                        @escape-key-down="keepDialogWhileListOpen"
                    >
                        <DialogTitle
                            >New purchase order<span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                                >Draft</span
                            ></DialogTitle
                        >
                        <ConfirmHero
                            label="Purchase order"
                            :value="
                                supplierOptions.find(
                                    (o) => o.value === purchaseOrder.supplier,
                                )?.label ?? 'New order'
                            "
                            detail="Someone else approves it before it goes out"
                        />
                        <form
                            v-if="operations.permissions.createPurchaseOrders"
                            @submit.prevent="createPurchaseOrder"
                        >
                            <div class="form-panel">
                                <DialogDescription class="sr-only"
                                    >Someone else approves it before it goes to
                                    the supplier.</DialogDescription
                                >
                                <div
                                    class="min-h-0 min-w-0 flex-1 space-y-3 overflow-x-hidden overflow-y-auto"
                                >
                                    <section
                                        class="grid gap-3 rounded-[14px] border bg-card p-4 sm:grid-cols-2"
                                        aria-labelledby="po-order"
                                    >
                                        <h3
                                            id="po-order"
                                            class="text-[15px] font-semibold sm:col-span-2"
                                        >
                                            Order
                                        </h3>
                                        <InventorySearchSelect
                                            v-model="purchaseOrder.supplier"
                                            label="Supplier"
                                            :options="supplierOptions"
                                            kind="suppliers"
                                            context="operations"
                                            :expected-branch-id="
                                                operations.expectedBranchId
                                            "
                                        />
                                        <InventorySearchSelect
                                            v-model="purchaseOrder.destination"
                                            label="Deliver to"
                                            :options="locationOptions"
                                            kind="locations"
                                            context="operations"
                                            :expected-branch-id="
                                                operations.expectedBranchId
                                            "
                                        />
                                    </section>
                                    <fieldset
                                        class="min-w-0 space-y-3 rounded-[14px] border bg-card p-4 [&>legend]:float-left [&>legend]:mb-3 [&>legend]:w-full [&>legend]:p-0 [&>legend+*]:clear-both"
                                    >
                                        <legend
                                            class="px-1 text-[15px] font-semibold"
                                        >
                                            Lines
                                        </legend>
                                        <p
                                            v-if="
                                                operations.permissions.viewCost
                                            "
                                            id="po-estimate-help"
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            Estimated cost is for one stock unit
                                            (for example one tablet), not one
                                            box.
                                        </p>
                                        <div
                                            v-for="(
                                                line, index
                                            ) in purchaseOrder.lines"
                                            :key="line.key"
                                            class="grid min-w-0 gap-2 rounded-[10px] bg-card-quiet p-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.3fr)_auto] sm:items-start"
                                        >
                                            <p
                                                class="text-[13px] font-semibold sm:col-span-4"
                                            >
                                                Order line {{ index + 1 }}
                                            </p>
                                            <InventorySearchSelect
                                                v-model="line.sku"
                                                label="SKU"
                                                :options="skuOptions"
                                                kind="skus"
                                                context="operations"
                                                :expected-branch-id="
                                                    operations.expectedBranchId
                                                "
                                            />
                                            <div class="space-y-1">
                                                <label
                                                    :for="`po-qty-${index}`"
                                                    class="block text-[13px] font-medium text-muted-foreground"
                                                    >Quantity</label
                                                >
                                                <Input
                                                    :id="`po-qty-${index}`"
                                                    v-model="line.quantity"
                                                    :aria-label="`Ordered quantity ${index + 1}`"
                                                    placeholder="0"
                                                    inputmode="decimal"
                                                    class="min-h-11 lg:min-h-9"
                                                    required
                                                />
                                            </div>
                                            <!-- STK-48: estimated cost is cost, so only a cost-view holder sees or types it. -->
                                            <div
                                                v-if="
                                                    operations.permissions
                                                        .viewCost
                                                "
                                                class="space-y-1"
                                            >
                                                <label
                                                    :for="`po-cost-${index}`"
                                                    class="block text-[13px] font-medium text-muted-foreground"
                                                    >Cost per stock unit
                                                    (RM)</label
                                                >
                                                <Input
                                                    :id="`po-cost-${index}`"
                                                    v-model="
                                                        line.estimatedUnitCostRm
                                                    "
                                                    :aria-label="`Estimated cost per stock unit RM ${index + 1}`"
                                                    aria-describedby="po-estimate-help"
                                                    placeholder="0.00"
                                                    type="number"
                                                    inputmode="decimal"
                                                    class="min-h-11 lg:min-h-9"
                                                    min="0"
                                                    step="0.01"
                                                />
                                            </div>
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                class="min-h-11 rounded-full border-0 bg-muted hover:bg-muted/70 sm:self-end lg:min-h-9"
                                                :disabled="
                                                    purchaseOrder.lines
                                                        .length === 1
                                                "
                                                @click="
                                                    removePurchaseOrderLine(
                                                        index,
                                                    )
                                                "
                                                >Remove</Button
                                            >
                                        </div>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            class="min-h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:min-h-9"
                                            :disabled="busy"
                                            @click="addPurchaseOrderLine"
                                            >Add PO line</Button
                                        >
                                    </fieldset>
                                </div>
                            </div>
                            <div class="confirm-actions">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    @click="poDialogOpen = false"
                                    >Cancel</Button
                                >
                                <Button type="submit" :disabled="busy"
                                    >Create PO draft</Button
                                >
                            </div>
                        </form></DialogContent
                    >
                </Dialog>
                <ReceivingReviews
                    v-show="receiveTab === 'problems'"
                    class="col-span-full"
                    :branch-id="operations.expectedBranchId"
                    :nonce="receiptMemoryContext.sessionNonce"
                />
            </section>

            <section
                v-show="shows('transfers')"
                class="grid min-w-0 items-start gap-x-4 gap-y-3 rounded-xl bg-card p-4 shadow-card"
                :class="
                    transferTable
                        ? 'rounded-[18px]! p-[18px]! ring-1 ring-foreground/[0.04]'
                        : 'lg:grid-cols-[260px_minmax(0,1fr)] xl:grid-cols-[260px_minmax(0,1fr)_300px]'
                "
                data-testid="transfer-layout"
            >
                <div
                    v-if="transferTable"
                    v-show="!staffIncoming"
                    class="col-span-full"
                >
                    <h2 class="text-base font-bold">
                        Transfers from Central store
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Each branch counts what arrives. Stock is added to the
                        branch only after the count.
                    </p>
                </div>
                <h3
                    v-else
                    class="col-span-full text-[17px] font-semibold tracking-tight"
                >
                    Stock requests and transfers
                </h3>
                <div
                    v-if="staffIncoming"
                    class="col-span-full flex flex-col gap-3"
                    data-testid="staff-incoming-head"
                >
                    <div
                        class="relative inline-flex w-fit max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                        role="group"
                        aria-label="Incoming or my requests"
                    >
                        <SlidingPill />
                        <button
                            v-for="view in [
                                {
                                    key: 'incoming' as const,
                                    label: 'Incoming',
                                    count: transferRows.filter(
                                        (r) => r.status === 'dispatched',
                                    ).length,
                                },
                                {
                                    key: 'mine' as const,
                                    label: 'My requests',
                                    count: myRequests.filter(
                                        (r) => r.status === 'requested',
                                    ).length,
                                },
                            ]"
                            :key="view.key"
                            type="button"
                            :aria-pressed="incomingView === view.key"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3 text-xs font-semibold whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                            :class="
                                incomingView === view.key
                                    ? 'text-foreground'
                                    : 'text-[#6e6e73] hover:text-foreground dark:text-muted-foreground'
                            "
                            @click="incomingView = view.key"
                        >
                            {{ view.label }}
                            <span
                                v-if="view.count"
                                class="rounded-full bg-primary px-1.5 py-px text-[11px] font-medium text-primary-foreground tabular-nums"
                                >{{ view.count }}</span
                            >
                        </button>
                    </div>
                    <div
                        v-if="storeDay"
                        class="rounded-[14px] bg-black/[0.03] px-3.5 py-2.5 dark:bg-white/5"
                        data-testid="incoming-request-day"
                    >
                        <p class="text-[15px] font-bold">
                            Request day: {{ storeDay.dayName }}
                        </p>
                        <p
                            class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Branches send store requests on
                            {{ storeDay.dayName }}. A request on another day
                            still goes through, with a warning. KPJaya reminds
                            the requesters the day before.
                        </p>
                    </div>
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <h2 class="text-base font-bold">
                                {{
                                    incomingView === 'mine'
                                        ? 'My requests'
                                        : 'Incoming to this branch'
                                }}
                            </h2>
                            <p
                                class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                            >
                                {{
                                    incomingView === 'mine'
                                        ? 'Need stock before the weekly request day? Send an urgent request to HQ.'
                                        : 'Each branch counts what arrives. Stock is added to the branch only after the count.'
                                }}
                            </p>
                        </div>
                        <button
                            v-if="
                                incomingView === 'mine' &&
                                operations.permissions.createRequests
                            "
                            type="button"
                            class="inline-flex min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                            data-testid="incoming-request-stock"
                            @click="requestFormOpen = true"
                        >
                            + Request stock
                        </button>
                    </div>
                    <table
                        v-if="incomingView === 'mine'"
                        class="w-full border-collapse text-[13px]"
                        data-testid="my-requests-table"
                    >
                        <thead>
                            <tr>
                                <th
                                    v-for="heading in [
                                        'Request',
                                        'Items',
                                        'Date',
                                        'Status',
                                    ]"
                                    :key="heading"
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    {{ heading }}
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    <span class="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="myRequests.length === 0">
                                <td
                                    colspan="5"
                                    class="px-1.5 py-[9px] text-muted-foreground"
                                >
                                    No store request from this branch yet.
                                </td>
                            </tr>
                            <tr
                                v-for="row in myRequests"
                                :key="`mine-${row.publicId}`"
                                class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                            >
                                <td
                                    class="px-1.5 py-[9px] align-middle font-semibold whitespace-nowrap"
                                >
                                    {{ row.number }}
                                </td>
                                <td
                                    class="px-1.5 py-[9px] align-middle text-xs"
                                >
                                    {{ transferItems(row) }}
                                </td>
                                <td
                                    class="px-1.5 py-[9px] align-middle whitespace-nowrap"
                                >
                                    {{ row.requestedOn ?? '—' }}
                                </td>
                                <td class="px-1.5 py-[9px] align-middle">
                                    <span
                                        class="inline-flex rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                        :class="transferChip(row).tone"
                                        :title="
                                            row.rejectionReason ?? undefined
                                        "
                                        >{{ transferChip(row).label }}</span
                                    >
                                </td>
                                <td
                                    class="px-1.5 py-[9px] text-right align-middle"
                                >
                                    <button
                                        v-if="row.canWithdraw"
                                        type="button"
                                        class="inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 disabled:opacity-60 lg:min-h-0"
                                        :disabled="busy"
                                        :aria-label="`Withdraw ${row.number}`"
                                        data-testid="request-withdraw"
                                        @click="withdrawRequest(row)"
                                    >
                                        Withdraw
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-show="!transferTable"
                    class="col-span-full grid grid-cols-3 gap-2"
                    data-testid="transfer-tiles"
                >
                    <div
                        v-for="tile in transferTiles"
                        :key="tile.label"
                        class="rounded-[10px] bg-card-quiet px-3 py-2"
                    >
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ tile.label }}
                        </p>
                        <p class="text-lg font-semibold tabular-nums">
                            {{ tile.count }}
                        </p>
                    </div>
                </div>
                <div
                    v-if="!staffIncoming"
                    class="col-span-full flex flex-wrap items-center justify-between gap-2"
                >
                    <div
                        v-if="!transferTable"
                        class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                        role="group"
                        aria-label="Filter transfers"
                    >
                        <SlidingPill />
                        <button
                            v-for="tab in transferTabs"
                            :key="tab.key"
                            type="button"
                            :aria-pressed="transferTab === tab.key"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                            :class="
                                transferTab === tab.key
                                    ? 'font-semibold text-foreground'
                                    : ''
                            "
                            @click="transferTab = tab.key"
                        >
                            {{ tab.label }} ({{ tab.count }})
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <ActionLink
                            v-if="canViewCentralStore && !transferTable"
                            href="/inventory/central-store"
                            variant="outline"
                            class="min-h-11 lg:min-h-9"
                            data-testid="central-store-link"
                            >Central store</ActionLink
                        >
                        <Button
                            v-if="operations.permissions.createRequests"
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="requestFormOpen = true"
                            >Request stock</Button
                        >
                    </div>
                </div>
                <div
                    v-if="transferTable"
                    v-show="!staffIncoming || incomingView === 'incoming'"
                    class="col-span-full overflow-x-auto"
                    data-testid="transfer-table"
                >
                    <table class="w-full text-left text-[13px]">
                        <thead>
                            <tr>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Transfer DO
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    To
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Items
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Sent
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Status
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    <span class="sr-only">Open</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="transferRows.length === 0">
                                <td
                                    colspan="6"
                                    class="px-1.5 py-[9px] text-muted-foreground"
                                >
                                    Nothing on the way.
                                </td>
                            </tr>
                            <tr
                                v-for="row in transferRows"
                                :key="`transfer-row-${row.publicId}`"
                                class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                            >
                                <td
                                    class="px-1.5 py-[9px] font-semibold whitespace-nowrap"
                                >
                                    {{ row.number }}
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    {{ row.destination }}
                                </td>
                                <td class="px-1.5 py-[9px] text-xs">
                                    {{ transferItems(row) }}
                                </td>
                                <td class="px-1.5 py-[9px] whitespace-nowrap">
                                    {{ row.sentOn ?? '—' }}
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    <span
                                        class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                        :class="transferChip(row).tone"
                                        >{{ transferChip(row).label }}</span
                                    >
                                </td>
                                <td class="px-1.5 py-[9px] text-right">
                                    <Button
                                        type="button"
                                        class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                        :class="
                                            staffIncoming &&
                                            row.status === 'dispatched'
                                                ? '!border-0 !bg-[#006ae0] !text-white hover:!bg-[#006ae0]/90'
                                                : ''
                                        "
                                        :aria-label="`Open ${row.number}`"
                                        @click="openTransferRow(row.publicId)"
                                        >{{
                                            staffIncoming &&
                                            row.status === 'dispatched'
                                                ? 'Count on arrival'
                                                : 'Open'
                                        }}</Button
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <ul
                    v-else-if="operations.stockRequests.length"
                    class="flex min-w-0 flex-col gap-0.5 rounded-[10px] bg-card-quiet p-1.5"
                    aria-label="Stock Requests & Transfers"
                >
                    <li
                        v-for="row in transferRows"
                        :key="`transfer-pick-${row.publicId}`"
                    >
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-2.5 py-2 text-left transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedStockRequestId === row.publicId
                                    ? 'bg-info-wash'
                                    : ''
                            "
                            :aria-current="
                                selectedStockRequestId === row.publicId
                                    ? 'true'
                                    : undefined
                            "
                            data-testid="transfer-pick"
                            @click="pickedStockRequestId = row.publicId"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium break-words">{{
                                    row.number
                                }}</span>
                                <span
                                    class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] break-words text-muted-foreground"
                                    ><StatusBadge :status="row.status" /><span
                                        >{{ row.source }} →
                                        {{ row.destination }}</span
                                    ></span
                                >
                            </span>
                        </button>
                    </li>
                </ul>
                <!-- prettier-ignore -->
                <div v-show="!transferTable || transferOpen" :class="transferTable ? 'fixed inset-0 z-50 overflow-y-auto bg-black/40 p-4 sm:p-8' : 'contents'" :role="transferTable ? 'dialog' : undefined" :aria-modal="transferTable ? 'true' : undefined" aria-label="Transfer" data-testid="transfer-popup" @keydown.esc="transferOpen = false" @click.self="transferOpen = false"><div :class="transferTable ? receiveOnly ? 'mx-auto grid max-w-[760px] items-start gap-3 rounded-[22px] bg-card px-5 py-4 shadow-[0_18px_50px_rgba(0,0,0,0.18)]' : 'mx-auto grid max-w-5xl items-start gap-3 rounded-[22px] bg-card p-4 shadow-[0_18px_50px_rgba(0,0,0,0.18)] lg:grid-cols-[minmax(0,1fr)_280px]' : 'contents'"><div v-if="transferTable" class="flex justify-end lg:col-span-2"><Button type="button" variant="outline" size="sm" class="min-h-11 rounded-full lg:min-h-8" @click="transferOpen = false">Close</Button></div>
                <article
                    v-for="row in operations.stockRequests"
                    v-show="selectedStockRequestId === row.publicId"
                    :key="row.publicId"
                    :id="`stock-request-${row.publicId}`"
                    class="@container min-w-0 scroll-mt-4 space-y-2 rounded-[10px] border border-border p-3.5"
                >
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span
                            class="text-lg font-semibold tracking-tight break-words"
                            >{{ row.number }}</span
                        ><StatusBadge :status="row.status" />
                    </div>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ row.source }} → {{ row.destination }}
                    </p>
                    <table
                        v-if="row.lines.length"
                        class="w-full text-sm @max-[420px]:block"
                        data-testid="transfer-lines"
                    >
                        <caption class="sr-only">
                            Lines of
                            {{
                                row.number
                            }}
                        </caption>
                        <thead class="@max-[420px]:sr-only">
                            <tr
                                class="text-left text-[12.5px] text-muted-foreground"
                            >
                                <th scope="col" class="py-1 pr-2 font-semibold">
                                    Item
                                </th>
                                <th
                                    scope="col"
                                    class="py-1 pr-2 text-right font-semibold"
                                >
                                    Requested
                                </th>
                                <th
                                    scope="col"
                                    class="py-1 pr-2 text-right font-semibold"
                                >
                                    Sent
                                </th>
                                <th
                                    scope="col"
                                    class="py-1 text-right font-semibold"
                                >
                                    Received
                                </th>
                            </tr>
                        </thead>
                        <tbody class="@max-[420px]:block">
                            <tr
                                v-for="line in row.lines"
                                :key="`transfer-line-${line.publicId}`"
                                class="border-b border-border align-top last:border-0 @max-[420px]:block @max-[420px]:py-2"
                            >
                                <td class="py-2 pr-2 break-words">
                                    <span class="block font-medium">{{
                                        line.item ?? line.sku
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ line.sku
                                        }}<template v-if="line.batch">
                                            · {{ line.batch }}</template
                                        ></span
                                    >
                                </td>
                                <td
                                    data-label="Requested"
                                    class="py-2 pr-2 text-right whitespace-nowrap tabular-nums @max-[420px]:flex @max-[420px]:justify-between @max-[420px]:gap-2 @max-[420px]:py-0.5 @max-[420px]:pr-0 @max-[420px]:text-left @max-[420px]:before:text-[12.5px] @max-[420px]:before:text-muted-foreground @max-[420px]:before:content-[attr(data-label)]"
                                >
                                    {{
                                        transferQuantity(
                                            line.requestedQuantity,
                                            line.stockUnit,
                                        )
                                    }}
                                </td>
                                <td
                                    data-label="Sent"
                                    class="py-2 pr-2 text-right whitespace-nowrap tabular-nums @max-[420px]:flex @max-[420px]:justify-between @max-[420px]:gap-2 @max-[420px]:py-0.5 @max-[420px]:pr-0 @max-[420px]:text-left @max-[420px]:before:text-[12.5px] @max-[420px]:before:text-muted-foreground @max-[420px]:before:content-[attr(data-label)]"
                                >
                                    {{
                                        line.dispatchReason &&
                                        Number(line.dispatchedQuantity) === 0
                                            ? 'Not sent'
                                            : transferQuantity(
                                                  line.dispatchedQuantity,
                                                  line.stockUnit,
                                              )
                                    }}
                                </td>
                                <td
                                    data-label="Received"
                                    class="py-2 text-right whitespace-nowrap tabular-nums @max-[420px]:flex @max-[420px]:justify-between @max-[420px]:gap-2 @max-[420px]:py-0.5 @max-[420px]:text-left @max-[420px]:before:text-[12.5px] @max-[420px]:before:text-muted-foreground @max-[420px]:before:content-[attr(data-label)]"
                                >
                                    {{
                                        transferQuantity(
                                            line.receivedQuantity,
                                            line.stockUnit,
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="flex flex-wrap gap-2.5">
                        <Button
                            v-if="canRequest(row, 'decide')"
                            size="sm"
                            variant="secondary"
                            class="min-h-11 lg:min-h-9"
                            @click="decideStockRequest(row, 'reject')"
                            >Reject</Button
                        >
                        <Button
                            v-if="canRequest(row, 'decide')"
                            size="sm"
                            class="min-h-11 lg:min-h-9"
                            @click="decideStockRequest(row, 'approve')"
                            >Approve</Button
                        >
                    </div>
                    <TransferReceiptForm
                        v-if="canRequest(row, 'receive')"
                        :row="row"
                        :busy="busy"
                        :can-ask-rest="operations.permissions.createRequests"
                        @ask-rest="(lines) => askForRest(row, lines)"
                        @submit="
                            (lines, differences, retryKey) =>
                                confirmStockRequestReceipt(
                                    row,
                                    lines,
                                    differences,
                                    retryKey,
                                )
                        "
                    />
                    <StockRequestDispatchForm
                        v-if="canRequest(row, 'dispatch')"
                        :row="row"
                        :batches="dispatchBatch"
                        :busy="busy"
                        @submit="(lines) => dispatchStockRequest(row, lines)"
                    >
                        <template #batch="{ line }">
                            <InventorySearchSelect
                                v-model="dispatchBatch[line.publicId]"
                                label="Dispatch batch"
                                :options="batchOptions(line.skuPublicId)"
                                kind="batches"
                                context="operations"
                                :expected-branch-id="
                                    operations.expectedBranchId
                                "
                                :sku="line.skuPublicId"
                            />
                        </template>
                    </StockRequestDispatchForm>
                </article>
                <aside
                    v-for="row in operations.stockRequests"
                    v-show="selectedStockRequestId === row.publicId"
                    :key="`transfer-side-${row.publicId}`"
                    class="flex min-w-0 flex-col gap-3 lg:col-start-2 xl:col-start-auto"
                    :aria-label="`${row.number} differences`"
                >
                    <section
                        v-if="openTransferDifferences.length"
                        class="flex flex-col gap-1 rounded-[10px] border border-border p-3.5"
                        data-testid="transfer-open-differences"
                    >
                        <h4 class="text-[15px] font-semibold">
                            Open differences
                        </h4>
                        <button
                            v-for="item in openTransferDifferences"
                            :key="item.publicId"
                            type="button"
                            class="flex min-h-11 w-full items-center justify-between gap-2 rounded-[10px] px-2 py-1.5 text-left hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                item.request === row.publicId
                                    ? 'bg-info-wash'
                                    : ''
                            "
                            @click="pickedStockRequestId = item.request"
                        >
                            <span class="min-w-0">
                                <span class="block font-medium break-words">{{
                                    item.number
                                }}</span>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ item.kind }} · {{ item.sku }}</span
                                >
                            </span>
                            <span
                                class="font-semibold whitespace-nowrap tabular-nums"
                                >{{
                                    transferQuantity(item.quantity, item.unit)
                                }}</span
                            >
                        </button>
                    </section>
                    <TransferDifferences
                        :differences="row.differences ?? []"
                        :number="row.number"
                        :busy="busy"
                        @resolve="
                            (difference, outcome, reference, retryKey) =>
                                confirmTransferDifference(
                                    row,
                                    difference,
                                    outcome,
                                    reference,
                                    retryKey,
                                )
                        "
                    />
                </aside>
                </div></div>
                <!-- Owner, 22 Dec 2026 ("fix bagi sama mcm prototype"): Request stock is a centred pop-up. -->
                <Dialog
                    v-if="operations.permissions.createRequests"
                    v-model:open="requestFormOpen"
                >
                    <DialogContent
                        class="confirm-card form-card sm:max-w-[600px]"
                        data-testid="store-request-dialog"
                    >
                        <template v-if="storeAskMode">
                            <DialogTitle>Request stock</DialogTitle
                            ><ConfirmHero
                                label="From Central store (HQ)"
                                :value="
                                    storeAskLines.length
                                        ? `${storeAskLines.length} ${storeAskLines.length === 1 ? 'item' : 'items'}`
                                        : 'New request'
                                "
                                :detail="
                                    [
                                        ownLocations.find(
                                            (l) => l.publicId === storeAsk.to,
                                        )?.name
                                            ? `To ${ownLocations.find((l) => l.publicId === storeAsk.to)?.name}`
                                            : '',
                                        'HQ sends it on a transfer DO',
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                "
                            />
                            <div class="form-panel">
                                <DialogDescription
                                    >From the Central store. HQ sends it on a
                                    transfer DO, or gives a reason if it
                                    cannot.</DialogDescription
                                >
                                <div
                                    class="flex flex-wrap items-center gap-3 rounded-[14px] bg-black/[0.04] px-3 py-2.5 dark:bg-white/[0.06]"
                                >
                                    <div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            From
                                        </div>
                                        <div class="text-[13px] font-semibold">
                                            Central store (HQ)
                                        </div>
                                    </div>
                                    <ArrowRight
                                        class="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <div>
                                        <OperationalSelect
                                            v-model="storeAsk.to"
                                            label="To"
                                            :options="
                                                ownLocations.map(
                                                    (location) => ({
                                                        value: location.publicId,
                                                        label:
                                                            location.name ?? '',
                                                    }),
                                                )
                                            "
                                            trigger-class="w-[200px]! lg:h-[34px]! text-[13px]"
                                            data-testid="store-ask-to"
                                        />
                                    </div>
                                </div>
                                <div
                                    v-if="storeAskDayNote"
                                    class="text-xs text-muted-foreground"
                                    data-testid="store-off-day-warning"
                                >
                                    {{ storeAskDayNote }}
                                </div>
                                <div data-testid="store-ask-low">
                                    <div class="text-xs font-bold">
                                        Running low here
                                    </div>
                                    <p
                                        v-if="lowHere.length === 0"
                                        class="py-2 text-[13px] text-muted-foreground"
                                    >
                                        Nothing is at or below its reorder level
                                        here.
                                    </p>
                                    <label
                                        v-for="row in lowHere"
                                        :key="row.skuPublicId"
                                        class="flex items-center gap-2.5 border-t border-black/[0.07] py-2 dark:border-white/10"
                                    >
                                        <input
                                            v-model="
                                                storeAsk.ticked[row.skuPublicId]
                                            "
                                            type="checkbox"
                                            class="size-4 accent-[#006ae0]"
                                        />
                                        <span class="min-w-0 flex-1">
                                            <span
                                                class="block truncate text-[13px] font-semibold"
                                                >{{ row.item }}</span
                                            >
                                            <span
                                                class="block text-xs text-muted-foreground"
                                                >{{ trimQty(row.onHand) }} left
                                                · reorder at
                                                {{
                                                    trimQty(row.reorderLevel)
                                                }}</span
                                            >
                                        </span>
                                        <span
                                            class="rounded-full bg-[#fff4dc] px-[9px] py-0.5 text-xs font-semibold text-[#8a5a00] dark:bg-amber-400/15 dark:text-amber-300"
                                            >{{
                                                Number(row.onHand) === 0
                                                    ? 'Out'
                                                    : 'Low'
                                            }}</span
                                        >
                                        <input
                                            v-model="
                                                storeAsk.qty[row.skuPublicId]
                                            "
                                            :aria-label="`Quantity of ${row.item}`"
                                            inputmode="decimal"
                                            class="h-11 w-16 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card text-center text-[13px] font-semibold lg:h-[34px] dark:border-white/25"
                                        />
                                    </label>
                                    <div
                                        v-for="(line, index) in storeAsk.extra"
                                        :key="line.key"
                                        class="flex items-center gap-2.5 border-t border-black/[0.07] py-2 dark:border-white/10"
                                    >
                                        <span
                                            class="min-w-0 flex-1 truncate text-[13px] font-semibold"
                                            >{{ skuLabel(line.sku) }}</span
                                        >
                                        <input
                                            v-model="line.quantity"
                                            :aria-label="`Quantity of ${skuLabel(line.sku)}`"
                                            inputmode="decimal"
                                            placeholder="Qty"
                                            class="h-11 w-16 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card text-center text-[13px] font-semibold lg:h-[34px] dark:border-white/25"
                                        />
                                        <button
                                            type="button"
                                            class="px-1 text-muted-foreground hover:text-foreground"
                                            :aria-label="`Remove ${skuLabel(line.sku)}`"
                                            @click="
                                                storeAsk.extra.splice(index, 1)
                                            "
                                        >
                                            <X
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                </div>
                                <InventorySearchSelect
                                    v-model="storeAsk.add"
                                    label="Add another product"
                                    :options="skuOptions"
                                    kind="skus"
                                    context="operations"
                                    :expected-branch-id="
                                        operations.expectedBranchId
                                    "
                                />
                            </div>
                            <div class="confirm-actions">
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="requestFormOpen = false"
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="button"
                                    :disabled="
                                        busy || storeAskLines.length === 0
                                    "
                                    data-testid="store-ask-send"
                                    @click="sendStoreAsk"
                                >
                                    Send request<template
                                        v-if="storeAskLines.length"
                                    >
                                        · {{ storeAskLines.length }}
                                        {{
                                            storeAskLines.length === 1
                                                ? 'item'
                                                : 'items'
                                        }}</template
                                    >
                                </Button>
                            </div>
                        </template>
                        <template v-else>
                            <DialogTitle>Request stock</DialogTitle
                            ><ConfirmHero
                                label="Stock request"
                                :value="`${stockRequest.lines.length} ${stockRequest.lines.length === 1 ? 'item' : 'items'}`"
                                detail="HQ sends it on a transfer DO"
                            />
                            <form
                                id="store-request"
                                @submit.prevent="createStockRequest"
                            >
                                <div class="form-panel">
                                    <DialogDescription
                                        >Request stock from the Central store.
                                        HQ sends it on a transfer DO, or gives a
                                        reason if it cannot.</DialogDescription
                                    >
                                    <div
                                        class="grid min-w-0 gap-2 sm:grid-cols-2"
                                    >
                                        <div
                                            v-if="storeOffDayWarning"
                                            role="status"
                                            class="flex gap-2 rounded-[10px] border border-warning/25 bg-warning-wash px-3 py-2 text-[13px] text-warning-strong sm:col-span-2"
                                            data-testid="store-off-day-warning"
                                        >
                                            <AlertTriangle
                                                class="mt-0.5 size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span>{{
                                                storeOffDayWarning
                                            }}</span>
                                        </div>
                                        <InventorySearchSelect
                                            v-model="stockRequest.source"
                                            label="Source location"
                                            :options="locationOptions"
                                            kind="locations"
                                            context="operations"
                                            :expected-branch-id="
                                                operations.expectedBranchId
                                            "
                                        />
                                        <InventorySearchSelect
                                            v-model="stockRequest.destination"
                                            label="Destination location"
                                            :options="locationOptions"
                                            kind="locations"
                                            context="operations"
                                            :expected-branch-id="
                                                operations.expectedBranchId
                                            "
                                        />
                                        <fieldset
                                            v-for="(
                                                line, index
                                            ) in stockRequest.lines"
                                            :key="line.key"
                                            class="grid gap-2 rounded-[10px] bg-card-quiet p-3 sm:col-span-2 sm:grid-cols-[1fr_1fr_auto]"
                                        >
                                            <legend
                                                class="px-1 text-[13px] font-semibold"
                                            >
                                                Request line {{ index + 1 }}
                                            </legend>
                                            <InventorySearchSelect
                                                v-model="line.sku"
                                                :label="`Requested SKU ${index + 1}`"
                                                :options="skuOptions"
                                                kind="skus"
                                                context="operations"
                                                :expected-branch-id="
                                                    operations.expectedBranchId
                                                "
                                            />
                                            <div class="flex flex-col gap-1">
                                                <Input
                                                    v-model="line.quantity"
                                                    :aria-label="`Requested quantity ${index + 1}`"
                                                    :aria-describedby="
                                                        sourceStockText(
                                                            String(line.sku),
                                                        )
                                                            ? `source-stock-${line.key}`
                                                            : undefined
                                                    "
                                                    placeholder="Quantity"
                                                    required
                                                />
                                                <p
                                                    v-if="
                                                        sourceStockText(
                                                            String(line.sku),
                                                        )
                                                    "
                                                    :id="`source-stock-${line.key}`"
                                                    class="text-[12px] text-muted-foreground"
                                                    data-testid="source-stock"
                                                >
                                                    {{
                                                        sourceStockText(
                                                            String(line.sku),
                                                        )
                                                    }}
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                :disabled="
                                                    stockRequest.lines
                                                        .length === 1
                                                "
                                                @click="
                                                    removeStockRequestLine(
                                                        index,
                                                    )
                                                "
                                                >Remove</Button
                                            >
                                        </fieldset>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            :disabled="busy"
                                            @click="addStockRequestLine"
                                            >Add request line</Button
                                        >
                                    </div>
                                </div>
                                <div class="confirm-actions">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        @click="requestFormOpen = false"
                                        >Cancel</Button
                                    ><!-- prettier-ignore --><Button type="submit" :disabled="busy">Send request</Button>
                                </div>
                            </form>
                        </template>
                    </DialogContent>
                </Dialog>
            </section>
        </div>

        <!-- STK-66b (owner, 15 Dec 2026): the old read-only Stocktake and Manual adjustment history boxes are gone;
             counts and write-offs live on their own Stock pages. -->
        <div
            v-show="shows('receive') && receiveTab === 'reorder'"
            class="grid gap-4 lg:grid-cols-2"
        >
            <section
                v-show="receiveTab === 'reorder'"
                class="grid gap-x-6 gap-y-3 rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04] lg:col-span-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]"
                data-testid="reorder-levels"
            >
                <h3
                    class="col-span-full text-[17px] font-semibold tracking-tight"
                >
                    Reorder levels
                </h3>
                <form
                    v-if="operations.permissions.manageReorder"
                    class="space-y-2 self-start rounded-[18px] bg-card-quiet p-3"
                    @submit.prevent="saveReorder"
                >
                    <InventorySearchSelect
                        v-model="reorder.location"
                        label="Location"
                        :options="locationOptions"
                        kind="locations"
                        context="operations"
                        :expected-branch-id="operations.expectedBranchId"
                    /><InventorySearchSelect
                        v-model="reorder.sku"
                        label="SKU"
                        :options="skuOptions"
                        kind="skus"
                        context="operations"
                        :expected-branch-id="operations.expectedBranchId"
                    />
                    <label class="grid gap-1 text-sm"
                        ><span>Reorder level</span>
                        <Input
                            v-model="reorder.level"
                            inputmode="decimal"
                            required
                        />
                    </label>
                    <label class="grid gap-1 text-sm"
                        ><span>Maximum (optional)</span>
                        <Input
                            v-model="reorder.max"
                            inputmode="decimal"
                            aria-describedby="reorder-max-help reorder-max-error"
                            :aria-invalid="
                                reorderErrors.max_level ? true : undefined
                            "
                        />
                    </label>
                    <p
                        id="reorder-max-help"
                        class="text-xs text-muted-foreground"
                    >
                        With a maximum, reorder suggestions fill up to it. Leave
                        blank to remove any maximum.
                    </p>
                    <InputError
                        id="reorder-max-error"
                        :message="reorderErrors.max_level"
                    />
                    <Button
                        type="submit"
                        :disabled="
                            busy || reorder.loading || reorder.loadFailed
                        "
                        >Save level</Button
                    >
                </form>
                <div class="min-w-0 space-y-2">
                    <p class="text-xs text-muted-foreground">
                        Up to 100 low-stock entries and 100 near-expiry batches
                        are shown. Use the Stock and Batches tabs to search the
                        full inventory.
                    </p>
                    <p
                        v-if="operations.lowStock.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No SKU is at or below its reorder level.
                    </p>
                    <div
                        v-for="row in operations.lowStock"
                        :key="`${row.location}-${row.sku}`"
                        class="rounded-xl border border-warning/25 bg-warning-wash p-2 text-sm text-warning"
                    >
                        <strong>{{ row.sku }}</strong> ·
                        {{ lineQuantity(row.availableQuantity) }} left · reorder
                        at
                        {{ lineQuantity(row.reorderLevel) }}
                        <template v-if="row.maxLevel !== null">
                            · fill up to {{ lineQuantity(row.maxLevel) }}
                        </template>
                    </div>
                    <h4 class="pt-2 text-sm font-semibold">
                        Expiring in 90 days
                    </h4>
                    <p
                        v-if="operations.expiringBatches.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No available branch batch is nearing expiry.
                    </p>
                    <div
                        v-for="row in operations.expiringBatches"
                        :key="`${row.sku}-${row.batch}-${row.location}`"
                        class="space-y-1 rounded-xl border bg-card-quiet p-2 text-xs break-words whitespace-normal"
                    >
                        {{ row.sku }} · {{ row.batch }} · expires
                        {{ formatDate(row.expiryDate) }}
                        <span class="block break-words whitespace-normal">
                            Location: {{ row.location }} ·
                            {{ lineQuantity(row.quantity) }} in stock
                        </span>
                    </div>
                </div>
            </section>
        </div>

        <OperationalConfirmDialog
            :open="pendingConfirmation !== null"
            :title="pendingConfirmation?.title ?? ''"
            :description="pendingConfirmation?.description ?? ''"
            :hero="pendingConfirmation?.hero"
            :confirm-label="pendingConfirmation?.confirmLabel ?? 'Confirm'"
            :destructive="pendingConfirmation?.destructive"
            :processing="busy"
            @update:open="(open) => !open && (pendingConfirmation = null)"
            @confirm="confirmPendingAction"
        >
            <template #icon><Boxes class="size-5" /></template>
        </OperationalConfirmDialog>
        <OperationalConfirmDialog
            :open="shortClose.row !== null"
            title="Close the rest of this order?"
            description="Nothing more will be received on this order. Stock already received stays as it is, and no money changes."
            :hero="{
                label: 'Purchase order',
                value: shortClose.row?.number,
                detail: shortClose.row?.supplier,
            }"
            confirm-label="Close the rest"
            :processing="busy"
            :error="shortClose.row ? (operationError ?? '') : ''"
            @update:open="(open) => !open && (shortClose.row = null)"
            @confirm="submitShortClose"
        >
            <template #icon><Boxes class="size-5" /></template>
            <div class="space-y-3" data-testid="short-close-form">
                <ul class="space-y-1 text-sm">
                    <li
                        v-for="line in shortClose.row?.lines ?? []"
                        :key="line.publicId"
                    >
                        <span class="font-medium">{{
                            line.item ?? line.sku
                        }}</span>
                        <span v-if="line.item" class="text-muted-foreground">
                            · {{ line.sku }}</span
                        >: not delivered
                        {{
                            lineQuantity(
                                line.outstandingQuantity,
                                line.stockUnit,
                            )
                        }}
                    </li>
                </ul>
                <fieldset
                    class="space-y-1"
                    :aria-invalid="shortCloseReasonError !== ''"
                    :aria-describedby="
                        shortCloseReasonError
                            ? 'short-close-reason-error'
                            : undefined
                    "
                >
                    <legend class="mb-1 text-sm font-medium">
                        Why will the rest not come? (required)
                    </legend>
                    <label
                        v-for="(reason, index) in shortCloseReasons"
                        :key="reason.value"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                    >
                        <input
                            :id="index === 0 ? 'short-close-reason' : undefined"
                            v-model="shortClose.reason"
                            type="radio"
                            name="short-close-reason"
                            :value="reason.value"
                            required
                            class="size-4"
                            @change="shortCloseReasonError = ''"
                        />
                        {{ reason.label }}
                    </label>
                    <p
                        v-if="shortCloseReasonError"
                        id="short-close-reason-error"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ shortCloseReasonError }}
                    </p>
                </fieldset>
                <label class="grid gap-1 text-sm" for="short-close-note">
                    <span
                        >Note{{
                            shortClose.reason === 'other'
                                ? ' (required)'
                                : ' (optional)'
                        }}</span
                    >
                    <Input
                        id="short-close-note"
                        v-model="shortClose.note"
                        name="note"
                        maxlength="200"
                        :required="shortClose.reason === 'other'"
                        :aria-invalid="shortCloseNoteError !== ''"
                        :aria-describedby="
                            shortCloseNoteError
                                ? 'short-close-note-error short-close-note-help'
                                : 'short-close-note-help'
                        "
                        class="h-11 lg:h-9"
                        @input="shortCloseNoteError = ''"
                    />
                    <span
                        id="short-close-note-help"
                        class="text-xs text-muted-foreground"
                        >Up to 200 characters.</span
                    >
                    <span
                        v-if="shortCloseNoteError"
                        id="short-close-note-error"
                        role="alert"
                        class="text-sm text-destructive"
                        >{{ shortCloseNoteError }}</span
                    >
                </label>
                <p class="text-sm font-medium" data-testid="short-close-final">
                    This cannot be undone. To get the rest later, raise a new
                    order.
                </p>
            </div>
        </OperationalConfirmDialog>
        <OperationalConfirmDialog
            :open="sendBack.row !== null"
            title="Send this order back?"
            description="The order goes back to draft for the person who prepared it to fix and submit again. Nothing is ordered."
            :hero="{
                label: 'Purchase order',
                value: sendBack.row?.number,
                detail: sendBack.row?.supplier,
            }"
            confirm-label="Send back"
            :processing="busy"
            :error="sendBack.row ? (operationError ?? '') : ''"
            @update:open="(open) => !open && (sendBack.row = null)"
            @confirm="submitSendBack"
        >
            <template #icon><Boxes class="size-5" /></template>
            <label
                class="grid gap-1 text-sm"
                for="send-back-reason"
                data-testid="send-back-form"
            >
                <span>What needs fixing? (required)</span>
                <Input
                    id="send-back-reason"
                    v-model="sendBack.reason"
                    name="reason"
                    maxlength="500"
                    required
                    :aria-invalid="sendBackError !== ''"
                    :aria-describedby="
                        sendBackError ? 'send-back-reason-error' : undefined
                    "
                    class="h-11 lg:h-9"
                    @input="sendBackError = ''"
                />
                <span
                    v-if="sendBackError"
                    id="send-back-reason-error"
                    role="alert"
                    class="text-sm text-destructive"
                    >{{ sendBackError }}</span
                >
            </label>
        </OperationalConfirmDialog>
    </section>
</template>
