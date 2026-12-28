<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { labelStep } from './shades';

// Columns that grow in. When selectable, each column is a button: the chosen one stays dark and the page shows its
// detail beside the chart.
const props = defineProps<{
    label: string;
    bars: { label: string; value: number; detail: string }[];
    selectable?: boolean;
    heightClass?: string;
}>();
const selected = defineModel<number | null>('selected', { default: null });

const grown = ref(false);
onMounted(() => requestAnimationFrame(() => (grown.value = true)));

const max = computed(() => Math.max(1, ...props.bars.map((bar) => bar.value)));
const step = computed(() => labelStep(props.bars.length));
const barClass = (index: number) =>
    selected.value === null
        ? 'bg-primary/75 group-hover:bg-primary'
        : selected.value === index
          ? 'bg-primary'
          : 'bg-primary/30 group-hover:bg-primary/60';
</script>

<template>
    <div
        class="flex min-w-0 items-end justify-center gap-1 border-b border-border px-1"
        :class="heightClass ?? 'h-56'"
        role="group"
        :aria-label="label"
        data-testid="insight-column-chart"
    >
        <component
            :is="selectable ? 'button' : 'div'"
            v-for="(bar, index) in bars"
            :key="`${bar.label}-${index}`"
            :type="selectable ? 'button' : undefined"
            :aria-pressed="selectable ? selected === index : undefined"
            :aria-label="`${bar.label}: ${bar.detail}`"
            class="group relative flex h-full max-w-16 min-w-0 flex-1 flex-col justify-end rounded-t-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :class="selectable ? 'cursor-pointer' : ''"
            @click="
                selectable && (selected = selected === index ? null : index)
            "
        >
            <span
                class="block w-full rounded-t-md transition-[height,background-color] duration-500 ease-out"
                :class="barClass(index)"
                :style="{
                    height: grown
                        ? `${Math.max(bar.value > 0 ? 2 : 0, (bar.value / max) * 100)}%`
                        : '0%',
                }"
            />
            <span
                class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-lg bg-foreground px-2 py-1 text-xs whitespace-nowrap text-background group-hover:block"
                aria-hidden="true"
                >{{ bar.label }} · {{ bar.detail }}</span
            >
        </component>
    </div>
    <div class="flex justify-center gap-1 px-1 pt-1" aria-hidden="true">
        <span
            v-for="(bar, index) in bars"
            :key="`${bar.label}-label-${index}`"
            class="max-w-16 min-w-0 flex-1 text-center text-xs text-muted-foreground"
            :class="[
                step > 1 ? 'whitespace-nowrap' : 'truncate',
                index % step ? 'invisible' : '',
            ]"
            >{{ bar.label }}</span
        >
    </div>
</template>
