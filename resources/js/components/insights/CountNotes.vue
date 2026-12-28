<script setup lang="ts">
// Every explanation of a report in one closed row (owner, 28 Dec 2026, Reports idea 12), so the page itself is figures only.
defineProps<{ lines: { label?: string; text: string }[] }>();
</script>

<template>
    <details
        class="rounded-2xl bg-card px-4 py-3 shadow-card md:px-5 dark:ring-1 dark:ring-white/5"
    >
        <summary
            class="cursor-pointer text-[14px] font-semibold marker:text-muted-foreground"
        >
            How this is counted
        </summary>
        <ul class="mt-2 grid gap-1.5 text-[13px] text-muted-foreground">
            <li v-for="line in lines" :key="line.text">
                <strong v-if="line.label" class="font-semibold text-foreground"
                    >{{ line.label }}: </strong
                >{{ line.text }}
            </li>
        </ul>
    </details>
</template>
