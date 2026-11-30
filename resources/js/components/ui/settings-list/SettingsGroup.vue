<script setup lang="ts">
/**
 * Settings list look from the design demo: a small muted title above one white 14 px card whose rows are separated by
 * hairlines inset 16 px from the left. Rows are SettingsRow or any element; a note under the card is the `note` slot.
 */
defineProps<{ title?: string }>();
</script>

<template>
    <section class="flex flex-col gap-1.5" data-test="settings-group">
        <h3
            v-if="title"
            class="px-3.5 text-[12.5px] font-medium text-muted-foreground"
        >
            {{ title }}
        </h3>
        <div
            class="overflow-hidden rounded-[14px] bg-card shadow-card [&>*+*]:ml-4 [&>*+*]:border-t [&>*+*]:border-border"
        >
            <slot />
        </div>
        <p
            v-if="$slots.note"
            class="px-3.5 text-[12.5px] text-muted-foreground"
        >
            <slot name="note" />
        </p>
    </section>
</template>
