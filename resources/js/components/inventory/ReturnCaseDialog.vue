<script setup lang="ts">
// STK-61 (owner tick box, 25 Nov 2026): send a waiting write-off, reversal or count variance back. Nothing moves in
// stock; the proposer can start a new one. Daniel: reasons as radios with none chosen, a 200-character note for
// "Other", and a filled (not red) confirm.
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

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
    <Dialog
        :open="row !== null"
        @update:open="
            (value) => {
                if (!value) emit('close');
            }
        "
        ><DialogContent
            :show-close-button="false"
            class="max-h-[90dvh] gap-3 overflow-y-auto rounded-[22px] p-5 sm:max-w-[460px]"
            data-testid="return-case-dialog"
            ><DialogHeader
                ><DialogTitle class="text-[19px] font-bold"
                    >Reject {{ row?.number ?? 'this case' }}</DialogTitle
                ><DialogDescription class="text-xs">
                    This sends the case back. Nothing changes in stock. The
                    proposer can start a new one.</DialogDescription
                ></DialogHeader
            >
            <!-- Page 13 (owner pick A, 23 Dec 2026): the case in a grey box, the reasons as chips (radios inside). -->
            <form class="grid gap-3" @submit.prevent="send">
                <div
                    class="flex justify-between gap-2 rounded-[14px] bg-black/[0.04] px-3 py-2.5 dark:bg-white/5"
                >
                    <div class="min-w-0">
                        <p class="text-[13px] font-semibold">
                            {{ row?.item ?? row?.sku_code }}
                        </p>
                        <p
                            class="text-xs break-words text-[#6e6e73] dark:text-muted-foreground"
                        >
                            {{ row?.sku_code }} · {{ row?.batch_number }} ·
                            {{ row?.location }}
                        </p>
                    </div>
                    <div
                        v-if="row?.quantity && mode === 'writeoff'"
                        class="shrink-0 text-right"
                    >
                        <p
                            class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Write-off
                        </p>
                        <p class="text-[13px] font-semibold tabular-nums">
                            {{ Number(row.quantity) }} {{ row.stock_unit }}
                        </p>
                    </div>
                </div>
                <fieldset>
                    <legend
                        class="mb-1.5 text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        Reason
                    </legend>
                    <div class="flex flex-wrap gap-1.5">
                        <label
                            v-for="(text, code) in returnReasons"
                            :key="code"
                            class="inline-flex min-h-11 cursor-pointer items-center rounded-full border px-3 text-[13px] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring lg:min-h-8"
                            :class="
                                form.return_reason === code
                                    ? 'border-[rgba(0,122,255,0.45)] bg-[#e8f0fe] font-semibold text-[#1a4fa0] dark:bg-blue-500/20 dark:text-blue-200'
                                    : 'border-black/[0.12] bg-card font-medium text-[#3a3a3c] hover:bg-accent dark:border-white/15 dark:text-foreground'
                            "
                            ><input
                                v-model="form.return_reason"
                                type="radio"
                                name="return_reason"
                                :value="code"
                                class="sr-only"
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
                <p v-if="!picked" class="text-xs text-muted-foreground">
                    Pick a reason to continue.
                </p>
                <InputError
                    v-for="(message, field) in form.errors"
                    :key="field"
                    :message="message"
                />
                <!-- Page 13 (prototype): a grey Cancel and a wide blue button. -->
                <div class="flex gap-2.5">
                    <button
                        type="button"
                        class="inline-flex min-h-11 flex-1 items-center justify-center rounded-full bg-black/5 px-4 text-sm font-semibold whitespace-nowrap hover:bg-black/10 lg:min-h-10 dark:bg-white/10"
                        @click="emit('close')"
                    >
                        Back</button
                    ><button
                        type="submit"
                        class="inline-flex min-h-11 flex-[2] items-center justify-center rounded-full bg-[#006ae0] px-4 text-sm font-semibold whitespace-nowrap text-white hover:bg-[#006ae0]/90 aria-disabled:opacity-60 lg:min-h-10"
                        :aria-disabled="!picked || form.processing"
                        data-testid="return-case-confirm"
                    >
                        Reject
                    </button>
                </div>
            </form></DialogContent
        ></Dialog
    >
</template>
