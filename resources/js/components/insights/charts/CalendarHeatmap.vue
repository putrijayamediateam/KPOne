<script setup lang="ts">
import { computed } from 'vue';

// Each day of the range as a square, darker on a bigger day. Weeks start on Monday, as in the date picker.
// A selectable calendar is the same choice as the columns beside it: pressing a day picks it.
const props = defineProps<{
    label: string;
    // The whole range is drawn; a day the report does not list is an empty square.
    from: string;
    to: string;
    days: { date: string; value: number; detail: string }[];
    selectable?: boolean;
}>();
const selected = defineModel<number | null>('selected', { default: null });

const weekdayLabels = ['M', 'T', 'W', 'T', 'F', 'S', 'S'];
const max = computed(() => Math.max(1, ...props.days.map((day) => day.value)));
const level = (value: number) =>
    value <= 0 ? 0 : Math.min(4, Math.ceil((value / max.value) * 4));
const levelClass = [
    'bg-muted text-muted-foreground',
    'bg-primary/20 text-foreground',
    'bg-primary/45 text-foreground',
    'bg-primary/75 text-primary-foreground',
    'bg-primary text-primary-foreground',
];

const isoDay = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const cells = computed(() => {
    const first = new Date(`${props.from}T12:00:00`);
    const last = new Date(`${props.to}T12:00:00`);

    if (Number.isNaN(first.getTime()) || Number.isNaN(last.getTime())) {
        return [];
    }

    const byDate = new Map(props.days.map((day, index) => [day.date, index]));
    const lead = (first.getDay() + 6) % 7;
    const list: { key: string; date: string | null; index: number | null }[] =
        Array.from({ length: lead }, (_, index) => ({
            key: `blank-${index}`,
            date: null,
            index: null,
        }));

    // shortcut: drawn day by day; ranges are at most a few months, so this stays small.
    for (
        const day = new Date(first);
        day <= last && list.length < 400;
        day.setDate(day.getDate() + 1)
    ) {
        const date = isoDay(day);
        list.push({ key: date, date, index: byDate.get(date) ?? null });
    }

    return list;
});
const dayNumber = (date: string) => Number(date.slice(8, 10));
</script>

<template>
    <div class="min-w-0" data-testid="insight-calendar">
        <div
            class="grid grid-cols-7 gap-1 text-center text-[11px] text-muted-foreground"
            aria-hidden="true"
        >
            <span v-for="(day, index) in weekdayLabels" :key="index">{{
                day
            }}</span>
        </div>
        <div
            class="mt-1 grid grid-cols-7 gap-1"
            role="group"
            :aria-label="label"
        >
            <template v-for="cell in cells" :key="cell.key">
                <span v-if="cell.date === null" aria-hidden="true" />
                <span
                    v-else-if="cell.index === null"
                    class="flex h-9 items-center justify-center rounded-md bg-muted/50 text-[11px] text-muted-foreground/70 tabular-nums"
                    :title="`${cell.date} · nothing recorded`"
                    >{{ dayNumber(cell.date) }}</span
                >
                <component
                    :is="selectable ? 'button' : 'span'"
                    v-else
                    :type="selectable ? 'button' : undefined"
                    :aria-pressed="
                        selectable ? selected === cell.index : undefined
                    "
                    :title="`${cell.date} · ${days[cell.index].detail}`"
                    :aria-label="`${cell.date}: ${days[cell.index].detail}`"
                    class="flex h-9 items-center justify-center rounded-md text-[11px] font-medium tabular-nums transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="[
                        levelClass[level(days[cell.index].value)],
                        selected === cell.index
                            ? 'ring-2 ring-foreground ring-offset-1 ring-offset-card'
                            : '',
                        selectable ? 'cursor-pointer hover:scale-105' : '',
                    ]"
                    @click="
                        selectable &&
                        cell.index !== null &&
                        (selected = selected === cell.index ? null : cell.index)
                    "
                    >{{ dayNumber(cell.date) }}</component
                >
            </template>
        </div>
        <div
            class="mt-2 flex items-center justify-end gap-1 text-[11px] text-muted-foreground"
            aria-hidden="true"
        >
            Less
            <span
                v-for="(shadeClass, index) in levelClass"
                :key="index"
                class="size-3 rounded-sm"
                :class="shadeClass"
            />
            More
        </div>
    </div>
</template>
