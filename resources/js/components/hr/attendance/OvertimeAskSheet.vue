<script setup lang="ts">
// HR-3b "Ask for overtime" sheet. Shows worked beside rostered time and KPJaya's day type; the minutes start at the most allowed.
import { router, usePage } from '@inertiajs/vue3';
import { Minus, Plus } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { ErrorState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';
import type { Option, OvertimeChoice } from './types';

const props = defineProps<{
    choices: OvertimeChoice[];
    reasons: Option[];
    sessionId: string;
    person?: string;
    userId?: number;
    fromReview?: boolean;
    reviewQuery?: Record<string, string | number | undefined>;
}>();
const open = defineModel<boolean>('open', { required: true });

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);

const form = reactive({
    sessionId: '',
    minutes: '',
    reason: '',
    note: '',
    key: '',
    processing: false,
});
const choice = computed(
    () => props.choices.find((c) => c.sessionId === form.sessionId) ?? null,
);
const dayOptions = computed(() =>
    props.choices.map((c) => ({ value: c.sessionId, label: c.label })),
);
const maxLabel = (max: number) =>
    `Most allowed: ${max} min (${hoursWord(max)})`;

// Owner picked B (9 Dec): Worked / Rostered tiles in the band, a 15-minute stepper and a reason tick list.
const hoursWord = (min: number) => {
    const h = Math.floor(min / 60);
    const m = min % 60;

    return h === 0 ? `${m} min` : m === 0 ? `${h} h` : `${h} h ${m} min`;
};
const bandLine = computed(() =>
    choice.value
        ? [
              new Date(`${choice.value.date}T00:00:00`).toLocaleDateString(
                  'en-GB',
                  { weekday: 'short', day: 'numeric', month: 'short' },
              ),
              choice.value.dayLabel,
              props.person,
          ]
              .filter(Boolean)
              .join(' · ')
        : 'Choose a day',
);
const minutesWord = computed(() => {
    const n = Number(form.minutes);

    return form.minutes !== '' && Number.isInteger(n) && n > 0
        ? hoursWord(n)
        : '';
});
// Never below 1 or above the most allowed; the server checks again.
const stepMinutes = (delta: number) => {
    const max = choice.value?.max ?? 0;
    const n = Number(form.minutes) || 0;
    form.minutes = String(Math.min(max, Math.max(1, n + delta)));
};
watch(open, (value) => {
    if (value) {
        Object.assign(form, {
            sessionId: props.sessionId,
            minutes: String(
                props.choices.find((c) => c.sessionId === props.sessionId)
                    ?.max ?? '',
            ),
            reason: '',
            note: '',
            key: crypto.randomUUID(),
        });
    }
});
watch(
    () => form.sessionId,
    (id, old) => {
        if (old !== '' && id !== old) {
            form.minutes = String(choice.value?.max ?? '');
        }
    },
);

const send = () => {
    form.processing = true;
    router.post(
        '/hr/attendance/overtime',
        {
            tab: props.fromReview ? 'review' : 'my',
            ...(props.fromReview ? (props.reviewQuery ?? {}) : {}),
            user_id: props.fromReview ? props.userId : undefined,
            session_id: form.sessionId,
            minutes: form.minutes,
            reason_code: form.reason,
            note: form.note,
            idempotency_key: form.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onFinish: () => (form.processing = false),
        },
    );
};
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent
            side="right"
            class="w-full gap-0 overflow-y-auto sm:max-w-lg"
            data-test="overtime-sheet"
        >
            <SheetHeader class="px-4 pt-5 pb-3">
                <SheetTitle>{{
                    person
                        ? `Ask for overtime for ${person}`
                        : 'Ask for overtime'
                }}</SheetTitle>
                <SheetDescription class="sr-only"
                    >Someone else approves it. Minutes only: pay is worked out
                    later.</SheetDescription
                >
            </SheetHeader>
            <form
                id="overtime-form"
                class="flex flex-1 flex-col gap-3 px-4 pb-4"
                @submit.prevent="send"
            >
                <ErrorState
                    v-if="errors.overtime || errors.attendance"
                    :message="errors.overtime ?? errors.attendance ?? ''"
                />
                <InputError v-if="fromReview" :message="errors.user_id" />
                <div
                    class="flex flex-col gap-2 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                    data-test="overtime-band"
                >
                    <p class="truncate text-[12.5px] text-white/85">
                        {{ bandLine }}
                    </p>
                    <dl
                        v-if="choice"
                        class="grid grid-cols-2 gap-2"
                        data-test="overtime-compare"
                    >
                        <div class="rounded-[16px] bg-white/[0.18] px-3 py-2">
                            <dt class="text-[11px] text-white/80">Worked</dt>
                            <dd class="truncate text-lg font-bold tabular-nums">
                                {{ choice.worked }}
                            </dd>
                        </div>
                        <div class="rounded-[16px] bg-white/[0.18] px-3 py-2">
                            <dt class="text-[11px] text-white/80">Rostered</dt>
                            <dd
                                class="truncate font-bold tabular-nums"
                                :class="
                                    choice.rostered ? 'text-lg' : 'pt-1 text-sm'
                                "
                            >
                                {{ choice.rostered ?? 'Not on the roster' }}
                            </dd>
                        </div>
                    </dl>
                    <p class="flex flex-wrap gap-1.5">
                        <span
                            class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                            >Someone else approves</span
                        >
                        <span
                            class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                            >Minutes only: pay is worked out later</span
                        >
                    </p>
                </div>

                <section
                    class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid gap-1.5">
                        <Label for="overtime-day">Day *</Label>
                        <OperationalSelect
                            id="overtime-day"
                            v-model="form.sessionId"
                            :options="dayOptions"
                            label="Day"
                            placeholder="Choose a day"
                        />
                        <InputError :message="errors.session_id" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="overtime-minutes">Minutes *</Label>
                        <div class="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="secondary"
                                size="icon"
                                class="size-11 shrink-0 rounded-full"
                                aria-label="15 minutes less"
                                :disabled="!choice"
                                @click="stepMinutes(-15)"
                                ><Minus class="size-4"
                            /></Button>
                            <div
                                class="flex min-w-0 flex-1 flex-col items-center rounded-[16px] bg-muted px-3 py-1 focus-within:ring-2 focus-within:ring-ring"
                            >
                                <Input
                                    id="overtime-minutes"
                                    v-model="form.minutes"
                                    inputmode="numeric"
                                    class="h-9 border-0 bg-transparent text-center text-2xl font-bold tabular-nums shadow-none focus-visible:ring-0 md:text-2xl dark:bg-transparent"
                                    aria-describedby="overtime-minutes-help"
                                />
                                <span
                                    class="min-h-4 text-[11.5px] text-muted-foreground"
                                    aria-hidden="true"
                                    >{{ minutesWord }}</span
                                >
                            </div>
                            <Button
                                type="button"
                                variant="secondary"
                                size="icon"
                                class="size-11 shrink-0 rounded-full"
                                aria-label="15 minutes more"
                                :disabled="!choice"
                                @click="stepMinutes(15)"
                                ><Plus class="size-4"
                            /></Button>
                        </div>
                        <p
                            id="overtime-minutes-help"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                choice
                                    ? `${maxLabel(choice.max)}. − and + move 15 min.`
                                    : 'Choose a day first.'
                            }}
                        </p>
                        <InputError :message="errors.minutes" />
                    </div>
                </section>

                <section
                    class="flex flex-col gap-1 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <Label for="overtime-reason"
                        ><span id="overtime-reason-label">Reason *</span></Label
                    >
                    <div
                        id="overtime-reason"
                        class="flex flex-col"
                        role="radiogroup"
                        aria-labelledby="overtime-reason-label"
                        data-test="overtime-reasons"
                    >
                        <button
                            v-for="r in reasons"
                            :key="r.value"
                            type="button"
                            role="radio"
                            class="flex min-h-11 items-center justify-between gap-3 border-b border-border/60 py-1 text-left text-sm last:border-b-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :aria-checked="form.reason === r.value"
                            @click="form.reason = String(r.value)"
                        >
                            <span
                                :class="
                                    form.reason === r.value
                                        ? 'font-semibold'
                                        : ''
                                "
                                >{{ r.label }}</span
                            >
                            <span
                                class="size-[18px] shrink-0 rounded-full border-2"
                                :class="
                                    form.reason === r.value
                                        ? 'border-[5px] border-primary'
                                        : 'border-muted-foreground/50'
                                "
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                    <InputError :message="errors.reason_code" />
                </section>

                <section
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <Label for="overtime-note">Note</Label>
                    <Textarea
                        id="overtime-note"
                        v-model="form.note"
                        maxlength="200"
                        rows="3"
                        aria-describedby="overtime-note-help"
                    />
                    <p
                        id="overtime-note-help"
                        class="text-xs text-muted-foreground"
                    >
                        Do not write medical details here.
                    </p>
                    <InputError :message="errors.note" />
                </section>
            </form>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-test="overtime-foot"
            >
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 flex-1"
                    @click="open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="overtime-form"
                    class="min-h-11 flex-[2]"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Sending…' : 'Send for approval' }}
                </Button>
            </div>
        </SheetContent>
    </Sheet>
</template>
