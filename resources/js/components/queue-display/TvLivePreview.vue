<script setup lang="ts">
import { computed } from 'vue';
import type { CallDisplayMode, CallService } from '@/lib/queue-display';
import { roomLabel } from '@/lib/queue-display';
import type { TvTheme } from '@/lib/tv-themes';
import { TV_THEMES } from '@/lib/tv-themes';
import TvThemeBackdrop from './TvThemeBackdrop.vue';

// Page review 19 (owner, 7 Dec 2026, layout C): a small copy of the waiting-room TV beside its settings. It follows
// the unsaved form (call mode, rooms, scrolling text, first poster) and uses fictional sample calls only, never
// patient data.
const props = defineProps<{
    branchName: string;
    mode: CallDisplayMode;
    rooms: Array<{ kind: CallService; name: string }>;
    tickerText: string;
    posterUrl: string | null;
    theme?: TvTheme;
}>();
const look = computed(() => TV_THEMES[props.theme ?? 'normal']);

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
</script>

<template>
    <!-- Rebuild page 12 (owner, 23 Dec 2026): the prototype's large dark TV preview at the top of Display settings. -->
    <div
        class="relative grid gap-5 overflow-hidden rounded-[18px] p-6 text-white lg:grid-cols-[minmax(0,1fr)_400px]"
        :style="{ background: look.background }"
        role="img"
        :aria-label="`Preview of the waiting-room TV at ${branchName}: now calling ${calls[0].label}, ${calls[0].room}`"
        data-testid="tv-live-preview"
    >
        <TvThemeBackdrop :theme="theme ?? 'normal'" />
        <div class="relative flex min-w-0 flex-col">
            <span
                class="text-[14px] font-bold tracking-[0.08em] uppercase"
                :style="{ color: look.accent }"
                >Now calling</span
            >
            <span
                class="mt-1 truncate leading-none font-black tracking-[-0.02em]"
                :class="mode === 'name' ? 'text-[52px]' : 'text-[88px]'"
                >{{ mode === 'name' ? calls[0].full : calls[0].number }}</span
            >
            <span class="mt-4 truncate text-[26px] font-bold"
                >{{ calls[0].room
                }}<template v-if="mode === 'short_name'">
                    · {{ calls[0].short }}</template
                ></span
            >
            <div class="mt-auto flex flex-col gap-2.5 pt-8">
                <div
                    class="flex items-center gap-3 rounded-[12px] bg-white/10 px-3.5 py-2.5 text-[15px]"
                >
                    <img
                        v-if="posterUrl"
                        :src="posterUrl"
                        alt=""
                        class="h-9 w-14 shrink-0 rounded-[6px] object-cover"
                    />
                    <span class="truncate">{{
                        posterUrl
                            ? 'Poster: shown between calls'
                            : 'Poster: none uploaded yet'
                    }}</span>
                </div>
                <p
                    class="m-0 truncate rounded-[12px] px-3.5 py-2.5 text-[15px]"
                    :style="{ background: look.ticker, color: look.tickerText }"
                    data-testid="tv-live-preview-ticker"
                >
                    {{
                        [
                            look.greeting,
                            tickerText.trim() ||
                                'Thank you for choosing Klinik Putrijaya.',
                        ]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </p>
            </div>
        </div>
        <div
            class="relative flex min-w-0 flex-col rounded-[14px] bg-white/[0.08] p-4 ring-1 ring-white/15 backdrop-blur"
        >
            <span
                class="text-[14px] font-bold tracking-[0.08em] uppercase"
                :style="{ color: look.accent }"
                >Last called</span
            >
            <ol class="m-0 mt-2 list-none p-0">
                <li
                    v-for="call in calls.slice(1)"
                    :key="call.number"
                    class="flex items-baseline justify-between gap-3 border-t border-white/15 py-2.5 first:border-t-0"
                >
                    <!-- The number or name keeps up to 60% of the line; the room shortens first. -->
                    <span
                        class="max-w-[60%] shrink-0 truncate text-[20px] font-bold"
                        >{{ call.label }}</span
                    >
                    <span
                        class="min-w-0 truncate text-right text-[16px] font-semibold"
                        :style="{ color: look.accent }"
                        >{{ call.room }}</span
                    >
                </li>
            </ol>
            <p class="m-0 mt-auto pt-4 text-[14px] text-[#cfe0f5]">
                Sample calls, no patient data.
            </p>
        </div>
    </div>
</template>
