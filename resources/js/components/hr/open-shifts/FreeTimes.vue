<script setup lang="ts">
// HR-22f "Free times" tab on /hr/open-shifts. A linked locum offers times they are free; a roster planner uses one as a
// draft roster shift inside the offered time, or declines it. Nothing here reaches the roster until the week is approved.
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useFreeTimes } from '@/composables/hr/useFreeTimes';
import type { FreeTimesProps, Option } from '@/composables/hr/useFreeTimes';
import {
    HR_CARD,
    HR_H2,
    HR_TABLE,
    dots,
    hrDate,
    timeSpan,
    toneChip,
} from '@/lib/hr-ui';

const props = defineProps<{
    freeTimes: FreeTimesProps;
    sessions: Option[];
    today: string;
}>();

const {
    errors,
    busy,
    tone,
    offer,
    atCap,
    startOffer,
    offerMissing,
    sendOffer,
    withdrawing,
    withdraw,
    using,
    startUse,
    useRooms,
    outsideWindow,
    sendUse,
    mineWaiting,
    mineAnswered,
    declining,
    decline,
} = useFreeTimes(props);

const breakPresets = [0, 30, 45, 60];
const breakWord = (b: number) =>
    b === 0 ? 'None' : b === 60 ? '1 h' : `${b} min`;
// Offer a free time panel (owner picked B, 9 Dec): the next 7 days as pills.
const dayOf = (iso: string) => new Date(`${iso}T00:00:00`);
const offerDays = computed(() =>
    Array.from(
        { length: Math.min(7, props.freeTimes.maxDaysAhead + 1) },
        (_, i) => {
            const d = dayOf(props.today);
            d.setDate(d.getDate() + i);
            const value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

            return {
                value,
                weekday: d.toLocaleDateString('en-GB', { weekday: 'short' }),
                day: d.getDate(),
                label: d.toLocaleDateString('en-GB', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                }),
            };
        },
    ),
);
const usePill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
</script>
<template>
    <div class="flex flex-col gap-4" data-test="free-times">
        <ErrorState
            v-if="
                errors.availability &&
                !offer.open &&
                !using.item &&
                !declining.item &&
                !withdrawing.item
            "
            :message="errors.availability"
        />

        <!-- A locum: offer a free time, and their own offers -->
        <template v-if="freeTimes.canPropose">
            <section
                :class="HR_CARD"
                class="flex flex-col gap-2 p-[18px]"
                aria-labelledby="free-times-mine-heading"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="free-times-mine-heading" :class="HR_H2">
                            My free times
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            Tell HR when you are free to work. HR may use part
                            of the time; you see it on My roster once the week
                            is approved.
                        </p>
                    </div>
                    <Button
                        class="max-lg:min-h-11"
                        :disabled="
                            !freeTimes.linked ||
                            atCap ||
                            freeTimes.branchOptions.length === 0
                        "
                        data-test="free-time-new"
                        @click="startOffer"
                        >Offer a free time</Button
                    >
                </div>
                <p
                    v-if="atCap"
                    class="text-sm text-muted-foreground"
                    data-test="free-time-cap"
                >
                    You have {{ freeTimes.maxWaiting }} free times waiting.
                    Withdraw one to offer another.
                </p>
                <p
                    v-else-if="
                        freeTimes.linked && freeTimes.branchOptions.length === 0
                    "
                    class="text-sm text-muted-foreground"
                >
                    You are not assigned to a branch yet. Ask HR.
                </p>
                <EmptyState
                    v-if="freeTimes.mine.length === 0"
                    title="You have not offered a free time."
                    description="Use Offer a free time when you can take a shift."
                />
                <OperationalTable
                    v-if="mineWaiting.length > 0"
                    label="My free times"
                    :columns="4"
                    fit
                    min-width="600px"
                    :class="HR_TABLE"
                    data-test="free-time-mine"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Free time</th>
                            <th scope="col">Branch</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr v-for="f in mineWaiting" :key="f.id">
                            <th scope="row" class="font-semibold">
                                <span class="block">{{ f.when }}</span>
                                <span
                                    v-if="f.note"
                                    class="block text-xs font-normal break-words text-muted-foreground"
                                    >Note: {{ f.note }}</span
                                >
                            </th>
                            <td>{{ f.branch }}</td>
                            <td>
                                <span :class="toneChip(tone(f.status))">{{
                                    f.status === 'used' ? 'Used' : f.statusLabel
                                }}</span>
                                <span
                                    v-if="f.status === 'used'"
                                    class="block text-xs text-muted-foreground"
                                    >{{ f.statusLabel }}</span
                                >
                            </td>
                            <td class="text-right">
                                <Button
                                    v-if="f.status === 'waiting'"
                                    size="sm"
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :aria-label="`Withdraw your free time on ${f.when}`"
                                    data-test="free-time-withdraw"
                                    @click="withdrawing.item = f"
                                    >Withdraw</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>
            <section
                v-if="mineAnswered.length > 0"
                :class="HR_CARD"
                class="flex flex-col gap-2 p-[18px]"
                aria-labelledby="free-times-mine-answered"
            >
                <h2 id="free-times-mine-answered" :class="HR_H2">Answered</h2>
                <OperationalTable
                    v-if="mineAnswered.length > 0"
                    label="Answered"
                    :columns="4"
                    fit
                    min-width="600px"
                    :class="HR_TABLE"
                    data-test="free-time-mine-answered"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Free time</th>
                            <th scope="col">Branch</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr v-for="f in mineAnswered" :key="f.id">
                            <th scope="row" class="font-semibold">
                                <span class="block">{{ f.when }}</span>
                                <span
                                    v-if="f.note"
                                    class="block text-xs font-normal break-words text-muted-foreground"
                                    >Note: {{ f.note }}</span
                                >
                            </th>
                            <td>{{ f.branch }}</td>
                            <td>
                                <span :class="toneChip(tone(f.status))">{{
                                    f.status === 'used' ? 'Used' : f.statusLabel
                                }}</span>
                                <span
                                    v-if="f.status === 'used'"
                                    class="block text-xs text-muted-foreground"
                                    >{{ f.statusLabel }}</span
                                >
                            </td>
                            <td class="text-right"></td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>
        </template>

        <!-- HR: free times waiting for a decision, then the latest answered -->
        <template v-if="freeTimes.canDecide">
            <section
                :class="HR_CARD"
                class="flex flex-col gap-2 p-[18px]"
                aria-labelledby="free-times-waiting-heading"
            >
                <div class="min-w-0">
                    <h2 id="free-times-waiting-heading" :class="HR_H2">
                        Waiting for a decision
                    </h2>
                    <p class="text-[12.5px] text-muted-foreground">
                        Use a free time to add a draft shift inside it, or
                        decline it. Approve the roster week as usual.
                    </p>
                </div>
                <EmptyState
                    v-if="freeTimes.waiting.length === 0"
                    title="No free times are waiting."
                    description="When a locum offers one, it shows here."
                />
                <OperationalTable
                    v-else
                    label="Free times waiting for a decision"
                    :columns="4"
                    fit
                    min-width="640px"
                    :class="HR_TABLE"
                    data-test="free-time-waiting"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Locum</th>
                            <th scope="col">Free time</th>
                            <th scope="col">Branch</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr v-for="f in freeTimes.waiting" :key="f.id">
                            <th scope="row" class="font-semibold">
                                {{ f.locum }}
                            </th>
                            <td>
                                <span class="block">{{ f.when }}</span>
                                <span
                                    v-if="f.note"
                                    class="block text-xs break-words text-muted-foreground"
                                    >Note: {{ f.note }}</span
                                >
                            </td>
                            <td>{{ f.branch }}</td>
                            <td>
                                <div class="flex justify-end gap-2">
                                    <Button
                                        size="sm"
                                        class="max-lg:min-h-11"
                                        :aria-label="`Use ${f.locum}'s free time on ${f.when}`"
                                        data-test="free-time-use"
                                        @click="startUse(f)"
                                        >Use this time</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        class="max-lg:min-h-11"
                                        :aria-label="`Decline ${f.locum}'s free time on ${f.when}`"
                                        data-test="free-time-decline"
                                        @click="
                                            declining.item = f;
                                            declining.reason = '';
                                        "
                                        >Decline</Button
                                    >
                                </div>
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>
            <section
                v-if="freeTimes.answered.length > 0"
                :class="HR_CARD"
                class="flex flex-col gap-2 p-[18px]"
                aria-labelledby="free-times-answered-heading"
            >
                <h2 id="free-times-answered-heading" :class="HR_H2">
                    Answered
                </h2>
                <OperationalTable
                    label="Answered free times"
                    :columns="3"
                    fit
                    min-width="600px"
                    :class="HR_TABLE"
                    data-test="free-time-answered"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Locum</th>
                            <th scope="col">Free time</th>
                            <th scope="col">Status</th>
                        </tr>
                    </template>
                    <template #body>
                        <tr v-for="f in freeTimes.answered" :key="f.id">
                            <th scope="row" class="font-semibold">
                                {{ f.locum }}
                            </th>
                            <td>{{ f.when }} · {{ f.branch }}</td>
                            <td>
                                <span :class="toneChip(tone(f.status))">{{
                                    f.statusLabel
                                }}</span>
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>
        </template>

        <!-- Withdraw -->
        <OperationalConfirmDialog
            :open="withdrawing.item !== null"
            title="Withdraw this free time?"
            description="HR will no longer see this free time."
            :hero="{
                label: 'Your free time',
                value: withdrawing.item?.when,
                detail: withdrawing.item?.branch,
            }"
            destructive
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
            :processing="busy.id === withdrawing.item?.id"
            :error="errors.availability"
            @update:open="(v: boolean) => !v && (withdrawing.item = null)"
            @confirm="withdraw"
        />

        <!-- Decline with a reason -->
        <OperationalConfirmDialog
            :open="declining.item !== null"
            title="Decline this free time?"
            description="The locum sees that it was not used, with the reason."
            :hero="{
                label: 'Free time',
                value: declining.item?.when,
                detail: declining.item?.locum,
            }"
            destructive
            confirm-label="Decline"
            processing-label="Declining…"
            :processing="busy.id === declining.item?.id"
            :error="errors.reason ?? errors.availability"
            @update:open="(v: boolean) => !v && (declining.item = null)"
            @confirm="decline"
        >
            <div class="flex flex-col gap-2">
                <Label id="free-time-decline-label">Reason</Label>
                <OperationalSelect
                    :model-value="declining.reason"
                    :options="freeTimes.declineReasons"
                    label="Reason"
                    labelledby="free-time-decline-label"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (declining.reason = String(v))"
                />
            </div>
        </OperationalConfirmDialog>

        <HrFormDialog
            v-model:open="offer.open"
            title="Offer a free time"
            :description="`From today up to ${freeTimes.maxDaysAhead} days ahead. HR may use all or part of it.`"
            :hero="{
                label: dots(
                    'You are free',
                    freeTimes.branchOptions.find(
                        (b) => String(b.value) === offer.branch,
                    )?.label,
                ),
                value: offer.date ? hrDate(offer.date) : 'Choose a day',
                detail: timeSpan(offer.start_time, offer.end_time),
            }"
            data-test="free-time-sheet"
        >
            <form
                id="free-time-form"
                class="flex flex-col gap-3.5"
                @submit.prevent="sendOffer"
            >
                <ErrorState
                    v-if="errors.availability"
                    :message="errors.availability"
                />
                <div class="flex flex-col gap-3">
                    <div class="flex flex-col gap-1.5">
                        <Label id="free-time-branch-label">Branch</Label>
                        <div
                            v-if="freeTimes.branchOptions.length <= 5"
                            class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:flex sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="free-time-branch-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="b in freeTimes.branchOptions"
                                :key="b.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="
                                    usePill(offer.branch === String(b.value))
                                "
                                :aria-pressed="offer.branch === String(b.value)"
                                @click="offer.branch = String(b.value)"
                                >{{ b.label }}</Button
                            >
                        </div>
                        <OperationalSelect
                            v-else
                            :model-value="offer.branch"
                            :options="freeTimes.branchOptions"
                            label="Branch"
                            labelledby="free-time-branch-label"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="
                                (v) => (offer.branch = String(v))
                            "
                        />
                        <InputError :message="errors.branch_id" />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label id="free-time-day-label">Date</Label>
                        <div
                            class="grid grid-cols-7 gap-1"
                            role="group"
                            aria-labelledby="free-time-day-label"
                            data-test="free-time-days"
                        >
                            <button
                                v-for="d in offerDays"
                                :key="d.value"
                                type="button"
                                class="flex min-h-12 flex-col items-center justify-center rounded-[12px] text-xs transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="
                                    offer.date === d.value
                                        ? 'bg-primary/15 text-primary'
                                        : 'bg-muted text-muted-foreground hover:bg-muted/70'
                                "
                                :aria-pressed="offer.date === d.value"
                                :aria-label="d.label"
                                @click="offer.date = d.value"
                            >
                                {{ d.weekday }}
                                <span
                                    class="text-sm font-semibold"
                                    :class="
                                        offer.date === d.value
                                            ? ''
                                            : 'text-foreground'
                                    "
                                    >{{ d.day }}</span
                                >
                            </button>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Label
                                for="free-time-date"
                                class="text-xs font-normal text-muted-foreground"
                                >Another day</Label
                            >
                            <DateField
                                id="free-time-date"
                                v-model="offer.date"
                                :min="today"
                                class="max-w-48"
                                :aria-invalid="errors.date ? 'true' : undefined"
                            />
                        </div>
                        <InputError :message="errors.date" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="flex flex-col gap-1.5">
                            <Label for="free-time-start">From</Label>
                            <Input
                                id="free-time-start"
                                v-model="offer.start_time"
                                type="time"
                                class="max-lg:min-h-11"
                                :aria-invalid="
                                    errors.start_time ? 'true' : undefined
                                "
                            />
                            <InputError :message="errors.start_time" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="free-time-end">Until</Label>
                            <Input
                                id="free-time-end"
                                v-model="offer.end_time"
                                type="time"
                                class="max-lg:min-h-11"
                                aria-describedby="free-time-end-help"
                                :aria-invalid="
                                    errors.end_time ? 'true' : undefined
                                "
                            />
                            <InputError :message="errors.end_time" />
                        </div>
                    </div>
                    <p
                        id="free-time-end-help"
                        class="text-xs text-muted-foreground"
                    >
                        If the end is earlier than the start, it ends the next
                        day.
                    </p>
                </div>

                <div class="flex flex-col gap-3">
                    <Label for="free-time-note">Note for HR (optional)</Label>
                    <Textarea
                        id="free-time-note"
                        v-model="offer.note"
                        maxlength="200"
                        rows="2"
                        aria-describedby="free-time-note-help"
                        :aria-invalid="errors.note ? 'true' : undefined"
                    />
                    <p
                        id="free-time-note-help"
                        class="flex justify-between gap-2 text-xs text-muted-foreground"
                    >
                        <span
                            >Only you and HR see it. Do not write patient
                            details.</span
                        >
                        <span
                            class="tabular-nums"
                            data-test="free-time-note-count"
                            >{{ offer.note.length }} / 200</span
                        >
                    </p>
                    <InputError :message="errors.note" />
                </div>
                <p v-if="offerMissing" class="text-sm text-muted-foreground">
                    {{ offerMissing }}
                </p>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="offer.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="free-time-form"
                    :disabled="offer.processing || offerMissing !== null"
                    data-test="free-time-save"
                    >{{ offer.processing ? 'Sending…' : 'Send to HR' }}</Button
                >
            </template>
        </HrFormDialog>

        <!-- HR uses a free time. The shift must sit inside that time and joins the branch's next draft roster week. -->
        <HrFormDialog
            :open="using.item !== null"
            title="Use this free time"
            description="The shift must sit inside that time and joins the next draft roster week."
            :hero="{
                label: 'Free time',
                value: using.item?.locum,
                detail: dots(using.item?.when, using.item?.branch),
            }"
            data-test="free-time-use-sheet"
            @update:open="(v: boolean) => !v && (using.item = null)"
        >
            <form
                id="free-time-use-form"
                class="flex flex-col gap-3.5"
                @submit.prevent="sendUse"
            >
                <ErrorState
                    v-if="errors.availability"
                    :message="errors.availability"
                />
                <p
                    v-if="using.item?.note"
                    class="rounded-[14px] bg-muted px-3 py-2.5 text-sm break-words"
                    data-test="free-time-use-note"
                >
                    <span class="font-medium">Note from the locum:</span>
                    {{ using.item.note }}
                </p>

                <div class="flex flex-col gap-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="flex flex-col gap-1.5">
                            <Label for="free-time-use-start">Start time</Label>
                            <Input
                                id="free-time-use-start"
                                aria-describedby="free-time-use-window"
                                v-model="using.start_time"
                                type="time"
                                class="max-lg:min-h-11"
                                :aria-invalid="
                                    errors.start_time || outsideWindow
                                        ? 'true'
                                        : undefined
                                "
                            />
                            <InputError :message="errors.start_time" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="free-time-use-end">End time</Label>
                            <Input
                                id="free-time-use-end"
                                aria-describedby="free-time-use-window"
                                v-model="using.end_time"
                                type="time"
                                class="max-lg:min-h-11"
                                :aria-invalid="
                                    errors.end_time ? 'true' : undefined
                                "
                            />
                            <InputError :message="errors.end_time" />
                        </div>
                    </div>
                    <p
                        id="free-time-use-window"
                        class="text-xs text-muted-foreground"
                        data-test="free-time-use-window"
                    >
                        Between {{ using.item?.startLabel }} and
                        {{ using.item?.endLabel }}.
                    </p>
                    <InputError :message="outsideWindow ?? undefined" />
                    <div class="flex flex-col gap-1.5">
                        <Label id="free-time-use-session-label">Session</Label>
                        <div
                            class="relative grid grid-cols-3 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:flex sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="free-time-use-session-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="s in sessions"
                                :key="s.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="usePill(using.session_type === s.value)"
                                :aria-pressed="using.session_type === s.value"
                                @click="using.session_type = String(s.value)"
                                >{{ s.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.session_type" />
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <div class="flex flex-col gap-1.5">
                        <Label for="free-time-use-break">Break (minutes)</Label>
                        <div class="flex flex-wrap items-center gap-2">
                            <div
                                class="relative grid grid-cols-4 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:rounded-full"
                                role="group"
                                aria-label="Break presets"
                            >
                                <SlidingPill />
                                <Button
                                    v-for="b in breakPresets"
                                    :key="b"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="min-h-11 rounded-full sm:min-h-8"
                                    :class="
                                        usePill(
                                            Number(using.break_minutes) === b,
                                        )
                                    "
                                    :aria-pressed="
                                        Number(using.break_minutes) === b
                                    "
                                    @click="using.break_minutes = String(b)"
                                    >{{ breakWord(b) }}</Button
                                >
                            </div>
                            <Input
                                id="free-time-use-break"
                                v-model="using.break_minutes"
                                type="number"
                                min="0"
                                max="180"
                                inputmode="numeric"
                                class="w-24 max-lg:min-h-11"
                                :aria-invalid="
                                    errors.break_minutes ? 'true' : undefined
                                "
                            />
                        </div>
                        <InputError :message="errors.break_minutes" />
                    </div>
                    <div
                        v-if="useRooms.length > 0"
                        class="flex flex-col gap-1.5"
                    >
                        <Label id="free-time-use-room-label"
                            >Room (optional)</Label
                        >
                        <div
                            v-if="useRooms.length <= 5"
                            class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:flex sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="free-time-use-room-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="r in [
                                    { value: '', label: 'No room' },
                                    ...useRooms,
                                ]"
                                :key="r.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="usePill(using.room === String(r.value))"
                                :aria-pressed="using.room === String(r.value)"
                                @click="using.room = String(r.value)"
                                >{{ r.label }}</Button
                            >
                        </div>
                        <OperationalSelect
                            v-else
                            :model-value="using.room"
                            :options="[
                                { value: '', label: 'No room' },
                                ...useRooms,
                            ]"
                            label="Room"
                            labelledby="free-time-use-room-label"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="
                                (v) => (using.room = String(v))
                            "
                        />
                        <InputError :message="errors.branch_room_id" />
                    </div>
                    <div
                        v-if="using.item?.takesStation"
                        class="flex flex-col gap-1.5"
                    >
                        <Label id="free-time-use-station-label"
                            >Station (optional)</Label
                        >
                        <OperationalSelect
                            :model-value="using.station"
                            :options="[
                                { value: '', label: 'No station' },
                                ...freeTimes.stations,
                            ]"
                            label="Station"
                            labelledby="free-time-use-station-label"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="
                                (v) => (using.station = String(v))
                            "
                        />
                        <InputError :message="errors.station" />
                    </div>
                </div>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="using.item = null"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="free-time-use-form"
                    :disabled="using.processing || outsideWindow !== null"
                    data-test="free-time-use-save"
                    >{{
                        using.processing ? 'Adding…' : 'Add to the draft roster'
                    }}</Button
                >
            </template>
        </HrFormDialog>
    </div>
</template>
