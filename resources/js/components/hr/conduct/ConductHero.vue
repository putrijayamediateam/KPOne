<script setup lang="ts">
// Conduct hub layout B (owner, 9 Dec 2026): the blue summary at the top of Incidents, Discipline and Appraisals, in the
// look of the Payroll hero. It shows only counts the server already sends; it never works a count out of anything else.
// overflow-clip, not overflow-hidden: the glow sticks out on the right, and a hidden-overflow box still scrolls when its button takes focus.
defineProps<{
    label: string;
    headline: string;
    line?: string;
    tiles?: { label: string; value: number | string }[];
}>();

const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_GLOW =
    'pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]';
const HERO_TILE =
    'relative flex min-w-32 flex-1 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:flex-none';
</script>

<template>
    <section :class="HERO" :aria-label="label" data-test="conduct-hero">
        <span aria-hidden="true" :class="HERO_GLOW"></span>
        <div class="relative min-w-0 flex-1">
            <p class="text-[13px] opacity-85">{{ label }}</p>
            <p
                class="mt-1 text-[26px] leading-tight font-bold tracking-[-0.03em] lg:text-[32px]"
            >
                {{ headline }}
            </p>
            <p v-if="line" class="mt-1 text-[13px] opacity-90">{{ line }}</p>
        </div>
        <div
            v-if="tiles?.length || $slots.default"
            class="relative flex flex-wrap items-stretch gap-2.5"
        >
            <div v-for="t in tiles" :key="t.label" :class="HERO_TILE">
                <span class="text-[12px] opacity-85">{{ t.label }}</span
                ><span class="text-[22px] font-bold tabular-nums">{{
                    t.value
                }}</span>
            </div>
            <slot />
        </div>
    </section>
</template>
