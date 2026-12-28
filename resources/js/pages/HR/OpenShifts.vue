<script setup lang="ts">
// HR-15b /hr/open-shifts: a linked locum sees open shifts at their branches and asks for one; the Director and HR
// Manager post shifts and confirm one locum, which adds the shift to the branch's next draft roster week.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import FreeTimes from '@/components/hr/open-shifts/FreeTimes.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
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
import { useOpenShiftsPage } from '@/composables/hr/useOpenShiftsPage';
import type { OpenShiftsPageProps } from '@/composables/hr/useOpenShiftsPage';
import {
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_TABLE,
    dots,
    hrDate,
    timeSpan,
    toneChip,
} from '@/lib/hr-ui';

const props = defineProps<OpenShiftsPageProps>();

const {
    errors,
    failure,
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

// Clean Look: managers see the shifts as a list with one shift open beside it. Selection is browser-only; every action
// calls the same dialogs and routes. After a change the first shift opens when the chosen one is gone.
const selectedShiftId = ref<string | number | null>(null);
const selectedShift = computed(
    () =>
        managed.value.find((s) => s.id === selectedShiftId.value) ??
        managed.value[0] ??
        null,
);

const waitingAsks = (shift: { asks: { status: string }[] }) =>
    shift.asks.filter((a) => a.status === 'asked').length;
const asksWaiting = computed(() =>
    props.openShifts.open.reduce((sum, s) => sum + waitingAsks(s), 0),
);
const noAsksYet = computed(
    () => props.openShifts.open.filter((s) => s.asks.length === 0).length,
);
const nextShift = computed(() => props.openShifts.open[0] ?? null);
// The blue card of the pop-up says what will be posted, and follows the form (design E, owner 28 Dec 2026).
const postHero = computed(() => {
    const label = (list: { value: unknown; label: string }[], v: string) =>
        list.find((o) => String(o.value) === v)?.label;

    return {
        label: dots(
            'Open shift',
            props.openShifts.branches &&
                label(props.openShifts.branches, form.branch),
        ),
        value:
            label(props.openShifts.roles, form.role_needed) ?? 'Who is needed?',
        detail: dots(
            form.date && hrDate(form.date),
            timeSpan(form.start_time, form.end_time),
        ),
    };
});
</script>

<template>
    <Head title="Open shifts" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 px-5 pt-5 pb-6 text-[14px] leading-[1.45] lg:px-7"
        data-test="hr-open-shifts"
    >
        <header class="flex flex-col gap-2">
            <h1 class="text-[26px] font-semibold tracking-[-0.02em]">
                {{ openShifts.canManage ? 'Roster' : 'Open shifts' }}
            </h1>
            <p class="-mt-2 text-[13px] text-muted-foreground">
                {{
                    openShifts.canManage
                        ? 'Plan the week, and post a shift when nobody can cover it.'
                        : 'Shifts the clinic needs covered at your branches. Ask for one; HR chooses who takes it.'
                }}
            </p>
            <HrHubTabs
                hub="time"
                current="open-shifts"
                :own="!openShifts.canManage"
                :section="openShifts.tab"
                :counts="openShifts.counts"
            />
        </header>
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

        <section
            v-if="openShifts.canManage && openShifts.tab === 'open'"
            :class="HR_CARD"
            class="flex flex-col gap-3 p-[18px]"
            aria-labelledby="open-shifts-summary"
            data-test="open-shifts-hero"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="open-shifts-summary" :class="HR_H2">
                        Shifts that need a locum
                    </h2>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{
                            nextShift
                                ? `Next: ${nextShift.when} at ${nextShift.branch}`
                                : 'Nothing needs a locum right now.'
                        }}
                    </p>
                </div>
                <Button data-test="open-shift-new" @click="startPost()"
                    >Post an open shift</Button
                >
            </div>
            <p
                class="rounded-[14px] bg-info-wash px-4 py-2 text-[30px] leading-tight font-bold tracking-[-0.02em] text-info tabular-nums"
            >
                {{ openShifts.open.length }}
                {{
                    openShifts.open.length === 1 ? 'open shift' : 'open shifts'
                }}
            </p>
            <div class="grid grid-cols-2 gap-2.5">
                <p class="flex flex-col rounded-[14px] bg-muted/60 px-4 py-2.5">
                    <span class="text-xs text-muted-foreground"
                        >Asks waiting</span
                    >
                    <span class="text-base font-bold tabular-nums">{{
                        asksWaiting
                    }}</span>
                </p>
                <p class="flex flex-col rounded-[14px] bg-muted/60 px-4 py-2.5">
                    <span class="text-xs text-muted-foreground"
                        >No asks yet</span
                    >
                    <span class="text-base font-bold tabular-nums">{{
                        noAsksYet
                    }}</span>
                </p>
            </div>
        </section>

        <!-- A locum: open shifts at their branches -->
        <section
            v-if="openShifts.tab === 'available'"
            :class="HR_CARD"
            class="flex flex-col gap-2 p-[18px]"
            aria-labelledby="open-shifts-available"
        >
            <h2 id="open-shifts-available" :class="HR_H2">Open shifts</h2>
            <EmptyState
                v-if="openShifts.available.length === 0"
                title="No open shifts at your branches."
                description="When HR posts one, it shows here."
            />
            <OperationalTable
                v-else
                label="Open shifts"
                :columns="3"
                fit
                min-width="600px"
                :class="HR_TABLE"
                data-test="open-shift-available"
            >
                <template #head>
                    <tr>
                        <th scope="col">Shift</th>
                        <th scope="col">Where</th>
                        <th scope="col"><span class="sr-only">Action</span></th>
                    </tr>
                </template>
                <template #body>
                    <tr v-for="s in openShifts.available" :key="s.id">
                        <th scope="row" class="font-semibold">{{ s.when }}</th>
                        <td>
                            <span>
                                {{ s.branch }} · {{ s.sessionLabel }} ·
                                {{ s.roleLabel
                                }}<template v-if="s.breakMinutes">
                                    · {{ s.breakMinutes }} min break</template
                                >
                            </span>
                        </td>
                        <td class="text-right">
                            <Button
                                size="sm"
                                class="max-lg:min-h-11"
                                :disabled="busy.id === s.id"
                                :aria-label="`Ask for the shift on ${s.when}`"
                                data-test="open-shift-ask"
                                @click="ask(s)"
                                >{{
                                    busy.id === s.id
                                        ? 'Asking…'
                                        : 'Ask for this shift'
                                }}</Button
                            >
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>

        <!-- A locum: their own asks -->
        <section
            v-else-if="openShifts.tab === 'mine'"
            :class="HR_CARD"
            class="flex flex-col gap-2 p-[18px]"
            aria-labelledby="open-shifts-mine"
        >
            <h2 id="open-shifts-mine" :class="HR_H2">My asks</h2>
            <EmptyState
                v-if="openShifts.mine.length === 0"
                title="You have not asked for a shift."
                description="Ask for one on the Open shifts tab."
            />
            <OperationalTable
                v-else
                label="My asks"
                :columns="4"
                fit
                min-width="640px"
                :class="HR_TABLE"
                data-test="open-shift-mine"
            >
                <template #head>
                    <tr>
                        <th scope="col">Shift</th>
                        <th scope="col">Where</th>
                        <th scope="col">Answer</th>
                        <th scope="col"><span class="sr-only">Action</span></th>
                    </tr>
                </template>
                <template #body>
                    <tr v-for="m in openShifts.mine" :key="m.requestId">
                        <th scope="row" class="font-semibold">{{ m.when }}</th>
                        <td>
                            <span>
                                {{ m.branch }} · {{ m.sessionLabel }} ·
                                {{ m.roleLabel
                                }}<template v-if="m.breakMinutes">
                                    · {{ m.breakMinutes }} min break</template
                                >
                            </span>
                        </td>
                        <td>
                            <span :class="toneChip(askTone(m.requestStatus))">{{
                                m.requestStatusLabel
                            }}</span>
                        </td>
                        <td class="text-right">
                            <Button
                                v-if="m.requestStatus === 'asked'"
                                size="sm"
                                variant="outline"
                                class="max-lg:min-h-11"
                                :disabled="busy.id === m.requestId"
                                :aria-label="`Withdraw your ask for ${m.when}`"
                                data-test="open-shift-ask-withdraw"
                                @click="withdrawAsk(m)"
                                >Withdraw</Button
                            >
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>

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
                class="grid gap-4 lg:grid-cols-[300px_minmax(0,1fr)] lg:items-start"
            >
                <section
                    :class="HR_CARD"
                    class="flex flex-col gap-2 p-[18px]"
                    aria-labelledby="open-shifts-list"
                >
                    <h2 id="open-shifts-list" :class="HR_H2">Shifts</h2>
                    <ul
                        class="flex flex-col divide-y divide-border/70 border-t border-border/70"
                        data-test="open-shift-managed"
                    >
                        <li v-for="s in managed" :key="s.id">
                            <button
                                type="button"
                                class="flex min-h-14 w-full cursor-pointer items-center gap-3 px-2.5 py-2.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="
                                    selectedShift?.id === s.id
                                        ? 'bg-info-wash'
                                        : 'hover:bg-muted/60'
                                "
                                :aria-pressed="selectedShift?.id === s.id"
                                @click="selectedShiftId = s.id"
                            >
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">{{
                                        s.when
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ s.branch }} ·
                                        {{ s.roleLabel }}</span
                                    >
                                </span>
                                <span
                                    v-if="s.status === 'open'"
                                    :class="
                                        waitingAsks(s) > 0
                                            ? HR_CHIP.blue
                                            : HR_CHIP.grey
                                    "
                                    >{{
                                        waitingAsks(s) === 0
                                            ? 'No asks'
                                            : waitingAsks(s) === 1
                                              ? '1 ask'
                                              : `${waitingAsks(s)} asks`
                                    }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </section>
                <article
                    v-if="selectedShift"
                    :key="selectedShift.id"
                    :class="HR_CARD"
                    class="flex min-w-0 flex-col gap-3 p-[18px]"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <h2
                                :class="HR_H2"
                                class="flex flex-wrap items-center gap-2"
                            >
                                {{ selectedShift.when }}
                                <span
                                    :class="
                                        toneChip(
                                            selectedShift.needsPosting
                                                ? 'warning'
                                                : shiftTone(
                                                      selectedShift.status,
                                                  ),
                                        )
                                    "
                                    >{{
                                        selectedShift.status === 'open'
                                            ? 'Open'
                                            : selectedShift.needsPosting
                                              ? 'Needs posting again'
                                              : selectedShift.status ===
                                                  'filled'
                                                ? 'Filled'
                                                : 'Withdrawn'
                                    }}</span
                                >
                            </h2>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ selectedShift.branch }} ·
                                {{ selectedShift.sessionLabel }} ·
                                {{ selectedShift.roleLabel
                                }}<template v-if="selectedShift.breakMinutes">
                                    · {{ selectedShift.breakMinutes }} min
                                    break</template
                                >
                            </p>
                        </div>
                        <Button
                            v-if="selectedShift.status === 'open'"
                            variant="outline"
                            class="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive max-lg:min-h-11"
                            :aria-label="`Withdraw the shift on ${selectedShift.when}`"
                            data-test="open-shift-withdraw"
                            @click="withdrawing.shift = selectedShift"
                            >Withdraw shift</Button
                        >
                    </div>
                    <!-- prettier-ignore -->
                    <p v-if="selectedShift.needsPosting" class="rounded-xl bg-warning-wash px-3 py-2 text-[13px] text-warning" data-test="open-shift-needs-posting">
                        The roster no longer has this shift for the
                        confirmed locum. Post it again if it is still
                        needed.
                    </p>
                    <p
                        v-if="selectedShift.asks.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No locum has asked yet.
                    </p>
                    <OperationalTable
                        v-else
                        label="Locums who asked"
                        :columns="4"
                        fit
                        min-width="600px"
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Locums who asked</th>
                                <th scope="col">Asked on</th>
                                <th scope="col">
                                    <span class="sr-only">Status</span>
                                </th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="a in selectedShift.asks"
                                :key="a.id"
                                data-test="open-shift-ask-row"
                            >
                                <th scope="row" class="font-semibold">
                                    <span class="block">{{ a.locum }}</span>
                                    <span
                                        v-if="
                                            a.status === 'asked' &&
                                            selectedShift.status === 'open' &&
                                            (a.own || selectedShift.started)
                                        "
                                        class="block text-xs font-normal text-muted-foreground"
                                        >{{
                                            a.own
                                                ? 'This is your own ask. Someone else decides it.'
                                                : 'This shift has started, so it can no longer be confirmed.'
                                        }}</span
                                    >
                                </th>
                                <td>Asked on {{ a.askedOn }}</td>
                                <td>
                                    <span
                                        :class="toneChip(askTone(a.status))"
                                        >{{ a.statusLabel }}</span
                                    >
                                </td>
                                <td>
                                    <div
                                        v-if="
                                            a.status === 'asked' &&
                                            selectedShift.status === 'open'
                                        "
                                        class="flex justify-end gap-2"
                                    >
                                        <Button
                                            size="sm"
                                            class="max-lg:min-h-11"
                                            :disabled="
                                                a.own || selectedShift.started
                                            "
                                            :aria-label="`Confirm ${a.locum}`"
                                            data-test="open-shift-confirm"
                                            @click="
                                                confirming.ask = a;
                                                confirming.shift =
                                                    selectedShift;
                                            "
                                            >Confirm</Button
                                        >
                                        <Button
                                            size="sm"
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
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                    <p
                        v-if="
                            selectedShift.status === 'open' &&
                            selectedShift.asks.length > 1
                        "
                        class="rounded-xl bg-muted/60 px-3 py-2 text-[13px]"
                    >
                        Confirming one locum declines the other asks.
                    </p>
                </article>
            </div>
        </template>

        <!-- Confirm one locum -->
        <OperationalConfirmDialog
            :open="confirming.ask !== null"
            title="Confirm this locum?"
            description="The shift joins the draft roster for that week, and the other asks are declined. The locum sees it on My roster once the week is approved."
            :hero="{
                label: 'Open shift',
                value: confirming.shift?.when,
                detail: `${confirming.ask?.locum ?? ''} · ${confirming.shift?.branch ?? ''}`,
            }"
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
            title="Decline this locum?"
            description="The locum sees that they were not chosen, with the reason."
            :hero="{
                label: 'Locum',
                value: declining.ask?.locum,
                detail: `Asked on ${declining.ask?.askedOn ?? ''}`,
            }"
            destructive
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
            description="It is no longer offered, and every waiting ask is declined. This cannot be undone."
            :hero="{
                label: 'Open shift',
                value: withdrawing.shift?.when,
                detail: withdrawing.shift?.branch,
            }"
            confirm-label="Withdraw shift"
            processing-label="Withdrawing…"
            destructive
            :processing="busy.id === withdrawing.shift?.id"
            :error="errors.open_shift"
            @update:open="(v: boolean) => !v && (withdrawing.shift = null)"
            @confirm="withdraw"
        />

        <HrFormDialog
            v-model:open="form.open"
            title="Post an open shift"
            description="Locums at the branch can ask for it."
            :hero="postHero"
            data-test="open-shift-sheet"
        >
            <form
                id="open-shift-form"
                class="flex flex-col gap-3.5"
                @submit.prevent="submit"
            >
                <ErrorState v-if="failure" :message="failure" />
                <div class="flex flex-col gap-1.5">
                    <p
                        id="open-shift-role-label"
                        class="text-[12.5px] font-medium"
                    >
                        Who is needed
                    </p>
                    <div
                        class="relative grid grid-cols-2 rounded-[18px] bg-muted p-[3px] sm:flex sm:flex-wrap sm:rounded-full"
                        role="group"
                        aria-labelledby="open-shift-role-label"
                        data-test="open-shift-role"
                    >
                        <SlidingPill />
                        <Button
                            v-for="r in openShifts.roles"
                            :key="r.value"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="min-h-11 rounded-full sm:min-h-8"
                            :class="
                                form.role_needed === r.value
                                    ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="form.role_needed === r.value"
                            @click="form.role_needed = r.value"
                            >{{ r.label }}</Button
                        >
                    </div>
                    <InputError :message="errors.role_needed" />
                </div>
                <div class="flex flex-col gap-1.5">
                    <p
                        id="open-shift-branch-label"
                        class="text-[12.5px] font-medium"
                    >
                        Branch
                    </p>
                    <div
                        v-if="openShifts.branches.length <= 4"
                        class="relative flex flex-wrap rounded-full bg-muted p-[3px]"
                        role="group"
                        aria-labelledby="open-shift-branch-label"
                        data-test="open-shift-branch"
                    >
                        <SlidingPill />
                        <Button
                            v-for="b in openShifts.branches"
                            :key="b.value"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="min-h-11 rounded-full sm:min-h-8"
                            :class="
                                form.branch === b.value
                                    ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="form.branch === b.value"
                            @click="form.branch = b.value"
                            >{{ b.label }}</Button
                        >
                    </div>
                    <OperationalSelect
                        v-else
                        :model-value="form.branch"
                        :options="openShifts.branches"
                        label="Branch"
                        labelledby="open-shift-branch-label"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="(v) => (form.branch = String(v))"
                    />
                    <InputError :message="errors.branch_id" />
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <Label for="open-shift-date">Date *</Label>
                        <DateField
                            id="open-shift-date"
                            v-model="form.date"
                            :min="openShifts.today"
                            :aria-invalid="errors.date ? 'true' : undefined"
                        />
                        <InputError :message="errors.date" />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="open-shift-start">Start *</Label>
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
                    <div class="flex flex-col gap-1.5">
                        <Label for="open-shift-end">End *</Label>
                        <Input
                            id="open-shift-end"
                            v-model="form.end_time"
                            type="time"
                            class="max-lg:min-h-11"
                            :aria-invalid="errors.end_time ? 'true' : undefined"
                        />
                        <InputError :message="errors.end_time" />
                    </div>
                    <div class="flex flex-col gap-1.5">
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
                    <div class="flex flex-col gap-1.5">
                        <Label for="open-shift-break">Break (minutes)</Label>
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
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="form.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="open-shift-form"
                    :disabled="form.processing || missing !== null"
                    :title="missing ?? undefined"
                    data-test="open-shift-save"
                    >{{
                        form.processing ? 'Posting…' : 'Post open shift'
                    }}</Button
                >
            </template>
        </HrFormDialog>
    </div>
</template>
