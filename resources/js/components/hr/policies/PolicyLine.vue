<script setup lang="ts">
/** One setting on an HR Policies list: its name, what is saved in one line, and its button or switch (owner pick, 28 Dec 2026). */
defineProps<{ title: string; value: string }>();
</script>

<template>
    <div
        class="flex items-center gap-4 border-t border-border/60 py-3 first:border-t-0"
    >
        <div class="min-w-0 flex-1">
            <h2 class="text-[14.5px] leading-snug font-semibold">
                {{ title }}
            </h2>
            <p
                class="mt-0.5 text-[13px] leading-snug [overflow-wrap:anywhere] text-muted-foreground"
            >
                {{ value }}
            </p>
        </div>
        <slot />
    </div>
</template>
