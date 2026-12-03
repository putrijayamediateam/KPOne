<script setup lang="ts">
/** One settings row: the label on the left and the control, right-aligned, on the right (demo look). */
defineProps<{
    label: string;
    for?: string;
    error?: string;
    required?: boolean;
}>();
</script>

<template>
    <div data-test="settings-row">
        <div
            class="flex min-h-12 items-center justify-between gap-4 px-4 max-sm:flex-col max-sm:items-stretch max-sm:gap-0.5 max-sm:py-2"
        >
            <label :for="$props.for" class="flex-none text-sm">{{
                label
            }}<span v-if="required" aria-hidden="true"> *</span></label>
            <div class="flex min-w-0 flex-1 justify-end max-sm:w-full max-sm:justify-start [&>*:not(.sr-only)]:max-sm:w-full">
                <slot />
            </div>
        </div>
        <p
            v-if="error"
            :id="`${$props.for}-error`"
            role="alert"
            class="px-4 pb-2 text-xs text-destructive"
        >
            {{ error }}
        </p>
    </div>
</template>
