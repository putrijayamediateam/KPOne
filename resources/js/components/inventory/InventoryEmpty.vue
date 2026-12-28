<script setup lang="ts">
import { Check, Inbox } from '@lucide/vue';

// Owner, 28 Dec 2026 (upgrade 1): one look for an empty Inventory card. `good` is a green tick (nothing needs doing).
defineProps<{ title: string; description?: string; good?: boolean }>();
</script>

<template>
    <div
        class="flex flex-col items-center gap-1 px-4 py-6 text-center"
        data-testid="inventory-empty"
    >
        <span
            class="mb-1.5 inline-flex size-10 items-center justify-center rounded-xl"
            :class="
                good
                    ? 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/12 dark:text-emerald-300'
                    : 'bg-muted text-muted-foreground'
            "
            aria-hidden="true"
        >
            <component :is="good ? Check : Inbox" class="size-5" />
        </span>
        <p class="text-sm font-semibold">{{ title }}</p>
        <p v-if="description" class="text-xs text-muted-foreground">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-2"><slot /></div>
    </div>
</template>
