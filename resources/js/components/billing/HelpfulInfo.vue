<script setup lang="ts">
/** CL3 (demo "Helpful info"): a closed-by-default card with what the page is for and a few things to know. */
defineProps<{ about: string; tips?: string[] }>();
</script>

<template>
    <details
        class="rounded-xl border bg-card p-4 text-sm"
        data-testid="helpful-info"
    >
        <summary class="cursor-pointer font-semibold">Helpful info</summary>
        <div class="mt-2 grid gap-2 text-xs text-muted-foreground">
            <p>{{ about }}</p>
            <template v-if="tips?.length">
                <p class="font-semibold text-foreground">Good to know</p>
                <ul class="list-disc space-y-1 pl-4">
                    <li v-for="tip in tips" :key="tip">{{ tip }}</li>
                </ul>
            </template>
        </div>
    </details>
</template>
