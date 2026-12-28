<script setup lang="ts">
import { AlertTriangle } from '@lucide/vue';
import { computed } from 'vue';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';

// OH-06c: the doctor may have unsaved edits (clinical note, vitals,
// diagnoses, and/or a treatment plan draft in the sibling panel) when
// pressing On Hold. Clinical save is disabled while a consultation is held,
// so silently holding would strand that work with no way back to it. This
// dialog is purely presentational - Show.vue owns the actual save/hold
// network calls and passes back processing/error state - so it stays a thin
// wrapper over the same OperationalConfirmDialog shell every other clinical
// confirmation in this workspace (see ClinicalSafetyConfirmDialog.vue) uses.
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
    'save-and-hold': [];
    'hold-without-saving': [];
}>();

// The big card names what is unsaved; the three buttons are the choices.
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
        title="Save before you hold?"
        description="Choose what to do with the work you have not saved."
        :hero="{
            label: 'Not saved yet',
            value: unsavedText,
            detail: patient,
        }"
        confirm-label="Save and hold"
        processing-label="Saving…"
        secondary-label="Discard and hold"
        secondary-processing-label="Holding…"
        secondary-variant="ghost"
        :processing="processing"
        :processing-action="processingAction"
        :error="error"
        @update:open="emit('update:open', $event)"
        @confirm="emit('save-and-hold')"
        @secondary="emit('hold-without-saving')"
    >
        <template #icon>
            <AlertTriangle class="size-5" />
        </template>
    </OperationalConfirmDialog>
</template>
