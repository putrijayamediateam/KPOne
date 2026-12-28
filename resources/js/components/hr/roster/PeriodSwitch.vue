<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/** Previous, next and "This week" or "This month", on the Roster cards. */
defineProps<{ period: 'week' | 'month' }>();
defineEmits<{ previous: []; next: []; current: [] }>();
</script>

<template>
    <div class="flex items-center gap-2">
        <Button
            variant="outline"
            size="icon"
            :aria-label="`Previous ${period}`"
            @click="$emit('previous')"
            ><ChevronLeft class="size-4" aria-hidden="true"
        /></Button>
        <Button
            variant="outline"
            size="icon"
            :aria-label="`Next ${period}`"
            @click="$emit('next')"
            ><ChevronRight class="size-4" aria-hidden="true"
        /></Button>
        <Button variant="outline" @click="$emit('current')"
            >This {{ period }}</Button
        >
    </div>
</template>
