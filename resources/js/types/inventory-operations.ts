export type InventoryOption = {
    publicId: string;
    name?: string;
    code?: string;
    type?: string;
    branchId?: number | null;
    stockUnit?: string;
    skuPublicId?: string;
    batchNumber?: string;
    expiryDate?: string;
    isActive?: boolean;
};

export type InventoryDocumentLine = {
    stockUnit?: string;
    publicId: string;
    skuPublicId?: string;
    sku: string;
    orderedQuantity?: string;
    receivedQuantity?: string;
    /** STK-21: ordered less received, exact. */
    outstandingQuantity?: string;
    /** The item's name, shown before its SKU. */
    item?: string;
    /** STK-21: frozen when the rest of the order was closed short. */
    notDeliveredQuantity?: string | null;
    requestedQuantity?: string;
    dispatchedQuantity?: string | null;
    /** STK-61: why a line was sent short or not at all, and the note for "other". */
    dispatchReason?: string | null;
    dispatchNote?: string | null;
    physicalQuantity?: string | null;
    varianceQuantity?: string | null;
    expectedQuantity?: string;
    batch?: string | null;
    /** CL3: estimated cost in sen, sent only to holders of the cost permission. */
    estimatedUnitSen?: number | null;
    estimatedLineSen?: number | null;
};
/** CL3: who did a step and on which local date; the name follows the staff-visibility rule. */
export type InventoryDocumentPerson = {
    name: string;
    on: string | null;
} | null;

export type InventoryTransferDifference = {
    publicId: string;
    kind: string;
    quantity: string;
    unit: string;
    sku: string;
    batch: string;
    status: 'open' | 'resolved';
    outcome: string | null;
    reference: string | null;
    resolvedAt: string | null;
    outcomes: string[];
    canResolve: boolean;
    receivedByYou: boolean;
};

export type InventoryDocument = {
    publicId: string;
    number: string;
    status: string;
    lockVersion: number;
    supplierPublicId?: string;
    supplier?: string;
    source?: string;
    /** STK-61: the request's source store, so "Ask for the rest" can pre-fill it. */
    sourceLocationPublicId?: string;
    destinationPublicId?: string;
    destination?: string;
    location?: string;
    lines: InventoryDocumentLine[];
    differences?: InventoryTransferDifference[];
    raisedByYou?: boolean;
    closeKind?: 'complete' | 'short' | null;
    shortCloseReason?: string | null;
    shortCloseNote?: string | null;
    closedBy?: string;
    closedOn?: string;
    // STK-18: the purchase request a draft order came from.
    fromRequest?: string | null;
    // STK-48: the RFQ a draft order was made from.
    fromRfq?: string | null;
    // STK-31: which end of a stock request this branch is (the server still decides).
    atRequesting?: boolean;
    atSource?: boolean;
    atDestination?: boolean;
    /** On the way (owner, 20 Dec 2026): the day the transfer was sent, or null before it leaves. */
    /** Inventory page 15: My requests (asked on, one's own, may withdraw, the reason when rejected). */
    requestedOn?: string;
    mine?: boolean;
    canWithdraw?: boolean;
    rejectionReason?: string | null;
    sentOn?: string | null;
    // CL3: the people on an order (prepared, submitted, approved); transfers carry no names (STK-6).
    people?: Record<string, InventoryDocumentPerson>;
    // CL3: the estimated order total for cost holders; null for everyone else.
    estimate?: { totalSen: number; unpricedLines: number } | null;
    // Send back (owner, 18 Dec 2026): why an approver returned the order to draft, until it is submitted again.
    sentBack?: { reason: string; name?: string; on?: string | null } | null;
};

export type InventoryOperations = {
    expectedBranchId: number;
    /** Owner, 18 Dec 2026: the weekly purchase budget, for cost holders only (null for everyone else). */
    purchaseBudget?: {
        weeklySen: number;
        approvedThisWeekSen: number;
        weekFrom: string;
        branchTargetDays: number;
        lockVersion: number;
        canChange: boolean;
    } | null;
    /** CL3: letterhead for the printable order preview; null for anyone who may not print an order. */
    orderLetterhead?: {
        clinicName: string;
        address: string;
        phone: string | null;
    } | null;
    permissions: Record<string, boolean>;
    suppliers: InventoryOption[];
    locations: InventoryOption[];
    skus: InventoryOption[];
    batches: InventoryOption[];
    purchaseOrders: InventoryDocument[];
    stockRequests: InventoryDocument[];
    stocktakes: InventoryDocument[];
    adjustments: Array<Record<string, string>>;
    lowStock: Array<Record<string, string | null>>;
    expiringBatches: Array<Record<string, string>>;
};

export type InventoryIntentIdentity = {
    signature: string;
    key: string;
};

export type InventoryReceiptLineIntent = {
    line_public_id: string;
    quantity: string;
    batch_number: string | null;
    expiry_date: string | null;
    cost_total_sen?: number;
    // STK-72: the quantity on the supplier's delivery order, when the receiver enters it.
    delivery_note_quantity?: string;
};

/** STK-60: the store's weekly request day, for the off-day warning and the reminder. It never blocks a request. */
export type StoreRequestDay = {
    dayName: string;
    isRequestDay: boolean;
    storeLocationPublicIds: string[];
    reminder: { message: string; href: string } | null;
    // Owner pick C, 24 Dec 2026: what runs low at this branch, for the Request stock pop-up (Transfers page only).
    lowStock?: StoreLowStockRow[];
};

export type StoreLowStockRow = {
    skuPublicId: string;
    locationPublicId: string;
    item: string;
    skuCode: string;
    stockUnit: string;
    onHand: string;
    reorderLevel: string;
    suggested: string;
};

export type InventoryReceiptMemoryContext = {
    version: 2;
    organisationPublicId: string;
    actorPublicId: string;
    sessionNonce: string;
    branchPublicId: string;
};

export type InventoryReceiptRememberedEntry = {
    version: 2;
    purchaseOrderPublicId: string;
    signature: string;
    idempotencyKey: string;
    pending: true;
    payload: InventoryReceiptLineIntent[];
};

export type InventoryReceiptRememberedState = {
    version: 2;
    context: string;
    entries: Record<string, InventoryReceiptRememberedEntry>;
};

export type InventoryReceiptRememberedVault = {
    version: 2;
    contexts: Record<string, InventoryReceiptRememberedState>;
};

type InventoryReceiptDraft = {
    batchNumber: string;
    expiryDate: string;
    quantity: string;
    costTotalSen?: number;
    deliveryNoteQuantity?: string;
};

export type InventoryReceiptPayloadValidation =
    | { valid: true; payload: InventoryReceiptLineIntent[] }
    | { valid: false; error: string };

export type InventoryReceiptSubmissionPreparation =
    | {
          valid: true;
          state: InventoryReceiptRememberedState;
          entry: InventoryReceiptRememberedEntry;
      }
    | { valid: false; error: string };

const uuidPattern =
    /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const publicScopeIdentityPattern = /^[0-9a-f]{64}$/i;
const receiptRememberContextPattern =
    /^v2:organisation:[0-9a-f]{64}:actor:[0-9a-f]{64}:session:[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}:branch:[0-9a-f]{64}$/;
const maximumRememberedReceiptContexts = 8;
const receiptQuantityPattern = /^(\d{1,12})(?:\.(\d{1,3}))?$/;
const receiptCostPattern = /^(\d{1,10})(?:\.(\d{1,2}))?$/;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

export const inventoryReceiptRememberContext = (
    value: unknown,
): string | null => {
    if (
        !isRecord(value) ||
        value.version !== 2 ||
        typeof value.organisationPublicId !== 'string' ||
        typeof value.actorPublicId !== 'string' ||
        typeof value.sessionNonce !== 'string' ||
        typeof value.branchPublicId !== 'string' ||
        !publicScopeIdentityPattern.test(value.organisationPublicId) ||
        !publicScopeIdentityPattern.test(value.actorPublicId) ||
        !uuidPattern.test(value.sessionNonce) ||
        !publicScopeIdentityPattern.test(value.branchPublicId)
    ) {
        return null;
    }

    return [
        'v2',
        'organisation',
        value.organisationPublicId.toLowerCase(),
        'actor',
        value.actorPublicId.toLowerCase(),
        'session',
        value.sessionNonce.toLowerCase(),
        'branch',
        value.branchPublicId.toLowerCase(),
    ].join(':');
};

export const normalizeInventoryReceiptQuantity = (
    value: unknown,
): string | null => {
    if (typeof value !== 'string') {
        return null;
    }

    const match = receiptQuantityPattern.exec(value);

    if (!match) {
        return null;
    }

    const whole = match[1].replace(/^0+(?=\d)/, '');
    const fraction = (match[2] ?? '').padEnd(3, '0');

    if (/^0+$/.test(whole) && /^0+$/.test(fraction)) {
        return null;
    }

    return `${whole}.${fraction}`;
};

export const validateInventoryReceiptPayload = (
    lines: Array<{
        line_public_id: string;
        quantity: string;
        batch_number: string | null;
        expiry_date: string | null;
        cost_total_rm?: string;
        cost_total_sen?: number | null;
        delivery_note_quantity?: string;
    }>,
): InventoryReceiptPayloadValidation => {
    const payload: InventoryReceiptLineIntent[] = [];

    for (const line of lines) {
        if (line.quantity === '') {
            continue;
        }

        const quantity = normalizeInventoryReceiptQuantity(line.quantity);

        if (quantity === null) {
            return {
                valid: false,
                error: 'Each entered receipt quantity must be a positive decimal with up to 12 whole-number digits and 3 decimal places, without spaces or signs.',
            };
        }

        const normalizedLine: InventoryReceiptLineIntent = {
            line_public_id: line.line_public_id,
            quantity,
            batch_number: line.batch_number?.trim() || null,
            expiry_date: line.expiry_date?.trim() || null,
        };

        if ((line.delivery_note_quantity ?? '').trim() !== '') {
            const onNote = normalizeInventoryReceiptQuantity(
                (line.delivery_note_quantity ?? '').trim(),
            );

            if (onNote === null) {
                return {
                    valid: false,
                    error: 'The quantity on the delivery order must be a positive decimal with up to 3 decimal places, or left blank.',
                };
            }

            normalizedLine.delivery_note_quantity = onNote;
        }

        if (line.cost_total_sen !== undefined) {
            if (
                line.cost_total_sen !== null &&
                (!Number.isSafeInteger(line.cost_total_sen) ||
                    line.cost_total_sen < 0 ||
                    line.cost_total_sen > 999999999999)
            ) {
                return {
                    valid: false,
                    error: 'The batch total must be a non-negative amount with up to 2 decimal places.',
                };
            }

            if (line.cost_total_sen !== null) {
                normalizedLine.cost_total_sen = line.cost_total_sen;
            }
        } else if (
            line.cost_total_rm !== undefined &&
            line.cost_total_rm !== ''
        ) {
            const match = receiptCostPattern.exec(line.cost_total_rm);

            if (!match) {
                return {
                    valid: false,
                    error: 'The batch total must be a non-negative RM amount with up to 2 decimal places.',
                };
            }

            const sen =
                BigInt(match[1]) * 100n +
                BigInt((match[2] ?? '').padEnd(2, '0'));

            if (sen > 999999999999n) {
                return {
                    valid: false,
                    error: 'The batch total exceeds the supported maximum.',
                };
            }

            normalizedLine.cost_total_sen = Number(sen);
        }

        payload.push(normalizedLine);
    }

    if (payload.length === 0) {
        return {
            valid: false,
            error: 'Enter at least one positive receipt quantity.',
        };
    }

    if (
        payload.length > 100 ||
        new Set(payload.map((line) => line.line_public_id)).size !==
            payload.length
    ) {
        return {
            valid: false,
            error: 'Receipt lines must be unique and contain no more than 100 entries.',
        };
    }

    payload.sort((left, right) =>
        left.line_public_id.localeCompare(right.line_public_id),
    );

    return { valid: true, payload };
};

export const inventoryReceiptSignature = (
    payload: InventoryReceiptLineIntent[],
): string => JSON.stringify(payload);

export const emptyInventoryReceiptRememberedState = (
    context: string,
): InventoryReceiptRememberedState => ({ version: 2, context, entries: {} });

export const emptyInventoryReceiptRememberedVault =
    (): InventoryReceiptRememberedVault => ({ version: 2, contexts: {} });

export const restoreInventoryReceiptRememberedVault = (
    value: unknown,
    activeContext?: string,
): InventoryReceiptRememberedVault => {
    const restored = emptyInventoryReceiptRememberedVault();

    if (!isRecord(value) || value.version !== 2 || !isRecord(value.contexts)) {
        return restored;
    }

    for (const [context, state] of Object.entries(value.contexts)) {
        if (
            !receiptRememberContextPattern.test(context) ||
            (activeContext !== undefined && context !== activeContext) ||
            !isRecord(state) ||
            state.version !== 2 ||
            state.context !== context ||
            !isRecord(state.entries)
        ) {
            continue;
        }

        restored.contexts[context] = state as InventoryReceiptRememberedState;
    }

    return restored;
};

export const storeInventoryReceiptRememberedState = (
    vault: InventoryReceiptRememberedVault,
    state: InventoryReceiptRememberedState,
): InventoryReceiptRememberedVault => {
    const retained = Object.entries(vault.contexts)
        .filter(
            ([context]) =>
                context !== state.context &&
                receiptRememberContextPattern.test(context),
        )
        .slice(-(maximumRememberedReceiptContexts - 1));

    return {
        version: 2,
        contexts: Object.fromEntries([...retained, [state.context, state]]),
    };
};

export const restoreInventoryReceiptRememberedState = (
    value: unknown,
    context: string,
    allowedLinesByPurchaseOrder: Record<string, readonly string[]>,
): InventoryReceiptRememberedState => {
    const restored = emptyInventoryReceiptRememberedState(context);

    if (
        !isRecord(value) ||
        value.version !== 2 ||
        value.context !== context ||
        !isRecord(value.entries)
    ) {
        return restored;
    }

    const usedKeys = new Set<string>();

    for (const [purchaseOrderPublicId, candidate] of Object.entries(
        value.entries,
    )) {
        const allowedLines = allowedLinesByPurchaseOrder[purchaseOrderPublicId];

        if (
            !uuidPattern.test(purchaseOrderPublicId) ||
            !Object.prototype.hasOwnProperty.call(
                allowedLinesByPurchaseOrder,
                purchaseOrderPublicId,
            ) ||
            !Array.isArray(allowedLines) ||
            !allowedLines ||
            !isRecord(candidate) ||
            candidate.version !== 2 ||
            candidate.purchaseOrderPublicId !== purchaseOrderPublicId ||
            candidate.pending !== true ||
            typeof candidate.signature !== 'string' ||
            typeof candidate.idempotencyKey !== 'string' ||
            !uuidPattern.test(candidate.idempotencyKey) ||
            !Array.isArray(candidate.payload)
        ) {
            continue;
        }

        const validPayloadShape = candidate.payload.every(
            (line) =>
                isRecord(line) &&
                // STK-10B: a draft saved with the old per-unit cost is dropped, never restored without its cost.
                !('unit_cost_sen' in line) &&
                typeof line.line_public_id === 'string' &&
                typeof line.quantity === 'string' &&
                (line.batch_number === null ||
                    typeof line.batch_number === 'string') &&
                (line.expiry_date === null ||
                    typeof line.expiry_date === 'string') &&
                (line.cost_total_sen === undefined ||
                    line.cost_total_sen === null ||
                    (typeof line.cost_total_sen === 'number' &&
                        Number.isSafeInteger(line.cost_total_sen))) &&
                (line.delivery_note_quantity === undefined ||
                    typeof line.delivery_note_quantity === 'string'),
        );

        if (!validPayloadShape) {
            continue;
        }

        const rawPayload = candidate.payload.map((line) => {
            const record = line as Record<string, unknown>;

            return {
                line_public_id:
                    typeof record.line_public_id === 'string'
                        ? record.line_public_id
                        : '',
                quantity:
                    typeof record.quantity === 'string' ? record.quantity : '',
                batch_number:
                    typeof record.batch_number === 'string'
                        ? record.batch_number
                        : null,
                expiry_date:
                    typeof record.expiry_date === 'string'
                        ? record.expiry_date
                        : null,
                ...(typeof record.cost_total_sen === 'number' ||
                record.cost_total_sen === null
                    ? { cost_total_sen: record.cost_total_sen }
                    : {}),
                ...(typeof record.delivery_note_quantity === 'string'
                    ? { delivery_note_quantity: record.delivery_note_quantity }
                    : {}),
            };
        });
        const validation = validateInventoryReceiptPayload(rawPayload);
        const normalizedKey = candidate.idempotencyKey.toLowerCase();

        if (
            rawPayload.length !== candidate.payload.length ||
            !validation.valid ||
            validation.payload.length !== candidate.payload.length ||
            validation.payload.some(
                (line) =>
                    !uuidPattern.test(line.line_public_id) ||
                    !allowedLines.includes(line.line_public_id),
            ) ||
            inventoryReceiptSignature(validation.payload) !==
                candidate.signature ||
            usedKeys.has(normalizedKey)
        ) {
            continue;
        }

        restored.entries[purchaseOrderPublicId] = {
            version: 2,
            purchaseOrderPublicId,
            signature: candidate.signature,
            idempotencyKey: normalizedKey,
            pending: true,
            payload: validation.payload,
        };
        usedKeys.add(normalizedKey);
    }

    return restored;
};

export const rememberInventoryReceiptIntent = (
    state: InventoryReceiptRememberedState,
    context: string,
    purchaseOrderPublicId: string,
    lines: InventoryReceiptLineIntent[],
    createKey: () => string,
): {
    state: InventoryReceiptRememberedState;
    entry: InventoryReceiptRememberedEntry;
} => {
    const validation = validateInventoryReceiptPayload(lines);

    if (!validation.valid) {
        throw new Error(validation.error);
    }

    const payload = validation.payload;
    const signature = inventoryReceiptSignature(payload);
    const current =
        state.context === context
            ? state.entries[purchaseOrderPublicId]
            : undefined;
    const entry: InventoryReceiptRememberedEntry =
        current?.signature === signature
            ? { ...current, payload, pending: true }
            : {
                  version: 2,
                  purchaseOrderPublicId,
                  signature,
                  idempotencyKey: createKey(),
                  pending: true,
                  payload,
              };

    return {
        state: {
            version: 2,
            context,
            entries: {
                ...(state.context === context ? state.entries : {}),
                [purchaseOrderPublicId]: entry,
            },
        },
        entry,
    };
};

export const prepareInventoryReceiptSubmission = (
    state: InventoryReceiptRememberedState,
    context: string,
    purchaseOrderPublicId: string,
    lines: Array<{
        line_public_id: string;
        quantity: string;
        batch_number: string | null;
        expiry_date: string | null;
        cost_total_rm?: string;
        cost_total_sen?: number | null;
        delivery_note_quantity?: string;
    }>,
    createKey: () => string,
): InventoryReceiptSubmissionPreparation => {
    const validation = validateInventoryReceiptPayload(lines);

    if (!validation.valid) {
        return validation;
    }

    return {
        valid: true,
        ...rememberInventoryReceiptIntent(
            state,
            context,
            purchaseOrderPublicId,
            validation.payload,
            createKey,
        ),
    };
};

export const consumeInventoryReceiptIntent = (
    state: InventoryReceiptRememberedState,
    context: string,
    purchaseOrderPublicId: string,
    idempotencyKey: string,
    signature: string,
): { state: InventoryReceiptRememberedState; consumed: boolean } => {
    const current = state.entries[purchaseOrderPublicId];

    if (
        state.context !== context ||
        current?.idempotencyKey !== idempotencyKey ||
        current.signature !== signature
    ) {
        return { state, consumed: false };
    }

    const entries = { ...state.entries };
    delete entries[purchaseOrderPublicId];

    return {
        state: { version: 2, context, entries },
        consumed: true,
    };
};

export const inventoryReceiptDrafts = (
    state: InventoryReceiptRememberedState,
): Record<string, Record<string, InventoryReceiptDraft>> =>
    Object.fromEntries(
        Object.entries(state.entries).map(([purchaseOrderPublicId, entry]) => [
            purchaseOrderPublicId,
            Object.fromEntries(
                entry.payload.map((line) => [
                    line.line_public_id,
                    {
                        batchNumber: line.batch_number ?? '',
                        expiryDate: line.expiry_date ?? '',
                        quantity: line.quantity,
                        ...(line.cost_total_sen !== undefined
                            ? { costTotalSen: line.cost_total_sen }
                            : {}),
                        ...(line.delivery_note_quantity !== undefined
                            ? {
                                  deliveryNoteQuantity:
                                      line.delivery_note_quantity,
                              }
                            : {}),
                    },
                ]),
            ),
        ]),
    );

export const inventoryIntentIdentity = (
    current: InventoryIntentIdentity | undefined,
    signature: string,
    createKey: () => string,
): InventoryIntentIdentity =>
    current?.signature === signature
        ? current
        : { signature, key: createKey() };

export const firstInventoryOperationError = (
    errors: Record<string, string>,
): string | null => Object.values(errors)[0] ?? null;

export const inventoryOperationErrorContext = (url: string): string => {
    if (url.includes('/receipts')) {
        return 'Goods receipt';
    }

    if (url.includes('/dispatch')) {
        return 'Transfer dispatch';
    }

    if (url.includes('/differences')) {
        return 'Transfer difference';
    }

    if (url.includes('/stocktakes')) {
        return 'Stocktake';
    }

    if (url.includes('/adjustments')) {
        return 'Manual adjustment';
    }

    if (url.includes('/suppliers')) {
        return 'Supplier action';
    }

    if (url.includes('/purchase-orders')) {
        return 'Purchase Order action';
    }

    if (url.includes('/stock-requests')) {
        return 'Stock Request action';
    }

    if (url.includes('/reorder-levels')) {
        return 'Reorder level action';
    }

    return 'Inventory operation';
};

export const inventoryFilterError = (
    errors: Record<string, unknown>,
): string | null => {
    for (const key of [
        'tab',
        'search',
        'location',
        'status',
        'movement_type',
        'date_from',
        'date_to',
        'batch',
        'page',
    ]) {
        const value = errors[key];

        if (typeof value === 'string') {
            return value;
        }
    }

    return null;
};

/** Menu 3 (15 Dec 2026): lines handed over from Reorder suggestions to a quote, purchase order or transfer request form. */
export type InventoryPrefill = {
    location: { publicId: string; name: string };
    lines: Array<{
        skuPublicId: string;
        label: string;
        stockUnit: string;
        quantity: string;
    }>;
};
