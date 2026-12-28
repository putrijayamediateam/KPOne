<script setup lang="ts">
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';

// The question useLeaveGuard asks before unsaved typing is lost.
defineProps<{ open: boolean }>();
defineEmits<{ 'update:open': [value: boolean]; leave: [] }>();
</script>

<template>
    <OperationalConfirmDialog
        :open="open"
        title="Leave this page?"
        description="What you typed is not saved."
        :hero="{ label: 'This form', value: 'Not saved' }"
        confirm-label="Leave page"
        cancel-label="Stay here"
        destructive
        @update:open="$emit('update:open', $event)"
        @confirm="$emit('leave')"
    />
</template>
