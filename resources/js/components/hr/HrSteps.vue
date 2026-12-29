<script setup lang="ts">
import { Check, X } from '@lucide/vue';
import { useId } from 'vue';
import { HR_CHIP } from '@/lib/hr-ui';
import type { HrTone } from '@/lib/hr-ui';

/** Where a record is, step by step, at the bottom of an HR pop-up. */
defineProps<{
    title: string;
    steps: {
        text: string;
        sub?: string;
        when?: string;
        chip?: { text: string; tone: HrTone };
        done: boolean;
        /** Ended with a no. */
        refused?: boolean;
    }[];
}>();
const id = useId();
</script>

<template>
    <section :aria-labelledby="id">
        <h3 :id="id" class="text-[14.5px] font-semibold">{{ title }}</h3>
        <ol class="mt-1.5">
            <li
                v-for="(s, i) in steps"
                :key="s.text"
                class="flex items-center gap-3 border-t border-border/60 py-2 text-[13.5px]"
            >
                <span
                    aria-hidden="true"
                    class="flex size-7 shrink-0 items-center justify-center rounded-full text-[12.5px] font-semibold"
                    :class="
                        s.refused
                            ? 'bg-destructive/10 text-destructive'
                            : s.done
                              ? 'bg-success-wash text-success'
                              : 'bg-muted'
                    "
                    ><X v-if="s.refused" class="size-3.5" /><Check
                        v-else-if="s.done"
                        class="size-3.5"
                    /><template v-else>{{ i + 1 }}</template></span
                >
                <span class="min-w-0 flex-1"
                    ><span class="font-semibold">{{ s.text }}</span
                    ><span
                        v-if="s.sub"
                        class="block text-[12.5px] text-muted-foreground"
                        >{{ s.sub }}</span
                    ></span
                >
                <span v-if="s.chip" :class="HR_CHIP[s.chip.tone]">{{
                    s.chip.text
                }}</span>
                <span
                    v-else-if="s.when"
                    class="shrink-0 text-[12.5px] text-muted-foreground"
                    >{{ s.when }}</span
                >
            </li>
        </ol>
    </section>
</template>
