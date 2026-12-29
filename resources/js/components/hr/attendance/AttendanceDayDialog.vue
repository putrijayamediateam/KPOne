<script setup lang="ts">
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrSteps from '@/components/hr/HrSteps.vue';
import { Button } from '@/components/ui/button';
import type { Row } from '@/composables/hr/useAttendancePage';
import { dots, HR_LINK } from '@/lib/hr-ui';
import ClockPhotoThumb from './ClockPhotoThumb.vue';
import { dayLook } from './day';

/** One person's day (owner, 28 Dec 2026, prototype Idea 22): the times, the photos and location of each press, and the rare actions. */
const props = defineProps<{
    row: Row;
    day: string;
    today: boolean;
    waiting: string;
    request: boolean;
    fixable: boolean;
    /** Overtime can be asked for on this day. */
    ask: boolean;
}>();
const emit = defineEmits<{ request: []; correct: []; askOvertime: [] }>();
const open = defineModel<boolean>('open', { required: true });

const look = computed(() => dayLook(props.row, props.today));
const presses = computed(() =>
    (['in', 'out'] as const).map((way) => ({
        way,
        label: way === 'in' ? 'In' : 'Out',
        time: props.row.session?.[way] ?? '–',
        photo: props.row.photos?.[way] ?? null,
        location: props.row.location?.[way] ?? null,
    })),
);
const steps = computed(() => {
    const { shift, session } = props.row;

    return [
        {
            text: shift ? 'On the roster' : 'Not on the roster',
            sub: dots(shift?.label, shift?.branch),
            done: !!shift,
        },
        session
            ? {
                  text: `Clocked in at ${session.in}`,
                  sub: session.branch,
                  done: true,
              }
            : { text: 'Clock in', chip: look.value, done: false },
        session?.out
            ? { text: `Clocked out at ${session.out}`, done: true }
            : {
                  text: 'Clock out',
                  sub: props.today ? 'Undo is open for 15 minutes' : '',
                  chip:
                      props.row.state === 'no_clock_out'
                          ? look.value
                          : {
                                text: props.today ? 'Not yet' : 'None',
                                tone: 'grey' as const,
                            },
                  done: false,
              },
    ];
});
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        :title="row.person ?? row.dateLabel"
        :hero="{
            label: dots(row.role, day),
            value: row.shift?.label ?? 'No shift',
            detail: look.text,
        }"
        data-test="attendance-day"
    >
        <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <div
                v-for="p in presses"
                :key="p.way"
                class="min-w-0 rounded-[14px] bg-muted/60 px-3 py-2.5"
            >
                <dt class="text-xs text-muted-foreground">{{ p.label }}</dt>
                <dd class="flex flex-col items-start gap-1">
                    <span class="text-[14px] font-semibold tabular-nums">{{
                        p.time
                    }}</span>
                    <ClockPhotoThumb
                        v-if="p.photo"
                        :key="`${row.key}-${p.way}`"
                        :photo="p.photo"
                        :name="`Clock-${p.way} photo, ${row.person ?? row.dateLabel}`"
                        data-test="review-card-photos"
                    />
                    <span
                        v-if="p.location"
                        class="text-xs text-muted-foreground"
                        :data-test="`review-location-${p.way}`"
                        >{{ p.location }}</span
                    >
                    <span
                        v-if="p.way === 'out' && row.undoneLabel"
                        class="text-xs text-muted-foreground"
                        data-test="review-undone"
                        >{{ row.undoneLabel }}</span
                    >
                </dd>
            </div>
            <div
                class="min-w-0 rounded-[14px] bg-muted/60 px-3 py-2.5 max-sm:col-span-2"
            >
                <dt class="text-xs text-muted-foreground">Time at work</dt>
                <dd
                    class="text-[14px] font-semibold tabular-nums"
                    :class="
                        row.state === 'no_clock_in' &&
                        row.time &&
                        'text-destructive'
                    "
                >
                    {{ row.time ?? '–' }}
                </dd>
            </div>
        </dl>

        <p
            v-if="waiting"
            class="flex flex-wrap items-center justify-between gap-x-4 rounded-[12px] bg-warning-wash px-3.5 py-2 text-[13px] text-warning"
        >
            {{ waiting }}
            <button
                v-if="request"
                type="button"
                :class="HR_LINK.blue"
                @click="emit('request')"
            >
                Open request
            </button>
        </p>

        <HrSteps title="Progress" :steps="steps" />

        <template v-if="ask" #more>
            <button
                type="button"
                :class="HR_LINK.blue"
                data-test="review-ask-overtime"
                @click="emit('askOvertime')"
            >
                Ask for overtime<span class="sr-only">
                    for {{ row.person ?? row.dateLabel }}</span
                >
            </button>
        </template>

        <template #foot>
            <Button variant="outline" @click="open = false">Close</Button>
            <Button v-if="fixable" @click="emit('correct')"
                >Correct times</Button
            >
        </template>
    </HrFormDialog>
</template>
