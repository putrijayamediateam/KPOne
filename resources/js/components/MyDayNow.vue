<script setup lang="ts">
// "<branch> now" on My day (owner's pick 2, 31 Dec 2026): one colour bar on a white card; every number opens its page.
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { HR_CARD, HR_H2 } from '@/lib/hr-ui';

export type NowPart = {
    label: string;
    value: string;
    n: number;
    href: string | null;
    note: string | null;
};
export type Now = {
    title: string;
    lead: string;
    leadLabel: string;
    note: string | null;
    parts: NowPart[];
    facts: Array<{ label: string; value: string; href: string | null }>;
};

const props = defineProps<{ now: Now }>();
const COLOURS = [
    'bg-[#0a6fe8]',
    'bg-[#12a594]',
    'bg-[#f0a020] dark:bg-[#e0941a]',
    'bg-[#7a5af0]',
    'bg-[#34b35a]',
];
const bar = computed(() =>
    props.now.parts
        .map((part, i) => ({ ...part, colour: COLOURS[i % COLOURS.length] }))
        .filter((part) => part.n > 0),
);
const FOCUS =
    'group rounded-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>

<template>
    <section
        :class="HR_CARD"
        class="p-[18px]"
        aria-labelledby="my-day-now"
        data-test="my-day-now"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-x-4">
            <h2 id="my-day-now" :class="HR_H2">{{ now.title }}</h2>
            <p class="text-[13px] text-muted-foreground">
                <b class="text-[17px] font-bold text-foreground tabular-nums">{{
                    now.lead
                }}</b>
                {{ now.leadLabel }}
            </p>
        </div>
        <div
            class="mt-3 flex h-4 gap-[3px] overflow-hidden rounded-full"
            :class="!bar.length && 'bg-muted'"
            aria-hidden="true"
        >
            <span
                v-for="part in bar"
                :key="part.label"
                class="min-w-1.5"
                :class="part.colour"
                :style="{ flexGrow: part.n, flexBasis: 0 }"
            />
        </div>
        <div
            class="mt-3.5 grid grid-cols-2 gap-x-5 gap-y-3 sm:flex sm:flex-wrap sm:gap-x-9"
        >
            <component
                :is="part.href ? Link : 'div'"
                v-for="(part, i) in now.parts"
                :key="part.label"
                :href="part.href ?? undefined"
                :class="FOCUS"
            >
                <span
                    class="flex items-center gap-1.5 text-[13px] text-muted-foreground"
                    ><span
                        class="size-2 rounded-full"
                        :class="COLOURS[i % COLOURS.length]"
                        aria-hidden="true"
                    />{{ part.label }}</span
                >
                <span
                    class="block text-[21px] leading-tight font-bold tabular-nums"
                    :class="part.href && 'group-hover:text-link'"
                    >{{ part.value }}</span
                >
                <span
                    v-if="part.note"
                    class="block text-[12.5px] text-muted-foreground"
                    >{{ part.note }}</span
                >
            </component>
        </div>
        <p v-if="now.note" class="mt-3 text-[13px] text-warning">
            {{ now.note }}
        </p>
        <div
            v-if="now.facts.length"
            class="mt-4 flex flex-wrap gap-x-9 gap-y-3 border-t border-border/60 pt-3.5"
        >
            <component
                :is="fact.href ? Link : 'div'"
                v-for="fact in now.facts"
                :key="fact.label"
                :href="fact.href ?? undefined"
                :class="FOCUS"
            >
                <span class="block text-[13px] text-muted-foreground">{{
                    fact.label
                }}</span>
                <span
                    class="block text-[16px] font-bold tabular-nums"
                    :class="fact.href && 'group-hover:text-link'"
                    >{{ fact.value }}</span
                >
            </component>
        </div>
    </section>
</template>
