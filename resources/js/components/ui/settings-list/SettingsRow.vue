<script setup lang="ts">
/** One settings row: the label on the left and the control, right-aligned, on the right (demo look). */
defineProps<{ label: string; for?: string; error?: string }>();
</script>

<template>
    <div data-test="settings-row">
        <div
            class="flex min-h-12 items-center justify-between gap-4 px-4 max-sm:flex-wrap"
        >
            <label :for="$props.for" class="flex-none text-sm">{{
                label
            }}</label>
            <div class="flex min-w-0 flex-1 justify-end">
                <slot />
            </div>
        </div>
        <p v-if="error" role="alert" class="px-4 pb-2 text-xs text-destructive">
            {{ error }}
        </p>
    </div>
</template>
