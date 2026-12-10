<script setup lang="ts">
// Page review (owner, 4 Dec 2026, Edit patient design A): a changed field also shows the value it had when loaded.
defineProps<{ was?: string | null }>();
</script>

<template>
    <span
        class="ml-2 rounded-lg bg-info-wash px-1.5 py-0.5 align-middle text-[12px] font-semibold text-info"
        data-testid="field-changed-mark"
        >Changed</span
    ><span
        v-if="was !== undefined && was !== null"
        class="ml-1.5 inline-block max-w-[14rem] truncate align-middle text-[12px] font-normal text-muted-foreground"
        :title="'Was ' + (was || 'empty')"
        >was {{ was || 'empty' }}</span
    >
</template>
