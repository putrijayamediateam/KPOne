<script setup lang="ts">
import { Download } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

/** Download CSV of one HR report, for the dates on the page. The server records each download. */
const props = defineProps<{ report: string; query: Record<string, string> }>();
const href = computed(
    () => `/hr/reports/${props.report}/csv?${new URLSearchParams(props.query)}`,
);
</script>

<template>
    <Button as-child variant="outline" class="min-h-11 rounded-full lg:min-h-9">
        <a :href="href" download data-test="hr-report-csv"
            ><Download class="size-4" aria-hidden="true" />Download CSV</a
        >
    </Button>
</template>
