<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { PhoneCall, Search, Volume2, VolumeX } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import MySalesTarget from '@/components/billing/MySalesTarget.vue';
import InputError from '@/components/InputError.vue';
import PatientBoard from '@/components/patient-board/PatientBoard.vue';
import VisitCancellationDialog from '@/components/patient-board/VisitCancellationDialog.vue';
import CallNextControl from '@/components/queue/CallNextControl.vue';
import QueueCallDialog from '@/components/queue/QueueCallDialog.vue';
import RedZoneAlertBanner from '@/components/queue/RedZoneAlertBanner.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import { useCallReadinessAlerts } from '@/composables/useCallReadinessAlerts';
import { useTreatmentDoneAlerts } from '@/composables/useTreatmentDoneAlerts';
import { completedShownLine, servingShownLine } from '@/lib/completed-tab';
import { formatDate } from '@/lib/presentation';
import {
    applyQueueFilters,
    clearQueueFilters,
    createQueuePollingLifecycle,
    emptyQueueFilters,
    mergeQueuePollSnapshot,
    queuePollPayload,
    queueVisibleError,
} from '@/lib/queue-polling';
import {
    queuePresentationLabel,
    servingDurationLabel,
    waitingDurationLabel,
} from '@/lib/r1c2-presentation';
import { treatmentMinutes } from '@/lib/treatment-progress';
import type {
    PatientBoardRow,
    QueuePollSnapshot,
    QueueRow,
    QueueSnapshot,
} from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Consultation', href: '/queue' }] },
});

const props = defineProps<{
    snapshot: QueueSnapshot;
    treatmentRooms?: Array<{ id: number; name: string }>;
    roomChoice?: {
        rooms: Array<{ id: number; name: string }>;
        currentRoomId: number | null;
        operationalDate: string;
    } | null;
    mySalesTarget?:
        InstanceType<typeof MySalesTarget>['$props']['target'] | null;
    /** Drawn behind a pop-up (BoardDialogFrame): no polling, alerts or sound. */
    backdrop?: boolean;
}>();
const roomSaving = ref(false);
const callNextOpen = ref(false);
// Demo MyQueue: the doctor's room today beside the branch in the title row, and the "Hide helpful info" button on the
// search row. Display only.
const myRoomName = computed(
    () =>
        props.roomChoice?.rooms.find(
            (room) => room.id === props.roomChoice?.currentRoomId,
        )?.name ?? null,
);
const roomError = ref('');
const roomOptions = computed(() => [
    { value: '', label: 'Not chosen' },
    ...(props.roomChoice?.rooms ?? []).map((room) => ({
        value: room.id,
        label: room.name,
    })),
]);
const chooseRoom = (value: string | number) => {
    if (value === (props.roomChoice?.currentRoomId ?? '')) {
        return;
    }

    roomSaving.value = true;
    roomError.value = '';
    router.put(
        '/queue/room',
        {
            branch_room_id: value === '' ? null : Number(value),
            expected_branch_id: live.value.branch.id,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                roomError.value =
                    errors.branch_room_id ??
                    errors.expected_branch_id ??
                    'The room could not be saved. Reload and try again.';
            },
            onFinish: () => (roomSaving.value = false),
        },
    );
};
type QueueTab = 'all' | 'waiting' | 'serving' | 'held' | 'removed';
// "On Hold" is a view of the serving list (the server returns serving entries for it), so it asks for status serving.
const statusForTab = (tab: QueueTab) =>
    tab === 'all' ? '' : tab === 'held' ? 'serving' : tab;
const tabs = computed<
    Array<{
        value: QueueTab;
        label: string;
        count?: number;
        badge?: { text: string; srLabel: string };
    }>
>(() => [
    { value: 'all', label: 'All active', count: live.value.tabCounts?.all },
    {
        value: 'waiting',
        label: 'Waiting',
        count: live.value.tabCounts?.waiting,
    },
    {
        value: 'serving',
        label: 'Serving Now',
        count: live.value.tabCounts?.serving,
    },
    {
        value: 'held',
        label: 'On Hold',
        count: live.value.heldCount ?? 0,
    },
    {
        value: 'removed',
        label: 'Consultation Completed',
        count: live.value.tabCounts?.removed,
        // Q-15: the doctor's own medicine checks waiting (only when above 0; not a second control, the tab is the control).
        badge:
            (live.value.checksWaiting ?? 0) > 0
                ? {
                      text: `${live.value.checksWaiting} to check`,
                      srLabel: `${live.value.checksWaiting} medicine ${live.value.checksWaiting === 1 ? 'check' : 'checks'} waiting for you`,
                  }
                : undefined,
    },
]);
const live = ref(props.snapshot);
const readyAlerts = useCallReadinessAlerts(true);
// Q-2: the attending doctor (own queue) is told when a treatment step is done.
const treatmentAlerts = useTreatmentDoneAlerts(true);
const page = usePage();
const activeTab = ref<QueueTab>('all');
// Q-5: the Completed tab lists the latest 25 entries; its count is every completed entry at the branch.
const completedLine = computed(() =>
    completedShownLine(
        activeTab.value,
        live.value.removed.length,
        live.value.tabCounts?.removed,
    ),
);
// Q-5b: the Serving Now tab lists the latest 25 serving entries; its count is every serving entry.
const servingLine = computed(() =>
    servingShownLine(
        activeTab.value,
        live.value.serving.length,
        live.value.tabCounts?.serving,
    ),
);
const isRefreshing = ref(false);
const isApplyingFilters = ref(false);
const draftValidationError = ref('');
const operationalError = ref('');
const error = computed(() =>
    queueVisibleError(draftValidationError.value, operationalError.value),
);
const busyKey = ref<string | null>(null);
const cancellationRow = ref<PatientBoardRow | null>(null);
const cancelOpen = ref(false);
const callRow = ref<PatientBoardRow | null>(null);
const callOpen = ref(false);
const draftFilters = reactive(emptyQueueFilters());
const appliedFilters = reactive(emptyQueueFilters());
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
let pollTimer: ReturnType<typeof setTimeout> | undefined;
let clockTimer: ReturnType<typeof setInterval> | undefined;
let controller: AbortController | undefined;
let activeRefresh: Promise<void> | undefined;
let failures = 0;
const pollingLifecycle = createQueuePollingLifecycle();
const receivedAt = ref(Date.now());
const clockNow = ref(Date.now());

watch(
    () => props.snapshot,
    (snapshot) => {
        if (live.value.branch.id !== snapshot.branch.id) {
            readyAlerts.reset();
            treatmentAlerts.reset();
        }

        live.value = snapshot;
        receivedAt.value = Date.now();
    },
);
const effectiveNowMs = () => {
    void clockNow.value;

    return Date.parse(live.value.serverNow) + (Date.now() - receivedAt.value);
};
const elapsedMinutes = (row: QueueRow) => {
    const effectiveNow = effectiveNowMs();
    const start =
        row.status === 'serving' && row.calledAt ? row.calledAt : row.queuedAt;
    const minutes = Math.max(
        0,
        Math.floor((effectiveNow - Date.parse(start)) / 60_000),
    );

    return minutes;
};
const doctorOptions = computed(() => [
    { value: '', label: 'All doctors' },
    ...live.value.doctors.map((doctor) => ({
        value: doctor.id,
        label: doctor.name,
    })),
]);
const urgencyOptions = [
    { value: '', label: 'All urgency' },
    { value: 'urgent', label: 'Urgent' },
    { value: 'normal', label: 'Normal' },
];
const sourceRows = computed<QueueRow[]>(() => {
    if (activeTab.value === 'removed') {
        return live.value.removed;
    }

    if (activeTab.value === 'serving') {
        return live.value.serving;
    }

    if (activeTab.value === 'held') {
        return live.value.serving.filter((row) => row.isHeld);
    }

    if (activeTab.value === 'waiting') {
        return [...live.value.carryOver.data, ...live.value.waiting.data];
    }

    return [
        ...live.value.carryOver.data,
        ...live.value.waiting.data,
        ...live.value.serving,
    ];
});
const compactTime = (value: string) => {
    const [hour, minute] = value.split(':').map(Number);

    if (hour === undefined || minute === undefined) {
        return value;
    }

    return new Intl.DateTimeFormat('en-MY', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: 'UTC',
    })
        .format(new Date(Date.UTC(2000, 0, 1, hour, minute)))
        .replace(/\b(am|pm)\b/gi, (period) => period.toUpperCase());
};
const toBoardRow = (row: QueueRow): PatientBoardRow => ({
    key: `${row.operationalDate}-${row.queueNumber}`,
    canWhatsapp: row.canWhatsapp,
    callHold: row.callHold,
    triage: row.triage,
    triageViewUrl: row.triageViewUrl ?? null,
    treatmentProgress: row.treatmentProgress ?? null,
    treatmentMinutes: treatmentMinutes(row.treatmentProgress, effectiveNowMs()),
    patientName: row.patientName,
    patientNumber: row.patientNumber,
    visitNumber: row.visitNumber,
    queueNumber: row.queueNumber,
    arrivedDate: formatDate(row.operationalDate),
    arrivedTime: compactTime(row.queuedTime),
    visitNotes: row.visitReasonExcerpt,
    doctorName: row.doctorName,
    coverageLabel: row.coverageLabel,
    panelNote: row.panelNote,
    durationLabel: row.isHeld
        ? `Held ${row.heldMinutes} min`
        : row.status === 'serving'
          ? servingDurationLabel(elapsedMinutes(row))
          : row.status === 'waiting'
            ? waitingDurationLabel(elapsedMinutes(row))
            : '—',
    waitingMinutes:
        !row.isHeld && row.status === 'waiting' ? elapsedMinutes(row) : null,
    priority: row.priority,
    returnedFromDispensary: row.returnedFromDispensary,
    dispensaryCheckWaiting: row.dispensaryCheckWaiting,
    statusLabel: row.isHeld
        ? row.isHeldTooLong
            ? 'On Hold · 30+ min'
            : 'On Hold'
        : row.status === 'waiting' &&
            row.operationalDate !== live.value.operationalDate
          ? 'Waiting · carry-over'
          : queuePresentationLabel(row),
    statusTone: row.isHeld
        ? 'held'
        : row.status === 'serving'
          ? 'serving'
          : row.status === 'waiting'
            ? 'waiting'
            : 'removed',
    can: {
        viewPatient: row.can.viewPatient,
        update: row.can.update,
        cancel: row.can.cancel,
        sendToWaiting: false,
        call: row.canCall && row.status === 'waiting',
        recall: row.canCall && row.status === 'serving' && !row.isHeld,
        callTreatment:
            row.canCall &&
            row.status === 'serving' &&
            !row.isHeld &&
            (props.treatmentRooms?.length ?? 0) > 0,
        openConsultation: row.canOpenEncounter,
    },
    source: row,
});
const boardRows = computed<PatientBoardRow[]>(() =>
    sourceRows.value.map(toBoardRow),
);
// The urgency pills apply at once, like the Registration board's filters.
const chooseUrgency = (value: string) => {
    draftFilters.priority = value as typeof draftFilters.priority;
    void applyFilters();
};

const schedule = () => {
    if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = undefined;
    }

    if (!pollingLifecycle.canRun() || document.hidden) {
        return;
    }

    pollTimer = setTimeout(
        () => {
            pollTimer = undefined;

            if (!pollingLifecycle.canRun()) {
                return;
            }

            refresh(
                live.value.waiting.currentPage,
                live.value.carryOver.currentPage,
            );
        },
        failures ? Math.min(30_000, 3_000 * 2 ** Math.min(failures, 3)) : 3_000,
    );
};
const refresh = (page = 1, carryPage = 1, reschedule = true) => {
    if (!pollingLifecycle.canRun()) {
        return Promise.resolve();
    }

    if (activeRefresh || document.hidden) {
        if (reschedule) {
            schedule();
        }

        return activeRefresh ?? Promise.resolve();
    }

    const request = new AbortController();
    const requestGeneration = pollingLifecycle.currentGeneration();
    const operation = (async () => {
        isRefreshing.value = true;
        operationalError.value = '';
        controller = request;

        try {
            const response = await fetch('/queue/search', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                signal: request.signal,
                body: JSON.stringify(
                    queuePollPayload(appliedFilters, page, carryPage),
                ),
            });
            const payload = await response.json();

            if (!pollingLifecycle.accepts(requestGeneration)) {
                return;
            }

            if (!response.ok) {
                const validationErrors = payload.errors as
                    Record<string, string[]> | undefined;
                operationalError.value = validationErrors
                    ? Object.values(validationErrors)[0]?.[0]
                    : payload.message;

                throw new Error('Queue snapshot rejected.');
            }

            live.value = mergeQueuePollSnapshot(
                live.value,
                payload as QueuePollSnapshot,
            );
            receivedAt.value = Date.now();
            failures = 0;
            await readyAlerts
                .poll(live.value.branch.id, request.signal)
                .catch(() => undefined);

            if (live.value.scope === 'own') {
                await treatmentAlerts
                    .poll(live.value.branch.id, request.signal)
                    .catch(() => undefined);
            }
        } catch (caught) {
            if (
                pollingLifecycle.accepts(requestGeneration) &&
                !(
                    caught instanceof DOMException &&
                    caught.name === 'AbortError'
                )
            ) {
                failures += 1;
                operationalError.value ||=
                    'Live Queue could not be refreshed. Retrying…';
            }
        } finally {
            if (controller === request) {
                controller = undefined;

                if (pollingLifecycle.canRun()) {
                    isRefreshing.value = false;
                }
            }

            if (reschedule && pollingLifecycle.accepts(requestGeneration)) {
                schedule();
            }
        }
    })();
    activeRefresh = operation;
    void operation.finally(() => {
        if (activeRefresh === operation) {
            activeRefresh = undefined;
        }
    });

    return operation;
};
const replaceAppliedRefresh = async (prepare: () => void) => {
    const generation = pollingLifecycle.invalidate();
    const obsoleteRefresh = activeRefresh;
    controller?.abort();
    prepare();
    isApplyingFilters.value = true;

    try {
        if (obsoleteRefresh) {
            await obsoleteRefresh;
        }

        if (!pollingLifecycle.accepts(generation)) {
            return;
        }

        await refresh(1, 1, false);
    } finally {
        if (pollingLifecycle.accepts(generation)) {
            isApplyingFilters.value = false;
            schedule();
        }
    }
};
const chooseDoctor = (doctorId: string | number) => {
    draftFilters.doctor_id = doctorId as typeof draftFilters.doctor_id;
    applyFilters();
};
const applyFilters = () => {
    const candidate = { ...draftFilters };
    const validationError = applyQueueFilters(candidate, { ...appliedFilters });

    if (validationError) {
        draftValidationError.value = validationError;

        return;
    }

    draftValidationError.value = '';

    return replaceAppliedRefresh(() => {
        applyQueueFilters(draftFilters, appliedFilters);
    });
};
const selectTab = (tab: QueueTab) => {
    activeTab.value = tab;
    const status = statusForTab(tab);
    void replaceAppliedRefresh(() => {
        draftFilters.status = status;
        appliedFilters.status = status;
    });
};
const tabStrip = useTemplateRef<HTMLElement>('tabStrip');
/** DD-30: on a phone the strip scrolls, so bring a part-hidden chosen tab fully into view (sideways only). */
const revealSelectedTab = async () => {
    await nextTick();
    const nav = tabStrip.value?.querySelector<HTMLElement>('[role="tablist"]');
    const tab = nav?.querySelector<HTMLElement>('[aria-selected="true"]');

    if (!nav || !tab) {
        return;
    }

    const navBox = nav.getBoundingClientRect();
    const tabBox = tab.getBoundingClientRect();

    if (tabBox.left < navBox.left) {
        nav.scrollLeft -= navBox.left - tabBox.left;
    } else if (tabBox.right > navBox.right) {
        nav.scrollLeft += tabBox.right - navBox.right;
    }
};
/** DD-30 (Daniel): fade the strip's right edge while more tabs are hidden to the right. */
const moreTabsRight = ref(false);
const tabNav = () =>
    tabStrip.value?.querySelector<HTMLElement>('[role="tablist"]') ?? null;
const updateTabFade = () => {
    const nav = tabNav();

    moreTabsRight.value =
        nav !== null &&
        nav.scrollWidth > nav.clientWidth + 1 &&
        nav.scrollLeft + nav.clientWidth < nav.scrollWidth - 1;
};
let tabResizeObserver: ResizeObserver | undefined;
watch(tabs, () => void nextTick(updateTabFade), { deep: true });
const selectOperationalTab = (value: string) => {
    selectTab(value as QueueTab);
    void revealSelectedTab().then(updateTabFade);
};
const clearFilters = () => {
    void replaceAppliedRefresh(() => {
        draftValidationError.value = '';
        clearQueueFilters(
            draftFilters,
            appliedFilters,
            statusForTab(activeTab.value),
        );
    });
};
const source = (row: PatientBoardRow) => row.source as QueueRow;
const requestCall = (row: PatientBoardRow) => {
    if (busyKey.value !== null) {
        return;
    }

    operationalError.value = '';
    callRow.value = row;
    callOpen.value = true;
};
const recall = (row: PatientBoardRow) => {
    if (busyKey.value !== null) {
        return;
    }

    busyKey.value = row.key;
    operationalError.value = '';
    router.patch(
        `/visits/${encodeURIComponent(row.visitNumber)}/queue/recall`,
        {
            expected_branch_id: live.value.branch.id,
            queue_lock_version: source(row).queueLockVersion,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                operationalError.value =
                    Object.values(errors)[0] ??
                    'The patient could not be called again.';
            },
            onFinish: () => {
                busyKey.value = null;
            },
        },
    );
};
// Calls a serving patient to a treatment room on the TV; the consultation stays with the doctor.
const treatmentRow = ref<PatientBoardRow | null>(null);
const treatmentRoomId = ref<string | number>('');
const treatmentError = ref('');
const openTreatmentCall = (row: PatientBoardRow) => {
    treatmentRow.value = row;
    treatmentError.value = '';
    treatmentRoomId.value =
        props.treatmentRooms?.length === 1 ? props.treatmentRooms[0].id : '';
};
const submitTreatmentCall = () => {
    const row = treatmentRow.value;

    if (row === null || treatmentRoomId.value === '') {
        treatmentError.value = 'Choose a treatment room.';

        return;
    }

    busyKey.value = row.key;
    router.patch(
        `/visits/${encodeURIComponent(row.visitNumber)}/queue/treatment-call`,
        {
            expected_branch_id: live.value.branch.id,
            queue_lock_version: source(row).queueLockVersion,
            branch_room_id: treatmentRoomId.value,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (treatmentRow.value = null),
            onError: (errors) => {
                treatmentError.value =
                    Object.values(errors)[0] ??
                    'The patient could not be called to the treatment room.';
            },
            onFinish: () => {
                busyKey.value = null;
            },
        },
    );
};
// Q-4: re-poll with the applied filters (keeps the current pages) so Call next sees the latest next patient.
const refreshBoard = () =>
    refresh(
        live.value.waiting.currentPage,
        live.value.carryOver.currentPage,
        false,
    );
const finishCall = () => {
    void refresh(1, 1, false).finally(schedule);
};
const openConsultation = (row: PatientBoardRow) => {
    const entry = source(row);

    if (entry.status === 'removed') {
        // Existing authorized read-only entry; never restart a removed Queue.
        router.get(`/visits/${encodeURIComponent(row.visitNumber)}/encounter`);

        return;
    }

    busyKey.value = row.key;
    router.post(
        `/visits/${encodeURIComponent(row.visitNumber)}/encounter`,
        {
            expected_branch_id: live.value.branch.id,
            visit_lock_version: entry.visitLockVersion,
            queue_lock_version: entry.queueLockVersion,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                operationalError.value =
                    Object.values(errors)[0] ??
                    'The consultation could not be opened.';
            },
            onFinish: () => {
                busyKey.value = null;
            },
        },
    );
};
const requestCancellation = (row: PatientBoardRow) => {
    cancellationRow.value = row;
    cancelOpen.value = true;
};
const handleVisibility = () => {
    if (!pollingLifecycle.canRun()) {
        return;
    }

    if (document.hidden) {
        pollingLifecycle.invalidate();

        if (pollTimer) {
            clearTimeout(pollTimer);
            pollTimer = undefined;
        }

        controller?.abort();
    } else {
        failures = 0;
        void replaceAppliedRefresh(() => undefined);
    }
};
onMounted(() => {
    if (props.backdrop) {
        return;
    }

    pollingLifecycle.mount();
    document.addEventListener('visibilitychange', handleVisibility);
    clockTimer = setInterval(() => (clockNow.value = Date.now()), 60_000);
    schedule();
    const nav = tabNav();

    nav?.addEventListener('scroll', updateTabFade, { passive: true });

    if (nav && typeof ResizeObserver !== 'undefined') {
        tabResizeObserver = new ResizeObserver(updateTabFade);
        tabResizeObserver.observe(nav);
    }

    updateTabFade();
});
onBeforeUnmount(() => {
    tabNav()?.removeEventListener('scroll', updateTabFade);
    tabResizeObserver?.disconnect();
    pollingLifecycle.dispose();
    document.removeEventListener('visibilitychange', handleVisibility);

    if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = undefined;
    }

    if (clockTimer) {
        clearInterval(clockTimer);
    }

    controller?.abort();
});
</script>

<template>
    <Head title="Consultation" />
    <main class="flex w-full flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8">
        <!-- Clean Look: visible page header (PageHeader classes). Demo MyQueue: on the doctor's own queue the branch and the
             doctor's room today sit beside the title; the branch board keeps the branch under the title. -->
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
                <h1
                    class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
                >
                    Consultation queue
                </h1>
                <p
                    class="text-[13px] text-muted-foreground"
                    data-testid="queue-subtitle"
                >
                    {{ live.branch.name
                    }}<template v-if="live.scope === 'own' && myRoomName">
                        · {{ myRoomName }}</template
                    >
                </p>
            </div>
        </header>
        <!-- Clinic operation build (owner, 19-20 Dec 2026, from the prototype): the Consultation queue looks like the
             Registration board. One card holds the status pills with Call next and the sound beside them, then the search
             and the urgency pills; the quiet rows open the visit pop-up. The doctor sees the same board with their own
             patients and their room today; there is no right column and no dark island. -->
        <RedZoneAlertBanner
            v-if="
                !backdrop &&
                (page.props.auth.permissions.includes('queue.call.own') ||
                    page.props.auth.permissions.includes(
                        'visits.triage.record.branch',
                    ))
            "
            :branch-id="live.branch.id"
        />
        <MySalesTarget v-if="mySalesTarget" :target="mySalesTarget" />
        <div
            class="flex flex-col gap-3 rounded-2xl bg-card p-3 shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="queue-filter-card"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div
                    ref="tabStrip"
                    class="min-w-0"
                    data-testid="queue-tab-strip"
                >
                    <OperationalTabs
                        :model-value="activeTab"
                        variant="segmented"
                        label="Consultation Queue status"
                        :tabs="tabs"
                        @update:model-value="selectOperationalTab"
                    />
                </div>
                <div
                    class="flex flex-wrap items-center gap-2"
                    data-testid="my-queue-tools"
                >
                    <div
                        v-if="roomChoice"
                        class="flex items-center"
                        data-testid="doctor-room-choice"
                    >
                        <span id="doctor-room-label" class="sr-only"
                            >My room today</span
                        >
                        <OperationalSelect
                            :model-value="roomChoice.currentRoomId ?? ''"
                            label="My room today"
                            labelledby="doctor-room-label"
                            placeholder="My room today…"
                            :options="roomOptions"
                            :disabled="
                                roomSaving || roomChoice.rooms.length === 0
                            "
                            trigger-class="h-10 w-52 rounded-full"
                            @update:model-value="chooseRoom"
                        />
                    </div>
                    <!-- The doctor calls their own next patient here; the branch board picks the doctor in a pop-up. -->
                    <div
                        v-if="
                            live.scope === 'own' &&
                            live.callNext &&
                            activeTab !== 'held'
                        "
                        class="[&_[data-testid=call-next-button]]:h-10 [&_[data-testid=call-next-button]]:rounded-full [&_[data-testid=call-next-reason]]:max-w-56"
                    >
                        <CallNextControl
                            :block="live.callNext"
                            :branch-id="live.branch.id"
                            :busy="busyKey !== null"
                            :refresh="refreshBoard"
                            @processing="busyKey = $event ? 'call-next' : null"
                        />
                    </div>
                    <Button
                        v-else-if="live.scope === 'branch' && live.callNext"
                        type="button"
                        class="h-10 rounded-full"
                        data-testid="call-next-open"
                        @click="callNextOpen = true"
                    >
                        <PhoneCall class="size-4" />Call next
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-10 rounded-full"
                        :aria-pressed="readyAlerts.chimeEnabled.value"
                        :aria-label="
                            readyAlerts.chimeEnabled.value
                                ? 'Notification sound: On'
                                : 'Notification sound: Off'
                        "
                        :title="
                            readyAlerts.chimeEnabled.value
                                ? 'Notification sound: On'
                                : 'Notification sound: Off'
                        "
                        @click="readyAlerts.toggleChime"
                    >
                        <Volume2
                            v-if="readyAlerts.chimeEnabled.value"
                            class="size-[18px] text-primary"
                        />
                        <VolumeX
                            v-else
                            class="size-[18px] text-muted-foreground"
                        />
                    </Button>
                </div>
            </div>
            <p
                v-if="roomChoice && roomChoice.rooms.length === 0"
                class="text-xs text-muted-foreground"
            >
                No consultation rooms are set up for this branch yet. Ask a
                supervisor to add them in Display settings.
            </p>
            <p
                v-else-if="roomChoice && roomChoice.currentRoomId === null"
                class="rounded-[10px] bg-warning/10 px-3 py-1.5 text-xs text-warning-strong"
            >
                Choose your room before calling. Call In stays blocked until you
                do, so the TV can tell patients where to go.
            </p>
            <InputError :message="roomError" />
            <form
                id="queue-filters"
                class="flex flex-wrap items-center gap-2"
                @submit.prevent="applyFilters"
            >
                <label class="relative min-w-0 flex-[1_1_220px]"
                    ><span class="sr-only"
                        >Search patients or queue numbers</span
                    ><Search
                        class="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" /><input
                        v-model="draftFilters.query"
                        type="search"
                        autocomplete="off"
                        class="h-10 w-full rounded-full border border-input bg-card pr-3 pl-10 text-[13px] transition-colors outline-none focus:border-ring/40 focus:ring-2 focus:ring-ring/25 max-lg:h-11"
                        placeholder="Patient or exact Queue number"
                /></label>
                <div
                    role="group"
                    aria-label="Urgency"
                    class="relative inline-flex items-center gap-0.5 rounded-full bg-muted p-1"
                >
                    <SlidingPill />
                    <button
                        v-for="option in urgencyOptions"
                        :key="option.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-3 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-pressed:text-foreground lg:min-h-8"
                        :aria-pressed="
                            draftFilters.priority === option.value
                                ? 'true'
                                : 'false'
                        "
                        :disabled="isApplyingFilters"
                        @click="chooseUrgency(option.value)"
                    >
                        {{ option.value ? option.label : 'All' }}
                    </button>
                </div>
                <Button
                    v-if="draftFilters.query || draftFilters.priority"
                    type="button"
                    size="sm"
                    variant="ghost"
                    class="rounded-full max-lg:min-h-11"
                    @click="clearFilters"
                    >Reset</Button
                >
                <InputError class="basis-full" :message="error" />
            </form>
            <!-- prettier-ignore -->
            <p
                v-if="activeTab === 'held'"
                class="rounded-[10px] bg-muted px-3 py-1.5 text-[13px]"
                data-testid="held-call-next-note"
            >
                Call next is not offered on this tab. Choose Waiting to
                call the next patient.
            </p>
        </div>
        <section
            id="queue-board-card"
            class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
        >
            <div
                class="flex flex-col gap-1 px-4 py-2 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between"
            >
                <span class="flex flex-wrap gap-x-3"
                    ><span
                        >{{ boardRows.length }} visible
                        {{ boardRows.length === 1 ? 'entry' : 'entries' }}</span
                    ><span v-if="live.scope === 'branch'">Branch scope</span
                    ><span data-testid="queue-live-hint"
                        >Urgent first, then by arrival ·
                        {{
                            isApplyingFilters || isRefreshing
                                ? 'Refreshing…'
                                : 'Live · every 3 seconds'
                        }}</span
                    ></span
                >
                <!-- prettier-ignore -->
                <span
                    v-if="activeTab === 'held'"
                    data-testid="held-resume-note"
                    >Resume a held consultation from its consultation
                    page.</span
                >
            </div>
            <PatientBoard
                :branch-id="live.branch.id"
                from="queue"
                :rows="boardRows"
                layout="rows"
                :busy-key="busyKey"
                @call="requestCall"
                @recall="recall"
                @call-treatment="openTreatmentCall"
                @open-consultation="openConsultation"
                @cancel="requestCancellation"
            />
            <p
                v-if="completedLine"
                class="border-t px-4 py-2 text-xs text-muted-foreground"
                data-testid="completed-shown-count"
            >
                {{ completedLine }}
            </p>
            <p
                v-if="servingLine"
                class="border-t px-4 py-2 text-xs text-muted-foreground"
                data-testid="serving-shown-count"
            >
                {{ servingLine }}
            </p>
            <div
                v-if="
                    (activeTab === 'all' || activeTab === 'waiting') &&
                    (live.waiting.lastPage > 1 || live.carryOver.lastPage > 1)
                "
                class="flex flex-wrap justify-end gap-2 border-t p-3"
            >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="live.waiting.currentPage === 1 || isRefreshing"
                    @click="
                        refresh(
                            live.waiting.currentPage - 1,
                            live.carryOver.currentPage,
                        )
                    "
                    >Previous today</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="
                        live.waiting.currentPage === live.waiting.lastPage ||
                        isRefreshing
                    "
                    @click="
                        refresh(
                            live.waiting.currentPage + 1,
                            live.carryOver.currentPage,
                        )
                    "
                    >Next today</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="live.carryOver.currentPage === 1 || isRefreshing"
                    @click="
                        refresh(
                            live.waiting.currentPage,
                            live.carryOver.currentPage - 1,
                        )
                    "
                    >Previous carry-over</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="
                        live.carryOver.currentPage ===
                            live.carryOver.lastPage || isRefreshing
                    "
                    @click="
                        refresh(
                            live.waiting.currentPage,
                            live.carryOver.currentPage + 1,
                        )
                    "
                    >Next carry-over</Button
                >
            </div>
        </section>
        <!-- The branch board's Call next: pick the doctor, then Call next names the patient and asks to confirm. -->
        <Dialog v-model:open="callNextOpen">
            <DialogContent class="sm:max-w-[440px]">
                <DialogHeader>
                    <DialogTitle>Call next</DialogTitle>
                    <DialogDescription
                        >Today before carry-over, urgent first, not-ready
                        skipped.</DialogDescription
                    >
                </DialogHeader>
                <div
                    role="group"
                    aria-label="Doctor"
                    class="relative flex flex-col gap-0.5 rounded-[22px] bg-muted p-1"
                    data-testid="call-next-doctors"
                >
                    <SlidingPill />
                    <button
                        v-for="option in doctorOptions"
                        :key="option.value"
                        type="button"
                        class="inline-flex min-h-11 w-full cursor-pointer items-center justify-start gap-1.5 truncate rounded-full px-3.5 text-left text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        :class="
                            draftFilters.doctor_id === option.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="draftFilters.doctor_id === option.value"
                        :disabled="isApplyingFilters"
                        @click="chooseDoctor(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <div
                    v-if="live.callNext"
                    class="[&_[data-testid=call-next-button]]:w-full [&_[data-testid=call-next]]:flex-col [&_[data-testid=call-next]]:items-stretch"
                >
                    <CallNextControl
                        :block="live.callNext"
                        :branch-id="live.branch.id"
                        :busy="busyKey !== null"
                        :refresh="refreshBoard"
                        @processing="busyKey = $event ? 'call-next' : null"
                    />
                </div>
            </DialogContent>
        </Dialog>

        <QueueCallDialog
            v-model:open="callOpen"
            :row="callRow"
            :branch-id="live.branch.id"
            @processing="busyKey = $event"
            @finished="finishCall"
        />

        <VisitCancellationDialog
            v-model:open="cancelOpen"
            :row="cancellationRow"
            :branch-id="live.branch.id"
            :visit-lock-version="
                cancellationRow
                    ? source(cancellationRow).visitLockVersion
                    : null
            "
            :queue-lock-version="
                cancellationRow
                    ? source(cancellationRow).queueLockVersion
                    : null
            "
            @completed="refresh(1, 1, false)"
        />
        <div
            v-if="treatmentRow"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            role="presentation"
            @keydown.esc="treatmentRow = null"
        >
            <section
                class="w-full max-w-sm rounded-xl border bg-card p-5 shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="treatment-call-title"
            >
                <h2 id="treatment-call-title" class="text-sm font-semibold">
                    Call {{ treatmentRow.queueNumber }} to a treatment room
                </h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    The waiting-room TV shows and announces it. The consultation
                    stays with the doctor.
                </p>
                <div class="mt-4">
                    <OperationalSelect
                        v-model="treatmentRoomId"
                        label="Treatment room"
                        placeholder="Choose room"
                        :options="
                            (treatmentRooms ?? []).map((room) => ({
                                value: room.id,
                                label: room.name,
                            }))
                        "
                    />
                    <InputError class="mt-2" :message="treatmentError" />
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="treatmentRow = null"
                        >Cancel</Button
                    >
                    <Button
                        size="sm"
                        :disabled="busyKey !== null"
                        @click="submitTreatmentCall"
                        >Call to room</Button
                    >
                </div>
            </section>
        </div>
    </main>
</template>
