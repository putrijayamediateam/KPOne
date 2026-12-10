<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';

// Age and gender pyramid (owner, 9 Dec 2026): male to the left, female to the right, oldest at the top. The server
// counts each patient once by age band and sex; "other or unknown" sex is listed under the chart, not drawn.
const props = defineProps<{
    bands: Record<string, Record<string, number>>;
}>();

const grown = ref(false);
onMounted(() => requestAnimationFrame(() => (grown.value = true)));

const rows = computed(() =>
    Object.entries(props.bands)
        .map(([band, sexes]) => ({
            band,
            male: sexes.male ?? 0,
            female: sexes.female ?? 0,
            other: sexes['other/unknown'] ?? 0,
        }))
        // Oldest at the top; the "Unknown" age band stays last.
        .sort((a, b) =>
            a.band === 'Unknown'
                ? 1
                : b.band === 'Unknown'
                  ? -1
                  : parseInt(b.band) - parseInt(a.band),
        ),
);
const max = computed(() =>
    Math.max(1, ...rows.value.flatMap((row) => [row.male, row.female])),
);
const others = computed(() =>
    rows.value.reduce((sum, row) => sum + row.other, 0),
);
const width = (value: number) =>
    grown.value
        ? `${Math.max(value > 0 ? 2 : 0, (value / max.value) * 100)}%`
        : '0%';
</script>

<template>
    <div class="min-w-0" data-testid="insight-pyramid">
        <div
            class="mb-2 grid grid-cols-[minmax(0,1fr)_4.5rem_minmax(0,1fr)] text-xs font-medium text-muted-foreground"
            aria-hidden="true"
        >
            <span class="flex items-center justify-end gap-1.5">
                Male<span class="size-2.5 rounded-sm bg-primary" />
            </span>
            <span />
            <span class="flex items-center gap-1.5">
                <span
                    class="size-2.5 rounded-sm bg-[#f47230] dark:bg-[#e76624]"
                />Female
            </span>
        </div>
        <ul class="grid gap-1.5" aria-label="Patients by age band and sex">
            <li
                v-for="(row, index) in rows"
                :key="row.band"
                class="grid grid-cols-[minmax(0,1fr)_4.5rem_minmax(0,1fr)] items-center text-xs"
                :aria-label="`${row.band}: ${row.male} male, ${row.female} female`"
            >
                <span class="flex items-center justify-end gap-2">
                    <span class="text-muted-foreground tabular-nums">{{
                        row.male
                    }}</span>
                    <span
                        class="block h-5 rounded-l-md bg-primary transition-[width] duration-700 ease-out"
                        :style="{
                            width: width(row.male),
                            transitionDelay: `${index * 50}ms`,
                        }"
                    />
                </span>
                <span class="text-center font-medium">{{ row.band }}</span>
                <span class="flex items-center gap-2">
                    <span
                        class="block h-5 rounded-r-md bg-[#f47230] transition-[width] duration-700 ease-out dark:bg-[#e76624]"
                        :style="{
                            width: width(row.female),
                            transitionDelay: `${index * 50}ms`,
                        }"
                    />
                    <span class="text-muted-foreground tabular-nums">{{
                        row.female
                    }}</span>
                </span>
            </li>
        </ul>
        <p v-if="others > 0" class="mt-3 text-xs text-muted-foreground">
            Other or unknown sex: {{ others }}
            {{ others === 1 ? 'patient' : 'patients' }}, not drawn.
        </p>
    </div>
</template>
