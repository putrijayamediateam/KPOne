<script setup lang="ts">
// HR-PHOTO-STORAGE (owner, 16 Nov 2026: "photo card in classic too"): the read-only "Clock-in photo storage" card on
// the attendance Settings tab.
// Director and HR Manager only (the prop is sent only to them). Counts only: no names, photos or per-person figures, no
// Save, and nothing is written when it opens.
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import { StatusBadge } from '@/components/ui/status';
import { HR_NOTE } from '@/lib/hr-ui';
import type { PhotoStorageCard } from './types';

defineProps<{ card: PhotoStorageCard }>();

const count = (n: number) => n.toLocaleString('en-GB');
const plural = (n: number, one: string, many: string) =>
    `${count(n)}\u00A0${n === 1 ? one : many}`;
// "182 MB" with a no-break space, so a figure never leaves its unit.
const glue = (size: string) => size.replace(' ', '\u00A0');
const word = (n: number) =>
    ['no', 'one', 'two', 'three', 'four', 'five', 'six'][n] ?? count(n);
</script>

<template>
    <PolicyCard title="Clock-in photo storage" data-test="photo-storage">
        <template #chip>
            <StatusBadge
                status="photo_retention"
                :tone="card.draft ? 'warning' : 'neutral'"
                :label="`Retention: ${card.retentionYears} years${card.draft ? ' · draft, to confirm' : ` · ${card.basis}`}`"
                data-test="photo-storage-retention"
            />
        </template>
        <p class="-mt-2 text-[12.5px] text-muted-foreground">
            Photos are kept with their attendance record, then deleted with it.
            <template v-if="card.earliestDelete">
                The earliest delete is
                <span class="whitespace-nowrap tabular-nums">{{
                    card.earliestDelete
                }}</span
                >.
            </template>
        </p>

        <p
            v-if="card.photos === 0"
            class="text-sm text-muted-foreground"
            data-test="photo-storage-empty"
        >
            No clock-in photos yet.
        </p>
        <template v-else>
            <dl
                class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,8.5rem),1fr))] gap-2"
                data-test="photo-storage-figures"
            >
                <div
                    class="flex min-w-0 flex-col rounded-[10px] bg-muted/60 px-3.5 py-2.5"
                >
                    <dt class="text-xs text-muted-foreground">Stored</dt>
                    <dd class="text-[14px] font-semibold tabular-nums">
                        {{ plural(card.photos, 'photo', 'photos') }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col rounded-[10px] bg-muted/60 px-3.5 py-2.5"
                >
                    <dt class="text-xs text-muted-foreground">Size</dt>
                    <dd class="text-[14px] font-semibold tabular-nums">
                        {{ glue(card.size) }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col rounded-[10px] bg-muted/60 px-3.5 py-2.5"
                >
                    <dt class="text-xs text-muted-foreground">Oldest photo</dt>
                    <dd class="text-[14px] font-semibold tabular-nums">
                        {{ card.oldest }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col rounded-[10px] bg-muted/60 px-3.5 py-2.5"
                >
                    <dt class="text-xs text-muted-foreground">This month</dt>
                    <dd class="text-[14px] font-semibold tabular-nums">
                        {{ plural(card.thisMonth, 'photo', 'photos') }}
                    </dd>
                </div>
                <div
                    v-if="card.perMonth !== null && card.perMonthSize"
                    class="flex min-w-0 flex-col rounded-[10px] bg-muted/60 px-3.5 py-2.5"
                >
                    <dt class="text-xs text-muted-foreground">Per month</dt>
                    <dd class="text-[14px] font-semibold tabular-nums">
                        ~{{ plural(card.perMonth, 'photo', 'photos') }} · ~{{
                            glue(card.perMonthSize)
                        }}
                    </dd>
                </div>
            </dl>

            <p
                v-if="card.forecastOneYear && card.forecastRetention"
                class="text-[12.5px]"
                data-test="photo-storage-forecast"
            >
                <span class="font-medium"
                    >Rough forecast, from the last
                    {{ word(card.forecastMonths) }} full months:</span
                >{{ ' '
                }}<span class="whitespace-nowrap tabular-nums"
                    >~{{ glue(card.forecastOneYear) }}</span
                >
                after 1 year, and
                <span class="whitespace-nowrap tabular-nums"
                    >~{{ glue(card.forecastRetention) }}</span
                >
                at {{ card.retentionYears }} years, when deletes start.
            </p>
            <p
                v-else
                class="text-sm text-muted-foreground"
                data-test="photo-storage-no-forecast"
            >
                A forecast appears after
                {{ word(card.forecastMonths) }} full months.
            </p>
        </template>

        <p :class="HR_NOTE">
            Totals only. No names. Sizes are from the saved photos and
            thumbnails; the encrypted files on disk take about a third more.
        </p>
    </PolicyCard>
</template>
