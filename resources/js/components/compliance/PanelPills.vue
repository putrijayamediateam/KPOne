<script setup lang="ts">
// A short choice in a side panel, as pills instead of a dropdown (HR Open shifts panel). The label sits outside, named
// by `labelledby`.
import { Button } from '@/components/ui/button';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

defineProps<{
    options: { value: string; label: string }[];
    labelledby: string;
    disabled?: boolean;
}>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <div
        class="relative flex w-fit max-w-full flex-wrap rounded-[18px] bg-muted p-[3px]"
        role="group"
        :aria-labelledby="labelledby"
    >
        <SlidingPill />
        <Button
            v-for="o in options"
            :key="o.value"
            type="button"
            variant="ghost"
            size="sm"
            class="min-h-11 rounded-full sm:min-h-8"
            :class="
                model === o.value
                    ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                    : 'text-muted-foreground'
            "
            :disabled="disabled"
            :aria-pressed="model === o.value"
            @click="model = o.value"
            >{{ o.label }}</Button
        >
    </div>
</template>
