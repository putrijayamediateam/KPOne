<script setup lang="ts">
import { computed, ref } from 'vue';
import { FILLS, STROKES, shade } from './shades';

// Branches side by side on a few measures, each scored 0 to 100 by the page. Point at a branch in the legend to
// bring its shape forward. Lines also differ by dash, so colour is never the only cue.
const props = defineProps<{
    label: string;
    axes: string[];
    series: { name: string; values: number[]; detail: string }[];
}>();

const active = ref<number | null>(null);
const dashes = ['', '5 3', '2 3', '8 3 2 3', '1 2', '6 2'];
const centre = { x: 150, y: 120 };
const radius = 82;
const at = (axis: number, r: number) => {
    const angle = -Math.PI / 2 + (axis / props.axes.length) * Math.PI * 2;

    return {
        x: centre.x + Math.cos(angle) * r,
        y: centre.y + Math.sin(angle) * r,
    };
};
const point = (axis: number, score: number) =>
    at(axis, (Math.min(100, Math.max(0, score)) / 100) * radius);
const polygon = (values: number[]) =>
    values
        .map((value, axis) => {
            const p = point(axis, value);

            return `${p.x.toFixed(1)},${p.y.toFixed(1)}`;
        })
        .join(' ');
const rings = computed(() =>
    [25, 50, 75, 100].map((score) => polygon(props.axes.map(() => score))),
);
const labels = computed(() =>
    props.axes.map((name, axis) => {
        // Outside the largest shape, so a name never sits on a line.
        const p = at(axis, radius * 1.16);

        return {
            name,
            x: p.x,
            y: p.y,
            anchor:
                Math.abs(p.x - centre.x) < 4
                    ? 'middle'
                    : p.x > centre.x
                      ? 'start'
                      : 'end',
        };
    }),
);
</script>

<template>
    <div
        class="flex min-w-0 flex-wrap items-center gap-4"
        data-testid="insight-radar"
    >
        <svg
            viewBox="-60 0 420 240"
            class="w-full max-w-[26rem]"
            role="img"
            :aria-label="`${label}. ${series.map((item) => item.detail).join(' ')}`"
        >
            <polygon
                v-for="(ring, index) in rings"
                :key="index"
                :points="ring"
                class="fill-none stroke-border"
                stroke-width="1"
            />
            <line
                v-for="(_, axis) in axes"
                :key="`axis-${axis}`"
                :x1="centre.x"
                :y1="centre.y"
                :x2="point(axis, 100).x"
                :y2="point(axis, 100).y"
                class="stroke-border"
                stroke-width="1"
            />
            <polygon
                v-for="(item, index) in series"
                :key="item.name"
                :points="polygon(item.values)"
                class="transition-opacity duration-200"
                :class="[
                    shade(STROKES, index),
                    index === 0 || active === index
                        ? shade(FILLS, 4)
                        : 'fill-none',
                    active !== null && active !== index ? 'opacity-25' : '',
                ]"
                stroke-width="2"
                stroke-linejoin="round"
                :stroke-dasharray="dashes[index % dashes.length] || undefined"
            />
            <text
                v-for="axisLabel in labels"
                :key="axisLabel.name"
                :x="axisLabel.x"
                :y="axisLabel.y"
                :text-anchor="axisLabel.anchor"
                dominant-baseline="middle"
                class="fill-muted-foreground text-xs"
            >
                {{ axisLabel.name }}
            </text>
        </svg>
        <ul class="grid min-w-[9rem] flex-1 gap-1 text-sm">
            <li
                v-for="(item, index) in series"
                :key="item.name"
                class="flex items-center gap-2 rounded-lg px-2 py-1 transition"
                :class="active === index ? 'bg-muted' : ''"
                tabindex="0"
                @mouseenter="active = index"
                @mouseleave="active = null"
                @focus="active = index"
                @blur="active = null"
            >
                <svg width="22" height="8" aria-hidden="true" class="shrink-0">
                    <line
                        x1="1"
                        y1="4"
                        x2="21"
                        y2="4"
                        :class="shade(STROKES, index)"
                        stroke-width="2.5"
                        :stroke-dasharray="
                            dashes[index % dashes.length] || undefined
                        "
                    />
                </svg>
                <span class="truncate">{{ item.name }}</span>
                <span class="sr-only">{{ item.detail }}</span>
            </li>
        </ul>
    </div>
</template>
