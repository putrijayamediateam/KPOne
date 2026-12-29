<script setup lang="ts">
// Where a record stands, as one line of numbered steps at the top of an HR pop-up (owner pick A, 29 Dec 2026).
import { Check, X } from '@lucide/vue';

defineProps<{
    steps: { name: string; when?: string | null }[];
    /** The step it is at now; every earlier one is done. The number of steps means all are done. */
    at: number;
    /** It ended here with a no. */
    closed?: boolean;
}>();
</script>

<template>
    <ol
        class="grid py-1"
        :style="{
            gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))`,
        }"
    >
        <li
            v-for="(step, i) in steps"
            :key="step.name"
            class="relative flex flex-col items-center gap-1 text-center text-[12.5px] leading-tight"
            :class="
                i === at
                    ? 'font-semibold text-foreground'
                    : 'text-muted-foreground'
            "
            :aria-current="i === at ? 'step' : undefined"
        >
            <span
                v-if="i > 0"
                class="absolute top-[12px] right-1/2 h-0.5 w-full"
                :class="i <= at ? 'bg-primary/40' : 'bg-foreground/12'"
                aria-hidden="true"
            />
            <span
                class="relative z-[1] grid size-[26px] place-items-center rounded-full text-[12px] font-bold"
                :class="
                    i === at
                        ? closed
                            ? 'bg-destructive text-white'
                            : 'bg-primary text-primary-foreground'
                        : i < at
                          ? 'bg-[#dbe8fd] text-[#0a5bd3] dark:bg-[#1c3b66] dark:text-[#b5d6ff]'
                          : 'bg-[#dedee3] text-[#5f5f66] dark:bg-[#3a3a3e] dark:text-[#c7c7cc]'
                "
                aria-hidden="true"
            >
                <X v-if="i === at && closed" class="size-3.5" />
                <Check v-else-if="i < at" class="size-3.5" />
                <template v-else>{{ i + 1 }}</template>
            </span>
            {{ step.name }}
            <span v-if="step.when" class="text-[12px] font-normal">{{
                step.when
            }}</span>
            <span v-if="i < at" class="sr-only">done</span>
            <span v-else-if="i === at && closed" class="sr-only"
                >closed here</span
            >
        </li>
    </ol>
</template>
