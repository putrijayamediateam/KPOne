<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { ClockConfirmation, ClockKind } from '@/composables/useClockPhoto';
import type { ClockPanel } from '@/composables/useClockShortcut';
import { CLINIC_TIME_ZONE, formatClinicHourMinute } from '@/lib/clinic-time';

// The top of the clock-in screen (owner's pick "Cincin", 31 Dec 2026): the round camera (slot) inside the shift ring, then
// the time, who is pressing and how the shift stands.
const props = defineProps<{
    kind: ClockKind;
    panel: ClockPanel | null;
    offset: number;
    result: ClockConfirmation | null;
}>();

const now = ref(Date.now());
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 1000);
});
onBeforeUnmount(() => clearInterval(timer));

const moment = computed(() => now.value + props.offset);
const date = computed(() =>
    new Intl.DateTimeFormat('en-GB', {
        timeZone: CLINIC_TIME_ZONE,
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    })
        .format(moment.value)
        .replace(' ', ', '),
);

const span = (minutes: number) =>
    minutes < 60
        ? `${minutes} min`
        : `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`;

const TONES = { blue: 'var(--primary)', late: '#ff9f0a', ok: '#30b856' };

/** The line in the ring, how full it is (0 to 100) and its colour. */
const ring = computed((): { text: string; fill: number; colour: string } => {
    if (props.result) {
        return { text: props.result.title, fill: 100, colour: TONES.ok };
    }

    const shift = props.panel?.shift;

    if (!shift) {
        return { text: 'No shift today', fill: 0, colour: TONES.blue };
    }

    const start = Date.parse(shift.startsAt);
    const end = Date.parse(shift.endsAt);

    if (moment.value >= end) {
        return { text: 'Shift ended', fill: 100, colour: TONES.ok };
    }

    if (shift.onCall) {
        return { text: 'On call', fill: 100, colour: TONES.blue };
    }

    if (moment.value < start) {
        const wait = Math.ceil((start - moment.value) / 60000);

        return {
            text: `Shift in ${span(wait)}`,
            fill: (Math.min(wait, 60) / 60) * 100,
            colour: TONES.blue,
        };
    }

    if (props.kind === 'out') {
        const left = Math.ceil((end - moment.value) / 60000);

        return {
            text: `${span(left)} left`,
            fill: ((moment.value - start) / (end - start)) * 100,
            colour: TONES.blue,
        };
    }

    // The same rule as Review: late only after the grace minutes.
    const late = Math.floor((moment.value - start) / 60000);

    return late > (props.panel?.graceMinutes ?? 0)
        ? { text: `Late ${span(late)}`, fill: 100, colour: TONES.late }
        : { text: 'Shift started', fill: 100, colour: TONES.blue };
});

const greeting = computed(() => {
    if (props.result?.kind === 'out') {
        return 'See you tomorrow';
    }

    const hour = Number(
        formatClinicHourMinute(new Date(moment.value)).slice(0, 2),
    );
    const words =
        hour < 12
            ? 'Good morning'
            : hour < 18
              ? 'Good afternoon'
              : 'Good evening';

    return props.panel?.firstName
        ? `${words}, ${props.panel.firstName}`
        : words;
});

const line = computed(() => {
    const shift = props.panel?.shift;
    const hours = shift
        ? `${formatClinicHourMinute(new Date(shift.startsAt))} – ${formatClinicHourMinute(new Date(shift.endsAt))}`
        : null;

    return [props.result ? null : ring.value.text, hours, props.panel?.branch]
        .filter(Boolean)
        .join(' · ');
});
</script>

<template>
    <section
        class="flex flex-col items-center gap-4 text-center sm:gap-3"
        data-test="clock-panel"
    >
        <div
            class="relative grid size-[min(330px,42dvh)] place-items-center sm:size-[min(270px,36dvh)]"
        >
            <svg
                viewBox="0 0 200 200"
                fill="none"
                stroke-width="8"
                class="absolute inset-0 -rotate-90"
                aria-hidden="true"
            >
                <circle
                    cx="100"
                    cy="100"
                    r="95"
                    class="stroke-[#dcdce1] dark:stroke-[#2c2c30]"
                />
                <circle
                    v-if="ring.fill > 0"
                    cx="100"
                    cy="100"
                    r="95"
                    pathLength="100"
                    :stroke="ring.colour"
                    :stroke-dasharray="
                        ring.fill < 100 ? `${ring.fill} 100` : undefined
                    "
                    class="motion-safe:transition-[stroke-dasharray] motion-safe:duration-700"
                />
            </svg>
            <div
                class="relative grid size-[87%] place-items-center overflow-hidden rounded-full bg-[#dfe5ef] dark:bg-[#242a36]"
            >
                <slot />
            </div>
            <slot name="corner" />
        </div>
        <div>
            <p
                class="text-[74px] leading-[0.95] font-bold tracking-[-0.045em] tabular-nums sm:text-[64px]"
            >
                {{ result?.time ?? formatClinicHourMinute(new Date(moment)) }}
            </p>
            <p class="mt-2 text-lg font-bold">{{ greeting }}</p>
            <p class="text-sm text-muted-foreground">{{ date }}</p>
            <p class="text-sm text-muted-foreground tabular-nums">{{ line }}</p>
        </div>
    </section>
</template>
