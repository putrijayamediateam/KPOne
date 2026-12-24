<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';

export type PatientChangeHistoryRow = {
    id: number;
    event: string;
    label: string;
    keptPatientNumber: string | null;
    mergedPatientNumber: string | null;
    fields: string[];
    recordNumber: string | null;
    isThisRecord: boolean;
    actorName: string;
    occurredAt: string;
    occurredAtLocal: string;
};

export type PatientChangeHistoryData = {
    patientNumber: string;
    timezone: string;
    rows: PatientChangeHistoryRow[];
    nextCursor: string | null;
};

// REG-4: who changed which parts of the record and when. Field names only, never values.
const props = defineProps<{ history: PatientChangeHistoryData }>();

const rows = ref<PatientChangeHistoryRow[]>([...props.history.rows]);
const nextCursor = ref<string | null>(props.history.nextCursor);
const loading = ref(false);
const failed = ref(false);
const rowRefs = ref<Record<number, HTMLElement | null>>({});
const olderButton = ref<HTMLButtonElement | null>(null);
// One live region that is always on the page, so screen readers announce each status change.
const announcement = ref('');
const REQUEST_TIMEOUT_MS = 15000;
// A fresh page visit sends a new first page; start again from it.
watch(
    () => props.history,
    (history) => {
        rows.value = [...history.rows];
        nextCursor.value = history.nextCursor;
        failed.value = false;
        announcement.value = '';
    },
);

const spoken = (row: PatientChangeHistoryRow) =>
    `${row.label} by ${row.actorName} on ${row.occurredAtLocal}.` +
    (!row.isThisRecord && row.recordNumber && !row.keptPatientNumber
        ? ` From ${row.recordNumber}.`
        : '') +
    (row.fields.length ? ` Fields: ${row.fields.join(', ')}.` : '') +
    (row.keptPatientNumber && row.mergedPatientNumber
        ? ` Kept ${row.keptPatientNumber}, merged ${row.mergedPatientNumber}.`
        : '');

const loadOlder = async () => {
    if (!nextCursor.value || loading.value) {
        return;
    }

    loading.value = true;
    failed.value = false;
    announcement.value = 'Loading older changes…';
    const controller = new AbortController();
    const timeout = window.setTimeout(
        () => controller.abort(),
        REQUEST_TIMEOUT_MS,
    );

    try {
        const response = await fetch(
            '/patients/' +
                encodeURIComponent(props.history.patientNumber) +
                '/history?cursor=' +
                encodeURIComponent(nextCursor.value),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: controller.signal,
            },
        );

        if (!response.ok) {
            throw new Error('history request failed');
        }

        const page = (await response.json()) as PatientChangeHistoryData;
        const firstNewId = page.rows[0]?.id;
        rows.value = [...rows.value, ...page.rows];
        nextCursor.value = page.nextCursor;
        announcement.value = nextCursor.value
            ? `${page.rows.length} older changes shown.`
            : 'All changes shown.';
        await nextTick();

        if (firstNewId !== undefined) {
            rowRefs.value[firstNewId]?.focus();
        }
    } catch {
        failed.value = true;
        announcement.value = 'Could not load older changes. Try again.';
        await nextTick();
        // Keep keyboard users on the button they pressed, now reading "Try again".
        olderButton.value?.focus();
    } finally {
        window.clearTimeout(timeout);
        loading.value = false;
    }
};
</script>

<template>
    <!-- Rebuild page 7 (owner, 22 Dec 2026): the prototype's "Change history" card, a When | What changed | By table. -->
    <section
        aria-labelledby="patient-history-heading"
        data-test="patient-change-history"
    >
        <h2 id="patient-history-heading" class="text-[15px] font-bold">
            Change history
        </h2>
        <p class="text-[12px] text-[#6e6e73] dark:text-zinc-400">
            Newest first · which details changed, not the old or new values
        </p>

        <div
            v-if="!rows.length"
            class="p-5 text-center text-[#6e6e73] dark:text-zinc-400"
        >
            No changes recorded yet.
        </div>

        <div v-else class="mt-2 overflow-x-auto">
            <div class="min-w-95">
                <div
                    class="grid grid-cols-[0.9fr_1.8fr_1fr] gap-2 px-2.5 py-2 text-[12px] font-semibold text-[#6e6e73] dark:text-zinc-400"
                    aria-hidden="true"
                >
                    <span>When</span><span>What changed</span><span>By</span>
                </div>
                <ol class="text-[14px]" aria-label="Patient change history">
                    <li
                        v-for="row in rows"
                        :key="row.id"
                        :ref="
                            (el) => (rowRefs[row.id] = el as HTMLElement | null)
                        "
                        tabindex="-1"
                        class="grid grid-cols-[0.9fr_1.8fr_1fr] items-center gap-2 border-t border-black/[0.07] p-2.5 outline-none focus-visible:ring-2 focus-visible:ring-ring dark:border-white/10"
                    >
                        <span class="sr-only">{{ spoken(row) }}</span>
                        <time
                            :datetime="row.occurredAt"
                            class="font-bold"
                            aria-hidden="true"
                            >{{ row.occurredAtLocal }}</time
                        >
                        <span class="min-w-0 break-words" aria-hidden="true"
                            >{{ row.label
                            }}<template v-if="row.fields.length">
                                · {{ row.fields.join(', ') }}</template
                            ><template
                                v-if="
                                    !row.isThisRecord &&
                                    row.recordNumber &&
                                    !row.keptPatientNumber
                                "
                            >
                                · from {{ row.recordNumber }}</template
                            ><template
                                v-if="
                                    row.keptPatientNumber &&
                                    row.mergedPatientNumber
                                "
                            >
                                · kept {{ row.keptPatientNumber }}, merged
                                {{ row.mergedPatientNumber }}</template
                            ></span
                        >
                        <span class="min-w-0 break-words" aria-hidden="true">{{
                            row.actorName
                        }}</span>
                    </li>
                </ol>
            </div>
        </div>

        <div
            v-if="rows.length"
            class="mt-2.5 flex flex-wrap items-center justify-between gap-2 rounded-[10px] bg-[#f5f5f7] px-2.5 py-2 text-[12px] text-[#3a3a3c] dark:bg-white/5 dark:text-zinc-300"
        >
            <p class="sr-only" aria-live="polite" role="status">
                {{ announcement }}
            </p>
            <span v-if="loading" aria-hidden="true"
                >Loading older changes…</span
            >
            <span v-else-if="failed" aria-hidden="true"
                >Could not load older changes. Check the connection, then press
                Try again.</span
            >
            <span v-else-if="!nextCursor" aria-hidden="true"
                >Old values are kept. All changes shown.</span
            >
            <span v-else aria-hidden="true"
                >Old values are kept. Older changes load on request.</span
            >
            <button
                v-if="nextCursor"
                ref="olderButton"
                type="button"
                class="rounded-full border border-black/15 bg-white px-3 py-1.5 text-[13px] font-bold text-[#1d1d1f] aria-disabled:opacity-50 dark:border-white/15 dark:bg-card dark:text-foreground"
                :aria-disabled="loading"
                data-test="patient-history-older"
                @click="loadOlder"
            >
                {{ failed ? 'Try again' : 'Show older changes' }}
            </button>
        </div>
    </section>
</template>
