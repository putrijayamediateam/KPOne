<script setup lang="ts">
import { profileFields, weekdays } from '@/types/website';
import type { Day, Revision } from '@/types/website';
defineProps<{ revision: Revision }>();
const dayName: Record<Day, string> = {
    mon: 'Monday',
    tue: 'Tuesday',
    wed: 'Wednesday',
    thu: 'Thursday',
    fri: 'Friday',
    sat: 'Saturday',
    sun: 'Sunday',
};
// "08:00" → "8:00 AM"; anything else shows as saved.
const time = (value: string) => {
    const match = /^(\d{1,2}):(\d{2})/.exec(value);

    if (!match) {
        return value;
    }

    const hour = Number(match[1]);

    return `${hour % 12 || 12}:${match[2]} ${hour < 12 ? 'AM' : 'PM'}`;
};
</script>
<template>
    <section
        class="min-w-0 rounded-2xl bg-card p-4 text-card-foreground shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
        aria-label="Saved draft preview"
    >
        <h2 class="text-[15px] font-semibold">
            Saved draft preview · {{ revision.language.toUpperCase() }} ·
            revision {{ revision.number }}
        </h2>
        <p class="mt-1 text-[12.5px] text-muted-foreground">
            Private draft only. Nothing is public yet. Text is shown exactly as
            saved.
        </p>
        <p
            v-if="revision.isSeedCopy"
            class="mt-3 rounded-xl bg-muted/50 p-3 text-sm"
        >
            Address and map were copied from the branch details and have not
            been checked yet.
        </p>
        <img
            v-if="revision.heroAssetPublicId"
            :src="`/website/media/${revision.heroAssetPublicId}/image`"
            alt="Saved main photo preview"
            class="mt-4 max-h-64 w-full rounded-xl object-contain"
        />
        <dl class="mt-4 space-y-3 [overflow-wrap:anywhere] break-words">
            <template v-for="[key, label] in profileFields" :key="key">
                <div v-if="revision.content[key]">
                    <dt class="text-xs font-medium text-muted-foreground">
                        {{ label }}
                    </dt>
                    <dd
                        class="whitespace-pre-wrap"
                        :class="key === 'map_url' ? 'break-all' : ''"
                    >
                        {{ revision.content[key] }}
                    </dd>
                </div>
            </template>
        </dl>
        <h3 class="mt-5 text-sm font-semibold">Opening hours</h3>
        <dl class="mt-2 space-y-1 text-sm">
            <div
                v-for="day in weekdays"
                :key="day"
                class="flex flex-wrap justify-between gap-2"
            >
                <dt>{{ dayName[day] }}</dt>
                <dd
                    :class="
                        revision.content.opening_hours[day].closed ||
                        !revision.content.opening_hours[day].open
                            ? 'text-muted-foreground'
                            : 'tabular-nums'
                    "
                >
                    {{
                        revision.content.opening_hours[day].closed
                            ? 'Closed'
                            : revision.content.opening_hours[day].open &&
                                revision.content.opening_hours[day].close
                              ? `${time(revision.content.opening_hours[day].open)} – ${time(revision.content.opening_hours[day].close)}`
                              : 'Not entered'
                    }}
                </dd>
            </div>
        </dl>
        <div
            v-for="(block, index) in revision.content.contact_blocks"
            :key="index"
            class="mt-4 [overflow-wrap:anywhere] break-words"
        >
            <h3 class="font-medium">{{ block.label }}</h3>
            <p>{{ block.text }}</p>
        </div>
    </section>
</template>
