<script setup lang="ts">
// One figure in a dark blue ring with its words beside it (owner, 29 Dec 2026: "Bulatan baki").
// The ring is decoration: `text` and the lines beside it say the same thing.
import { computed } from 'vue';

const props = defineProps<{
    label: string;
    value: number;
    of: number;
    text?: string;
}>();

const LENGTH = 2 * Math.PI * 30;
const filled = computed(() =>
    props.of > 0 ? Math.min(1, Math.max(0, props.value / props.of)) : 0,
);
const shown = computed(() => props.text ?? String(props.value));
</script>

<template>
    <div class="flex min-w-0 items-center gap-3.5">
        <span class="relative size-[76px] shrink-0">
            <svg
                viewBox="0 0 76 76"
                class="size-full -rotate-90"
                fill="none"
                stroke-width="8"
                aria-hidden="true"
            >
                <circle
                    cx="38"
                    cy="38"
                    r="30"
                    class="stroke-[#e9edf3] dark:stroke-white/15"
                />
                <circle
                    v-if="filled > 0"
                    cx="38"
                    cy="38"
                    r="30"
                    class="stroke-[#153e7e] dark:stroke-[#6ea8fe]"
                    stroke-linecap="round"
                    :stroke-dasharray="`${LENGTH * filled} ${LENGTH}`"
                />
            </svg>
            <span
                class="absolute inset-0 grid place-items-center font-bold tabular-nums"
                :class="shown.length > 2 ? 'text-base' : 'text-xl'"
                >{{ shown }}</span
            >
        </span>
        <div class="min-w-0 text-[12.5px] text-muted-foreground tabular-nums">
            <p class="text-sm font-semibold text-foreground">{{ label }}</p>
            <slot />
        </div>
    </div>
</template>
