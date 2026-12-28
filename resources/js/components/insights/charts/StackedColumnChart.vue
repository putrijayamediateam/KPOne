<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { SWATCHES, labelStep, shade } from './shades';

// Each column is one day, split by series (for example payment methods). Point at a column for its breakdown.
const props = defineProps<{
    label: string;
    series: string[];
    columns: { label: string; parts: number[] }[];
    format: (value: number) => string;
}>();

const grown = ref(false);
onMounted(() => requestAnimationFrame(() => (grown.value = true)));

const total = (parts: number[]) =>
    parts.reduce((sum, part) => sum + Math.max(0, part), 0);
const max = computed(() =>
    Math.max(1, ...props.columns.map((column) => total(column.parts))),
);
const step = computed(() => labelStep(props.columns.length));
</script>

<template>
    <div class="min-w-0">
        <ul
            class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <li
                v-for="(name, index) in series"
                :key="name"
                class="flex items-center gap-1.5"
            >
                <span
                    class="size-2.5 rounded-sm"
                    :class="shade(SWATCHES, index)"
                    aria-hidden="true"
                />{{ name }}
            </li>
        </ul>
        <div
            class="flex h-56 min-w-0 items-end justify-center gap-1 border-b border-border px-1"
            role="group"
            :aria-label="label"
            data-testid="insight-stacked-chart"
        >
            <div
                v-for="(column, index) in columns"
                :key="`${column.label}-${index}`"
                class="group relative flex h-full max-w-16 min-w-0 flex-1 flex-col justify-end"
                tabindex="0"
                :aria-label="`${column.label}: ${series
                    .map(
                        (name, part) =>
                            `${name} ${format(column.parts[part] ?? 0)}`,
                    )
                    .join(', ')}`"
            >
                <div
                    class="flex w-full flex-col-reverse gap-px overflow-hidden rounded-t-md transition-[height] duration-500 ease-out"
                    :style="{
                        height: grown
                            ? `${(total(column.parts) / max) * 100}%`
                            : '0%',
                    }"
                >
                    <span
                        v-for="(part, partIndex) in column.parts"
                        :key="partIndex"
                        class="block w-full"
                        :class="shade(SWATCHES, partIndex)"
                        :style="{
                            flexGrow: Math.max(0, part),
                            flexBasis: 0,
                        }"
                    />
                </div>
                <div
                    class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-lg bg-foreground px-2.5 py-1.5 text-xs whitespace-nowrap text-background group-hover:block group-focus-visible:block"
                    aria-hidden="true"
                >
                    <p class="font-semibold">{{ column.label }}</p>
                    <p
                        v-for="(name, part) in series"
                        :key="name"
                        class="tabular-nums"
                    >
                        {{ name }}: {{ format(column.parts[part] ?? 0) }}
                    </p>
                </div>
            </div>
        </div>
        <div class="flex justify-center gap-1 px-1 pt-1" aria-hidden="true">
            <span
                v-for="(column, index) in columns"
                :key="`${column.label}-label-${index}`"
                class="max-w-16 min-w-0 flex-1 text-center text-xs text-muted-foreground"
                :class="[
                    step > 1 ? 'whitespace-nowrap' : 'truncate',
                    index % step ? 'invisible' : '',
                ]"
                >{{ column.label }}</span
            >
        </div>
    </div>
</template>
