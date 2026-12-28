<script setup lang="ts">
/** Earlier saved settings, newest first: what they were at the left, who saved them at the right. */
defineProps<{
    title: string;
    rows: { id: string | number; text: string; by?: string | null }[];
}>();
</script>

<template>
    <div v-if="rows.length > 0">
        <h3 class="border-t border-border/60 py-2 text-[13px] font-semibold">
            {{ title }}
        </h3>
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
    </div>
</template>
