<script setup lang="ts">
// The fixed messages KPJaya sends about someone's own work: the list at the left, the chosen message at the right
// (owner pick 4B, 28 Dec 2026). Nobody types message text.
import { computed, ref } from 'vue';
import { HR_CARD, HR_H2 } from '@/lib/hr-ui';

const props = defineProps<{
    title: string;
    templates: { code: string; label: string; example: string }[];
}>();
const WHEN: Record<string, [string, string]> = {
    leave_decided: ['Leave', 'When leave is approved or rejected'],
    roster_ready: ['Roster', 'When a new week is ready'],
    payslip_ready: ['Payslip', 'When a payslip is ready'],
    claim_decided: ['Claim', 'When a claim is decided or paid'],
};
const chosen = ref('');
const preview = computed(
    () =>
        props.templates.find((t) => t.code === chosen.value) ??
        props.templates[0],
);
</script>

<template>
    <section :class="HR_CARD" class="grid gap-4 p-4 md:grid-cols-[1fr_1.15fr]">
        <div class="min-w-0">
            <h2 :class="HR_H2" class="mb-2">{{ title }}</h2>
            <div class="flex flex-col gap-0.5" role="group" :aria-label="title">
                <button
                    v-for="t in templates"
                    :key="t.code"
                    type="button"
                    class="min-h-11 cursor-pointer rounded-[12px] px-3 py-2.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        t.code === preview?.code
                            ? 'bg-info-wash'
                            : 'hover:bg-muted/60'
                    "
                    :aria-pressed="t.code === preview?.code"
                    @click="chosen = t.code"
                >
                    <span class="block font-semibold">{{
                        WHEN[t.code]?.[0] ?? t.label
                    }}</span>
                    <span
                        v-if="WHEN[t.code]"
                        class="block text-[13px] text-muted-foreground"
                        >{{ WHEN[t.code][1] }}</span
                    >
                </button>
            </div>
        </div>
        <div
            class="flex flex-col gap-3 rounded-[16px] bg-muted/60 p-4"
            aria-live="polite"
        >
            <p class="text-center text-[12.5px] text-muted-foreground">
                Preview
            </p>
            <div
                v-if="preview"
                class="flex max-w-[24rem] flex-col gap-1.5 rounded-[18px] rounded-bl-[5px] bg-card px-4 py-3 shadow-card"
            >
                <p
                    v-for="(line, i) in preview.example.split('\n\n')"
                    :key="i"
                    :class="i > 0 && 'text-[13px] text-muted-foreground'"
                >
                    {{ line }}
                </p>
            </div>
        </div>
    </section>
</template>
