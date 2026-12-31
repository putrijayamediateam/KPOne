<script setup lang="ts">
// /hr/reports (owner, 28 Dec 2026, HR prototype; look A picked 31 Dec 2026): attendance, overtime, leave, training and
// claims for a period, each a tab beside Labour cost. A blue card with the totals, then one bar for each person or type.
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import CsvButton from '@/components/hr/CsvButton.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import PeriodBar from '@/components/insights/PeriodBar.vue';
import {
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_HERO,
    HR_HERO_TILE,
    hrDate,
    initials,
} from '@/lib/hr-ui';
import type { HrTone } from '@/lib/hr-ui';

type Fill = 'dark' | 'blue' | 'grey' | 'annual' | 'sick' | 'other';
const props = defineProps<{
    hrReport: {
        report: string;
        title: string;
        from: string;
        to: string;
        note: string | null;
        hero: {
            label: string;
            value: string;
            sub: string;
            tiles: [string, string][];
        };
        heading: string;
        legend: Partial<Record<Fill, string>>;
        rows: {
            name: string;
            role: string | null;
            size: number;
            // colour, length, and the figure in words when nothing beside the bar says it
            parts: [Fill, number, string][];
            value: string;
            sub: string | null;
            chips: [HrTone, string][];
        }[];
    };
}>();

const FILL: Record<Fill, string> = {
    dark: 'bg-[#153e7e] dark:bg-[#6ea8fe]',
    blue: 'bg-[#4a94f0] dark:bg-[#2f66bd]',
    grey: 'bg-[#d5d8de] dark:bg-white/25',
    annual: 'bg-[#0b5fd0] dark:bg-[#4a94f0]',
    sick: 'bg-[#e08a00] dark:bg-[#f0a52b]',
    other: 'bg-[#8a5cd6] dark:bg-[#a98be6]',
};
const longest = computed(() =>
    Math.max(...props.hrReport.rows.map((row) => row.size), 1),
);
const inWords = (parts: [Fill, number, string][]) =>
    parts
        .filter(([, , words]) => words)
        .map(([fill, , words]) => `${props.hrReport.legend[fill]} ${words}`)
        .join(' · ');
const show = (range: { from: string; to: string }) =>
    router.get(
        '/hr/reports',
        { report: props.hrReport.report, ...range },
        { preserveScroll: true, preserveState: true },
    );
</script>

<template>
    <Head :title="hrReport.title" />
    <header class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1
                    class="text-[26px] leading-tight font-bold tracking-[-0.02em]"
                >
                    {{ hrReport.title }}
                </h1>
                <p class="mt-2 text-[13px] text-muted-foreground">
                    {{ hrDate(hrReport.from) }} to {{ hrDate(hrReport.to) }} ·
                    all branches
                </p>
            </div>
            <CsvButton
                :report="hrReport.report"
                :query="{ from: hrReport.from, to: hrReport.to }"
            />
        </div>
        <HrHubTabs hub="pay" current="labour-cost" :section="hrReport.report" />
    </header>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-report"
    >
        <PeriodBar
            plain
            :from="hrReport.from"
            :to="hrReport.to"
            @change="show"
        />
        <p
            v-if="!hrReport.rows.length"
            :class="[HR_CARD, 'py-14 text-center text-muted-foreground']"
            data-test="hr-report-empty"
        >
            Nothing to show for this period.
        </p>
        <template v-else>
            <section
                :class="HR_HERO"
                aria-label="The period at a glance"
                data-test="hr-report-hero"
            >
                <div class="min-w-0 flex-1 basis-52">
                    <p class="text-[13px] text-white/80">
                        {{ hrReport.hero.label }}
                    </p>
                    <p
                        class="my-0.5 text-[29px] leading-tight font-bold tracking-tight tabular-nums sm:text-[33px]"
                    >
                        {{ hrReport.hero.value }}
                    </p>
                    <p class="text-[13px] text-white/80">
                        {{ hrReport.hero.sub }}
                    </p>
                </div>
                <dl
                    class="flex flex-wrap gap-2.5 max-sm:grid max-sm:w-full max-sm:grid-cols-2"
                >
                    <div
                        v-for="[label, value] in hrReport.hero.tiles"
                        :key="label"
                        :class="[HR_HERO_TILE, 'max-sm:block sm:min-w-[132px]']"
                    >
                        <dt
                            class="text-[12.5px] whitespace-nowrap text-white/80"
                        >
                            {{ label }}
                        </dt>
                        <dd
                            class="text-[17px] font-bold whitespace-nowrap tabular-nums"
                        >
                            {{ value }}
                        </dd>
                    </div>
                </dl>
            </section>
            <section
                :class="[HR_CARD, 'min-w-0 px-[18px] pt-[18px] pb-2']"
                aria-labelledby="hr-report-heading"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 pb-2"
                >
                    <h2 id="hr-report-heading" :class="HR_H2">
                        {{ hrReport.heading }}
                    </h2>
                    <ul
                        class="flex flex-wrap gap-x-4 text-[12.5px] text-muted-foreground"
                    >
                        <li
                            v-for="(label, fill) in hrReport.legend"
                            :key="fill"
                            class="flex items-center gap-1.5"
                        >
                            <span
                                :class="['size-2.5 rounded-[3px]', FILL[fill]]"
                                aria-hidden="true"
                            />{{ label }}
                        </li>
                    </ul>
                </div>
                <ul class="divide-y divide-border/70">
                    <li
                        v-for="(row, at) in hrReport.rows"
                        :key="at"
                        class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-5 gap-y-2 py-3"
                        :class="
                            hrReport.report === 'claims'
                                ? 'lg:grid-cols-[210px_minmax(0,1fr)_120px]'
                                : 'lg:grid-cols-[210px_minmax(0,1fr)_120px_210px]'
                        "
                        data-test="hr-report-row"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                v-if="row.role !== null"
                                class="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-[12.5px] font-semibold text-primary"
                                aria-hidden="true"
                                >{{ initials(row.name) }}</span
                            >
                            <div class="min-w-0">
                                <h3 class="font-semibold">{{ row.name }}</h3>
                                <p
                                    v-if="row.role"
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    {{ row.role }}
                                </p>
                            </div>
                        </div>
                        <div
                            class="min-w-0 max-lg:order-1 max-lg:col-span-2"
                            :title="inWords(row.parts) || undefined"
                        >
                            <div
                                class="flex h-3 gap-0.5"
                                :style="{
                                    width: `${(row.size / longest) * 100}%`,
                                }"
                                aria-hidden="true"
                            >
                                <span
                                    v-for="[fill, size] in row.parts"
                                    :key="fill"
                                    :class="[
                                        'min-w-1 rounded-[3px] last:rounded-r-[6px]',
                                        FILL[fill],
                                    ]"
                                    :style="{ flex: `${size} 1 0` }"
                                />
                            </div>
                            <p
                                v-if="inWords(row.parts)"
                                class="mt-1.5 text-[12.5px] text-muted-foreground lg:sr-only"
                            >
                                {{ inWords(row.parts) }}
                            </p>
                        </div>
                        <div class="text-right tabular-nums">
                            <p class="text-[15px] font-bold whitespace-nowrap">
                                {{ row.value }}
                            </p>
                            <p
                                v-if="row.sub"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                {{ row.sub }}
                            </p>
                        </div>
                        <div
                            v-if="row.chips.length"
                            class="flex flex-wrap gap-1.5 max-lg:order-2 max-lg:col-span-2 lg:justify-end"
                        >
                            <span
                                v-for="[tone, words] in row.chips"
                                :key="words"
                                :class="HR_CHIP[tone]"
                                >{{ words }}</span
                            >
                        </div>
                    </li>
                </ul>
                <p
                    v-if="hrReport.note"
                    class="border-t border-border/70 py-3 text-[13px] text-muted-foreground"
                >
                    {{ hrReport.note }}
                </p>
            </section>
        </template>
    </div>
</template>
