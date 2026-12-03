<script setup lang="ts">
import { useId } from 'vue';

// Iris's mark: a sparkle with a soft blue-to-violet gradient (docs/agents/AI-CHATBOX-DESIGN.md section 0.8). Decorative only.
withDefaults(defineProps<{ size?: number }>(), { size: 20 });

const gradient = `iris-gradient-${useId()}`;
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        aria-hidden="true"
        focusable="false"
    >
        <defs>
            <linearGradient :id="gradient" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#4d94ff" />
                <stop offset="0.55" stop-color="#8b6cff" />
                <stop offset="1" stop-color="#e05bd8" />
            </linearGradient>
        </defs>
        <path
            :fill="`url(#${gradient})`"
            d="M12 2l1.9 5.6L19.5 9.5 13.9 11.4 12 17l-1.9-5.6L4.5 9.5l5.6-1.9L12 2zm7 11l.9 2.6 2.6.9-2.6.9L19 20l-.9-2.6-2.6-.9 2.6-.9L19 13zM5 15l.7 1.8 1.8.7-1.8.7L5 20l-.7-1.8L2.5 17.5l1.8-.7L5 15z"
        />
    </svg>
</template>
