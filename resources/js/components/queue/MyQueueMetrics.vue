<script setup lang="ts">
// Port of the demo MyQueue metric tiles: one tile per tab, the selected tile gets a ring.
// Display and tab selection only; counts come from the live queue snapshot.
defineProps<{
    metrics: Array<{ value: string; label: string; count: number }>;
    active: string;
}>();
const emit = defineEmits<{ select: [value: string] }>();
</script>

<template>
    <div
        class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-3.5"
        data-testid="my-queue-metrics"
    >
        <button
            v-for="metric in metrics"
            :key="metric.value"
            type="button"
            class="flex flex-col gap-1 rounded-[14px] border-0 bg-card px-5 py-[18px] text-left shadow-card"
            :class="active === metric.value ? 'ring-2 ring-primary' : ''"
            :aria-pressed="active === metric.value"
            @click="emit('select', metric.value)"
        >
            <span
                class="text-2xl font-semibold tracking-[-0.02em] tabular-nums"
                >{{ metric.count }}</span
            >
            <span class="text-xs text-muted-foreground">{{
                metric.label
            }}</span>
        </button>
    </div>
</template>
