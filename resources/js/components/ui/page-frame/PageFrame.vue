<script setup lang="ts">
/**
 * UI-RESTYLE 0.3a: the one page frame (GUIDE section 19). It sets the side padding (16 px on a phone, 32 px from
 * 1024 px) and the 24 px gap between cards. Every width fills the screen, as in the owner's demo (3 Dec 2026).
 * Classic only (CO-3): the Version 2 breadcrumb (UX-20) is no longer drawn here.
 */
withDefaults(
    defineProps<{
        /** Kept for existing callers; every value now fills the available width. */
        width?: 'narrow' | 'default' | 'work' | 'wide';
    }>(),
    { width: 'default' },
);
</script>

<template>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-6 px-4 py-6 lg:px-8"
        :data-width="width"
        data-test="page-frame"
    >
        <slot />
        <!-- A page that already has activity data passes it here; the strip sits at the bottom of the frame. -->
        <section
            v-if="$slots.activity"
            class="rounded-[14px] border bg-card p-4"
            data-test="page-frame-activity"
        >
            <slot name="activity" />
        </section>
    </div>
</template>
