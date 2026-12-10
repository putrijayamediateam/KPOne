<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

// The top items as bars that grow in. A fixed row (the "OTC (no doctor)" provider) is never sorted or cut and
// always stays last, as on the ranking tables.
const props = withDefaults(
    defineProps<{
        label: string;
        items: {
            name: string;
            value: number;
            display: string;
            fixed?: boolean;
        }[];
        limit?: number;
        emptyMessage?: string;
    }>(),
    { limit: 8, emptyMessage: 'No data for this period.' },
);

const grown = ref(false);
onMounted(() => requestAnimationFrame(() => (grown.value = true)));

const rows = computed(() => [
    ...props.items
        .filter((item) => !item.fixed)
        .sort((a, b) => b.value - a.value)
        .slice(0, props.limit),
    ...props.items.filter((item) => item.fixed),
]);
const max = computed(() => Math.max(1, ...rows.value.map((row) => row.value)));
</script>

<template>
    <ol
        v-if="rows.length"
        class="grid gap-2"
        :aria-label="label"
        data-testid="insight-ranking-bars"
    >
        <li
            v-for="(row, index) in rows"
            :key="`${row.name}-${index}`"
            class="grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)_auto] items-center gap-3 text-sm sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)_auto]"
        >
            <span class="truncate" :title="row.name">{{ row.name }}</span>
            <span class="h-3 rounded-r-md bg-primary/10" aria-hidden="true">
                <span
                    class="block h-full rounded-r-md transition-[width] duration-700 ease-out"
                    :class="row.fixed ? 'bg-muted-foreground/40' : 'bg-primary'"
                    :style="{
                        width: grown
                            ? `${Math.max(row.value > 0 ? 2 : 0, (row.value / max) * 100)}%`
                            : '0%',
                        transitionDelay: `${index * 40}ms`,
                    }"
                />
            </span>
            <span class="text-right text-muted-foreground tabular-nums">{{
                row.display
            }}</span>
        </li>
    </ol>
    <p v-else class="py-6 text-center text-sm text-muted-foreground">
        {{ emptyMessage }}
    </p>
</template>
