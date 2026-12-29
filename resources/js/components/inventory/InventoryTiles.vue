<script setup lang="ts">
/** The row of white count tiles above an Inventory table, as on the Stock list. */
import { figure, tile } from '@/lib/inventory-table';

defineProps<{
    tiles: {
        label: string;
        value: string | number;
        tone?: keyof typeof figure;
    }[];
}>();
</script>

<template>
    <div
        class="grid grid-cols-2 gap-3 lg:grid-cols-4"
        data-testid="inventory-tiles"
    >
        <div v-for="t in tiles" :key="t.label" :class="tile">
            <p
                class="text-2xl font-bold tabular-nums"
                :class="figure[t.tone ?? 'plain']"
            >
                {{ t.value }}
            </p>
            <p class="text-xs text-muted-foreground">{{ t.label }}</p>
        </div>
    </div>
</template>
