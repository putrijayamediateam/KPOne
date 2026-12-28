<script setup lang="ts">
import { Check } from '@lucide/vue';

/** A yes or no in an HR Policies table: a green tick, or a quiet dash. */
defineProps<{ on: boolean }>();
</script>

<template>
    <Check v-if="on" class="size-[18px] text-success" aria-hidden="true" />
    <span v-else class="text-muted-foreground" aria-hidden="true">–</span>
    <span class="sr-only">{{ on ? 'Yes' : 'No' }}</span>
</template>
