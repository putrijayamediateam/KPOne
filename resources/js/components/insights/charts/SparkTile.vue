<script setup lang="ts">
import { computed } from 'vue';

// A headline figure with its change and, when there is a trend, a small line. A selectable tile is a button that
// switches the page's main chart to its figure.
const props = defineProps<{
    label: string;
    value: string;
    delta?: string;
    deltaTone?: 'good' | 'bad' | 'neutral';
    points?: number[];
    selectable?: boolean;
    active?: boolean;
}>();
defineEmits<{ select: [] }>();

const line = computed(() => {
    const points = props.points ?? [];

    if (points.length < 2) {
        return null;
    }

    const max = Math.max(...points);
    const min = Math.min(0, ...points);
    const span = max - min || 1;
    const coords = points.map(
        (value, index) =>
            `${(index / (points.length - 1)) * 100},${28 - ((value - min) / span) * 25}`,
    );

    return {
        stroke: `M${coords.join(' L')}`,
        area: `M0,30 L${coords.join(' L')} L100,30 Z`,
    };
});

const toneClass = computed(
    () =>
        ({
            good: 'text-success',
            bad: 'text-destructive',
            neutral: 'text-muted-foreground',
        })[props.deltaTone ?? 'neutral'],
);
</script>

<template>
    <component
        :is="selectable ? 'button' : 'div'"
        :type="selectable ? 'button' : undefined"
        :aria-pressed="selectable ? (active ?? false) : undefined"
        class="flex min-w-0 flex-col gap-0.5 rounded-2xl p-4 text-left shadow-card transition dark:ring-1 dark:ring-white/5"
        :class="[
            active
                ? 'bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] ring-2 ring-primary/40 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))]'
                : 'bg-card',
            selectable
                ? 'cursor-pointer hover:-translate-y-0.5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
                : '',
        ]"
        data-testid="insight-tile"
        @click="selectable && $emit('select')"
    >
        <span class="text-xs text-muted-foreground">{{ label }}</span>
        <span
            class="text-xl font-semibold tracking-tight tabular-nums sm:text-2xl"
            >{{ value }}</span
        >
        <span v-if="delta" class="text-xs tabular-nums" :class="toneClass">{{
            delta
        }}</span>
        <slot />
        <svg
            v-if="line"
            viewBox="0 0 100 30"
            preserveAspectRatio="none"
            class="mt-1.5 h-8 w-full"
            aria-hidden="true"
        >
            <path :d="line.area" class="fill-primary/10" />
            <path
                :d="line.stroke"
                class="fill-none stroke-primary"
                stroke-width="2"
                stroke-linejoin="round"
                stroke-linecap="round"
                vector-effect="non-scaling-stroke"
            />
        </svg>
    </component>
</template>
