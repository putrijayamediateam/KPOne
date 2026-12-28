<script setup lang="ts">
import { computed, ref } from 'vue';
import { labelStep } from './shades';

// A trend line with a soft fill. Point at (or arrow along) the line to read each point; the dashed line is the
// average the server already gave, when there is one.
const props = defineProps<{
    label: string;
    points: { label: string; value: number; detail: string }[];
    average?: number | null;
    averageLabel?: string;
    format: (value: number) => string;
}>();

const active = ref<number | null>(null);
const max = computed(() =>
    Math.max(1, props.average ?? 0, ...props.points.map((p) => p.value)),
);
const x = (index: number) =>
    props.points.length === 1 ? 50 : (index / (props.points.length - 1)) * 100;
const y = (value: number) => 100 - (value / max.value) * 90;
const coords = computed(() =>
    props.points.map((point, index) => `${x(index)},${y(point.value)}`),
);
const step = computed(() => labelStep(props.points.length));
const current = computed(() =>
    active.value === null ? null : props.points[active.value],
);

const move = (by: number) => {
    if (props.points.length === 0) {
        return;
    }

    active.value = Math.min(
        props.points.length - 1,
        Math.max(0, (active.value ?? (by > 0 ? -1 : props.points.length)) + by),
    );
};
</script>

<template>
    <div class="min-w-0">
        <div
            class="relative h-56 rounded-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            role="img"
            tabindex="0"
            :aria-label="label"
            data-testid="insight-area-chart"
            @keydown.left.prevent="move(-1)"
            @keydown.right.prevent="move(1)"
            @mouseleave="active = null"
            @blur="active = null"
        >
            <div
                v-for="line in [0, 1, 2, 3]"
                :key="line"
                class="absolute inset-x-0 border-t border-border/60"
                :style="{ top: `${10 + line * 30}%` }"
                aria-hidden="true"
            />
            <span
                v-if="points.some((point) => point.value > 0)"
                class="absolute top-0 left-0 -translate-y-1/2 bg-card pr-1 text-xs text-muted-foreground tabular-nums"
                aria-hidden="true"
                >{{ format(max) }}</span
            >
            <svg
                v-if="points.length"
                viewBox="0 0 100 100"
                preserveAspectRatio="none"
                class="absolute inset-0 h-full w-full overflow-visible"
                aria-hidden="true"
            >
                <path
                    :d="`M${x(0)},100 L${coords.join(' L')} L${x(points.length - 1)},100 Z`"
                    class="fill-primary/12"
                />
                <path
                    :d="`M${coords.join(' L')}`"
                    class="fill-none stroke-primary"
                    stroke-width="2.25"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                    vector-effect="non-scaling-stroke"
                />
                <line
                    v-if="average != null && average > 0"
                    x1="0"
                    x2="100"
                    :y1="y(average)"
                    :y2="y(average)"
                    class="stroke-muted-foreground/70"
                    stroke-width="1.25"
                    stroke-dasharray="4 4"
                    vector-effect="non-scaling-stroke"
                />
            </svg>
            <div class="absolute inset-0 flex" aria-hidden="true">
                <div
                    v-for="(point, index) in points"
                    :key="`${point.label}-${index}`"
                    class="h-full flex-1"
                    @mouseenter="active = index"
                />
            </div>
            <template v-if="current && active !== null">
                <div
                    class="pointer-events-none absolute top-0 bottom-0 border-l border-primary/30"
                    :style="{ left: `${x(active)}%` }"
                    aria-hidden="true"
                />
                <span
                    class="pointer-events-none absolute size-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-card bg-primary"
                    :style="{
                        left: `${x(active)}%`,
                        top: `${y(current.value)}%`,
                    }"
                    aria-hidden="true"
                />
                <span
                    class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-[calc(100%+10px)] rounded-lg bg-foreground px-2.5 py-1.5 text-xs whitespace-nowrap text-background shadow-card"
                    :style="{
                        left: `${Math.min(88, Math.max(12, x(active)))}%`,
                        top: `${y(current.value)}%`,
                    }"
                    role="status"
                    >{{ current.label }} · {{ current.detail }}</span
                >
            </template>
        </div>
        <div class="mt-1.5 flex" aria-hidden="true">
            <span
                v-for="(point, index) in points"
                :key="`${point.label}-label-${index}`"
                class="flex min-w-0 flex-1 justify-center text-xs whitespace-nowrap text-muted-foreground"
                :class="
                    index % step
                        ? 'invisible'
                        : (index / step) % 2
                          ? 'max-sm:invisible'
                          : ''
                "
                >{{ point.label }}</span
            >
        </div>
        <p
            v-if="average != null && average > 0 && averageLabel"
            class="mt-2 flex items-center gap-2 text-xs text-muted-foreground"
        >
            <span
                class="w-5 border-t border-dashed border-muted-foreground"
                aria-hidden="true"
            />{{ averageLabel }}
        </p>
    </div>
</template>
