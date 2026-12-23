<script setup lang="ts">
// STK-61: a returned case keeps its return as history, and someone who may not decide sees why.
import { formatDate } from '@/lib/presentation';

defineProps<{
    returned?: {
        reason: string;
        by: string | null;
        at: string;
        note?: string;
    } | null;
    decideHint?: string | null;
}>();

const reasons: Record<string, string> = {
    wrong_quantity: 'Wrong quantity',
    wrong_batch_or_location: 'Wrong batch or location',
    wrong_reason: 'Wrong reason',
    not_needed: 'Not needed',
    other: 'Other',
    stock_changed: 'Stock changed after the snapshot',
};
</script>

<template>
    <p v-if="returned" class="break-words" data-testid="case-returned">
        <span
            class="mr-1 inline-flex items-center rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
            >Returned</span
        >{{ reasons[returned.reason] ?? returned.reason
        }}<span class="text-muted-foreground">
            · {{ returned.by ?? 'Staff member' }} ·
            {{ formatDate(returned.at) }}</span
        ><span v-if="returned.note" class="block text-muted-foreground"
            >Note: {{ returned.note }}
            <span class="block text-xs"
                >Only the proposer and approvers see this note.</span
            ></span
        >
    </p>
    <p
        v-if="decideHint"
        class="text-muted-foreground"
        data-testid="case-decide-hint"
    >
        {{ decideHint }}
    </p>
</template>
