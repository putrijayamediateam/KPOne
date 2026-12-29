<script setup lang="ts">
// Applied, Phone screening, Interview, Offer: where this application stands (owner pick A, 29 Dec 2026).
import { computed } from 'vue';
import StepLine from '@/components/hr/StepLine.vue';
import type { Application } from '@/composables/hr/useApplicationsPage';
import { HIRING_STEPS, hiringStep } from './offer';

const props = defineProps<{ application: Application }>();
const now = computed(() => hiringStep(props.application));
</script>

<template>
    <StepLine
        :steps="HIRING_STEPS.map((name) => ({ name }))"
        :at="now.at"
        :closed="now.closed"
        data-test="hiring-steps"
    />
</template>
