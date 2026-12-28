<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { SOFT_BUTTON } from '@/lib/hr-ui';

/** Previous, next and "This week" or "This month", on the Roster cards. With a label, the dates sit between the arrows. */
defineProps<{
    period: 'week' | 'month';
    label?: string;
    /** Already there, so the way back is left out. */
    atCurrent?: boolean;
}>();
defineEmits<{ previous: []; next: []; current: [] }>();
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <Button
            variant="outline"
            size="icon"
            :class="SOFT_BUTTON"
            :aria-label="`Previous ${period}`"
            @click="$emit('previous')"
            ><ChevronLeft class="size-4" aria-hidden="true"
        /></Button>
        <span
            v-if="label"
            class="px-1 text-[13.5px] font-semibold tabular-nums"
            aria-live="polite"
            >{{ label }}</span
        >
        <Button
            variant="outline"
            size="icon"
            :class="SOFT_BUTTON"
            :aria-label="`Next ${period}`"
            @click="$emit('next')"
            ><ChevronRight class="size-4" aria-hidden="true"
        /></Button>
        <Button
            v-if="!atCurrent"
            variant="outline"
            :class="SOFT_BUTTON"
            @click="$emit('current')"
            >This {{ period }}</Button
        >
    </div>
</template>
