<script setup lang="ts">
import { AlertTriangle } from '@lucide/vue';
import { computed } from 'vue';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';

// Q-14 (owner decision 21 Nov 2026): Complete Consultation must never go ahead with unsaved clinical work. Like the Hold
// dialog (UnsavedClinicalWorkDialog, left as it is), this is purely presentational: Show.vue owns the saves and passes back
// processing and error state. "Continue" because the existing "Complete consultation?" confirm dialog still follows.
const props = defineProps<{
    open: boolean;
    unsavedItems: string[];
    /** Patient and queue number, shown in the big card. */
    patient?: string;
    processing: boolean;
    processingAction: 'confirm' | 'secondary';
    error: string;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    'save-and-continue': [];
    'continue-without-saving': [];
}>();

const unsavedText = computed(() => {
    const items = props.unsavedItems;
    const list =
        items.length <= 1
            ? (items[0] ?? 'work')
            : `${items.slice(0, -1).join(', ')} and ${items[items.length - 1]}`;

    return list.charAt(0).toUpperCase() + list.slice(1);
});
</script>

<template>
    <OperationalConfirmDialog
        :open="open"
        title="Save before you continue?"
        description="Choose what to do with the work you have not saved."
        :hero="{
            label: 'Not saved yet',
            value: unsavedText,
            detail: patient,
        }"
        confirm-label="Save and continue"
        processing-label="Saving…"
        secondary-label="Discard and continue"
        secondary-processing-label="Discarding…"
        secondary-variant="outline"
        :processing="processing"
        :processing-action="processingAction"
        :error="error"
        @update:open="emit('update:open', $event)"
        @confirm="emit('save-and-continue')"
        @secondary="emit('continue-without-saving')"
    >
        <template #icon>
            <AlertTriangle class="size-5" />
        </template>
    </OperationalConfirmDialog>
</template>
