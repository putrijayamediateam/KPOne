<script setup lang="ts">
import { HR_CARD } from '@/lib/hr-ui';

/** A card on HR Policies: heading, one line, buttons at the right, then the facts or the table. */
defineProps<{ title: string; sub?: string }>();
</script>

<template>
    <section :class="HR_CARD" class="flex min-w-0 flex-col gap-3 p-4">
        <div class="flex flex-wrap items-start gap-x-4 gap-y-2">
            <div class="min-w-0 flex-1 basis-56">
                <div class="flex flex-wrap items-center gap-2">
                    <h2
                        class="text-[16px] leading-tight font-semibold tracking-[-0.01em]"
                    >
                        {{ title }}
                    </h2>
                    <slot name="chip" />
                </div>
                <p
                    v-if="sub"
                    class="mt-1 text-[12.5px] leading-snug text-muted-foreground"
                >
                    {{ sub }}
                </p>
            </div>
            <div v-if="$slots.actions" class="flex flex-wrap gap-2">
                <slot name="actions" />
            </div>
        </div>
        <slot />
    </section>
</template>
