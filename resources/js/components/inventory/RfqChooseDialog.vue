<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { chooseReasons, rm } from '@/lib/rfq';

// Inventory page 6 (owner, 23 Dec 2026): Choose opens over the Quotations list too; shared with the round page.
export type ChooseRfq = {
    publicId: string;
    supplier: string;
    lockVersion: number;
    quote: {
        expired: boolean;
        cheapestTotal?: boolean;
        gapSen?: number | null;
    } | null;
};

const props = defineProps<{
    rfq: ChooseRfq | null;
    expectedBranchId: number;
    roundPublicId: string;
    // 'list' brings the person back to the Quotations list.
    from?: 'list';
    serverErrors?: Record<string, string>;
}>();
const emit = defineEmits<{ close: [] }>();

const busy = ref(false);
const choice = reactive({ reason: '', note: '', confirmed: false });
const chooseErrors = ref<Record<string, string>>({});
watch(
    () => props.rfq,
    (r) => {
        if (r) {
            choice.reason = '';
            choice.note = '';
            choice.confirmed = false;
            chooseErrors.value = { ...(props.serverErrors ?? {}) };
        }
    },
    { immediate: true },
);
const needsReason = computed(
    () => props.rfq !== null && !props.rfq.quote?.cheapestTotal,
);
const gapText = computed(() => {
    const gap = props.rfq?.quote?.gapSen;

    return gap !== null && gap !== undefined && gap > 0
        ? `${rm(gap)} more than the cheapest`
        : null;
});
const submitChoose = () => {
    const r = props.rfq;

    if (!r) {
        return;
    }

    chooseErrors.value = {};

    if (needsReason.value && !choice.reason) {
        chooseErrors.value.reason = 'Choose a reason.';
    }

    if (choice.reason === 'other' && !choice.note.trim()) {
        chooseErrors.value.note = 'Say why in a short note.';
    }

    if (r.quote?.expired && !choice.confirmed) {
        chooseErrors.value.still_valid_confirmed = 'Tick to continue.';
    }

    if (Object.keys(chooseErrors.value).length) {
        return;
    }

    router.post(
        `/inventory/rfqs/${r.publicId}/choose`,
        {
            expected_branch_id: props.expectedBranchId,
            round_public_id: props.roundPublicId,
            from: props.from ?? null,
            lock_version: r.lockVersion,
            reason: needsReason.value ? choice.reason : null,
            note: choice.reason === 'other' ? choice.note.trim() : null,
            still_valid_confirmed: r.quote?.expired ? choice.confirmed : false,
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => emit('close'),
            onError: (bag) =>
                (chooseErrors.value = bag as Record<string, string>),
        },
    );
};
const chooseGeneral = computed(
    () =>
        Object.entries(chooseErrors.value).find(
            ([key]) => !/^(reason|note|still_valid_confirmed)$/.test(key),
        )?.[1] ?? null,
);
</script>

<template>
    <Dialog
        :open="rfq !== null"
        @update:open="(v: boolean) => !v && emit('close')"
    >
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Choose {{ rfq?.supplier }}?</DialogTitle>
                <DialogDescription
                    >Choosing is not an approval: the purchase order is still
                    approved by a Director or Finance Officer who did not raise
                    it.</DialogDescription
                >
            </DialogHeader>
            <form
                v-if="rfq"
                class="space-y-3"
                novalidate
                @submit.prevent="submitChoose"
            >
                <p
                    v-if="chooseGeneral"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ chooseGeneral }}
                </p>
                <p v-if="gapText" class="text-sm" data-testid="rfq-gap">
                    {{ gapText }}
                </p>
                <fieldset v-if="needsReason" class="space-y-2">
                    <legend class="text-sm font-medium">
                        This is not the cheapest quote. Why choose it?
                    </legend>
                    <label
                        v-for="(label, value) in chooseReasons"
                        :key="value"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                    >
                        <input
                            v-model="choice.reason"
                            type="radio"
                            name="choose-reason"
                            :value="value"
                            class="size-4 accent-primary"
                        />
                        {{ label }}
                    </label>
                    <InputError :message="chooseErrors.reason" />
                </fieldset>
                <div v-if="choice.reason === 'other'" class="space-y-1">
                    <label for="choose-note" class="text-sm font-medium"
                        >Note</label
                    >
                    <Textarea
                        id="choose-note"
                        v-model="choice.note"
                        maxlength="200"
                    />
                    <InputError :message="chooseErrors.note" />
                </div>
                <div v-if="rfq.quote?.expired" class="space-y-1">
                    <label class="flex min-h-11 items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="choice.confirmed"
                            @update:model-value="
                                (v) => (choice.confirmed = v === true)
                            "
                        />
                        Still valid, confirmed with the supplier
                    </label>
                    <InputError :message="chooseErrors.still_valid_confirmed" />
                </div>
                <div
                    class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                >
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        @click="emit('close')"
                        >Back</Button
                    >
                    <Button
                        type="submit"
                        class="min-h-11 rounded-full lg:min-h-9"
                        :disabled="busy"
                        >Choose this quote</Button
                    >
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
