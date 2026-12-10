<script setup lang="ts">
import { computed } from 'vue';

// A half ring for progress towards a target. The figure under it is the server's own percent; the ring stops at full.
const props = defineProps<{
    percent: number | null;
    label: string;
}>();

const filled = computed(() => Math.min(100, Math.max(0, props.percent ?? 0)));
</script>

<template>
    <div
        class="relative w-28 shrink-0"
        role="progressbar"
        :aria-valuenow="filled"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="label"
        data-testid="insight-gauge"
    >
        <svg viewBox="0 0 120 68" class="w-full" aria-hidden="true">
            <path
                d="M10 60 A50 50 0 0 1 110 60"
                pathLength="100"
                class="fill-none stroke-primary/15"
                stroke-width="12"
                stroke-linecap="round"
            />
            <path
                d="M10 60 A50 50 0 0 1 110 60"
                pathLength="100"
                class="fill-none stroke-primary transition-[stroke-dasharray] duration-700 ease-out"
                stroke-width="12"
                stroke-linecap="round"
                :stroke-dasharray="`${filled} 100`"
            />
        </svg>
        <span
            class="absolute inset-x-0 bottom-0 text-center text-lg font-semibold tabular-nums"
            >{{ percent === null ? '—' : `${percent}%` }}</span
        >
    </div>
</template>
