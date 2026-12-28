<script setup lang="ts">
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/** The parts of one HR Policies page, as sliding pills inside its first card. */
defineProps<{
    options: { value: string; label: string }[];
    label: string;
    remember: string;
}>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <div
        class="relative inline-flex w-fit max-w-full flex-wrap items-center gap-0.5 rounded-[22px] bg-muted p-[3px]"
        role="group"
        :aria-label="label"
    >
        <SlidingPill :remember="remember" />
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
            :class="
                model === option.value
                    ? 'font-semibold text-foreground'
                    : 'text-muted-foreground hover:text-foreground'
            "
            :aria-pressed="model === option.value"
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
