<script setup lang="ts">
// HR-15b /hr/open-shifts: a linked locum sees open shifts at their branches and asks for one; the Director and HR
// Manager post shifts and confirm one locum, which adds the shift to the branch's next draft roster week.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import FreeTimes from '@/components/hr/open-shifts/FreeTimes.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { useOpenShiftsPage } from '@/composables/hr/useOpenShiftsPage';
import type {
    OpenShiftsPageProps,
    Option,
} from '@/composables/hr/useOpenShiftsPage';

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

// Page 77 layout C (owner, 8 Dec 2026): a blue summary card, date tiles and a day bar.
// shortcut: the tile and bar read the server's "Fri 18 Dec 2026, 8:00 AM to 2:00 PM" text; send start and end fields if that wording changes (a shift that does not match simply shows no tile or bar).
const WHEN =
    /^(\w{3}) (\d{1,2}) (\w{3}) (\d{4}), (\d{1,2}):(\d{2}) (AM|PM) to (\d{1,2}):(\d{2}) (AM|PM)/;
const hourOf = (h: string, m: string, half: string) =>
    (Number(h) % 12) + (half === 'PM' ? 12 : 0) + Number(m) / 60;
const whenParts = (when: string) => {
    const m = WHEN.exec(when);

    if (!m) {
        return null;
    }

    const start = hourOf(m[5], m[6], m[7]);
    const end = hourOf(m[8], m[9], m[10]);

    return {
        weekday: m[1],
        day: m[2],
        date: `${m[1]} ${m[2]} ${m[3]} ${m[4]}`,
        time: when.slice(when.indexOf(', ') + 2),
        start,
        // A shift past midnight runs to the end of the bar.
        end: end <= start ? 24 : end,
    };
};
const barStyle = (when: string) => {
    const p = whenParts(when);

    return p
        ? {
              left: `${(p.start / 24) * 100}%`,
              width: `${((p.end - p.start) / 24) * 100}%`,
          }
        : undefined;
};
// Page 78 C: the post form's live preview, worked out from the form alone.
const clock = (t: string) => {
    const [h, m] = t.split(':').map(Number);

    return Number.isFinite(h) && Number.isFinite(m)
        ? `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`
        : '';
};
const preview = computed(() => {
    const d = form.date ? new Date(`${form.date}T00:00:00`) : null;
    const [sh, sm] = form.start_time.split(':').map(Number);
    const [eh, em] = form.end_time.split(':').map(Number);
    const startMin = sh * 60 + sm;
    let endMin = eh * 60 + em;
    const nextDay = endMin <= startMin;

    if (nextDay) {
        endMin += 24 * 60;
    }

    const hours = (endMin - startMin) / 60;
    const breakMin = Number(form.break_minutes) || 0;
    const label = (list: Option[], v: string) =>
        list.find((o) => o.value === v)?.label;
    const chips = Number.isFinite(hours)
        ? [
              `${Number(hours.toFixed(2))} ${hours === 1 ? 'hour' : 'hours'}`,
              breakMin > 0 ? `${breakMin} min break` : 'No break',
          ]
        : [];

    if (nextDay && Number.isFinite(hours)) {
        chips.push('Ends the next day');
    }

    return {
        tile:
            d && !Number.isNaN(d.getTime())
                ? {
                      day: d.getDate(),
                      weekday: d.toLocaleDateString('en-GB', {
                          weekday: 'short',
                      }),
                  }
                : null,
        time:
            form.start_time && form.end_time
                ? `${clock(form.start_time)} to ${clock(form.end_time)}`
                : 'Choose the time',
        line: [
            label(props.openShifts.branches, form.branch),
            label(props.openShifts.roles, form.role_needed) ?? 'Who is needed?',
            label(props.openShifts.sessions, form.session_type),
        ]
            .filter(Boolean)
            .join(' · '),
        chips,
    };
});
const BAR_HOURS = ['12 AM', '6 AM', '12 PM', '6 PM', '12 AM'];
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .filter((w, i, all) => i === 0 || i === all.length - 1)
        .map((w) => w[0]?.toUpperCase() ?? '')
        .join('');
const waitingAsks = (shift: { asks: { status: string }[] }) =>
    shift.asks.filter((a) => a.status === 'asked').length;
const asksWaiting = computed(() =>
    props.openShifts.open.reduce((sum, s) => sum + waitingAsks(s), 0),
);
const noAsksYet = computed(
    () => props.openShifts.open.filter((s) => s.asks.length === 0).length,
);
const nextShift = computed(() => props.openShifts.open[0] ?? null);
</script>

<template>
    <Head title="Open shifts" />
    <div
        class="flex w-full min-w-0 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-open-shifts"
    >
        <PageHeader eyebrow="Human Capital" title="Open shifts">
            <template #title-extra>
                <HrHubTabs hub="time" current="open-shifts" />
            </template>
            <template v-if="tabs.length > 1" #actions>
                <nav
                    v-if="tabs.length > 1"
                    aria-label="Open shift sections"
                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                >
                    <SlidingPill remember="hr-open-shifts-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            openShifts.tab === t.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-current="
                            openShifts.tab === t.value ? 'page' : undefined
                        "
                        @click="selectTab(t.value)"
                    >
                        {{ t.label }}
                    </button>
                </nav>
            </template>
        </PageHeader>
        <p class="-mt-2 text-[13px] text-muted-foreground">{{ description }}</p>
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

        <!-- Page 77 C: managers see the open shifts at a glance on the blue card (the HR dashboard gradient). -->
        <section
            v-if="openShifts.canManage && openShifts.tab === 'open'"
            aria-labelledby="open-shifts-summary"
            class="relative flex flex-col gap-4 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card sm:flex-row sm:items-center lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
            data-test="open-shifts-hero"
        >
            <span
                class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
                aria-hidden="true"
            />
            <div class="relative flex min-w-0 flex-1 flex-col gap-1">
                <p class="text-sm text-white/85">Shifts that need a locum</p>
                <h2
                    id="open-shifts-summary"
                    class="text-[38px] leading-tight font-bold tracking-tight tabular-nums"
                >
                    {{ openShifts.open.length }}
                    {{
                        openShifts.open.length === 1
                            ? 'open shift'
                            : 'open shifts'
                    }}
                </h2>
                <p v-if="nextShift" class="text-sm text-white/90">
                    Next: {{ nextShift.when }} at {{ nextShift.branch }}
                </p>
                <p v-else class="text-sm text-white/90">
                    Nothing needs a locum right now.
                </p>
                <Button
                    class="mt-3 w-fit bg-white text-[#0062cc] hover:bg-white/90 max-lg:min-h-11"
                    data-test="open-shift-new"
                    @click="startPost"
                    >Post an open shift</Button
                >
            </div>
            <div class="relative flex gap-3">
                <p
                    class="flex min-w-32 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3"
                >
                    <span class="text-xs text-white/85">Asks waiting</span>
                    <span class="text-[26px] font-bold tabular-nums">{{
                        asksWaiting
                    }}</span>
                </p>
                <p
                    class="flex min-w-32 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3"
                >
                    <span class="text-xs text-white/85">No asks yet</span>
                    <span class="text-[26px] font-bold tabular-nums">{{
                        noAsksYet
                    }}</span>
                </p>
            </div>
        </section>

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
                    <div class="flex min-w-0 items-center gap-3">
                        <span
                            v-if="whenParts(s.when)"
                            class="flex w-13 shrink-0 flex-col items-center rounded-[14px] bg-primary/10 py-1.5 leading-tight text-primary"
                            aria-hidden="true"
                            ><span class="text-xl font-bold">{{
                                whenParts(s.when)?.day
                            }}</span
                            ><span class="text-xs font-semibold">{{
                                whenParts(s.when)?.weekday
                            }}</span></span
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
                    <div class="flex min-w-0 items-center gap-3">
                        <span
                            v-if="whenParts(m.when)"
                            class="flex w-13 shrink-0 flex-col items-center rounded-[14px] bg-primary/10 py-1.5 leading-tight text-primary"
                            aria-hidden="true"
                            ><span class="text-xl font-bold">{{
                                whenParts(m.when)?.day
                            }}</span
                            ><span class="text-xs font-semibold">{{
                                whenParts(m.when)?.weekday
                            }}</span></span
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
                class="grid gap-4 lg:grid-cols-[360px_minmax(0,1fr)] lg:items-start"
            >
                <ul
                    class="flex flex-col gap-1 rounded-[26px] bg-card p-2 shadow-card ring-1 ring-foreground/[0.04]"
                    data-test="open-shift-managed"
                    aria-label="Shifts"
                >
                    <li v-for="s in managed" :key="s.id">
                        <button
                            type="button"
                            class="flex min-h-14 w-full items-center gap-3 rounded-[14px] px-3 py-2 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedShift?.id === s.id ? 'row-chosen' : ''
                            "
                            :aria-pressed="selectedShift?.id === s.id"
                            @click="selectedShiftId = s.id"
                        >
                            <span
                                v-if="whenParts(s.when)"
                                class="flex w-13 shrink-0 flex-col items-center rounded-[14px] bg-primary/10 py-1.5 leading-tight text-primary"
                                aria-hidden="true"
                            >
                                <span class="text-xl font-bold">{{
                                    whenParts(s.when)?.day
                                }}</span>
                                <span class="text-xs font-semibold">{{
                                    whenParts(s.when)?.weekday
                                }}</span>
                            </span>
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span
                                    class="truncate text-sm"
                                    :class="
                                        selectedShift?.id === s.id
                                            ? 'font-semibold'
                                            : 'font-medium'
                                    "
                                    >{{
                                        whenParts(s.when)?.time ?? s.when
                                    }}</span
                                >
                                <span
                                    class="truncate text-[12.5px] text-muted-foreground"
                                    >{{ s.branch }} · {{ s.roleLabel }}</span
                                >
                            </span>
                            <span
                                v-if="s.status === 'open'"
                                class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :class="
                                    waitingAsks(s) > 0
                                        ? 'bg-warning-wash text-warning'
                                        : 'bg-muted text-muted-foreground'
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
                <article
                    v-if="selectedShift"
                    :key="selectedShift.id"
                    class="flex flex-col gap-3 rounded-[26px] bg-card p-5 shadow-card ring-1 ring-foreground/[0.04]"
                >
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <p
                                class="flex flex-wrap items-center gap-2 text-[17px] font-semibold"
                            >
                                <span>{{ selectedShift.when }}</span>
                                <StatusBadge
                                    :status="selectedShift.status"
                                    :label="
                                        selectedShift.status === 'open'
                                            ? 'Open'
                                            : selectedShift.needsPosting
                                              ? 'Needs posting again'
                                              : selectedShift.status ===
                                                  'filled'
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
                        <Button
                            v-if="selectedShift.status === 'open'"
                            variant="ghost"
                            class="text-destructive hover:bg-destructive/10 hover:text-destructive max-lg:min-h-11"
                            :aria-label="`Withdraw the shift on ${selectedShift.when}`"
                            data-test="open-shift-withdraw"
                            @click="withdrawing.shift = selectedShift"
                            >Withdraw shift</Button
                        >
                    </div>
                    <!-- prettier-ignore -->
                    <p v-if="selectedShift.needsPosting" class="text-sm text-muted-foreground" data-test="open-shift-needs-posting">
                        The roster no longer has this shift for the
                        confirmed locum. Post it again if it is still
                        needed.
                    </p>

                    <div
                        v-if="barStyle(selectedShift.when)"
                        data-test="open-shift-day-bar"
                        aria-hidden="true"
                    >
                        <div class="relative h-8 rounded-[10px] bg-muted">
                            <span
                                class="absolute inset-y-1.5 rounded-md bg-primary"
                                :style="barStyle(selectedShift.when)"
                            />
                        </div>
                        <div
                            class="mt-1 flex justify-between text-xs text-muted-foreground"
                        >
                            <span v-for="(h, i) in BAR_HOURS" :key="i">{{
                                h
                            }}</span>
                        </div>
                    </div>

                    <h3 class="mt-1 text-sm font-semibold">Locums who asked</h3>
                    <p
                        v-if="selectedShift.asks.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No locum has asked yet.
                    </p>
                    <ul v-else class="flex flex-col divide-y divide-border/60">
                        <li
                            v-for="a in selectedShift.asks"
                            :key="a.id"
                            class="flex flex-col gap-2 py-3 text-sm sm:flex-row sm:items-center"
                            data-test="open-shift-ask-row"
                        >
                            <div class="flex min-w-0 flex-1 items-center gap-3">
                                <span
                                    class="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-bold text-primary"
                                    aria-hidden="true"
                                    >{{ initials(a.locum) }}</span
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
                                </div>
                            </div>
                            <div
                                v-if="
                                    a.status === 'asked' &&
                                    selectedShift.status === 'open'
                                "
                                class="flex flex-wrap gap-2"
                            >
                                <Button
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
                                    variant="secondary"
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
                        </li>
                    </ul>
                    <p
                        v-if="
                            selectedShift.status === 'open' &&
                            selectedShift.asks.length > 1
                        "
                        class="text-xs text-muted-foreground"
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

        <!-- Post an open shift. Page 78 C (owner, 9 Dec 2026): a live preview band, then Who and When cards; Cancel and Post stay at the bottom. -->
        <Sheet v-model:open="form.open">
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto sm:max-w-lg"
                data-test="open-shift-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>Post an open shift</SheetTitle>
                    <SheetDescription class="sr-only"
                        >Locums at the branch can ask for it.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="open-shift-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="submit"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <!-- The shift as locums will see it; it follows the form. -->
                    <div
                        class="flex items-center gap-3 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        aria-live="polite"
                        data-test="open-shift-preview"
                    >
                        <div
                            v-if="preview.tile"
                            class="flex min-w-12 flex-col items-center rounded-[14px] bg-white/[0.18] px-2.5 py-1.5 leading-tight"
                        >
                            <span class="text-xl font-bold tabular-nums">{{
                                preview.tile.day
                            }}</span>
                            <span class="text-xs">{{
                                preview.tile.weekday
                            }}</span>
                        </div>
                        <div class="flex min-w-0 flex-col gap-0.5">
                            <p class="text-base font-semibold tabular-nums">
                                {{ preview.time }}
                            </p>
                            <p class="truncate text-[12.5px] text-white/85">
                                {{ preview.line }}
                            </p>
                            <p class="mt-1 flex flex-wrap gap-1.5">
                                <span
                                    v-for="c in preview.chips"
                                    :key="c"
                                    class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                    >{{ c }}</span
                                >
                            </p>
                        </div>
                    </div>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div class="flex flex-col gap-1.5">
                            <p
                                id="open-shift-role-label"
                                class="text-[12.5px] font-medium"
                            >
                                Who is needed
                            </p>
                            <div
                                class="relative grid grid-cols-2 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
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
                                class="relative inline-flex w-fit max-w-full flex-wrap rounded-full bg-muted p-[3px]"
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
                                @update:model-value="
                                    (v) => (form.branch = String(v))
                                "
                            />
                            <InputError :message="errors.branch_id" />
                        </div>
                    </section>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div class="flex flex-col gap-1.5">
                            <Label for="open-shift-date">Date</Label>
                            <DateField
                                id="open-shift-date"
                                v-model="form.date"
                                :min="openShifts.today"
                                :aria-invalid="errors.date ? 'true' : undefined"
                            />
                            <InputError :message="errors.date" />
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="flex flex-col gap-1.5">
                                <Label for="open-shift-start">Start</Label>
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
                                <Label for="open-shift-end">End</Label>
                                <Input
                                    id="open-shift-end"
                                    v-model="form.end_time"
                                    type="time"
                                    class="max-lg:min-h-11"
                                    :aria-invalid="
                                        errors.end_time ? 'true' : undefined
                                    "
                                />
                                <InputError :message="errors.end_time" />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="flex flex-col gap-1.5">
                                <Label id="open-shift-session-label"
                                    >Session</Label
                                >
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
                                        errors.break_minutes
                                            ? 'true'
                                            : undefined
                                    "
                                />
                                <InputError :message="errors.break_minutes" />
                            </div>
                        </div>
                    </section>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="open-shift-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="form.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="open-shift-form"
                        class="min-h-11 flex-[2]"
                        :disabled="form.processing || missing !== null"
                        :title="missing ?? undefined"
                        data-test="open-shift-save"
                        >{{
                            form.processing ? 'Posting…' : 'Post open shift'
                        }}</Button
                    >
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>
