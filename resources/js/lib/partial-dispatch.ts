// STK-61 (owner tick box, 25 Nov 2026): a stock request line goes in full, in part or not at all, never more.

export const dispatchReasons: Record<string, string> = {
    not_enough_stock: 'Not enough stock',
    batch_expires_soon: 'Batch expires too soon',
    keeping_for_branch: 'Keeping stock for this branch',
    other: 'Other',
};

export type DispatchChoice = {
    mode: 'full' | 'change' | 'not_sent';
    quantity: string;
    reason: string;
    note: string;
};

const thousandths = (value: string): number | null =>
    /^\d{1,12}(?:\.\d{1,3})?$/.test(value.trim())
        ? Math.round(Number(value.trim()) * 1000)
        : null;

/** Daniel: refuse outside the range beside the field, never clamp. */
export const dispatchChoiceError = (
    choice: DispatchChoice,
    requested: string,
): string | null => {
    if (choice.mode === 'full') {
        return null;
    }

    if (choice.mode === 'change') {
        const sent = thousandths(choice.quantity);
        const most = thousandths(requested) ?? 0;

        if (sent === null || sent <= 0 || sent >= most) {
            return `Enter more than 0 and less than ${requested}.`;
        }
    }

    if (choice.reason === '') {
        return 'Pick a reason.';
    }

    if (choice.reason === 'other' && choice.note.trim() === '') {
        return 'Write a short note for "Other".';
    }

    return null;
};

export const sentQuantity = (choice: DispatchChoice, requested: string) =>
    choice.mode === 'full'
        ? requested
        : choice.mode === 'not_sent'
          ? '0'
          : choice.quantity.trim();

/** The dispatch line sent to the server: the batch only when something goes, the reason only when less goes. */
export const dispatchLinePayload = (
    linePublicId: string,
    requested: string,
    batchPublicId: string,
    choice: DispatchChoice,
) => ({
    line_public_id: linePublicId,
    quantity: sentQuantity(choice, requested),
    ...(choice.mode === 'not_sent' ? {} : { batch_public_id: batchPublicId }),
    ...(choice.mode === 'full'
        ? {}
        : {
              reason: choice.reason,
              ...(choice.reason === 'other'
                  ? { note: choice.note.trim() }
                  : {}),
          }),
});

const fromThousandths = (value: number) =>
    (value / 1000).toFixed(3).replace(/\.?0+$/, '');

/** "Sent 6 of 10 (not enough stock)", or null when the line went in full. */
export const sentShortLabel = (line: {
    requestedQuantity?: string;
    dispatchedQuantity?: string | null;
    dispatchReason?: string | null;
}) =>
    line.dispatchReason
        ? `Sent ${fromThousandths(thousandths(line.dispatchedQuantity ?? '0') ?? 0)} of ${fromThousandths(thousandths(line.requestedQuantity ?? '0') ?? 0)} (${dispatchReasons[line.dispatchReason]?.toLowerCase() ?? line.dispatchReason})`
        : null;

/** What was asked for and not sent, per line; empty when everything went. */
export const notSentRest = (
    lines: Array<{
        skuPublicId?: string;
        sku: string;
        item?: string;
        stockUnit?: string;
        requestedQuantity?: string;
        dispatchedQuantity?: string | null;
        dispatchReason?: string | null;
    }>,
) =>
    lines.flatMap((line) => {
        const rest =
            (thousandths(line.requestedQuantity ?? '0') ?? 0) -
            (thousandths(line.dispatchedQuantity ?? '0') ?? 0);

        return line.dispatchReason && rest > 0 && line.skuPublicId
            ? [
                  {
                      skuPublicId: line.skuPublicId,
                      label: line.item
                          ? `${line.item} · ${line.sku}`
                          : line.sku,
                      stockUnit: line.stockUnit ?? '',
                      quantity: fromThousandths(rest),
                  },
              ]
            : [];
    });
