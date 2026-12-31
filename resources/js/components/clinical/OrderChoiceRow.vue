<script setup lang="ts" generic="T extends string | number">
// Owner, 31 Dec 2026: one line of a medicine order. Quick choices, then "Others", which opens the typed field beside the
// buttons (default slot); the clinic's prescribing phrases sit last (phrases slot).
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

defineProps<{
    label: string;
    optional?: boolean;
    options: { value: T; label: string }[];
    chosen: (value: T) => boolean;
    typing: boolean;
}>();
defineEmits<{ pick: [value: T]; others: [] }>();
</script>

<template>
    <div role="group" :aria-label="label">
        <div class="text-[13px] font-semibold">
            {{ label }}
            <span v-if="optional" class="font-normal text-muted-foreground"
                >(optional)</span
            >
        </div>
        <div class="mt-1 flex flex-wrap items-center gap-1.5">
            <div class="relative flex w-fit flex-wrap">
                <SlidingPill />
                <button
                    v-for="option in options"
                    :key="option.value"
                    type="button"
                    :aria-pressed="!typing && chosen(option.value)"
                    @click="$emit('pick', option.value)"
                >
                    {{ option.label }}
                </button>
                <button
                    type="button"
                    :aria-pressed="typing"
                    @click="$emit('others')"
                >
                    Others
                </button>
            </div>
            <slot v-if="typing" />
            <slot name="phrases" />
        </div>
    </div>
</template>
