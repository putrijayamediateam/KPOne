<script setup lang="ts">
import { computed } from 'vue';
import type { CallDisplayMode, CallService } from '@/lib/queue-display';
import { roomLabel } from '@/lib/queue-display';

// Page review 19 (owner, 7 Dec 2026, layout C): a small copy of the waiting-room TV beside its settings. It follows
// the unsaved form (call mode, rooms, scrolling text, first poster) and uses fictional sample calls only, never
// patient data.
const props = defineProps<{
    branchName: string;
    mode: CallDisplayMode;
    rooms: Array<{ kind: CallService; name: string }>;
    tickerText: string;
    posterUrl: string | null;
}>();

const samples: Array<{
    number: string;
    full: string;
    short: string;
    service: CallService;
}> = [
    {
        number: 'A-013',
        full: 'Nur Aisyah binti Razak',
        short: 'Nur Aisyah',
        service: 'consultation',
    },
    {
        number: 'A-012',
        full: 'Ahmad bin Ismail',
        short: 'Ahmad Ismail',
        service: 'consultation',
    },
    {
        number: 'A-011',
        full: 'Tan Mei Ling',
        short: 'Tan Mei',
        service: 'dispensary',
    },
    {
        number: 'A-010',
        full: 'Siti Mariam binti Hassan',
        short: 'Siti Mariam',
        service: 'treatment',
    },
];

const label = (sample: (typeof samples)[number]) =>
    ({
        number: sample.number,
        short_name: `${sample.number} · ${sample.short}`,
        name: sample.full,
    })[props.mode];

// Each sample goes to the next active room of its kind, as the doctors' choices would; none falls back as on the TV.
const calls = computed(() => {
    const used: Partial<Record<CallService, number>> = {};

    return samples.map((sample) => {
        const ofKind = props.rooms.filter(
            (room) => room.kind === sample.service,
        );
        const index = used[sample.service] ?? 0;
        used[sample.service] = index + 1;

        return {
            ...sample,
            label: label(sample),
            room: roomLabel(
                ofKind.length ? ofKind[index % ofKind.length].name : null,
                sample.service,
            ),
        };
    });
});

const time = new Date().toLocaleTimeString('en-GB', {
    hour: '2-digit',
    minute: '2-digit',
});
</script>

<template>
    <div
        class="flex aspect-video flex-col overflow-hidden rounded-xl bg-[radial-gradient(120%_120%_at_0%_0%,#14284d_0%,#0a0f1c_55%,#06080f_100%)] text-[9px] text-white"
        role="img"
        :aria-label="`Preview of the waiting-room TV: now calling ${calls[0].label}, ${calls[0].room}`"
        data-testid="tv-live-preview"
    >
        <div class="flex items-center justify-between px-2.5 py-1.5">
            <span class="truncate font-semibold"
                >Klinik Putrijaya
                <span class="font-normal text-[#cfd8ea]">{{
                    branchName
                }}</span></span
            >
            <span class="font-bold tabular-nums">{{ time }}</span>
        </div>
        <div class="grid min-h-0 flex-1 grid-cols-[3fr_2fr] gap-1.5 px-2.5">
            <div class="flex min-h-0 flex-col gap-1.5">
                <div
                    class="flex flex-1 flex-col items-center justify-center rounded-lg bg-[linear-gradient(160deg,rgba(0,122,255,0.55),rgba(0,98,204,0.25))] px-1.5 text-center shadow-[inset_0_0_0_1px_rgba(255,255,255,0.12)]"
                >
                    <span class="text-[#bfe0ff]">Now calling</span>
                    <span
                        class="w-full truncate leading-tight font-black"
                        :class="mode === 'number' ? 'text-xl' : 'text-[13px]'"
                        >{{ calls[0].label }}</span
                    >
                    <span class="w-full truncate font-bold text-[#bfe0ff]">{{
                        calls[0].room
                    }}</span>
                </div>
                <div
                    v-if="posterUrl"
                    class="h-[38%] overflow-hidden rounded-lg bg-white/[0.06] ring-1 ring-white/10 ring-inset"
                >
                    <img
                        :src="posterUrl"
                        alt=""
                        class="h-full w-full object-contain"
                    />
                </div>
            </div>
            <ol
                class="min-w-0 rounded-lg bg-white/[0.06] px-2 py-1 ring-1 ring-white/10 ring-inset"
            >
                <li class="pb-0.5 font-semibold">Previous calls</li>
                <li
                    v-for="call in calls.slice(1)"
                    :key="call.number"
                    class="flex justify-between gap-1 border-t border-white/[0.07] py-1"
                >
                    <!-- The number or name keeps up to 60% of the line; the room shortens first. -->
                    <span class="max-w-[60%] shrink-0 truncate font-semibold">{{
                        call.label
                    }}</span>
                    <span class="min-w-0 truncate text-right text-[#9fb0cc]">{{
                        call.room
                    }}</span>
                </li>
            </ol>
        </div>
        <p
            class="mt-1.5 truncate bg-white/[0.06] px-2.5 py-1 text-[#dfe8f8]"
            data-testid="tv-live-preview-ticker"
        >
            {{
                tickerText.trim() || 'Thank you for choosing Klinik Putrijaya.'
            }}
        </p>
    </div>
</template>
