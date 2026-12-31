<script setup lang="ts">
/** Saved values as lines: the name at the left, the value at the right. */
defineProps<{ rows: { label: string; value: string | number }[] }>();
</script>

<template>
    <dl v-if="rows.length > 0" class="text-[13.5px]">
        <div
            v-for="row in rows"
            :key="row.label"
            class="flex justify-between gap-4 border-t border-border/60 py-2"
        >
            <dt class="max-w-[60%] shrink-0">{{ row.label }}</dt>
            <dd class="text-right tabular-nums">{{ row.value }}</dd>
        </div>
    </dl>
</template>
