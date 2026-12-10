<script setup lang="ts">
// HR-11b vaccine fridge log. A record of what a person typed, not a certification. In range, Out of range and Missed are
// worked out by the server when the page opens. Alerts use the danger tone with an icon and words, never colour alone.
import { router, usePage } from '@inertiajs/vue3';
import { Ellipsis, TriangleAlert } from '@lucide/vue';
import { computed, reactive } from 'vue';
import { dateLabel } from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import type {
    DayView,
    FridgeCard,
    FridgeTabData,
    ReadingView,
} from './fridgeTypes';
import {
    panelBand,
    panelBandWarn,
    panelContent,
    panelFoot,
    panelForm,
    panelGroup,
    panelLabel,
} from './panel';
import PanelPills from './PanelPills.vue';

const props = defineProps<{ fridge: FridgeTabData; setUpHint: boolean }>();
const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const base = '/clinic-compliance';
const when = (iso: string, zone: string) =>
    new Intl.DateTimeFormat('en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: zone,
    }).format(new Date(iso));
const clock = (iso: string, zone: string) =>
    new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: zone,
    }).format(new Date(iso));
const goMonth = (month: string) =>
    router.get(base, { tab: 'fridge', month }, { preserveScroll: true });
const numbers = (r: ReadingView) =>
    [
        `${r.temp} °C`,
        r.low !== null ? `lowest ${r.low}` : null,
        r.high !== null ? `highest ${r.high}` : null,
    ]
        .filter(Boolean)
        .join(' · ');
const dayLine = (d: DayView) =>
    d.count === 0
        ? 'No reading'
        : `${d.count} reading${d.count === 1 ? '' : 's'}`;

// ---- Add a reading ----
// A live warning while typing: the server decides what is out of range; this only tells the person beforehand.
const outside = computed(() => {
    const f = reading.fridge;
    const text = reading.temp.trim();

    if (!f || !/^-?\d{1,2}(\.\d)?$/.test(text)) {
        return '';
    }

    const n = Number(text);

    return n < Number(f.min) || n > Number(f.max)
        ? `${text} °C is outside ${f.min} to ${f.max} °C.`
        : '';
});
const reading = reactive({
    open: false,
    fridge: null as FridgeCard | null,
    temp: '',
    low: '',
    high: '',
    reason: '',
    key: '',
    processing: false,
});
const openReading = (fridge: FridgeCard) =>
    Object.assign(reading, {
        open: true,
        fridge,
        temp: '',
        low: '',
        high: '',
        reason: '',
        key: crypto.randomUUID(),
        processing: false,
    });
const sendReading = () => {
    if (!reading.fridge) {
        return;
    }

    reading.processing = true;
    router.post(
        `${base}/readings`,
        {
            fridge_id: reading.fridge.id,
            temp: reading.temp,
            low: reading.low,
            high: reading.high,
            reason: reading.reason,
            idempotency_key: reading.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => (reading.open = false),
            onFinish: () => (reading.processing = false),
        },
    );
};

// ---- Record the action taken ----
const review = reactive({
    open: false,
    reading: null as ReadingView | null,
    action: '',
    note: '',
    key: '',
    processing: false,
});
// The panel bands name the reading being acted on: its fridge, number and time.
const readingFridge = (r: ReadingView) =>
    props.fridge.fridges.find((f) =>
        [...f.alerts, ...f.recent].some((x) => x.id === r.id),
    ) ?? null;
const readingTitle = (r: ReadingView) => {
    const f = readingFridge(r);

    return `${f ? `${f.name} · ` : ''}${r.temp} °C`;
};
const readingLine = (r: ReadingView) => {
    const f = readingFridge(r);

    return [
        f ? when(r.takenAt, f.timezone) : null,
        `allowed ${r.rangeMin} to ${r.rangeMax} °C`,
        r.outOfRange ? 'out of range' : null,
    ]
        .filter(Boolean)
        .join(' · ');
};
const actionLabel = computed(
    () =>
        props.fridge.actions.find((a) => a.value === review.action)?.label ??
        '',
);
const openReview = (r: ReadingView) =>
    Object.assign(review, {
        open: true,
        reading: r,
        action: '',
        note: '',
        key: crypto.randomUUID(),
        processing: false,
    });
const sendReview = () => {
    if (!review.reading) {
        return;
    }

    review.processing = true;
    router.post(
        `${base}/readings/${review.reading.id}/review`,
        {
            action: review.action,
            note: review.note,
            idempotency_key: review.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => (review.open = false),
            onFinish: () => (review.processing = false),
        },
    );
};

// ---- Mark a reading entered in error ----
const mistake = reactive({
    open: false,
    reading: null as ReadingView | null,
    reason: '',
    key: '',
    processing: false,
});
const openMistake = (r: ReadingView) =>
    Object.assign(mistake, {
        open: true,
        reading: r,
        reason: '',
        key: crypto.randomUUID(),
        processing: false,
    });
const sendMistake = () => {
    if (!mistake.reading) {
        return;
    }

    mistake.processing = true;
    router.post(
        `${base}/readings/${mistake.reading.id}/error`,
        { reason: mistake.reason, idempotency_key: mistake.key },
        {
            preserveScroll: true,
            onSuccess: () => (mistake.open = false),
            onFinish: () => (mistake.processing = false),
        },
    );
};
</script>

<template>
    <section class="flex flex-col gap-4" aria-label="Fridge log">
        <div
            class="flex flex-wrap items-center justify-between gap-2"
            data-test="fridge-month"
        >
            <Button
                type="button"
                variant="outline"
                class="min-h-11 lg:min-h-9"
                @click="goMonth(fridge.previousMonth)"
                >Previous<span class="sr-only"> month</span></Button
            >
            <p class="text-sm font-medium" aria-live="polite">
                {{ fridge.monthLabel }}
            </p>
            <Button
                type="button"
                variant="outline"
                class="min-h-11 lg:min-h-9"
                :disabled="!fridge.nextMonth"
                @click="fridge.nextMonth && goMonth(fridge.nextMonth)"
                >Next<span class="sr-only"> month</span></Button
            >
        </div>

        <ErrorState
            v-if="
                errors.compliance &&
                !reading.open &&
                !review.open &&
                !mistake.open
            "
            :message="errors.compliance"
        />

        <div
            v-if="fridge.alertCount > 0 && fridge.fridges.length >= 2"
            class="flex items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
            role="status"
            data-test="fridge-alert-banner"
        >
            <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                {{ fridge.alertCount }}
                {{ fridge.alertCount === 1 ? 'reading is' : 'readings are' }}
                out of range and waiting for an action.
            </p>
        </div>

        <EmptyState
            v-if="!fridge.setUp"
            title="No fridges to show."
            :description="
                setUpHint
                    ? 'Add the clinic fridges and their allowed range under Settings.'
                    : 'Ask the Director to add the fridges for your branch.'
            "
        />

        <article
            v-for="f in fridge.fridges"
            :key="f.id"
            class="rounded-[14px] bg-card p-4 shadow-card"
            data-test="fridge-card"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold break-words">
                        {{ f.name }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{ f.branchName }} · Allowed {{ f.min }} to
                        {{ f.max }} °C · {{ f.todayCount }}
                        {{ f.todayCount === 1 ? 'reading' : 'readings' }} today
                        ({{ f.readingsPerDay }} expected)
                    </p>
                </div>
                <Button
                    v-if="f.canRecord"
                    type="button"
                    class="min-h-11 lg:min-h-9"
                    data-test="add-reading"
                    @click="openReading(f)"
                    >Add a reading<span class="sr-only">
                        for {{ f.name }}</span
                    ></Button
                >
            </div>

            <ul v-if="f.alerts.length" class="mt-3 flex flex-col gap-2">
                <li
                    v-for="a in f.alerts"
                    :key="a.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm"
                    data-test="fridge-alert"
                >
                    <span class="flex min-w-0 flex-wrap items-center gap-2">
                        <TriangleAlert
                            class="size-4 shrink-0 text-destructive"
                            aria-hidden="true"
                        />
                        <span class="font-semibold text-destructive"
                            >Out of range</span
                        >
                        <span class="break-words"
                            >{{ numbers(a) }} ·
                            {{ when(a.takenAt, f.timezone) }}</span
                        >
                    </span>
                    <Button
                        v-if="f.canReview"
                        type="button"
                        variant="outline"
                        class="min-h-11 lg:min-h-9"
                        @click="openReview(a)"
                        >Record action<span class="sr-only">
                            for the reading at
                            {{ when(a.takenAt, f.timezone) }}</span
                        ></Button
                    >
                </li>
            </ul>

            <h3 class="mt-4 text-[13px] font-semibold text-muted-foreground">
                Recent readings
            </h3>
            <p
                v-if="!f.recent.length"
                class="mt-1 text-sm text-muted-foreground"
            >
                No readings this month.
            </p>
            <ul v-else class="mt-1 divide-y">
                <li
                    v-for="r in f.recent"
                    :key="r.id"
                    class="relative flex flex-col gap-1 py-3 pr-14 text-sm"
                >
                    <p class="flex flex-wrap items-center gap-2">
                        <StatusBadge
                            :status="
                                r.errorReason
                                    ? 'entered_in_error'
                                    : r.outOfRange
                                      ? 'out_of_range'
                                      : 'in_range'
                            "
                            :label="
                                r.errorReason
                                    ? 'Entered in error'
                                    : r.outOfRange
                                      ? 'Out of range'
                                      : 'In range'
                            "
                            :tone="
                                r.errorReason
                                    ? 'neutral'
                                    : r.outOfRange
                                      ? 'danger'
                                      : 'success'
                            "
                        />
                        <span class="break-words">{{ numbers(r) }}</span>
                        <span
                            v-if="r.errorReason"
                            class="text-xs text-muted-foreground"
                            >· entered in error ({{ r.errorReason }})</span
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ when(r.takenAt, f.timezone) }} · {{ r.enteredBy }}
                        <template v-if="r.reason"> · {{ r.reason }}</template>
                    </p>
                    <p v-if="r.review" class="text-xs break-words">
                        Action: {{ r.review.action
                        }}<template v-if="r.review.note">
                            ({{ r.review.note }})</template
                        >
                        · {{ r.review.by }}, {{ when(r.review.at, f.timezone) }}
                    </p>
                    <div
                        v-if="f.canManage && !r.errorReason"
                        class="absolute top-2 right-0"
                    >
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    class="min-h-11 min-w-11 lg:min-h-9 lg:min-w-9"
                                    :aria-label="`More actions for the ${clock(r.takenAt, f.timezone)} reading`"
                                    data-action="reading-menu"
                                >
                                    <Ellipsis
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" class="w-56">
                                <DropdownMenuItem
                                    class="min-h-11 lg:min-h-9"
                                    @select="openMistake(r)"
                                    >Mark entered in error</DropdownMenuItem
                                >
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </li>
            </ul>

            <h3 class="mt-4 text-[13px] font-semibold text-muted-foreground">
                Day by day
            </h3>
            <ul class="mt-1 divide-y lg:hidden" data-test="day-cards">
                <li
                    v-for="d in f.days"
                    :key="d.date"
                    class="flex flex-col gap-1 py-3 text-sm"
                >
                    <p
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span class="font-medium">{{ dateLabel(d.date) }}</span>
                        <span class="flex flex-wrap items-center gap-1">
                            <StatusBadge
                                v-if="d.outOfRange"
                                status="out_of_range"
                                label="Out of range"
                                tone="danger"
                            />
                            <StatusBadge
                                v-if="d.missed"
                                status="missed"
                                label="Missed"
                                tone="warning"
                            />
                            <span
                                v-if="!d.outOfRange && !d.missed"
                                class="text-xs text-muted-foreground"
                                >{{
                                    d.count > 0
                                        ? 'Done'
                                        : d.isToday
                                          ? 'Not yet'
                                          : ''
                                }}</span
                            >
                        </span>
                    </p>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ dayLine(d)
                        }}<template v-if="d.lowest !== null">
                            · {{ d.lowest }} to {{ d.highest }} °C</template
                        >
                    </p>
                </li>
            </ul>
            <div class="mt-1 hidden overflow-x-auto lg:block">
                <table class="w-full min-w-[28rem] text-sm">
                    <caption class="sr-only">
                        Daily readings for
                        {{
                            f.name
                        }},
                        {{
                            fridge.monthLabel
                        }}
                    </caption>
                    <thead>
                        <tr
                            class="border-b text-left text-xs text-muted-foreground"
                        >
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Day
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Readings
                            </th>
                            <th scope="col" class="py-2 pr-3 font-medium">
                                Lowest to highest
                            </th>
                            <th scope="col" class="py-2 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="d in f.days"
                            :key="d.date"
                            class="border-b last:border-0"
                        >
                            <td class="py-2 pr-3 whitespace-nowrap">
                                {{ dateLabel(d.date) }}
                            </td>
                            <td class="py-2 pr-3">{{ dayLine(d) }}</td>
                            <td
                                class="py-2 pr-3 whitespace-nowrap tabular-nums"
                            >
                                {{
                                    d.lowest !== null
                                        ? `${d.lowest} to ${d.highest} °C`
                                        : ''
                                }}
                            </td>
                            <td class="py-2">
                                <span class="flex flex-wrap items-center gap-1">
                                    <StatusBadge
                                        v-if="d.outOfRange"
                                        status="out_of_range"
                                        label="Out of range"
                                        tone="danger"
                                    />
                                    <StatusBadge
                                        v-if="d.missed"
                                        status="missed"
                                        label="Missed"
                                        tone="warning"
                                    />
                                    <span
                                        v-if="!d.outOfRange && !d.missed"
                                        class="text-xs text-muted-foreground"
                                        >{{
                                            d.count > 0
                                                ? 'Done'
                                                : d.isToday
                                                  ? 'Not yet'
                                                  : ''
                                        }}</span
                                    >
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </article>

        <!-- Add a reading -->
        <Sheet
            :open="reading.open"
            @update:open="(v: boolean) => (reading.open = v)"
        >
            <SheetContent :class="panelContent" data-test="reading-sheet">
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle
                        >Add a reading{{
                            reading.fridge ? ` for ${reading.fridge.name}` : ''
                        }}</SheetTitle
                    >
                    <SheetDescription>
                        The time is saved automatically. Type the numbers from
                        the fridge display.
                    </SheetDescription>
                </SheetHeader>
                <form
                    id="reading-form"
                    :class="panelForm"
                    @submit.prevent="sendReading"
                >
                    <ErrorState
                        v-if="errors.compliance"
                        :message="errors.compliance"
                    />
                    <InputError :message="errors.fridge_id" />
                    <!-- The reading as it will be saved; amber when it is outside the allowed range. -->
                    <div
                        v-if="reading.fridge"
                        :class="outside ? panelBandWarn : panelBand"
                        aria-live="polite"
                        data-test="reading-preview"
                    >
                        <p class="text-base font-semibold tabular-nums">
                            {{ reading.fridge.name }} ·
                            {{ reading.temp.trim() || '—' }} °C
                        </p>
                        <p
                            v-if="outside"
                            class="flex items-start gap-1.5 text-[12.5px] text-white"
                            role="status"
                            data-test="outside-range"
                        >
                            <TriangleAlert
                                class="mt-0.5 size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span
                                >Warning: {{ outside }} Saving it will raise an
                                alert.</span
                            >
                        </p>
                        <p v-else class="text-[12.5px] text-white/85">
                            Allowed {{ reading.fridge.min }} to
                            {{ reading.fridge.max }} °C
                        </p>
                    </div>
                    <div
                        class="flex flex-col items-center gap-1 rounded-[18px] bg-muted/50 px-3 py-3 focus-within:ring-2 focus-within:ring-ring"
                    >
                        <Label for="reading-temp"
                            ><span class="text-[12.5px] text-muted-foreground"
                                >Temperature now (°C) *</span
                            ></Label
                        >
                        <input
                            id="reading-temp"
                            v-model="reading.temp"
                            inputmode="decimal"
                            placeholder="0.0"
                            class="w-full min-w-0 border-0 bg-transparent p-0 text-center text-[34px] leading-tight font-semibold tabular-nums shadow-none outline-none focus-visible:ring-0 dark:bg-transparent"
                            :aria-invalid="!!errors.temp"
                        />
                        <InputError :message="errors.temp" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div
                            class="flex flex-col items-center gap-1 rounded-[18px] bg-muted/50 px-3 py-3 focus-within:ring-2 focus-within:ring-ring"
                        >
                            <Label for="reading-low"
                                ><span
                                    class="text-center text-[12.5px] text-muted-foreground"
                                    >Lowest since the last reading (°C)</span
                                ></Label
                            >
                            <input
                                id="reading-low"
                                v-model="reading.low"
                                inputmode="decimal"
                                placeholder="—"
                                class="w-full min-w-0 border-0 bg-transparent p-0 text-center text-2xl font-semibold tabular-nums shadow-none outline-none focus-visible:ring-0 dark:bg-transparent"
                                :aria-invalid="!!errors.low"
                            />
                            <InputError :message="errors.low" />
                        </div>
                        <div
                            class="flex flex-col items-center gap-1 rounded-[18px] bg-muted/50 px-3 py-3 focus-within:ring-2 focus-within:ring-ring"
                        >
                            <Label for="reading-high"
                                ><span
                                    class="text-center text-[12.5px] text-muted-foreground"
                                    >Highest since the last reading (°C)</span
                                ></Label
                            >
                            <input
                                id="reading-high"
                                v-model="reading.high"
                                inputmode="decimal"
                                placeholder="—"
                                class="w-full min-w-0 border-0 bg-transparent p-0 text-center text-2xl font-semibold tabular-nums shadow-none outline-none focus-visible:ring-0 dark:bg-transparent"
                                :aria-invalid="!!errors.high"
                            />
                            <InputError :message="errors.high" />
                        </div>
                    </div>
                    <section :class="panelGroup">
                        <div class="grid gap-1.5">
                            <p id="reading-reason-label" :class="panelLabel">
                                Reason, if there is one
                            </p>
                            <PanelPills
                                v-model="reading.reason"
                                :options="[
                                    { value: '', label: 'None' },
                                    ...fridge.reasons,
                                ]"
                                labelledby="reading-reason-label"
                            />
                            <InputError :message="errors.reason" />
                        </div>
                    </section>
                </form>
                <div :class="panelFoot">
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="reading.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="reading-form"
                        class="min-h-11 flex-[2]"
                        :disabled="reading.processing"
                        >Save reading</Button
                    >
                </div>
            </SheetContent>
        </Sheet>

        <!-- Record the action taken -->
        <Sheet
            :open="review.open"
            @update:open="(v: boolean) => (review.open = v)"
        >
            <SheetContent :class="panelContent" data-test="review-sheet">
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>Record the action taken</SheetTitle>
                    <SheetDescription>
                        What was done about this reading. The reading itself is
                        never changed. Keep any note short and do not name a
                        person's fault.
                    </SheetDescription>
                </SheetHeader>
                <form
                    id="review-form"
                    :class="panelForm"
                    @submit.prevent="sendReview"
                >
                    <ErrorState
                        v-if="errors.compliance"
                        :message="errors.compliance"
                    />
                    <div
                        v-if="review.reading"
                        :class="panelBand"
                        aria-live="polite"
                        data-test="review-preview"
                    >
                        <p class="text-base font-semibold tabular-nums">
                            {{ readingTitle(review.reading) }}
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            {{ readingLine(review.reading) }}
                        </p>
                        <p v-if="actionLabel" class="mt-1 flex">
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                                >{{ actionLabel }}</span
                            >
                        </p>
                    </div>
                    <section :class="panelGroup">
                        <div class="grid gap-1.5">
                            <p id="review-action-label" :class="panelLabel">
                                What was done *
                            </p>
                            <PanelPills
                                v-model="review.action"
                                :options="fridge.actions"
                                labelledby="review-action-label"
                            />
                            <InputError :message="errors.action" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="review-note"
                                >Note{{
                                    review.action === 'other'
                                        ? ' *'
                                        : ' (optional)'
                                }}</Label
                            >
                            <Input
                                id="review-note"
                                v-model="review.note"
                                maxlength="200"
                                class="max-lg:h-11"
                                :aria-invalid="!!errors.note"
                            />
                            <InputError :message="errors.note" />
                        </div>
                    </section>
                </form>
                <div :class="panelFoot">
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="review.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="review-form"
                        class="min-h-11 flex-[2]"
                        :disabled="review.processing"
                        >Save action</Button
                    >
                </div>
            </SheetContent>
        </Sheet>

        <!-- Entered in error -->
        <Sheet
            :open="mistake.open"
            @update:open="(v: boolean) => (mistake.open = v)"
        >
            <SheetContent
                :class="panelContent"
                data-test="reading-mistake-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>Mark entered in error</SheetTitle>
                    <SheetDescription
                        >The reading stays in the record. It no longer counts
                        for the day or raises an alert.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="reading-mistake-form"
                    :class="panelForm"
                    @submit.prevent="sendMistake"
                >
                    <ErrorState
                        v-if="errors.compliance"
                        :message="errors.compliance"
                    />
                    <div
                        v-if="mistake.reading"
                        :class="panelBand"
                        data-test="reading-mistake-preview"
                    >
                        <p class="text-base font-semibold tabular-nums">
                            {{ readingTitle(mistake.reading) }}
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            {{ readingLine(mistake.reading) }}
                        </p>
                    </div>
                    <section :class="panelGroup">
                        <div class="grid gap-1.5">
                            <p
                                id="reading-mistake-reason-label"
                                :class="panelLabel"
                            >
                                Reason *
                            </p>
                            <PanelPills
                                v-model="mistake.reason"
                                :options="fridge.correctionReasons"
                                labelledby="reading-mistake-reason-label"
                            />
                            <InputError :message="errors.reason" />
                        </div>
                    </section>
                </form>
                <div :class="panelFoot">
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="mistake.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="reading-mistake-form"
                        class="min-h-11 flex-[2]"
                        :disabled="mistake.processing || !mistake.reason"
                        >Mark entered in error</Button
                    >
                </div>
            </SheetContent>
        </Sheet>
    </section>
</template>
