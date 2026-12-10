<script setup lang="ts">
/**
 * The soft blue, cyan and indigo glow behind AI screens (Iris, the agent office panel; owner layout F, 9 Dec 2026).
 * Put it first inside a `relative overflow-hidden` box and give the content after it `relative`.
 */
defineProps<{ tall?: boolean }>();
</script>

<template>
    <div
        class="ai-aurora pointer-events-none absolute -inset-x-10 -top-10 transition-[height,opacity] duration-500"
        :class="tall ? 'h-60 opacity-100' : 'h-32 opacity-60'"
        aria-hidden="true"
        data-ai-aurora
    />
</template>

<style scoped>
/* Drifts slowly; still for anyone who asks for less motion. */
.ai-aurora {
    background:
        radial-gradient(
            closest-side at 30% 50%,
            rgb(59 130 246 / 0.6),
            transparent
        ),
        radial-gradient(
            closest-side at 72% 40%,
            rgb(34 211 238 / 0.5),
            transparent
        ),
        radial-gradient(
            closest-side at 55% 78%,
            rgb(99 102 241 / 0.45),
            transparent
        );
    filter: blur(24px);
    animation: ai-aurora-drift 10s ease-in-out infinite;
}
/* Plain `.dark` (not :global(.dark)): Vue compiles `:global(.dark) .x` to just `.dark`, which blurred the whole page. */
.dark .ai-aurora {
    filter: blur(28px) saturate(1.2);
    mix-blend-mode: screen;
}
@keyframes ai-aurora-drift {
    0%,
    100% {
        transform: translate(0, 0);
    }
    50% {
        transform: translate(18px, 10px);
    }
}
@media (prefers-reduced-motion: reduce) {
    .ai-aurora {
        animation: none;
    }
}
</style>
