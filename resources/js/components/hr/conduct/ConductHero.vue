<script setup lang="ts">
// The dark blue summary of Incidents, Discipline and Appraisals, as on Payroll (owner, 29 Dec 2026). It shows only
// counts the server already sends; it never works a count out of anything else.
defineProps<{
    label: string;
    headline: string;
    line?: string;
    tiles?: { label: string; value: number | string }[];
}>();
</script>

<template>
    <section
        class="flex flex-wrap items-center gap-x-6 gap-y-4 rounded-[24px] bg-[linear-gradient(135deg,#072a66,#0b4fb8_60%,#1b72ec)] px-5 py-5 text-white sm:px-6"
        :aria-label="label"
        data-test="conduct-hero"
    >
        <div class="min-w-0 flex-1 basis-64">
            <p class="text-[13px] text-white/80">{{ label }}</p>
            <p
                class="my-0.5 text-[29px] leading-tight font-bold tracking-tight tabular-nums sm:text-[33px]"
            >
                {{ headline }}
            </p>
            <p v-if="line" class="text-[13px] text-white/80">{{ line }}</p>
        </div>
        <dl v-if="tiles?.length" class="flex flex-wrap gap-2.5 max-sm:w-full">
            <div
                v-for="t in tiles"
                :key="t.label"
                class="flex w-full items-baseline justify-between gap-3 rounded-[16px] bg-white/12 px-4 py-2.5 sm:block sm:w-auto sm:min-w-36"
            >
                <dt class="text-[12.5px] text-white/80">{{ t.label }}</dt>
                <dd class="text-[17px] font-bold tabular-nums">
                    {{ t.value }}
                </dd>
            </div>
        </dl>
    </section>
</template>
