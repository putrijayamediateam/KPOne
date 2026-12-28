<script setup lang="ts">
import { Button } from '@/components/ui/button';

// Previous and Next under a Branch report's table; hidden when everything fits on one page.
defineProps<{ page: number; pages: number; busy: boolean }>();
const emit = defineEmits<{ page: [page: number] }>();
</script>

<template>
    <nav
        v-if="pages > 1"
        class="mt-3 flex items-center justify-between gap-3 text-[13px] text-muted-foreground tabular-nums"
        aria-label="Report pages"
    >
        <Button
            variant="outline"
            class="rounded-full"
            :disabled="busy || page <= 1"
            @click="emit('page', page - 1)"
            >Previous</Button
        >
        Page {{ page }} of {{ pages }}
        <Button
            variant="outline"
            class="rounded-full"
            :disabled="busy || page >= pages"
            @click="emit('page', page + 1)"
            >Next</Button
        >
    </nav>
</template>
