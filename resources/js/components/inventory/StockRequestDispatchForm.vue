<script setup lang="ts">
// STK-61 (owner tick box, 25 Nov 2026; Daniel's conditions): each line starts at the approved quantity with two outline
// actions, "Change quantity" and "Not sent". A changed line needs a reason; a confirm dialog lists every changed line
// before anything is sent. The rest is not kept open: the branch asks again.
import { computed, reactive, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    dispatchChoiceError,
    dispatchLinePayload,
    dispatchReasons,
    sentQuantity,
} from '@/lib/partial-dispatch';
import type { DispatchChoice } from '@/lib/partial-dispatch';
import { trimQuantity } from '@/lib/supplier-terms';
import type { InventoryDocument } from '@/types/inventory-operations';

const props = defineProps<{
    row: InventoryDocument;
    batches: Record<string, string>;
    busy: boolean;
}>();
const emit = defineEmits<{
    submit: [lines: ReturnType<typeof dispatchLinePayload>[]];
}>();

const choices = reactive<Record<string, DispatchChoice>>({});
const reset = () => {
    for (const line of props.row.lines) {
        choices[line.publicId] = {
            mode: 'full',
            quantity: '',
            reason: '',
            note: '',
        };
    }
};
watch(() => props.row.lockVersion, reset, { immediate: true });

const requested = (publicId: string) =>
    props.row.lines.find((line) => line.publicId === publicId)
        ?.requestedQuantity ?? '0';
const unit = (publicId: string) =>
    props.row.lines.find((line) => line.publicId === publicId)?.stockUnit ?? '';
const changed = computed(() =>
    props.row.lines.filter((line) => choices[line.publicId]?.mode !== 'full'),
);
const errors = computed(() =>
    Object.fromEntries(
        props.row.lines.map((line) => [
            line.publicId,
            choices[line.publicId]
                ? dispatchChoiceError(
                      choices[line.publicId],
                      line.requestedQuantity ?? '0',
                  )
                : null,
        ]),
    ),
);
const missingBatch = computed(() =>
    props.row.lines.filter(
        (line) =>
            choices[line.publicId]?.mode !== 'not_sent' &&
            !props.batches[line.publicId],
    ),
);
const nothingSent = computed(() =>
    props.row.lines.every(
        (line) => choices[line.publicId]?.mode === 'not_sent',
    ),
);
const chip = (publicId: string) => {
    const choice = choices[publicId];

    if (!choice || choice.mode === 'full') {
        return null;
    }

    return choice.mode === 'not_sent'
        ? 'Not sent'
        : `Sending ${trimQuantity(choice.quantity || '0')} of ${trimQuantity(requested(publicId))}`;
};
const pick = (publicId: string, mode: DispatchChoice['mode']) => {
    const choice = choices[publicId];
    choice.mode = choice.mode === mode ? 'full' : mode;

    if (choice.mode === 'full') {
        choice.reason = '';
        choice.note = '';
        choice.quantity = '';
    }
};

const confirming = ref(false);
const tried = ref(false);
const review = () => {
    tried.value = true;

    if (
        props.busy ||
        missingBatch.value.length ||
        Object.values(errors.value).some((error) => error !== null)
    ) {
        return;
    }

    confirming.value = true;
};
const send = () => {
    if (nothingSent.value) {
        return;
    }

    confirming.value = false;
    emit(
        'submit',
        props.row.lines.map((line) =>
            dispatchLinePayload(
                line.publicId,
                line.requestedQuantity ?? '0',
                props.batches[line.publicId] ?? '',
                choices[line.publicId],
            ),
        ),
    );
};
</script>

<template>
    <form
        class="space-y-2"
        data-testid="dispatch-form"
        @submit.prevent="review"
    >
        <div
            v-for="line in row.lines"
            :key="line.publicId"
            class="space-y-2 rounded-[10px] border border-border p-3"
            :data-testid="`dispatch-line-${line.publicId}`"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="min-w-0 text-sm">
                    <span class="font-medium">{{ line.item ?? line.sku }}</span>
                    <span class="text-muted-foreground">
                        · {{ line.sku }} · approved
                        {{ trimQuantity(line.requestedQuantity ?? '0') }}
                        {{ line.stockUnit }}</span
                    >
                </span>
                <span
                    v-if="chip(line.publicId)"
                    class="inline-flex items-center rounded-full bg-warning-wash px-2 py-0.5 text-xs font-medium text-warning-strong"
                    data-testid="dispatch-line-chip"
                    >{{ chip(line.publicId) }}</span
                >
            </div>
            <slot
                v-if="choices[line.publicId]?.mode !== 'not_sent'"
                name="batch"
                :line="line"
            />
            <template v-if="choices[line.publicId]?.mode !== 'full'">
                <label
                    v-if="choices[line.publicId].mode === 'change'"
                    class="grid gap-1 text-sm"
                    ><span>Quantity to send</span>
                    <input
                        v-model="choices[line.publicId].quantity"
                        inputmode="decimal"
                        maxlength="16"
                        class="min-h-11 w-full max-w-48 rounded-[10px] border border-input bg-field-fill px-3"
                        :aria-invalid="tried && errors[line.publicId] !== null"
                        data-testid="dispatch-quantity"
                    />
                    <span class="text-xs text-muted-foreground"
                        >More than 0 and less than
                        {{ trimQuantity(line.requestedQuantity ?? '0') }}
                        {{ line.stockUnit }}</span
                    ></label
                >
                <fieldset class="space-y-1">
                    <legend class="text-sm font-medium">Reason</legend>
                    <label
                        v-for="(text, code) in dispatchReasons"
                        :key="code"
                        class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl px-2 hover:bg-accent lg:min-h-9"
                        ><input
                            v-model="choices[line.publicId].reason"
                            type="radio"
                            :name="`dispatch-reason-${line.publicId}`"
                            :value="code"
                            class="size-4"
                        /><span class="text-sm">{{ text }}</span></label
                    >
                </fieldset>
                <label
                    v-if="choices[line.publicId].reason === 'other'"
                    class="block text-sm"
                    ><span class="flex justify-between"
                        >Note<span class="text-muted-foreground tabular-nums"
                            >{{ choices[line.publicId].note.length }} /
                            200</span
                        ></span
                    ><textarea
                        v-model="choices[line.publicId].note"
                        maxlength="200"
                        rows="2"
                        class="mt-1 w-full rounded-[10px] border border-input bg-field-fill px-3 py-2"
                    />
                    <span class="text-xs text-muted-foreground"
                        >Do not write patient details.</span
                    >
                </label>
            </template>
            <p
                v-if="tried && errors[line.publicId]"
                class="text-xs text-destructive"
                aria-live="polite"
            >
                {{ errors[line.publicId] }}
            </p>
            <p
                v-if="
                    tried &&
                    missingBatch.some((m) => m.publicId === line.publicId)
                "
                class="text-xs text-destructive"
                aria-live="polite"
            >
                Pick a batch to send.
            </p>
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                    :class="
                        choices[line.publicId]?.mode === 'change'
                            ? 'bg-accent'
                            : ''
                    "
                    :aria-pressed="choices[line.publicId]?.mode === 'change'"
                    @click="pick(line.publicId, 'change')"
                >
                    Change quantity</button
                ><button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                    :class="
                        choices[line.publicId]?.mode === 'not_sent'
                            ? 'bg-accent'
                            : ''
                    "
                    :aria-pressed="choices[line.publicId]?.mode === 'not_sent'"
                    @click="pick(line.publicId, 'not_sent')"
                >
                    Not sent
                </button>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <Button
                type="submit"
                size="sm"
                class="min-h-11 lg:min-h-9"
                :disabled="busy"
                >Dispatch stock</Button
            >
            <span
                v-if="changed.length"
                class="text-sm text-muted-foreground"
                data-testid="dispatch-changed-count"
                >{{ changed.length }} of {{ row.lines.length }}
                {{ row.lines.length === 1 ? 'line' : 'lines' }} changed</span
            >
        </div>
    </form>
    <Dialog v-model:open="confirming"
        ><DialogContent
            class="confirm-card sm:max-w-md"
            data-testid="dispatch-confirm"
            ><DialogHeader
                ><DialogTitle>Dispatch this request?</DialogTitle></DialogHeader
            >
            <ConfirmHero
                label="Stock request"
                :value="row.number"
                :detail="changed.length ? undefined : 'Every line goes in full'"
            />
            <div class="confirm-panel">
                <DialogDescription
                    >This debits source stock. Destination stock stays
                    unavailable until receipt is confirmed.</DialogDescription
                >
                <p v-if="nothingSent" class="text-sm">
                    Every line is marked Not sent, so nothing would be sent.
                    Keep the request until stock is in.
                </p>
                <ul v-else-if="changed.length" class="space-y-1 text-sm">
                    <li v-for="line in changed" :key="line.publicId">
                        <template
                            v-if="choices[line.publicId].mode === 'not_sent'"
                            >Not sent: {{ line.item ?? line.sku }}</template
                        ><template v-else
                            >Send
                            {{
                                trimQuantity(
                                    sentQuantity(
                                        choices[line.publicId],
                                        line.requestedQuantity ?? '0',
                                    ),
                                )
                            }}
                            of {{ trimQuantity(line.requestedQuantity ?? '0') }}
                            {{ unit(line.publicId) }} of
                            {{ line.item ?? line.sku }}</template
                        >
                        <span class="text-muted-foreground">
                            ({{
                                dispatchReasons[
                                    choices[line.publicId].reason
                                ]?.toLowerCase()
                            }})</span
                        >
                    </li>
                </ul>
            </div>
            <div class="confirm-actions">
                <Button
                    variant="outline"
                    class="min-h-11 lg:min-h-9"
                    @click="confirming = false"
                    >{{ nothingSent ? 'Close' : 'Cancel' }}</Button
                ><Button
                    v-if="!nothingSent"
                    class="min-h-11 lg:min-h-9"
                    data-testid="dispatch-confirm-send"
                    @click="send"
                    >Send</Button
                >
            </div></DialogContent
        ></Dialog
    >
</template>
