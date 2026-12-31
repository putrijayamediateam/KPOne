<script setup lang="ts">
import { computed } from 'vue';
import DateRangePicker from '@/components/insights/DateRangePicker.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { PERIODS } from '@/lib/insights-filters';
import type { Period } from '@/lib/insights-filters';

// One filter bar for every report (owner, 28 Dec 2026, Reports ideas 2 and 6): choosing a period shows it at once.
// maxDays is the largest gap between the two dates: Branch reports take 31 days at most, so the longer choices are left out.
// plain leaves out the white card around the choices.
const props = withDefaults(
    defineProps<Period & { maxDays?: number; plain?: boolean }>(),
    {
        maxDays: 365,
    },
);
const emit = defineEmits<{ change: [range: Period] }>();

// The same pill as Inventory's Reports (owner, 28 Dec 2026).
const PILL =
    'inline-flex min-h-8 shrink-0 cursor-pointer items-center rounded-full px-3 text-xs font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11';
const ON = 'bg-card text-foreground shadow-card';
const OFF = 'text-muted-foreground hover:text-foreground';

const active = computed(
    () =>
        PERIODS.find((period) => {
            const range = period.make();

            return range.from === props.from && range.to === props.to;
        })?.key,
);
</script>

<template>
    <section
        aria-label="Report filters"
        class="flex min-w-0 flex-wrap items-center gap-2.5"
        :class="
            !plain &&
            'rounded-2xl bg-card px-3.5 py-3 shadow-card dark:ring-1 dark:ring-white/5'
        "
    >
        <div
            class="flex max-w-full [scrollbar-width:none] gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
            role="group"
            aria-label="Period"
        >
            <SlidingPill />
            <button
                v-for="period in PERIODS"
                :key="period.key"
                type="button"
                :aria-pressed="active === period.key"
                :class="[PILL, active === period.key ? ON : OFF]"
                @click="emit('change', period.make())"
            >
                {{ period.label }}
            </button>
            <DateRangePicker
                :from="from"
                :to="to"
                :max-days="maxDays"
                :preset-ids="
                    maxDays < 365
                        ? [
                              'yesterday',
                              'last-7-days',
                              'this-week',
                              'last-week',
                              'custom',
                          ]
                        : [
                              'yesterday',
                              'last-7-days',
                              'last-90-days',
                              'this-week',
                              'last-week',
                              'this-year',
                              'custom',
                          ]
                "
                @change="emit('change', $event)"
            >
                <button
                    type="button"
                    :aria-pressed="!active"
                    :class="[PILL, !active ? ON : OFF]"
                >
                    Choose dates
                </button>
            </DateRangePicker>
        </div>
        <slot />
    </section>
</template>
