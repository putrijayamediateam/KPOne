<script setup lang="ts">
// A short rules card for an HR page: open on wide screens and a closed disclosure on phones, so the first item is not
// pushed down the page. The reader's own toggle is kept. The 44 px summary is the touch target.
import { onMounted, ref } from 'vue';

defineProps<{ title: string }>();

const open = ref(true);

onMounted(() => {
    open.value = window.matchMedia('(min-width: 640px)').matches;
});
</script>

<template>
    <details
        class="group rounded-xl border bg-card text-sm"
        :open="open"
        @toggle="open = ($event.target as HTMLDetailsElement).open"
    >
        <summary
            class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-xl px-4 font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
        >
            {{ title }}
            <svg
                aria-hidden="true"
                class="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <path d="m6 9 6 6 6-6" />
            </svg>
        </summary>
        <div class="px-4 pb-4 text-muted-foreground">
            <slot />
        </div>
    </details>
</template>
