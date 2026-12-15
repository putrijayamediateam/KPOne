<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    dispatchReasons,
    notSentRest,
    sentShortLabel,
} from '@/lib/partial-dispatch';
import {
    defaultTransferReceiptRow,
    transferReceiptDifferenceCount,
    transferReceiptPayload,
    transferReceiptRowError,
} from '@/lib/transfer-receipt';
import type {
    TransferReceiptLinePayload,
    TransferReceiptRow,
} from '@/lib/transfer-receipt';
import type { InventoryDocument } from '@/types/inventory-operations';

const props = defineProps<{
    row: InventoryDocument;
    busy: boolean;
    canAskRest?: boolean;
}>();
const emit = defineEmits<{
    askRest: [lines: ReturnType<typeof notSentRest>];
    submit: [
        lines: TransferReceiptLinePayload[],
        differences: number,
        retryKey: string,
    ];
}>();

// STK-61: a line sent as 0 has nothing to receive; it shows as "not sent" and is never counted.
const sentLines = computed(() =>
    props.row.lines.filter((line) => Number(line.dispatchedQuantity ?? 0) > 0),
);
const notSent = computed(() =>
    props.row.lines.filter(
        (line) =>
            line.dispatchedQuantity !== null &&
            line.dispatchedQuantity !== undefined &&
            Number(line.dispatchedQuantity) === 0,
    ),
);
const rest = computed(() => notSentRest(props.row.lines));
const rows = reactive<TransferReceiptRow[]>([]);
// One retry key per version of this transfer, so a resend replays the same receipt instead of a new one.
let retryKey = crypto.randomUUID();
const reset = () => {
    retryKey = crypto.randomUUID();
    rows.splice(
        0,
        rows.length,
        ...sentLines.value.map((line) =>
            defaultTransferReceiptRow(
                line.publicId,
                line.dispatchedQuantity ?? '0',
            ),
        ),
    );
};
watch(() => props.row.lockVersion, reset, { immediate: true });

const fields = [
    { key: 'accepted', label: 'Accepted into stock' },
    { key: 'short', label: 'Short' },
    { key: 'damaged', label: 'Damaged' },
    { key: 'extra', label: 'Extra' },
] as const;
const errors = computed(() => rows.map(transferReceiptRowError));
const valid = computed(() => errors.value.every((error) => error === null));
const differences = computed(() => transferReceiptDifferenceCount(rows));
const skuFor = (index: number) => sentLines.value[index]?.sku ?? '';
const batchFor = (index: number) => sentLines.value[index]?.batch ?? '';
const shortFor = (index: number) =>
    sentLines.value[index] ? sentShortLabel(sentLines.value[index]) : null;
const submit = () => {
    if (valid.value && !props.busy) {
        emit(
            'submit',
            transferReceiptPayload(rows),
            differences.value,
            retryKey,
        );
    }
};
</script>

<template>
    <form
        class="space-y-2"
        :aria-label="`Record receipt of ${row.number}`"
        @submit.prevent="submit"
    >
        <p class="text-[12.5px] text-muted-foreground">
            Count what physically arrived. Only the accepted quantity enters
            this branch's stock. Short, damaged and extra quantities stay open
            until a CA Supervisor, Finance Officer or Director who did not
            receive this transfer resolves them.
        </p>
        <fieldset
            v-for="(receipt, index) in rows"
            :key="receipt.linePublicId"
            class="space-y-2 rounded-[10px] border p-3"
        >
            <legend class="px-1 text-xs font-medium">
                {{ skuFor(index) }}
                <span v-if="batchFor(index)">· {{ batchFor(index) }}</span>
                · dispatched {{ receipt.dispatched }}
            </legend>
            <p
                v-if="shortFor(index)"
                class="text-xs text-muted-foreground"
                data-testid="receipt-sent-short"
            >
                {{ shortFor(index) }}
            </p>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <label
                    v-for="field in fields"
                    :key="field.key"
                    class="grid gap-1 text-xs"
                >
                    <span>{{ field.label }}</span>
                    <Input
                        v-model="receipt[field.key]"
                        inputmode="decimal"
                        :aria-label="`${skuFor(index)} ${field.label.toLowerCase()}`"
                        :aria-invalid="errors[index] !== null"
                        required
                    />
                </label>
            </div>
            <p
                v-if="errors[index]"
                class="text-xs text-destructive"
                aria-live="polite"
            >
                {{ errors[index] }}
            </p>
        </fieldset>
        <div
            v-for="line in notSent"
            :key="line.publicId"
            class="flex flex-wrap items-center gap-2 rounded-[10px] border border-dashed p-3 text-xs"
            data-testid="receipt-not-sent"
        >
            <span class="font-medium">{{ line.item ?? line.sku }}</span>
            <span
                class="inline-flex items-center rounded-full bg-muted px-2 py-0.5 font-medium"
                >{{ Number(line.requestedQuantity ?? 0) }} not sent</span
            >
            <span class="text-muted-foreground"
                >({{
                    dispatchReasons[line.dispatchReason ?? '']?.toLowerCase()
                }})</span
            >
        </div>
        <div
            v-if="rest.length"
            class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
        >
            <span>The rest is not kept open on this request.</span>
            <Button
                v-if="canAskRest"
                type="button"
                variant="outline"
                size="sm"
                class="min-h-11 lg:min-h-9"
                data-testid="receipt-ask-rest"
                @click="emit('askRest', rest)"
                >Ask for the rest</Button
            >
        </div>
        <p class="text-xs" aria-live="polite">
            {{
                differences === 0
                    ? 'Everything arrived as dispatched.'
                    : `${differences} difference${differences === 1 ? '' : 's'} will stay open for independent resolution.`
            }}
        </p>
        <Button
            type="submit"
            size="sm"
            class="min-h-11"
            :disabled="busy || !valid"
            >Confirm receipt</Button
        >
    </form>
</template>
