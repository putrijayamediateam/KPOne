<script setup lang="ts">
import { ref } from 'vue';

// Clean Look (Stage 3): the long draft-only notice stays in full from 640 px up; on a phone it shows two lines with a
// "Show more" control, so the page starts with content. The text is unchanged and always in the page for screen readers.
const open = ref(false);
</script>

<template>
    <div
        class="rounded-[14px] bg-warning-wash p-4 text-sm text-warning"
        data-test="website-notice"
    >
        <p :class="open ? '' : 'line-clamp-2 sm:line-clamp-none'">
            <slot />
        </p>
        <button
            type="button"
            class="mt-1 inline-flex min-h-11 items-center font-medium underline underline-offset-4 sm:hidden"
            :aria-expanded="open"
            @click="open = !open"
        >
            {{ open ? 'Show less' : 'Show more' }}
        </button>
    </div>
</template>
