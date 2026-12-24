<script setup lang="ts">
import { Button } from '@/components/ui/button';

// CSV downloads, second batch (owner, 15 Dec 2026): a file of what the page shows, with the page's own filters.
const props = defineProps<{
    kind:
        | 'stock-value'
        | 'medicine-sales'
        | 'stock-health'
        | 'purchase-orders'
        | 'count-results';
    query?: Record<string, string | number | null | undefined>;
}>();

function download(): void {
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(props.query ?? {})) {
        if (value !== null && value !== undefined && value !== '') {
            params.set(key, String(value));
        }
    }

    const search = params.toString();

    window.location.assign(
        `/inventory/${props.kind}/download${search ? `?${search}` : ''}`,
    );
}
</script>

<template>
    <Button
        type="button"
        variant="outline"
        size="sm"
        class="min-h-11 rounded-full px-3.5 text-[13px] font-semibold lg:min-h-8"
        :data-testid="`download-${kind}`"
        @click="download"
    >
        Download CSV
    </Button>
</template>
