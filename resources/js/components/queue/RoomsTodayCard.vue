<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { requestJson } from '@/lib/json-client';

// CL3-QUEUE (demo QueueBoard "Rooms today"): each doctor who can take consultations at the branch today, their room, whether
// they are free and how many patients wait for them. Read from the existing Q-16d endpoint (board holders only, no patient
// data); polled every 10 seconds and kept on the last list when a poll fails. Nothing here can change a room or call a patient.
type Row = {
    doctorId: number;
    doctorName: string;
    roomName: string | null;
    roomSource: 'chosen' | 'roster' | null;
    state: 'serving' | 'busy_elsewhere' | 'free';
    servingNumber: string | null;
    waiting: number;
    notReady: number;
    held: number;
    heldCap: number;
};

const props = defineProps<{ branchId: number }>();
const rows = ref<Row[] | null>(null);
let timer: ReturnType<typeof setInterval> | undefined;
let controller: AbortController | undefined;

const read = async () => {
    if (document.visibilityState === 'hidden') {
        return;
    }

    controller?.abort();
    controller = new AbortController();

    try {
        const body = await requestJson<{ rows: Row[] }>(
            `/queue/rooms-today?expected_branch_id=${props.branchId}`,
            { signal: controller.signal },
        );
        rows.value = body.rows;
    } catch {
        // A failed poll keeps the last list; the next poll tries again.
    }
};
const stateLabel = (row: Row) =>
    row.state === 'serving'
        ? `serving ${row.servingNumber}`
        : row.state === 'busy_elsewhere'
          ? 'busy at another branch'
          : 'free';
const sourceLabel = (row: Row) =>
    row.roomSource === 'roster'
        ? 'From the approved roster'
        : row.roomSource === 'chosen'
          ? 'Chosen by the doctor'
          : null;

onMounted(() => {
    void read();
    timer = setInterval(() => void read(), 10000);
});
onBeforeUnmount(() => {
    if (timer) {
        clearInterval(timer);
    }

    controller?.abort();
});
</script>

<template>
    <div
        class="flex flex-col gap-2 rounded-[14px] border bg-card p-5 shadow-card"
        data-testid="rooms-today"
    >
        <h2 class="text-base font-semibold">Rooms today</h2>
        <p v-if="rows === null" class="text-[13px] text-muted-foreground">
            Loading…
        </p>
        <p
            v-else-if="rows.length === 0"
            class="text-[13px] text-muted-foreground"
        >
            No doctor is rostered for consultations at this branch today.
        </p>
        <ul v-else class="flex flex-col">
            <li
                v-for="row in rows"
                :key="row.doctorId"
                class="flex flex-wrap items-start justify-between gap-x-3 gap-y-0.5 border-b py-2.5 text-[13.5px] last:border-b-0"
            >
                <span class="min-w-[7rem] flex-1 font-medium">{{
                    row.doctorName
                }}</span>
                <span class="ml-auto text-right text-muted-foreground">
                    {{ row.roomName ?? 'No room chosen' }} ·
                    {{ stateLabel(row) }}
                    <span class="block text-[12.5px] tabular-nums"
                        >{{ row.waiting }} waiting<template
                            v-if="row.notReady > 0"
                        >
                            · {{ row.notReady }} not ready</template
                        ></span
                    >
                    <span v-if="sourceLabel(row)" class="block text-[12.5px]">{{
                        sourceLabel(row)
                    }}</span>
                </span>
            </li>
        </ul>
    </div>
</template>
