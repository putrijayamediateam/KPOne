<script setup lang="ts">
import { HR_LINK } from '@/lib/hr-ui';

/** Earlier saved settings, folded until asked for, newest first: what they were at the left, who saved them at the right. */
defineProps<{
    title: string;
    rows: { id: string | number; text: string; by?: string | null }[];
}>();
</script>

<template>
    <details v-if="rows.length > 0">
        <summary
            :class="HR_LINK.blue"
            class="w-fit list-none [&::-webkit-details-marker]:hidden"
        >
            {{ title }} ({{ rows.length }})
        </summary>
        <ul class="text-[13px]">
            <li
                v-for="row in rows"
                :key="row.id"
                class="flex flex-wrap justify-between gap-x-4 border-t border-border/60 py-2"
            >
                <span class="min-w-0">{{ row.text }}</span>
                <span v-if="row.by" class="text-muted-foreground"
                    >({{ row.by }})</span
                >
            </li>
        </ul>
    </details>
</template>
