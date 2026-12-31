<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CheckInLinks from '@/components/settings/CheckInLinks.vue';
import type { CheckInLink } from '@/components/settings/CheckInLinks.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';

// Settings > Registration shows the same cards; this address serves the people who may open only the check-in links.
defineProps<{
    links: CheckInLink[];
    branches: Array<{ id: number; name: string }>;
}>();
</script>

<template>
    <Head title="Check-in QR links" />
    <PageFrame>
        <PageHeader title="Check-in QR links" />
        <CheckInLinks :links="links" :branches="branches" />
    </PageFrame>
</template>
