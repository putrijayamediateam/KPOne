<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, Search } from '@lucide/vue';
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
import HelpfulInfoPanel from '@/components/queue/HelpfulInfoPanel.vue';
import QueueCallDialog from '@/components/queue/QueueCallDialog.vue';
import QueueRowDetailsDialog from '@/components/queue/QueueRowDetailsDialog.vue';
import RedZoneAlertBanner from '@/components/queue/RedZoneAlertBanner.vue';
import RoomsTodayCard from '@/components/queue/RoomsTodayCard.vue';
import { Button } from '@/components/ui/button';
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
}>();
const roomSaving = ref(false);
// Demo MyQueue: the doctor's room today beside the branch in the title row, and the "Hide helpful info" button on the
// search row. Display only.
const myRoomName = computed(
    () =>
        props.roomChoice?.rooms.find(
            (room) => room.id === props.roomChoice?.currentRoomId,
        )?.name ?? null,
);
// Redesign round 2 (owner, 9 Dec 2026): the doctor's queue opens with the helpful information folded away.
const showHelpfulInfo = ref(props.snapshot.scope !== 'own');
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
// Demo MyQueue (own scope only): metric tiles and the "Helpful information" aside. Display only.
const myQueueMetrics = computed(() =>
    tabs.value
        .filter((tab) => tab.value !== 'all')
        .map((tab) => ({
            value: tab.value,
            label: tab.label,
            count: tab.count ?? 0,
        })),
);
const waitingNow = computed(
    () => tabs.value.find((tab) => tab.value === 'waiting')?.count ?? 0,
);
const helpfulInfoProps = computed(() => ({
    tabLabel:
        tabs.value.find((tab) => tab.value === activeTab.value)?.label ?? '',
    note: tabNotes[activeTab.value] ?? '',
    glance: myQueueMetrics.value,
    related: headerLinks.value,
    tip: 'Red zone patients come first. Back from treatment means the MA has recorded the procedure; read it before completing.',
}));
const tabNotes: Record<string, string> = {
    all: 'Everything active at this branch: waiting, serving and held. Urgent first, then by arrival. Live, refreshes every 3 seconds.',
    waiting:
        'Urgent first, then by arrival. Today before carry-over. Live, refreshes every 3 seconds.',
    serving: 'Patients currently with a doctor, newest calls first.',
    held: 'A doctor may hold at most three consultations; a patient held over 30 minutes is flagged.',
    removed:
        'Completed today. When your medicine checks wait, this tab shows a pill such as "1 to check".',
};
const headerLinks = computed(() => {
    const permissions = usePage().props.auth.permissions as string[];

    return [
        permissions.includes('visits.view.branch')
            ? { href: '/registration', label: 'Visits today' }
            : null,
        permissions.some((permission) =>
            [
                'queue_display.manage.organisation',
                'queue_display.manage.branch',
            ].includes(permission),
        )
            ? { href: '/queue-display-settings', label: 'Waiting-room TV' }
            : null,
    ].filter((link): link is { href: string; label: string } => link !== null);
});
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
// Page review 17 (owner, 7 Dec 2026, layout C): the doctor's own queue opens with who is with them now (serving, not
// held) and who Call next will call (the server's own candidate), so the two always agree.
const withYouNow = computed(() =>
    live.value.serving.filter((row) => !row.isHeld).map(toBoardRow),
);
const heldNow = computed(() => live.value.heldCount ?? 0);
const upNext = computed(() => live.value.callNext?.candidate ?? null);
const zoneWord = (zone: 'red' | 'yellow' | 'green') =>
    ({ red: 'Red zone', yellow: 'Yellow zone', green: 'Green zone' })[zone];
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
const detailsVisit = ref<string | null>(null);
// Reuse the already-authorised board label; the details endpoint still returns no patient name.
const detailsPatientLabel = computed(
    () =>
        boardRows.value.find((row) => row.visitNumber === detailsVisit.value)
            ?.patientName,
);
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
            <div
                class="min-w-0"
                :class="
                    live.scope === 'own'
                        ? 'flex flex-wrap items-baseline gap-x-3 gap-y-1'
                        : 'space-y-1'
                "
            >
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
            <!-- CL3-QUEUE (demo QueueBoard header): quiet links to neighbouring pages, shown only to holders of those pages' own permissions. -->
            <div v-if="headerLinks.length > 0" class="kp-control-group">
                <Button
                    v-for="link in headerLinks"
                    :key="link.href"
                    as-child
                    variant="outline"
                >
                    <Link :href="link.href">{{ link.label }}</Link>
                </Button>
            </div>
        </header>
        <!-- Page review 17 (owner, 7 Dec 2026, layout C): the doctor's own queue in two panes. On the left, who is with
             the doctor now and who Call next will call, the room and sound, and the helpful information; on the right,
             the status pills, the search and the queue itself. The counts show once, on the status pills. -->
        <template v-if="live.scope === 'own'">
            <RedZoneAlertBanner
                v-if="
                    page.props.auth.permissions.includes('queue.call.own') ||
                    page.props.auth.permissions.includes(
                        'visits.triage.record.branch',
                    )
                "
                :branch-id="live.branch.id"
            />
            <!-- Redesign round 2 (owner, 9 Dec 2026, layout C as a Dynamic Island): who is with the doctor now and who
                 Call next will call sit in one dark pill above a full-width queue; the pill widens while a patient is
                 with the doctor. The room and the sound sit beside it, and the helpful information opens on the right
                 only when asked for. -->
            <!-- Owner, 9 Dec 2026: every island is dark and sits at the right end of the first row under the title. -->
            <div class="flex flex-col items-center gap-3 xl:flex-row">
                <div
                    class="flex w-full justify-center xl:order-2 xl:flex-1 xl:justify-end"
                >
                    <div
                        class="flex w-full flex-col gap-2.5 rounded-[26px] bg-[#1c1c1e] px-4 py-2.5 text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 transition-[max-width,padding] duration-500 ease-[cubic-bezier(0.3,1.3,0.5,1)] motion-reduce:transition-none sm:min-h-11 sm:flex-row sm:flex-wrap sm:items-center sm:py-1 sm:pr-1 xl:min-w-[720px] dark:bg-[#2c2c2e]"
                        :class="
                            withYouNow.length
                                ? 'max-w-[820px] sm:py-2'
                                : 'max-w-[640px]'
                        "
                        data-testid="queue-island"
                    >
                        <section
                            aria-labelledby="queue-with-you-now"
                            class="min-w-0 sm:flex-1"
                            data-testid="queue-with-you-now"
                        >
                            <h2 id="queue-with-you-now" class="sr-only">
                                With you now
                            </h2>
                            <ul
                                v-if="withYouNow.length"
                                class="flex flex-col divide-y divide-white/10"
                            >
                                <li
                                    v-for="row in withYouNow"
                                    :key="row.key"
                                    class="flex flex-wrap items-center gap-x-3 gap-y-2 py-1.5 first:pt-0 last:pb-0"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="size-2 shrink-0 rounded-full bg-[#30d158]"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <p
                                            class="truncate text-[15px] font-semibold"
                                        >
                                            <span class="sr-only"
                                                >With you now:
                                            </span>
                                            {{ row.queueNumber }} ·
                                            {{ row.patientName }}
                                        </p>
                                        <p class="text-[12.5px] text-white/60">
                                            {{ row.durationLabel
                                            }}<template v-if="myRoomName">
                                                · {{ myRoomName }}</template
                                            >
                                        </p>
                                    </div>
                                    <Button
                                        v-if="row.can.openConsultation"
                                        type="button"
                                        size="sm"
                                        class="rounded-full bg-white text-[#1c1c1e] hover:bg-white/85 max-lg:min-h-11"
                                        :disabled="busyKey !== null"
                                        @click="openConsultation(row)"
                                    >
                                        Continue consultation
                                        <ArrowRight class="size-4" />
                                    </Button>
                                </li>
                            </ul>
                            <p
                                v-else
                                class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13.5px] whitespace-nowrap"
                            >
                                <span
                                    aria-hidden="true"
                                    class="size-2 shrink-0 rounded-full bg-white/35"
                                />
                                No patient with you
                                <button
                                    v-if="heldNow > 0"
                                    type="button"
                                    class="whitespace-nowrap text-white/60 hover:text-white hover:underline max-lg:min-h-11"
                                    @click="selectOperationalTab('held')"
                                >
                                    · {{ heldNow }} on hold · show
                                </button>
                            </p>
                        </section>

                        <section
                            aria-labelledby="queue-up-next"
                            class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 border-white/10 max-sm:border-t max-sm:pt-2.5 sm:border-l sm:pl-4"
                            data-testid="queue-up-next"
                        >
                            <div class="min-w-0 text-[13px]">
                                <h2
                                    id="queue-up-next"
                                    class="text-[11.5px] text-white/55"
                                >
                                    Up next
                                </h2>
                                <p
                                    v-if="upNext"
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <span class="truncate font-medium"
                                        >{{ upNext.queueNumber }} ·
                                        {{ upNext.patientName }}</span
                                    >
                                    <span
                                        v-if="upNext.triage?.zone"
                                        class="inline-flex items-center gap-1 rounded-full bg-white/10 px-1.5 text-[11.5px]"
                                        ><span
                                            aria-hidden="true"
                                            class="size-1.5 rounded-full"
                                            :class="{
                                                'bg-destructive':
                                                    upNext.triage.zone ===
                                                    'red',
                                                'bg-warning':
                                                    upNext.triage.zone ===
                                                    'yellow',
                                                'bg-[#30d158]':
                                                    upNext.triage.zone ===
                                                    'green',
                                            }"
                                        />{{
                                            zoneWord(upNext.triage.zone)
                                        }}</span
                                    >
                                    <span
                                        v-if="upNext.priority === 'urgent'"
                                        class="rounded-full bg-red-500/25 px-1.5 text-[11.5px] text-red-200"
                                        >Urgent</span
                                    >
                                    <span
                                        v-if="upNext.carryOver"
                                        class="text-[11.5px] text-white/60"
                                        >Carried over from
                                        {{
                                            formatDate(upNext.operationalDate)
                                        }}</span
                                    >
                                </p>
                                <!-- Call next says "Nobody is waiting." itself, so this line is only for a board without Call next. -->
                                <p
                                    v-else-if="!live.callNext"
                                    class="text-white/70"
                                >
                                    Nobody waiting
                                </p>
                                <p
                                    v-else-if="
                                        withYouNow.length && waitingNow > 0
                                    "
                                    class="text-white/70"
                                    data-testid="queue-up-next-waiting"
                                >
                                    {{ waitingNow }} waiting
                                </p>
                            </div>
                            <div
                                v-if="live.callNext"
                                class="[&_[data-testid=call-next-reason]]:text-white/60"
                                :class="
                                    withYouNow.length
                                        ? '[&_[data-testid=call-next-reason]]:sr-only'
                                        : ''
                                "
                            >
                                <CallNextControl
                                    v-if="activeTab !== 'held'"
                                    :block="live.callNext"
                                    :branch-id="live.branch.id"
                                    :busy="busyKey !== null"
                                    :refresh="refreshBoard"
                                    @processing="
                                        busyKey = $event ? 'call-next' : null
                                    "
                                />
                                <!-- prettier-ignore -->
                                <p
                                    v-else
                                    class="max-w-56 text-[12px] text-white/60"
                                    data-testid="held-call-next-note"
                                >
                                    Call next is not offered on this tab. Choose Waiting to
                                    call the next patient.
                                </p>
                            </div>
                            <p v-else class="text-[12px] text-white/60">
                                Call next is not offered on this board.
                            </p>
                        </section>
                    </div>
                </div>
                <div
                    class="flex min-w-0 flex-wrap items-center justify-center gap-2 xl:order-1"
                    data-testid="my-queue-tools"
                >
                    <div
                        v-if="roomChoice"
                        class="flex min-w-0 flex-wrap items-center gap-2"
                        data-testid="doctor-room-choice"
                    >
                        <span
                            class="inline-flex min-h-11 items-center gap-2 rounded-full py-1 pr-1 pl-3.5 text-[12.5px]"
                            :class="
                                roomChoice.currentRoomId === null
                                    ? 'bg-warning/10 text-warning-strong'
                                    : 'bg-muted text-foreground'
                            "
                        >
                            <span
                                id="doctor-room-label"
                                class="text-muted-foreground"
                                :class="
                                    roomChoice.currentRoomId === null
                                        ? 'text-warning-strong'
                                        : ''
                                "
                                >My room today</span
                            >
                            <OperationalSelect
                                :model-value="roomChoice.currentRoomId ?? ''"
                                label="My room today"
                                labelledby="doctor-room-label"
                                :options="roomOptions"
                                :disabled="
                                    roomSaving || roomChoice.rooms.length === 0
                                "
                                trigger-class="h-9 w-48 rounded-full border-0 bg-card shadow-none"
                                @update:model-value="chooseRoom"
                            />
                        </span>
                        <span
                            v-if="roomChoice.rooms.length === 0"
                            class="max-w-72 text-xs text-muted-foreground"
                            >No consultation rooms are set up for this branch
                            yet. Ask a supervisor to add them in Waiting-room
                            Display.</span
                        >
                        <span
                            v-else-if="roomChoice.currentRoomId === null"
                            class="max-w-72 text-xs text-warning-strong"
                            >Choose your room before calling. Call In stays
                            blocked until you do, so the TV can tell patients
                            where to go.</span
                        >
                        <InputError :message="roomError" />
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="h-11 rounded-full bg-muted px-4 text-foreground hover:bg-muted/70"
                        :aria-pressed="readyAlerts.chimeEnabled.value"
                        @click="readyAlerts.toggleChime"
                        >Notification sound:
                        {{
                            readyAlerts.chimeEnabled.value ? 'On' : 'Off'
                        }}</Button
                    >
                </div>
                <!-- BIL-30 (Daniel): below the room row, one calm line. -->
                <MySalesTarget v-if="mySalesTarget" :target="mySalesTarget" />
            </div>
            <div
                class="flex flex-col gap-5 xl:grid xl:items-start"
                :class="
                    showHelpfulInfo
                        ? 'xl:grid-cols-[minmax(0,1fr)_300px] 2xl:grid-cols-[minmax(0,1fr)_330px]'
                        : 'xl:grid-cols-1'
                "
            >
                <section
                    id="queue-board-card"
                    class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card xl:min-h-[calc(100dvh-12rem)] dark:ring-1 dark:ring-white/5"
                >
                    <div class="flex flex-col gap-3 p-3">
                        <!-- Redesign round 2 (owner, 9 Dec 2026): search and urgency first, the status pills below, as on Registration. -->
                        <form
                            id="queue-filters"
                            class="flex flex-wrap items-center gap-2"
                            @submit.prevent="applyFilters"
                        >
                            <label
                                class="relative min-w-0 flex-[1_1_220px] sm:max-w-[420px]"
                                ><span class="sr-only"
                                    >Search patients or queue numbers</span
                                ><Search
                                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" /><input
                                    v-model="draftFilters.query"
                                    type="search"
                                    autocomplete="off"
                                    class="h-9 w-full rounded-full border border-input bg-card pr-3 pl-9 text-[13px] transition-colors outline-none focus:border-ring/40 focus:ring-2 focus:ring-ring/25 max-lg:h-11"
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
                                    class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-3 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-pressed:text-foreground lg:min-h-7"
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
                                v-if="
                                    draftFilters.query || draftFilters.priority
                                "
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="rounded-full max-lg:min-h-11"
                                @click="clearFilters"
                                >Reset</Button
                            >
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="ml-auto rounded-full max-lg:min-h-11"
                                :aria-expanded="showHelpfulInfo"
                                data-testid="helpful-info-toggle"
                                @click="showHelpfulInfo = !showHelpfulInfo"
                                >{{
                                    showHelpfulInfo
                                        ? 'Hide helpful info'
                                        : 'Show helpful info'
                                }}</Button
                            >
                            <InputError class="basis-full" :message="error" />
                        </form>
                        <div class="min-w-0 border-t pt-3">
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
                        </div>
                    </div>
                    <div
                        class="flex flex-col gap-1 border-t px-4 py-2 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between"
                    >
                        <span class="flex flex-wrap gap-x-3"
                            ><span
                                >{{ boardRows.length }} visible
                                {{
                                    boardRows.length === 1 ? 'entry' : 'entries'
                                }}</span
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
                        compact
                        :busy-key="busyKey"
                        @call="requestCall"
                        @recall="recall"
                        @show-details="detailsVisit = $event.visitNumber"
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
                            (live.waiting.lastPage > 1 ||
                                live.carryOver.lastPage > 1)
                        "
                        class="flex flex-wrap justify-end gap-2 border-t p-3"
                    >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="
                                live.waiting.currentPage === 1 || isRefreshing
                            "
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
                                live.waiting.currentPage ===
                                    live.waiting.lastPage || isRefreshing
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
                            :disabled="
                                live.carryOver.currentPage === 1 || isRefreshing
                            "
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
                <!-- Below the queue on phones and tablets; on the right on wide screens. -->
                <Transition name="helpful-panel">
                    <HelpfulInfoPanel
                        v-if="showHelpfulInfo"
                        class="flex min-w-0"
                        v-bind="helpfulInfoProps"
                    />
                </Transition>
            </div>
        </template>
        <!-- The branch board (CA, CA Supervisor and others with branch scope) in the same demo MyQueue look as the doctor's
             own queue (owner, 3 Dec 2026): underline status strip, count tiles, one filter row, the quiet rows with the
             doctor named on each, and a right column with Call next, Rooms today and the helpful information. -->
        <template v-else>
            <RedZoneAlertBanner
                v-if="
                    page.props.auth.permissions.includes('queue.call.own') ||
                    page.props.auth.permissions.includes(
                        'visits.triage.record.branch',
                    )
                "
                :branch-id="live.branch.id"
            />
            <div
                class="flex flex-col gap-5 xl:grid xl:grid-cols-[minmax(0,1fr)_300px] xl:items-start 2xl:grid-cols-[minmax(0,1fr)_330px]"
            >
                <div class="flex min-w-0 flex-col gap-4">
                    <!-- Redesign round 2 (owner, 9 Dec 2026, layout C): the Registration board's frame. One soft card holds
                         the status pills with their counts, the search and the urgency pills (they apply at once); the
                         big count tiles and the Apply button are gone. -->
                    <div
                        class="flex flex-col gap-3 rounded-2xl bg-card p-3 shadow-card dark:ring-1 dark:ring-white/5"
                        data-testid="queue-filter-card"
                    >
                        <form
                            id="queue-filters"
                            class="flex flex-wrap items-center gap-2"
                            @submit.prevent="applyFilters"
                        >
                            <label
                                class="relative min-w-0 flex-[1_1_220px] sm:max-w-[420px]"
                                ><span class="sr-only"
                                    >Search patients or queue numbers</span
                                ><Search
                                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" /><input
                                    v-model="draftFilters.query"
                                    type="search"
                                    autocomplete="off"
                                    class="h-9 w-full rounded-full border border-input bg-card pr-3 pl-9 text-[13px] transition-colors outline-none focus:border-ring/40 focus:ring-2 focus:ring-ring/25 max-lg:h-11"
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
                                    class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-3 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-pressed:text-foreground lg:min-h-7"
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
                                v-if="
                                    draftFilters.query || draftFilters.priority
                                "
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="rounded-full max-lg:min-h-11"
                                @click="clearFilters"
                                >Reset</Button
                            >
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="ml-auto rounded-full max-lg:min-h-11"
                                :aria-expanded="showHelpfulInfo"
                                data-testid="helpful-info-toggle"
                                @click="showHelpfulInfo = !showHelpfulInfo"
                                >{{
                                    showHelpfulInfo
                                        ? 'Hide helpful info'
                                        : 'Show helpful info'
                                }}</Button
                            >
                            <InputError class="basis-full" :message="error" />
                        </form>
                        <div class="min-w-0 border-t pt-3">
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
                        </div>
                    </div>
                    <div
                        v-if="roomChoice"
                        class="flex flex-wrap items-center gap-2 rounded-xl border px-4 py-3 text-[13px] shadow-card xl:col-start-1"
                        :class="
                            roomChoice.currentRoomId === null
                                ? 'border-warning/25 bg-warning/10 text-warning-strong'
                                : 'bg-card'
                        "
                        data-testid="doctor-room-choice"
                    >
                        <span id="doctor-room-label" class="font-medium"
                            >My room today</span
                        >
                        <OperationalSelect
                            :model-value="roomChoice.currentRoomId ?? ''"
                            label="My room today"
                            labelledby="doctor-room-label"
                            :options="roomOptions"
                            :disabled="
                                roomSaving || roomChoice.rooms.length === 0
                            "
                            trigger-class="h-8 w-48"
                            @update:model-value="chooseRoom"
                        />
                        <span
                            v-if="roomChoice.rooms.length === 0"
                            class="max-w-72 text-xs text-muted-foreground"
                            >No consultation rooms are set up for this branch
                            yet. Ask a supervisor to add them in Waiting-room
                            Display.</span
                        >
                        <span
                            v-else-if="roomChoice.currentRoomId === null"
                            class="max-w-72 text-xs"
                            >Choose your room before calling. Call In stays
                            blocked until you do, so the TV can tell patients
                            where to go.</span
                        >
                        <span v-else class="text-xs text-muted-foreground"
                            >The TV shows this room when you call a patient
                            in.</span
                        >
                        <InputError :message="roomError" />
                    </div>
                    <!-- BIL-30 (Daniel): below the room picker, one calm line. -->
                    <MySalesTarget
                        v-if="mySalesTarget"
                        :target="mySalesTarget"
                    />
                    <section
                        id="queue-board-card"
                        class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card xl:min-h-[calc(100dvh-16rem)] dark:ring-1 dark:ring-white/5"
                    >
                        <div
                            class="flex flex-col gap-1 px-4 py-2 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between"
                        >
                            <span class="flex flex-wrap gap-x-3"
                                ><span
                                    >{{ boardRows.length }} visible
                                    {{
                                        boardRows.length === 1
                                            ? 'entry'
                                            : 'entries'
                                    }}</span
                                ><span>Branch scope</span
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
                            compact
                            show-doctor
                            :busy-key="busyKey"
                            @call="requestCall"
                            @recall="recall"
                            @show-details="detailsVisit = $event.visitNumber"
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
                                (activeTab === 'all' ||
                                    activeTab === 'waiting') &&
                                (live.waiting.lastPage > 1 ||
                                    live.carryOver.lastPage > 1)
                            "
                            class="flex flex-wrap justify-end gap-2 border-t p-3"
                        >
                            <Button
                                size="sm"
                                variant="outline"
                                :disabled="
                                    live.waiting.currentPage === 1 ||
                                    isRefreshing
                                "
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
                                    live.waiting.currentPage ===
                                        live.waiting.lastPage || isRefreshing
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
                                :disabled="
                                    live.carryOver.currentPage === 1 ||
                                    isRefreshing
                                "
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
                </div>
                <!-- Below 1280 px the aside dissolves so Call next leads the page, as before, and the rest follows the board. -->
                <aside
                    class="flex flex-col gap-4 max-xl:contents"
                    aria-label="Call next"
                >
                    <div
                        v-if="live.scope === 'branch' || live.callNext"
                        class="flex flex-col gap-3 rounded-2xl bg-card p-5 shadow-card max-xl:order-first dark:ring-1 dark:ring-white/5 [&_[data-testid=call-next-button]]:w-full [&_[data-testid=call-next]]:flex-col [&_[data-testid=call-next]]:items-stretch"
                    >
                        <!-- Owner, 16 Dec 2026 ("call next is really bad"): in the narrow column the reason sits above a full-width button. -->
                        <h2 class="text-base font-semibold">Call next</h2>
                        <div
                            v-if="live.scope === 'branch'"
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
                                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-start gap-1.5 truncate rounded-full px-3.5 text-left text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                                :class="
                                    draftFilters.doctor_id === option.value
                                        ? 'font-semibold text-foreground'
                                        : ''
                                "
                                :aria-pressed="
                                    draftFilters.doctor_id === option.value
                                "
                                :disabled="isApplyingFilters"
                                @click="chooseDoctor(option.value)"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <div v-if="activeTab !== 'held'">
                            <CallNextControl
                                v-if="live.callNext"
                                :block="live.callNext"
                                :branch-id="live.branch.id"
                                :busy="busyKey !== null"
                                :refresh="refreshBoard"
                                @processing="
                                    busyKey = $event ? 'call-next' : null
                                "
                            />
                        </div>
                        <!-- prettier-ignore -->
                        <p
                            v-else
                            class="text-[13px] text-muted-foreground"
                            data-testid="held-call-next-note"
                        >
                            Call next is not offered on this tab. Choose Waiting to
                            call the next patient.
                        </p>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="self-start rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:min-h-11"
                        :aria-pressed="readyAlerts.chimeEnabled.value"
                        @click="readyAlerts.toggleChime"
                        >Notification sound:
                        {{
                            readyAlerts.chimeEnabled.value ? 'On' : 'Off'
                        }}</Button
                    >
                    <RoomsTodayCard
                        v-if="live.scope === 'branch'"
                        :branch-id="live.branch.id"
                    />
                    <Transition name="helpful-panel">
                        <HelpfulInfoPanel
                            v-if="showHelpfulInfo"
                            class="flex"
                            v-bind="helpfulInfoProps"
                        />
                    </Transition>
                </aside>
            </div>
        </template>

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
        <QueueRowDetailsDialog
            :visit-number="detailsVisit"
            :patient-label="detailsPatientLabel"
            @close="detailsVisit = null"
        />
    </main>
</template>
