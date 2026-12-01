<script setup lang="ts">
import { Info } from '@lucide/vue';
import { ActionLink } from '@/components/ui/action-link';
import type { StoreReminder } from '@/types/inventory-operations';

// STK-60: the store request day reminders, inside KPOne only (owner decision 1 Dec 2026: the branch version for
// someone who may start a stock request, the store version for the Central store's viewers). The server decides
// who sees which and when; each goes away once its branches have sent this week's store request.
defineProps<{ reminders: StoreReminder[] }>();
</script>

<template>
    <div
        v-for="reminder in reminders"
        :key="reminder.kind"
        role="status"
        class="flex flex-wrap items-center gap-3 rounded-lg border border-brand/25 bg-brand/10 px-4 py-3 text-sm"
        data-testid="store-request-reminder"
        :data-kind="reminder.kind"
    >
        <Info class="size-4 shrink-0 text-brand-strong" aria-hidden="true" />
        <span class="min-w-0 flex-1">{{ reminder.message }}</span>
        <ActionLink
            :href="reminder.href"
            variant="outline"
            class="min-h-11 lg:min-h-9"
            >{{ reminder.label }}</ActionLink
        >
    </div>
</template>
