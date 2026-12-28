<script setup lang="ts">
// STK-61 (owner tick box, 25 Nov 2026): send a waiting write-off, reversal or count variance back. Nothing moves in
// stock; the proposer can start a new one. Daniel: reasons as radios with none chosen, a 200-character note for
// "Other", and a filled (not red) confirm.
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';

export type ReturnableCase = {
    id: number;
    lock_version: number;
    sku_code: string;
    batch_number: string;
    location: string;
    number?: string | null;
    item?: string | null;
    quantity?: string | null;
    stock_unit?: string;
};

const props = defineProps<{
    row: ReturnableCase | null;
    branchId: number;
    mode: 'count' | 'writeoff';
}>();
const emit = defineEmits<{ close: [] }>();

const returnReasons: Record<string, string> = {
    wrong_quantity: 'Wrong quantity',
    wrong_batch_or_location: 'Wrong batch or location',
    wrong_reason: 'Wrong reason',
    not_needed: 'Not needed',
    other: 'Other',
};

const form = useForm({ return_reason: '', return_note: '' });
const picked = computed(() => form.return_reason !== '');
const hero = computed(() => {
    const row = props.row;
    const item = row?.item ?? row?.sku_code;
    const where = [row?.sku_code, `batch ${row?.batch_number}`, row?.location];

    return row?.quantity && props.mode === 'writeoff'
        ? {
              label: 'Write-off',
              value: `${Number(row.quantity)} ${row.stock_unit ?? ''}`.trim(),
              detail: [item, ...where].join(' · '),
          }
        : {
              label: row?.number ?? 'Count difference',
              value: item,
              detail: where.join(' · '),
          };
});
watch(
    () => props.row?.id,
    () => {
        form.reset();
        form.clearErrors();
    },
);

function send() {
    if (!props.row || !picked.value) {
        return;
    }

    const row = props.row;
    form.transform((data) => ({
        expected_branch_id: props.branchId,
        lock_version: row.lock_version,
        retry_key: crypto.randomUUID(),
        return_reason: data.return_reason,
        ...(data.return_reason === 'other'
            ? { return_note: data.return_note }
            : {}),
        return_to: props.mode,
    })).post(`/inventory/governed/${row.id}/returned`, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
</script>

<template>
    <OperationalConfirmDialog
        :open="row !== null"
        :title="
            mode === 'count' ? 'Reject this count?' : 'Reject this write-off?'
        "
        description="This sends the case back. Nothing changes in stock. The proposer can start a new one."
        :hero="hero"
        confirm-label="Reject"
        cancel-label="Back"
        destructive
        :confirm-disabled="!picked"
        confirm-disabled-reason="Pick a reason to continue."
        :processing="form.processing"
        data-testid="return-case-dialog"
        @update:open="(value) => !value && emit('close')"
        @confirm="send"
    >
        <!-- Page 13 (owner pick A, 23 Dec 2026): the case on top, the reasons as chips (radios inside). -->
        <fieldset>
            <legend
                class="mb-1.5 text-xs text-[#6e6e73] dark:text-muted-foreground"
            >
                Reason
            </legend>
            <div class="flex flex-wrap">
                <label v-for="(text, code) in returnReasons" :key="code"
                    ><input
                        v-model="form.return_reason"
                        type="radio"
                        name="return_reason"
                        :value="code"
                    />{{ text }}</label
                >
            </div>
        </fieldset>
        <label v-if="form.return_reason === 'other'" class="block"
            ><span class="flex justify-between text-sm"
                >Note<span class="text-muted-foreground tabular-nums"
                    >{{ form.return_note.length }} / 200</span
                ></span
            ><textarea
                v-model="form.return_note"
                maxlength="200"
                rows="3"
                class="mt-1 w-full rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-3 py-2 dark:border-white/25"
                data-testid="return-note"
            /><span class="text-xs text-muted-foreground"
                >Do not write patient details.</span
            ></label
        >
        <InputError
            v-for="(message, field) in form.errors"
            :key="field"
            :message="message"
        />
    </OperationalConfirmDialog>
</template>
