<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';

// The one back button for the whole app (owner, 29 Nov 2026): a bordered pill in the brand blue with an arrow and the parent's
// name, always top-left above the page title. Pages keep their own destination and label; this only decides how it looks.
// `plain` renders a normal link (a full page load) for the few places that must leave the single-page app.
withDefaults(defineProps<{ href: string; label: string; plain?: boolean }>(), {
    plain: false,
});
</script>

<template>
    <component
        :is="plain ? 'a' : Link"
        :href="href"
        class="inline-flex min-h-9 items-center gap-1.5 self-start rounded-full border border-primary px-3.5 text-[13px] font-medium text-primary transition-colors hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11"
        data-slot="back-link"
    >
        <ArrowLeft class="size-4 shrink-0" aria-hidden="true" />{{ label }}
    </component>
</template>
