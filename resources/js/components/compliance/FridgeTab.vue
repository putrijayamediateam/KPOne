<script setup lang="ts">
// HR-11b vaccine fridge log. A record of what a person typed, not a certification. In range, Out of range and Missed are
// worked out by the server when the page opens. Alerts use the danger tone with an icon and words, never colour alone.
import { router, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, TriangleAlert } from '@lucide/vue';
import { computed, onMounted, reactive, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { dateLabel } from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import type {
    DayView,
    FridgeCard,
    FridgeTabData,
    ReadingView,
} from './fridgeTypes';
import { panelContent, panelGroup, panelLabel } from './panel';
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
    router.get('/fridge-log', { month }, { preserveScroll: true });

// ---- One line a day; View shows that day's readings (29 Dec 2026) ----
const pickedFridge = ref(props.fridge.fridges[0]?.id ?? '');
const f = computed(
    () =>
        props.fridge.fridges.find((x) => x.id === pickedFridge.value) ??
        props.fridge.fridges[0] ??
        null,
);
// A reading marked as a mistake is never the current temperature.
const latest = computed(() => f.value?.recent.find((r) => !r.errorReason));
const only = ref('all'),
    all = ref(false);
const matches = computed(() =>
    (f.value?.days ?? []).filter(
        (d) =>
            only.value === 'all' ||
            (only.value === 'out' ? d.outOfRange : d.missed),
    ),
);
const list = computed(() =>
    all.value ? matches.value : matches.value.slice(0, 10),
);
const dayFilters = computed(() => [
    { value: 'all', label: 'All', count: f.value?.days.length ?? 0 },
    {
        value: 'out',
        label: 'Out of range',
        count: f.value?.days.filter((d) => d.outOfRange).length ?? 0,
    },
    {
        value: 'missed',
        label: 'Missed',
        count: f.value?.days.filter((d) => d.missed).length ?? 0,
    },
]);
const dayStatus = (
    d: DayView,
): { label: string; tone: 'danger' | 'warning' | 'success' | 'neutral' } =>
    d.outOfRange
        ? { label: 'Out of range', tone: 'danger' }
        : d.missed
          ? { label: 'Missed', tone: 'warning' }
          : d.count
            ? { label: 'In range', tone: 'success' }
            : { label: 'Pending', tone: 'neutral' };
const showDay = ref(false),
    day = ref<DayView | null>(null);
const dayOf = (takenAt: string) =>
    new Intl.DateTimeFormat('en-CA', { timeZone: f.value?.timezone }).format(
        new Date(takenAt),
    );
// A day whose only reading was marked as a mistake counts none, but still opens.
const recorded = computed(
    () => new Set(f.value?.recent.map((r) => dayOf(r.takenAt))),
);
const openDay = (d: DayView) => {
    if (recorded.value.has(d.date)) {
        day.value = d;
        showDay.value = true;
    }
};
const readings = computed(() =>
    day.value
        ? (f.value?.recent ?? []).filter(
              (r) => dayOf(r.takenAt) === day.value!.date,
          )
        : [],
);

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
// My day's Record button names the fridge, so its form opens at once.
onMounted(() => {
    const id = new URLSearchParams(page.url.split('?')[1]).get('record');
    const due = props.fridge.fridges.find((x) => x.id === id);

    if (due?.canRecord) {
        pickedFridge.value = due.id;
        openReading(due);
    }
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
        <Teleport defer to="#settings-actions"
            ><Button
                v-if="f?.canRecord"
                data-test="add-reading"
                @click="openReading(f)"
                >Add reading</Button
            ></Teleport
        >
        <ErrorState
            v-if="
                errors.compliance &&
                !reading.open &&
                !review.open &&
                !mistake.open
            "
            :message="errors.compliance"
        />
        <EmptyState
            v-if="!fridge.setUp || !f"
            title="No fridges yet."
            :description="
                setUpHint
                    ? 'Add the fridges in Settings, Compliance.'
                    : 'Ask the Director to add the fridges for your branch.'
            "
        />
        <template v-else>
            <OperationalTabs
                v-if="fridge.fridges.length > 1"
                v-model="pickedFridge"
                :tabs="
                    fridge.fridges.map((x) => ({
                        value: x.id,
                        label: fridge.fridges.every((y) => y.name === x.name)
                            ? x.branchName
                            : `${x.name}, ${x.branchName}`,
                        count: x.alerts.length || undefined,
                    }))
                "
                label="Fridge"
                variant="pill"
                class="max-w-full self-start"
            />
            <div
                class="flex flex-wrap items-center justify-between gap-4 rounded-[20px] bg-[linear-gradient(150deg,#0a5fd6,#1a6fe6)] px-6 py-5 text-white"
                data-test="fridge-card"
            >
                <div>
                    <p class="text-[13px]">{{ f.name }}, {{ f.branchName }}</p>
                    <p
                        class="text-[29px] leading-tight font-bold tracking-tight tabular-nums"
                    >
                        {{ latest ? `${latest.temp} °C` : 'No reading' }}
                    </p>
                    <p v-if="latest" class="mt-0.5 text-[13px]">
                        Latest reading:
                        {{ when(latest.takenAt, f.timezone) }}
                    </p>
                </div>
                <dl class="flex gap-8 text-[13px]">
                    <div>
                        <dt>Allowed range</dt>
                        <dd class="text-[17px] font-semibold tabular-nums">
                            {{ f.min }} – {{ f.max }} °C
                        </dd>
                    </div>
                    <div>
                        <dt>Readings today</dt>
                        <dd class="text-[17px] font-semibold tabular-nums">
                            {{ f.todayCount }} of {{ f.readingsPerDay }}
                        </dd>
                    </div>
                </dl>
            </div>
            <div
                v-for="a in f.alerts"
                :key="a.id"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-destructive/10 px-4 py-3 text-[14px]"
                role="status"
                data-test="fridge-alert"
            >
                <span class="flex items-center gap-2"
                    ><TriangleAlert
                        class="size-4 flex-none text-destructive"
                        aria-hidden="true"
                    /><b class="text-destructive">Out of range</b>
                    {{ a.temp }} °C, {{ when(a.takenAt, f.timezone) }}</span
                ><Button
                    v-if="f.canReview"
                    variant="outline"
                    size="sm"
                    class="rounded-full"
                    @click="openReview(a)"
                    >Record action</Button
                >
            </div>
            <div
                class="flex flex-wrap items-center justify-between gap-3"
                data-test="fridge-month"
            >
                <OperationalTabs
                    v-model="only"
                    :tabs="dayFilters"
                    label="Status"
                    variant="pill"
                    class="max-w-full self-start"
                />
                <div class="flex items-center gap-1">
                    <Button
                        variant="ghost"
                        size="icon"
                        class="rounded-full"
                        aria-label="Previous month"
                        @click="goMonth(fridge.previousMonth)"
                        ><ChevronLeft class="size-4"
                    /></Button>
                    <p
                        class="min-w-32 text-center text-[14px] font-semibold"
                        aria-live="polite"
                    >
                        {{ fridge.monthLabel }}
                    </p>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="rounded-full"
                        aria-label="Next month"
                        :disabled="!fridge.nextMonth"
                        @click="fridge.nextMonth && goMonth(fridge.nextMonth)"
                        ><ChevronRight class="size-4"
                    /></Button>
                </div>
            </div>
            <section
                class="rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
            >
                <p
                    v-if="!list.length"
                    class="py-8 text-center text-[14px] text-muted-foreground"
                >
                    No records found.
                </p>
                <table v-else class="w-full text-left text-[14px]">
                    <thead>
                        <tr
                            class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                        >
                            <th>Date</th>
                            <th class="max-sm:hidden">Readings</th>
                            <th class="max-sm:hidden">Lowest – highest</th>
                            <th>Status</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="d in list"
                            :key="d.date"
                            class="cursor-pointer border-b last:border-b-0 hover:bg-muted/60 [&_td]:px-2 [&_td]:py-3"
                            @click="openDay(d)"
                        >
                            <td class="font-semibold whitespace-nowrap">
                                {{ dateLabel(d.date)
                                }}<span
                                    v-if="d.lowest !== null"
                                    class="block text-[13px] font-normal text-muted-foreground tabular-nums sm:hidden"
                                    >{{ d.lowest }} – {{ d.highest }} °C</span
                                >
                            </td>
                            <td class="tabular-nums max-sm:hidden">
                                {{ d.count }} of {{ f.readingsPerDay }}
                            </td>
                            <td class="tabular-nums max-sm:hidden">
                                {{
                                    d.lowest !== null
                                        ? `${d.lowest} – ${d.highest} °C`
                                        : '—'
                                }}
                            </td>
                            <td>
                                <StatusBadge
                                    status="day"
                                    v-bind="dayStatus(d)"
                                />
                            </td>
                            <td class="text-right">
                                <Button
                                    v-if="recorded.has(d.date)"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full"
                                    @click.stop="openDay(d)"
                                    >View<span class="sr-only">
                                        {{ dateLabel(d.date) }}</span
                                    ></Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <button
                    v-if="matches.length > 10"
                    type="button"
                    class="mt-2 min-h-9 px-2 text-[13px] font-semibold text-link hover:underline"
                    @click="all = !all"
                >
                    {{ all ? 'Show less' : `Show all ${matches.length} days` }}
                </button>
            </section>
        </template>

        <HrFormDialog
            v-if="day && f"
            v-model:open="showDay"
            title="Fridge readings"
            :hero="{
                label: `${f.name}, ${f.branchName}`,
                value: dateLabel(day.date),
                detail: dayStatus(day).label,
                destructive: day.outOfRange,
            }"
            width="sm:max-w-[520px]"
        >
            <div>
                <div
                    v-for="r in readings"
                    :key="r.id"
                    class="border-b py-2.5 text-[14px] last:border-b-0"
                >
                    <div class="flex items-center justify-between gap-3">
                        <p>
                            <b class="text-[17px] tabular-nums"
                                >{{ r.temp }} °C</b
                            >
                            <span
                                class="ml-2 text-muted-foreground tabular-nums"
                                >{{ clock(r.takenAt, f.timezone) }}</span
                            >
                        </p>
                        <StatusBadge
                            status="reading"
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
                    </div>
                    <p class="text-[13px] text-muted-foreground">
                        {{
                            [
                                r.low !== null && `Lowest ${r.low}`,
                                r.high !== null && `Highest ${r.high}`,
                                r.enteredBy,
                            ]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                    </p>
                    <p v-if="r.reason || r.errorReason" class="text-[13px]">
                        Reason: {{ r.errorReason ?? r.reason }}
                    </p>
                    <p v-if="r.review" class="text-[13px]">
                        Action taken: {{ r.review.action
                        }}<template v-if="r.review.note">
                            ({{ r.review.note }})</template
                        >, {{ r.review.by }}
                    </p>
                    <div class="flex gap-4">
                        <button
                            v-if="
                                r.outOfRange &&
                                !r.review &&
                                !r.errorReason &&
                                f.canReview
                            "
                            type="button"
                            class="text-[13px] font-semibold text-link hover:underline"
                            @click="
                                showDay = false;
                                openReview(r);
                            "
                        >
                            Record action</button
                        ><button
                            v-if="f.canManage && !r.errorReason"
                            type="button"
                            class="text-[13px] font-semibold text-destructive hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                            @click="
                                showDay = false;
                                openMistake(r);
                            "
                        >
                            Mark as entered in error
                        </button>
                    </div>
                </div>
            </div>
            <template #foot
                ><Button variant="outline" @click="showDay = false"
                    >Close</Button
                ></template
            >
        </HrFormDialog>

        <!-- Add a reading -->
        <Dialog
            :open="reading.open"
            @update:open="(v: boolean) => (reading.open = v)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                :class="panelContent"
                data-test="reading-sheet"
            >
                <DialogTitle
                    >Add a reading{{
                        reading.fridge ? ` for ${reading.fridge.name}` : ''
                    }}</DialogTitle
                >
                <ConfirmHero
                    :label="reading.fridge?.name ?? 'Fridge'"
                    :value="
                        reading.temp.trim()
                            ? `${reading.temp.trim()} °C`
                            : 'Not typed yet'
                    "
                    :detail="
                        outside
                            ? `Warning: ${outside} Saving it will raise an alert.`
                            : `Allowed ${reading.fridge?.min} to ${reading.fridge?.max} °C`
                    "
                    :destructive="!!outside"
                />
                <p
                    v-if="outside"
                    class="sr-only"
                    role="status"
                    data-test="outside-range"
                >
                    Warning: {{ outside }} Saving it will raise an alert.
                </p>
                <div class="form-panel">
                    <DialogDescription
                        >The time is saved automatically. Type the numbers from
                        the fridge display.</DialogDescription
                    >
                    <form
                        id="reading-form"
                        class="grid gap-4"
                        @submit.prevent="sendReading"
                    >
                        <ErrorState
                            v-if="errors.compliance"
                            :message="errors.compliance"
                        />
                        <InputError :message="errors.fridge_id" />

                        <div class="grid content-start gap-1.5">
                            <Label for="reading-temp"
                                >Temperature now (°C) *</Label
                            >
                            <Input
                                id="reading-temp"
                                v-model="reading.temp"
                                inputmode="decimal"
                                placeholder="0.0"
                                class="tabular-nums"
                                :aria-invalid="!!errors.temp"
                            />
                            <InputError :message="errors.temp" />
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="grid content-start gap-1.5">
                                <Label for="reading-low"
                                    >Lowest since the last reading (°C)</Label
                                >
                                <Input
                                    id="reading-low"
                                    v-model="reading.low"
                                    inputmode="decimal"
                                    placeholder="—"
                                    class="tabular-nums"
                                    :aria-invalid="!!errors.low"
                                />
                                <InputError :message="errors.low" />
                            </div>
                            <div class="grid content-start gap-1.5">
                                <Label for="reading-high"
                                    >Highest since the last reading (°C)</Label
                                >
                                <Input
                                    id="reading-high"
                                    v-model="reading.high"
                                    inputmode="decimal"
                                    placeholder="—"
                                    class="tabular-nums"
                                    :aria-invalid="!!errors.high"
                                />
                                <InputError :message="errors.high" />
                            </div>
                        </div>
                        <section :class="panelGroup">
                            <div class="grid gap-1.5">
                                <p
                                    id="reading-reason-label"
                                    :class="panelLabel"
                                >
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
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="reading.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="reading-form"
                        :disabled="reading.processing"
                        >Save reading</Button
                    >
                </div></DialogContent
            >
        </Dialog>

        <!-- Record the action taken -->
        <Dialog
            :open="review.open"
            @update:open="(v: boolean) => (review.open = v)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                :class="panelContent"
                data-test="review-sheet"
            >
                <DialogTitle>Record the action taken</DialogTitle>
                <ConfirmHero
                    label="Reading outside the range"
                    :value="review.reading ? readingTitle(review.reading) : ''"
                    :detail="
                        [
                            review.reading ? readingLine(review.reading) : '',
                            actionLabel,
                        ]
                            .filter(Boolean)
                            .join(' · ')
                    "
                />
                <div class="form-panel">
                    <DialogDescription
                        >What was done about this reading. The reading itself is
                        never changed. Keep any note short and do not name a
                        person's fault.</DialogDescription
                    >
                    <form
                        id="review-form"
                        class="grid gap-4"
                        @submit.prevent="sendReview"
                    >
                        <ErrorState
                            v-if="errors.compliance"
                            :message="errors.compliance"
                        />

                        <section :class="panelGroup">
                            <div class="grid gap-1.5">
                                <p id="review-action-label" :class="panelLabel">
                                    Action taken *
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
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="review.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="review-form"
                        :disabled="review.processing"
                        >Save action</Button
                    >
                </div></DialogContent
            >
        </Dialog>

        <!-- Entered in error -->
        <HrFormDialog
            v-model:open="mistake.open"
            title="Mark as entered in error"
            :hero="{
                label: 'Reading',
                value: mistake.reading ? readingTitle(mistake.reading) : '',
                detail: mistake.reading ? readingLine(mistake.reading) : '',
            }"
            width="sm:max-w-[480px]"
        >
            <form
                id="reading-mistake-form"
                class="grid gap-3"
                @submit.prevent="sendMistake"
            >
                <ErrorState
                    v-if="errors.compliance"
                    :message="errors.compliance"
                />
                <div class="grid gap-1.5">
                    <p id="reading-mistake-reason-label" :class="panelLabel">
                        Reason *
                    </p>
                    <PanelPills
                        v-model="mistake.reason"
                        :options="fridge.correctionReasons"
                        labelledby="reading-mistake-reason-label"
                    /><InputError :message="errors.reason" />
                </div>
            </form>
            <template #foot
                ><Button variant="outline" @click="mistake.open = false"
                    >Cancel</Button
                ><Button
                    type="submit"
                    form="reading-mistake-form"
                    variant="destructive"
                    :disabled="mistake.processing || !mistake.reason"
                    >Confirm</Button
                ></template
            >
        </HrFormDialog>
    </section>
</template>
