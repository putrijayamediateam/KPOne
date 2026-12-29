<script setup lang="ts">
/** The sliding choice pills with counts on an Inventory table, as on the Stock list. */
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

defineProps<{
    label: string;
    pills: { value: string; label: string; count: number }[];
}>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <div
        class="relative flex flex-wrap gap-0.5 rounded-[25px] bg-muted p-[3px]"
        role="group"
        :aria-label="label"
    >
        <SlidingPill />
        <button
            v-for="pill in pills"
            :key="pill.value"
            type="button"
            :aria-pressed="model === pill.value"
            class="inline-flex min-h-11 items-center rounded-full px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
            :class="
                model === pill.value
                    ? 'bg-card text-foreground shadow-card'
                    : 'text-muted-foreground hover:text-foreground'
            "
            @click="model = pill.value"
        >
            {{ pill.label
            }}<span
                class="ml-1.5 rounded-full px-1.5 py-px text-xs font-medium tabular-nums"
                :class="
                    model === pill.value
                        ? 'bg-primary text-primary-foreground'
                        : 'bg-black/[0.06] dark:bg-white/10'
                "
                >{{ pill.count }}</span
            >
        </button>
    </div>
</template>
