<script setup lang="ts">
import { computed, ref } from 'vue';
import { STROKES, SWATCHES, shade } from './shades';

// Part of a whole. Point at a slice or its legend row and the text beside the ring shows that part; otherwise it shows
// the total. The figure sits outside the ring so a large amount never touches it (owner, 28 Dec 2026).
const props = defineProps<{
    label: string;
    slices: { label: string; value: number; display: string }[];
    totalLabel: string;
    totalDisplay: string;
}>();

const active = ref<number | null>(null);
const total = computed(() =>
    props.slices.reduce((sum, slice) => sum + Math.max(0, slice.value), 0),
);
const share = (value: number) =>
    total.value === 0 ? 0 : (Math.max(0, value) / total.value) * 100;
const arcs = computed(() => {
    let offset = 0;

    return props.slices.map((slice) => {
        const length = share(slice.value);
        const arc = { length, offset };
        offset += length;

        return arc;
    });
});
const shown = computed(() =>
    active.value === null
        ? { value: props.totalDisplay, label: props.totalLabel }
        : {
              value: props.slices[active.value].display,
              label: `${props.slices[active.value].label} · ${Math.round(share(props.slices[active.value].value))}%`,
          },
);
</script>

<template>
    <div
        class="flex min-w-0 flex-wrap items-center gap-x-5 gap-y-3"
        data-testid="insight-donut"
    >
        <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2">
            <svg
                viewBox="0 0 42 42"
                class="size-32 shrink-0 -rotate-90"
                role="img"
                :aria-label="`${label}: ${slices.map((slice) => `${slice.label} ${slice.display}`).join(', ')}`"
            >
                <circle
                    cx="21"
                    cy="21"
                    r="15.915"
                    class="fill-none stroke-muted"
                    stroke-width="6"
                />
                <circle
                    v-for="(arc, index) in arcs"
                    :key="slices[index].label"
                    cx="21"
                    cy="21"
                    r="15.915"
                    class="fill-none transition-[stroke-width,opacity] duration-200"
                    :class="[
                        shade(STROKES, index),
                        active !== null && active !== index ? 'opacity-40' : '',
                    ]"
                    :stroke-width="active === index ? 7.5 : 6"
                    :stroke-dasharray="`${Math.max(0, arc.length - 0.6)} ${100 - Math.max(0, arc.length - 0.6)}`"
                    :stroke-dashoffset="-arc.offset"
                    @mouseenter="active = index"
                    @mouseleave="active = null"
                />
            </svg>
            <!-- A fixed width, so pointing at a part never moves the legend. -->
            <div class="flex w-40 min-w-0 flex-col gap-1" aria-hidden="true">
                <span
                    class="text-xl leading-tight font-semibold tabular-nums"
                    >{{ shown.value }}</span
                >
                <span class="text-[13px] leading-tight text-muted-foreground">{{
                    shown.label
                }}</span>
            </div>
        </div>
        <ul class="grid min-w-0 flex-1 basis-56 gap-1 text-sm">
            <li
                v-for="(slice, index) in slices"
                :key="slice.label"
                class="flex items-center justify-between gap-3 rounded-lg px-2 py-1 transition"
                :class="active === index ? 'bg-muted' : ''"
                tabindex="0"
                @mouseenter="active = index"
                @mouseleave="active = null"
                @focus="active = index"
                @blur="active = null"
            >
                <span class="flex min-w-0 items-center gap-2">
                    <span
                        class="size-2.5 shrink-0 rounded-sm"
                        :class="shade(SWATCHES, index)"
                        aria-hidden="true"
                    />
                    <span class="truncate capitalize">{{ slice.label }}</span>
                </span>
                <span class="shrink-0 tabular-nums">
                    {{ slice.display }}
                    <span class="text-xs text-muted-foreground"
                        >{{ Math.round(share(slice.value)) }}%</span
                    >
                </span>
            </li>
        </ul>
    </div>
</template>
