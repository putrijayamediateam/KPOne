<script setup lang="ts">
// Applied, Phone screening, Interview, Offer: where this application stands (owner pick A, 29 Dec 2026).
import { Check, X } from '@lucide/vue';
import { computed } from 'vue';
import type { Application } from '@/composables/hr/useApplicationsPage';
import { HIRING_STEPS, hiringStep } from './offer';

const props = defineProps<{ application: Application }>();
const now = computed(() => hiringStep(props.application));
</script>

<template>
    <ol class="grid grid-cols-4 py-1" data-test="hiring-steps">
        <li
            v-for="(name, i) in HIRING_STEPS"
            :key="name"
            class="relative flex flex-col items-center gap-1 text-center text-[12.5px] leading-tight"
            :class="
                i === now.at
                    ? 'font-semibold text-foreground'
                    : 'text-muted-foreground'
            "
            :aria-current="i === now.at ? 'step' : undefined"
        >
            <span
                v-if="i > 0"
                class="absolute top-[12px] right-1/2 h-0.5 w-full"
                :class="i <= now.at ? 'bg-primary/40' : 'bg-foreground/12'"
                aria-hidden="true"
            />
            <span
                class="relative z-[1] grid size-[26px] place-items-center rounded-full text-[12px] font-bold"
                :class="
                    i === now.at
                        ? now.closed
                            ? 'bg-destructive text-white'
                            : 'bg-primary text-primary-foreground'
                        : i < now.at
                          ? 'bg-[#dbe8fd] text-[#0a5bd3] dark:bg-[#1c3b66] dark:text-[#b5d6ff]'
                          : 'bg-[#dedee3] text-[#5f5f66] dark:bg-[#3a3a3e] dark:text-[#c7c7cc]'
                "
                aria-hidden="true"
            >
                <X v-if="i === now.at && now.closed" class="size-3.5" />
                <Check v-else-if="i < now.at" class="size-3.5" />
                <template v-else>{{ i + 1 }}</template>
            </span>
            {{ name }}
            <span v-if="i < now.at" class="sr-only">done</span>
            <span v-else-if="i === now.at && now.closed" class="sr-only"
                >closed here</span
            >
        </li>
    </ol>
</template>
