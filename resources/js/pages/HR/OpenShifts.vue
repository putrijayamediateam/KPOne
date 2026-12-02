<script setup lang="ts">
// HR-15b /hr/open-shifts: a linked locum sees open shifts at their branches and asks for one; the Director and HR
// Manager post shifts and confirm one locum, which adds the shift to the branch's next draft roster week.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FreeTimes from '@/components/hr/open-shifts/FreeTimes.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { useOpenShiftsPage } from '@/composables/hr/useOpenShiftsPage';
import type { OpenShiftsPageProps } from '@/composables/hr/useOpenShiftsPage';

const props = defineProps<OpenShiftsPageProps>();

const {
    errors,
    failure,
    tabs,
    selectTab,
    managed,
    shiftTone,
    askTone,
    busy,
    form,
    startPost,
    missing,
    submit,
    confirming,
    confirm,
    declining,
    decline,
    withdrawing,
    withdraw,
    ask,
    withdrawAsk,
} = useOpenShiftsPage(props);

// Daniel: the intro line follows the tab.
const description = computed(() =>
    props.openShifts.tab === 'free'
        ? props.openShifts.canManage
            ? 'Free times offered by locums. Use one to add a draft shift, or decline it.'
            : 'Times you are free to work, and what HR did with them.'
        : props.openShifts.canManage
          ? 'Post shifts that need a locum. Locums ask; you choose one, and the shift joins the next draft roster for that week.'
          : 'Shifts the clinic needs covered at your branches. Ask for one; HR chooses who takes it.',
);

// Clean Look: managers see the shifts as a list with one shift open beside it. Selection is browser-only; every action
// calls the same dialogs and routes. After a change the first shift opens when the chosen one is gone.
const selectedShiftId = ref<string | number | null>(null);
const selectedShift = computed(
    () =>
        managed.value.find((s) => s.id === selectedShiftId.value) ??
        managed.value[0] ??
        null,
);
</script>

<template>
    <Head title="Open shifts" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 pb-5 text-[14px] leading-[1.45] [&>:not(header)]:mx-5"
        data-test="hr-open-shifts"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <h1 class="text-[13px] font-semibold">Open shifts</h1>
            <Button
                v-if="openShifts.canManage && openShifts.tab === 'open'"
                class="ml-auto min-h-[38px] bg-foreground px-5 text-[14px] font-semibold text-background hover:bg-foreground/85 max-lg:min-h-11 dark:bg-primary dark:text-primary-foreground dark:hover:bg-primary/90"
                data-test="open-shift-new"
                @click="startPost"
                >Post an open shift</Button
            >
        </header>
        <p class="text-[12.5px] text-muted-foreground">{{ description }}</p>
        <SyntheticNote />
        <ErrorState
            v-if="failure && !form.open && !declining.ask && !confirming.ask"
            :message="failure"
        />
        <p
            v-if="openShifts.canAsk && !openShifts.linked"
            class="text-sm text-muted-foreground"
            data-test="open-shift-not-linked"
        >
            Your sign-in is not linked to a locum file yet. Ask HR.
        </p>

        <nav
            v-if="tabs.length > 1"
            aria-label="Open shift sections"
            class="flex flex-wrap gap-1.5"
        >
            <button
                v-for="t in tabs"
                :key="t.value"
                type="button"
                class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-[14px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                :class="
                    openShifts.tab === t.value
                        ? 'bg-card font-semibold ring-2 ring-foreground/25'
                        : 'bg-card text-muted-foreground ring-1 ring-foreground/[0.06] hover:text-foreground'
                "
                :aria-current="openShifts.tab === t.value ? 'page' : undefined"
                @click="selectTab(t.value)"
            >
                {{ t.label }}
            </button>
        </nav>

        <!-- A locum: open shifts at their branches -->
        <template v-if="openShifts.tab === 'available'">
            <EmptyState
                v-if="openShifts.available.length === 0"
                title="No open shifts at your branches."
                description="When HR posts one, it shows here."
            />
            <ul
                v-else
                class="divide-y rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                data-test="open-shift-available"
            >
                <li
                    v-for="s in openShifts.available"
                    :key="s.id"
                    class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <p class="font-medium">{{ s.when }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ s.branch }} · {{ s.sessionLabel }} ·
                            {{ s.roleLabel }}
                            <template v-if="s.breakMinutes">
                                · {{ s.breakMinutes }} min break</template
                            >
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        class="max-lg:min-h-11"
                        :disabled="busy.id === s.id"
                        :aria-label="`Ask for the shift on ${s.when}`"
                        data-test="open-shift-ask"
                        @click="ask(s)"
                        >{{
                            busy.id === s.id ? 'Asking…' : 'Ask for this shift'
                        }}</Button
                    >
                </li>
            </ul>
        </template>

        <!-- A locum: their own asks -->
        <template v-else-if="openShifts.tab === 'mine'">
            <EmptyState
                v-if="openShifts.mine.length === 0"
                title="You have not asked for a shift."
                description="Ask for one on the Open shifts tab."
            />
            <ul
                v-else
                class="divide-y rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                data-test="open-shift-mine"
            >
                <li
                    v-for="m in openShifts.mine"
                    :key="m.requestId"
                    class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            <span>{{ m.when }}</span>
                            <StatusBadge
                                :status="m.requestStatus"
                                :label="m.requestStatusLabel"
                                :tone="askTone(m.requestStatus)"
                            />
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ m.branch }} · {{ m.sessionLabel }} ·
                            {{ m.roleLabel }}
                        </p>
                    </div>
                    <Button
                        v-if="m.requestStatus === 'asked'"
                        variant="outline"
                        class="max-lg:min-h-11"
                        :disabled="busy.id === m.requestId"
                        :aria-label="`Withdraw your ask for ${m.when}`"
                        data-test="open-shift-ask-withdraw"
                        @click="withdrawAsk(m)"
                        >Withdraw</Button
                    >
                </li>
            </ul>
        </template>

        <!-- HR-22f: free times a locum offers, and HR's answers -->
        <FreeTimes
            v-else-if="openShifts.tab === 'free' && freeTimes"
            :free-times="freeTimes"
            :sessions="openShifts.sessions"
            :today="openShifts.today"
        />

        <!-- Managers: open, or filled and withdrawn -->
        <template v-else>
            <EmptyState
                v-if="managed.length === 0"
                :title="
                    openShifts.tab === 'closed'
                        ? 'No filled or withdrawn shifts yet.'
                        : 'No open shifts.'
                "
                :description="
                    openShifts.tab === 'closed'
                        ? 'Shifts move here once a locum is confirmed or the shift is withdrawn.'
                        : 'Use Post an open shift when a shift needs a locum.'
                "
            />
            <div
                v-else
                class="grid gap-4 lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start"
            >
                <ul
                    class="flex flex-col gap-1 rounded-[26px] bg-card p-2 shadow-card ring-1 ring-foreground/[0.04]"
                    data-test="open-shift-managed"
                    aria-label="Shifts"
                >
                    <li v-for="s in managed" :key="s.id">
                        <button
                            type="button"
                            class="flex min-h-14 w-full items-center justify-between gap-3 rounded-[10px] px-3 py-1.5 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedShift?.id === s.id
                                    ? 'bg-primary/10'
                                    : ''
                            "
                            :aria-pressed="selectedShift?.id === s.id"
                            @click="selectedShiftId = s.id"
                        >
                            <span class="flex min-w-0 flex-col">
                                <span class="truncate text-sm font-medium">{{
                                    s.when
                                }}</span>
                                <span
                                    class="truncate text-[12.5px] text-muted-foreground"
                                    >{{ s.branch }} · {{ s.roleLabel }}</span
                                >
                            </span>
                        </button>
                    </li>
                </ul>
                <article
                    v-if="selectedShift"
                    :key="selectedShift.id"
                    class="grid gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04] sm:grid-cols-[minmax(0,1fr)_auto]"
                >
                    <div class="min-w-0">
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            <span>{{ selectedShift.when }}</span>
                            <StatusBadge
                                :status="selectedShift.status"
                                :label="
                                    selectedShift.status === 'open'
                                        ? 'Open'
                                        : selectedShift.needsPosting
                                          ? 'Needs posting again'
                                          : selectedShift.status === 'filled'
                                            ? 'Filled'
                                            : 'Withdrawn'
                                "
                                :tone="
                                    selectedShift.needsPosting
                                        ? 'warning'
                                        : shiftTone(selectedShift.status)
                                "
                            />
                        </p>
                        <p
                            v-if="selectedShift.needsPosting"
                            class="text-sm text-muted-foreground"
                            data-test="open-shift-needs-posting"
                        >
                            The roster no longer has this shift for the
                            confirmed locum. Post it again if it is still
                            needed.
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ selectedShift.branch }} ·
                            {{ selectedShift.sessionLabel }} ·
                            {{ selectedShift.roleLabel }}
                            <template v-if="selectedShift.breakMinutes">
                                · {{ selectedShift.breakMinutes }} min
                                break</template
                            >
                        </p>
                    </div>
                    <p
                        v-if="selectedShift.asks.length === 0"
                        class="text-sm text-muted-foreground sm:col-span-2"
                    >
                        No locum has asked yet.
                    </p>
                    <ul
                        v-else
                        class="flex flex-col divide-y rounded-lg border sm:col-span-2"
                    >
                        <li
                            v-for="a in selectedShift.asks"
                            :key="a.id"
                            class="flex flex-col gap-2 p-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                            data-test="open-shift-ask-row"
                        >
                            <div class="min-w-0">
                                <p
                                    class="flex flex-wrap items-center gap-2 font-medium"
                                >
                                    <span>{{ a.locum }}</span>
                                    <StatusBadge
                                        :status="a.status"
                                        :label="a.statusLabel"
                                        :tone="askTone(a.status)"
                                    />
                                </p>
                                <p class="text-muted-foreground">
                                    Asked on {{ a.askedOn }}
                                </p>
                            </div>
                            <div
                                v-if="
                                    a.status === 'asked' &&
                                    selectedShift.status === 'open'
                                "
                                class="flex flex-wrap gap-2"
                            >
                                <Button
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="a.own || selectedShift.started"
                                    :aria-label="`Confirm ${a.locum}`"
                                    data-test="open-shift-confirm"
                                    @click="
                                        confirming.ask = a;
                                        confirming.shift = selectedShift;
                                    "
                                    >Confirm</Button
                                >
                                <Button
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="a.own"
                                    :aria-label="`Decline ${a.locum}`"
                                    data-test="open-shift-decline"
                                    @click="
                                        declining.ask = a;
                                        declining.reason = '';
                                    "
                                    >Decline</Button
                                >
                            </div>
                            <p
                                v-if="
                                    a.status === 'asked' &&
                                    selectedShift.status === 'open' &&
                                    (a.own || selectedShift.started)
                                "
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    a.own
                                        ? 'This is your own ask. Someone else decides it.'
                                        : 'This shift has started, so it can no longer be confirmed.'
                                }}
                            </p>
                        </li>
                    </ul>
                    <Button
                        v-if="selectedShift.status === 'open'"
                        variant="outline"
                        class="max-lg:min-h-11 sm:col-start-2 sm:row-start-1 sm:self-start"
                        :aria-label="`Withdraw the shift on ${selectedShift.when}`"
                        data-test="open-shift-withdraw"
                        @click="withdrawing.shift = selectedShift"
                        >Withdraw shift</Button
                    >
                </article>
            </div>
        </template>

        <!-- Confirm one locum -->
        <OperationalConfirmDialog
            :open="confirming.ask !== null"
            :title="`Confirm ${confirming.ask?.locum ?? ''}?`"
            :description="`The shift on ${confirming.shift?.when ?? ''} joins the draft roster for that week at ${confirming.shift?.branch ?? ''}, and the other asks are declined. The locum sees it on My roster once the week is approved.`"
            confirm-label="Confirm"
            processing-label="Confirming…"
            :processing="busy.id === confirming.ask?.id"
            :error="errors.open_shift ?? errors.staff_user_id"
            @update:open="(v: boolean) => !v && (confirming.ask = null)"
            @confirm="confirm"
        />

        <!-- Decline with a reason -->
        <OperationalConfirmDialog
            :open="declining.ask !== null"
            :title="`Decline ${declining.ask?.locum ?? ''}?`"
            description="The locum sees that they were not chosen, with the reason."
            confirm-label="Decline"
            processing-label="Declining…"
            :processing="busy.id === declining.ask?.id"
            :error="errors.reason ?? errors.open_shift"
            @update:open="(v: boolean) => !v && (declining.ask = null)"
            @confirm="decline"
        >
            <div class="flex flex-col gap-2">
                <Label id="decline-reason-label">Reason</Label>
                <OperationalSelect
                    :model-value="declining.reason"
                    :options="openShifts.declineReasons"
                    label="Reason"
                    labelledby="decline-reason-label"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (declining.reason = String(v))"
                />
            </div>
        </OperationalConfirmDialog>

        <!-- Withdraw a shift -->
        <OperationalConfirmDialog
            :open="withdrawing.shift !== null"
            title="Withdraw this open shift?"
            :description="`The shift on ${withdrawing.shift?.when ?? ''} is no longer offered, and every waiting ask is declined. This cannot be undone.`"
            confirm-label="Withdraw shift"
            processing-label="Withdrawing…"
            destructive
            :processing="busy.id === withdrawing.shift?.id"
            :error="errors.open_shift"
            @update:open="(v: boolean) => !v && (withdrawing.shift = null)"
            @confirm="withdraw"
        />

        <!-- Post an open shift -->
        <Sheet v-model:open="form.open">
            <SheetContent
                side="right"
                class="w-full overflow-y-auto sm:max-w-lg"
                data-test="open-shift-sheet"
            >
                <SheetHeader>
                    <SheetTitle>Post an open shift</SheetTitle>
                    <SheetDescription
                        >Locums assigned to the branch can ask for it. The
                        roster rules apply: at most 16 hours, a break shorter
                        than the shift.</SheetDescription
                    >
                </SheetHeader>
                <form
                    class="flex flex-col gap-4 px-4 pb-4"
                    @submit.prevent="submit"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div class="flex flex-col gap-2">
                        <Label id="open-shift-branch-label">Branch</Label>
                        <OperationalSelect
                            :model-value="form.branch"
                            :options="openShifts.branches"
                            label="Branch"
                            labelledby="open-shift-branch-label"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="
                                (v) => (form.branch = String(v))
                            "
                        />
                        <InputError :message="errors.branch_id" />
                    </div>
                    <div class="flex flex-col gap-2">
                        <Label for="open-shift-date">Date</Label>
                        <DateField
                            id="open-shift-date"
                            v-model="form.date"
                            :min="openShifts.today"
                            :aria-invalid="errors.date ? 'true' : undefined"
                        />
                        <InputError :message="errors.date" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="flex flex-col gap-2">
                            <Label for="open-shift-start">Start time</Label>
                            <Input
                                id="open-shift-start"
                                v-model="form.start_time"
                                type="time"
                                class="max-lg:min-h-11"
                                :aria-invalid="
                                    errors.start_time ? 'true' : undefined
                                "
                            />
                            <InputError :message="errors.start_time" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label for="open-shift-end">End time</Label>
                            <Input
                                id="open-shift-end"
                                v-model="form.end_time"
                                type="time"
                                class="max-lg:min-h-11"
                                aria-describedby="open-shift-end-help"
                                :aria-invalid="
                                    errors.end_time ? 'true' : undefined
                                "
                            />
                            <p
                                id="open-shift-end-help"
                                class="text-xs text-muted-foreground"
                            >
                                If the end is earlier than the start, the shift
                                ends the next day.
                            </p>
                            <InputError :message="errors.end_time" />
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="flex flex-col gap-2">
                            <Label id="open-shift-session-label">Session</Label>
                            <OperationalSelect
                                :model-value="form.session_type"
                                :options="openShifts.sessions"
                                label="Session"
                                labelledby="open-shift-session-label"
                                trigger-class="max-lg:min-h-11"
                                @update:model-value="
                                    (v) => (form.session_type = String(v))
                                "
                            />
                            <InputError :message="errors.session_type" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label for="open-shift-break"
                                >Break (minutes)</Label
                            >
                            <Input
                                id="open-shift-break"
                                v-model="form.break_minutes"
                                type="number"
                                min="0"
                                max="180"
                                inputmode="numeric"
                                class="max-lg:min-h-11"
                                :aria-invalid="
                                    errors.break_minutes ? 'true' : undefined
                                "
                            />
                            <InputError :message="errors.break_minutes" />
                        </div>
                    </div>
                    <div class="flex flex-col gap-2">
                        <Label id="open-shift-role-label">Who is needed</Label>
                        <OperationalSelect
                            :model-value="form.role_needed"
                            :options="openShifts.roles"
                            label="Who is needed"
                            labelledby="open-shift-role-label"
                            placeholder="Choose who is needed"
                            trigger-class="max-lg:min-h-11"
                            @update:model-value="
                                (v) => (form.role_needed = String(v))
                            "
                        />
                        <InputError :message="errors.role_needed" />
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            type="submit"
                            class="max-lg:min-h-11"
                            :disabled="form.processing || missing !== null"
                            data-test="open-shift-save"
                            >{{
                                form.processing ? 'Posting…' : 'Post open shift'
                            }}</Button
                        >
                        <Button
                            type="button"
                            variant="outline"
                            class="max-lg:min-h-11"
                            @click="form.open = false"
                            >Cancel</Button
                        >
                    </div>
                    <p v-if="missing" class="text-sm text-muted-foreground">
                        {{ missing }}
                    </p>
                </form>
            </SheetContent>
        </Sheet>
    </div>
</template>
