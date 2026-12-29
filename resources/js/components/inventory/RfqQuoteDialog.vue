<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { packThousandths, priceSen, rm, unitHint } from '@/lib/rfq';

// Inventory page 6 (owner pick B, 23 Dec 2026): a small quote pop-up, one table row per item, a live total line.
// Used on the Quotations list and the round page; the server checks every rule again.
type Line = { id: number; item: string; stockUnit: string; quantity: string };
type Cell = {
    cannotSupply: boolean;
    packPriceSen?: number;
    packSize?: string;
} | null;
export type QuoteRfq = {
    publicId: string;
    number: string;
    supplier: string;
    lockVersion: number;
    quote: {
        leadTimeDays: number;
        validUntilIso: string;
        expired: boolean;
        reference: string | null;
    } | null;
    cells: Record<number, Cell>;
};

const props = defineProps<{
    rfq: QuoteRfq | null;
    lines: Line[];
    expectedBranchId: number;
    roundPublicId: string;
    today: string;
    validUntilMax: string;
    // 'list' brings the person back to the Quotations list.
    from?: 'list';
    // Refused fields sent back by the server, shown when the pop-up opens again.
    serverErrors?: Record<string, string>;
}>();
const emit = defineEmits<{ close: [] }>();

type QuoteLine = { cannot: boolean; price: string; pack: string };
const busy = ref(false);
const quote = reactive({
    lead: '',
    validUntil: '',
    reference: '',
    lines: {} as Record<number, QuoteLine>,
    key: crypto.randomUUID(),
});
const quoteErrors = ref<Record<string, string>>({});
const fill = (r: QuoteRfq) => {
    quote.lead = r.quote ? String(r.quote.leadTimeDays) : '';
    quote.validUntil = r.quote && !r.quote.expired ? r.quote.validUntilIso : '';
    quote.reference = r.quote?.reference ?? '';
    quote.lines = Object.fromEntries(
        props.lines.map((l) => {
            const cell = r.cells[l.id];

            return [
                l.id,
                {
                    cannot: cell?.cannotSupply ?? false,
                    price:
                        cell?.packPriceSen !== undefined
                            ? `${Math.trunc(cell.packPriceSen / 100)}.${String(cell.packPriceSen % 100).padStart(2, '0')}`
                            : '',
                    pack: cell?.packSize ?? '',
                },
            ];
        }),
    );
    quote.key = crypto.randomUUID();
    quoteErrors.value = { ...(props.serverErrors ?? {}) };
};
watch(
    () => props.rfq,
    (r) => r && fill(r),
    { immediate: true },
);

// A rough total for the asked quantities, worked out on screen only (never sent).
const quotePreview = computed(() => {
    let priced = 0;
    let totalSen = 0;

    for (const l of props.lines) {
        const q = quote.lines[l.id];
        const sen = q && !q.cannot ? priceSen(q.price) : null;
        const thousandths = q && !q.cannot ? packThousandths(q.pack) : null;
        const quantity = Number(l.quantity);

        if (sen === null || thousandths === null || !(quantity > 0)) {
            continue;
        }

        priced++;
        totalSen += (sen * quantity * 1000) / thousandths;
    }

    return {
        total: priced ? rm(Math.round(totalSen)) : null,
        line: `${priced} of ${props.lines.length} ${props.lines.length === 1 ? 'line' : 'lines'}`,
    };
});
const quoteGeneral = computed(
    () =>
        Object.entries(quoteErrors.value).find(
            ([key]) =>
                !/^(lines\.\d+\.|lead_time_days$|valid_until$|quote_reference$)/.test(
                    key,
                ),
        )?.[1] ?? null,
);
const lineError = (index: number) =>
    quoteErrors.value[`lines.${index}.pack_price`] ??
    quoteErrors.value[`lines.${index}.pack_size`];
const saveQuote = () => {
    const r = props.rfq;

    if (!r) {
        return;
    }

    quoteErrors.value = {};

    if (!/^\d{1,3}$/.test(quote.lead.trim())) {
        quoteErrors.value.lead_time_days = 'Enter the lead time in whole days.';
    }

    if (!quote.validUntil) {
        quoteErrors.value.valid_until =
            'Choose the date the quote is valid until.';
    }

    props.lines.forEach((l, index) => {
        const line = quote.lines[l.id];

        if (!line.cannot && !/^\d{1,6}(\.\d{1,2})?$/.test(line.price.trim())) {
            quoteErrors.value[`lines.${index}.pack_price`] =
                'Enter the pack price in RM, for example 12.00.';
        }

        if (
            !line.cannot &&
            (!/^\d{1,6}(\.\d{1,3})?$/.test(line.pack.trim()) ||
                Number(line.pack) <= 0)
        ) {
            quoteErrors.value[`lines.${index}.pack_size`] =
                'Enter how many stock units are in one pack.';
        }
    });

    if (Object.keys(quoteErrors.value).length) {
        return;
    }

    router.post(
        `/inventory/rfqs/${r.publicId}/quote`,
        {
            expected_branch_id: props.expectedBranchId,
            round_public_id: props.roundPublicId,
            from: props.from ?? null,
            lock_version: r.lockVersion,
            idempotency_key: quote.key,
            lead_time_days: quote.lead.trim(),
            valid_until: quote.validUntil,
            quote_reference: quote.reference.trim() || null,
            lines: props.lines.map((l) => ({
                line_id: l.id,
                cannot_supply: quote.lines[l.id].cannot,
                pack_price: quote.lines[l.id].cannot
                    ? null
                    : quote.lines[l.id].price.trim(),
                pack_size: quote.lines[l.id].cannot
                    ? null
                    : quote.lines[l.id].pack.trim(),
            })),
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => emit('close'),
            onError: (bag) => {
                quoteErrors.value = bag as Record<string, string>;
                quote.key = crypto.randomUUID();
            },
        },
    );
};
const box =
    'h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-40 lg:h-[34px] dark:border-white/25';
</script>

<template>
    <Dialog
        :open="rfq !== null"
        @update:open="(v: boolean) => !v && emit('close')"
    >
        <DialogContent
            class="confirm-card form-card sm:max-w-[640px]"
            data-testid="rfq-quote-sheet"
        >
            <DialogTitle>Supplier quote</DialogTitle>
            <ConfirmHero
                label="Supplier quote"
                :value="rfq?.supplier"
                :detail="`${rfq?.number} · KPJaya does not send or receive anything`"
            />
            <form
                v-if="rfq"
                id="rfq-quote-form"
                novalidate
                @submit.prevent="saveQuote"
            >
                <div class="form-panel">
                    <DialogDescription class="sr-only"
                        >{{ rfq?.supplier }} · {{ rfq?.number }}. KPJaya does
                        not send or receive anything.</DialogDescription
                    >
                    <p
                        v-if="quoteGeneral"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ quoteGeneral }}
                    </p>
                    <table class="w-full border-collapse text-left text-[13px]">
                        <thead>
                            <tr class="text-[13px] text-[#6e6e73]">
                                <th class="py-1 pr-2 font-medium">Item</th>
                                <th class="py-1 pr-2 font-medium">
                                    Pack price (RM)
                                </th>
                                <th class="py-1 pr-2 font-medium">
                                    Units / pack
                                </th>
                                <th class="py-1 text-center font-medium">
                                    Can't supply
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(line, index) in lines"
                                :key="line.id"
                                class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                data-testid="rfq-quote-line"
                            >
                                <td class="py-2 pr-2">
                                    {{ line.item }}
                                    <span class="block text-xs text-[#6e6e73]"
                                        >{{ line.quantity }}
                                        {{ line.stockUnit }}</span
                                    >
                                </td>
                                <td class="py-2 pr-2">
                                    <input
                                        v-model="quote.lines[line.id].price"
                                        inputmode="decimal"
                                        :disabled="quote.lines[line.id].cannot"
                                        :aria-label="`${line.item} pack price (RM)`"
                                        :class="box"
                                    />
                                    <span
                                        class="block pt-0.5 text-xs text-[#6e6e73] tabular-nums"
                                        aria-live="polite"
                                        >{{
                                            quote.lines[line.id].cannot
                                                ? ''
                                                : (unitHint(
                                                      quote.lines[line.id]
                                                          .price,
                                                      quote.lines[line.id].pack,
                                                      line.stockUnit,
                                                  ) ?? '')
                                        }}</span
                                    >
                                    <InputError :message="lineError(index)" />
                                </td>
                                <td class="w-24 py-2 pr-2">
                                    <input
                                        v-model="quote.lines[line.id].pack"
                                        inputmode="decimal"
                                        :disabled="quote.lines[line.id].cannot"
                                        :aria-label="`${line.item}: stock units in one pack (${line.stockUnit})`"
                                        :class="box"
                                    />
                                </td>
                                <td class="w-20 py-2 text-center">
                                    <Checkbox
                                        :model-value="
                                            quote.lines[line.id].cannot
                                        "
                                        class="mt-2.5"
                                        :aria-label="`${line.item}: the supplier can't supply it`"
                                        @update:model-value="
                                            (v: boolean | 'indeterminate') =>
                                                (quote.lines[line.id].cannot =
                                                    v === true)
                                        "
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        class="flex justify-between gap-2 rounded-[10px] bg-[#f5f9ff] px-2.5 py-2 dark:bg-sky-500/10"
                        aria-live="polite"
                        data-testid="rfq-quote-preview"
                    >
                        <span class="text-xs text-[#6e6e73]"
                            >About, for the asked quantities ({{
                                quotePreview.line
                            }})</span
                        >
                        <span class="font-semibold tabular-nums">{{
                            quotePreview.total ?? '—'
                        }}</span>
                    </p>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label class="flex min-w-0 flex-col gap-1 text-xs">
                            <span class="text-[13px] font-semibold"
                                >Lead time (days)</span
                            >
                            <input
                                v-model="quote.lead"
                                inputmode="numeric"
                                :class="box"
                            />
                            <InputError :message="quoteErrors.lead_time_days" />
                        </label>
                        <div class="flex min-w-0 flex-col gap-1 text-xs">
                            <span class="text-[13px] font-semibold"
                                >Valid until</span
                            >
                            <DateField
                                v-model="quote.validUntil"
                                aria-label="Valid until"
                                look="box"
                                class="[&>div]:h-11 lg:[&>div]:h-[34px]"
                                :min="today"
                                :max="validUntilMax"
                            />
                            <InputError :message="quoteErrors.valid_until" />
                        </div>
                        <label class="flex min-w-0 flex-col gap-1 text-xs">
                            <span class="text-[13px] font-semibold"
                                >Quote ref. (optional)</span
                            >
                            <input
                                v-model="quote.reference"
                                maxlength="60"
                                :class="box"
                            />
                            <InputError
                                :message="quoteErrors.quote_reference"
                            />
                        </label>
                    </div>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="emit('close')"
                        >Back</Button
                    >
                    <Button
                        type="submit"
                        :disabled="busy"
                        data-testid="rfq-save-quote"
                        >Save</Button
                    >
                </div>
            </form></DialogContent
        >
    </Dialog>
</template>
