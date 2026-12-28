<script setup lang="ts">
import { HR_CARD } from '@/lib/hr-ui';

/** One small HR Policies card: name, the main value in large type, one grey line, one button (owner pick, 28 Dec 2026). */
defineProps<{
    title: string;
    value: string;
    unit?: string;
    detail?: string;
    quiet?: boolean;
}>();
</script>

<template>
    <article :class="HR_CARD" class="flex min-w-0 flex-col p-4">
        <div class="flex min-h-6 items-center gap-2">
            <h3
                class="min-w-0 flex-1 text-[14.5px] leading-snug font-semibold [overflow-wrap:anywhere]"
            >
                {{ title }}
            </h3>
            <slot name="chip" />
        </div>
        <p
            class="mt-1.5 text-[20px] leading-tight font-bold tracking-[-0.02em] [overflow-wrap:anywhere] tabular-nums"
            :class="quiet && 'text-muted-foreground'"
        >
            {{ value
            }}<span
                v-if="unit"
                class="ml-1.5 text-[13px] font-medium tracking-normal text-muted-foreground"
                >{{ unit }}</span
            >
        </p>
        <div class="mt-auto flex items-end justify-between gap-3 pt-1.5">
            <p
                class="min-w-0 pb-1 text-[13px] leading-snug [overflow-wrap:anywhere] text-muted-foreground"
            >
                {{ detail }}
            </p>
            <slot />
        </div>
    </article>
</template>
