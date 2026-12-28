<script setup lang="ts">
/** Saved values as grey tiles: a small label over the value. */
defineProps<{ facts: { label: string; value: string | number }[] }>();
</script>

<template>
    <dl
        class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,8.5rem),1fr))] gap-2"
    >
        <div
            v-for="fact in facts"
            :key="fact.label"
            class="min-w-0 rounded-[10px] bg-muted/60 px-3.5 py-2.5"
        >
            <dt class="text-[12px] leading-snug text-muted-foreground">
                {{ fact.label }}
            </dt>
            <dd
                class="text-[14px] font-semibold [overflow-wrap:anywhere] tabular-nums"
            >
                {{ fact.value }}
            </dd>
        </div>
    </dl>
</template>
