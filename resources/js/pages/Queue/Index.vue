<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { LoaderCircle, Search } from '@lucide/vue';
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
import MyQueueMetrics from '@/components/queue/MyQueueMetrics.vue';
import QueueCallDialog from '@/components/queue/QueueCallDialog.vue';
import QueueRowDetailsDialog from '@/components/queue/QueueRowDetailsDialog.vue';
import RedZoneAlertBanner from '@/components/queue/RedZoneAlertBanner.vue';
import RoomsTodayCard from '@/components/queue/RoomsTodayCard.vue';
import { Button } from '@/components/ui/button';
import { OperationalSelect } from '@/components/ui/select';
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
const showHelpfulInfo = ref(true);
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
const boardRows = computed<PatientBoardRow[]>(() =>
    sourceRows.value.map((row) => ({
        key: `${row.operationalDate}-${row.queueNumber}`,
        canWhatsapp: row.canWhatsapp,
        callHold: row.callHold,
        triage: row.triage,
        triageViewUrl: row.triageViewUrl ?? null,
        treatmentProgress: row.treatmentProgress ?? null,
        treatmentMinutes: treatmentMinutes(
            row.treatmentProgress,
            effectiveNowMs(),
        ),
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
            !row.isHeld && row.status === 'waiting'
                ? elapsedMinutes(row)
                : null,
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
    })),
);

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
        <!-- Demo MyQueue (owner, 1 Dec 2026: the demo's design, KPOne's words): the doctor's own queue. The status tabs as an
             underline strip under the header, the four count tiles, a search row, a "My room today" row with Call next on
             the right, the quiet board and the helpful-info panel on the right. The branch board below uses the same look. -->
        <template v-if="live.scope === 'own'">
            <div
                ref="tabStrip"
                class="-mt-1 min-w-0"
                data-testid="queue-tab-strip"
            >
                <OperationalTabs
                    :model-value="activeTab"
                    variant="underline"
                    label="Consultation Queue status"
                    :tabs="tabs"
                    @update:model-value="selectOperationalTab"
                />
            </div>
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
                class="flex flex-col gap-5 xl:grid xl:items-start"
                :class="
                    showHelpfulInfo
                        ? 'xl:grid-cols-[minmax(0,1fr)_300px] 2xl:grid-cols-[minmax(0,1fr)_320px]'
                        : 'xl:grid-cols-1'
                "
            >
                <div class="flex min-w-0 flex-col gap-4">
                    <MyQueueMetrics
                        :metrics="myQueueMetrics"
                        :active="activeTab"
                        @select="selectOperationalTab($event)"
                    />
                    <form
                        id="queue-filters"
                        class="flex flex-wrap items-center gap-2.5"
                        @submit.prevent="applyFilters"
                    >
                        <label
                            class="relative min-w-0 flex-[1_1_200px] sm:max-w-[300px]"
                            ><span class="sr-only"
                                >Search patients or queue numbers</span
                            ><Search
                                class="absolute top-2.5 left-3 size-4 text-muted-foreground" /><input
                                v-model="draftFilters.query"
                                autocomplete="off"
                                class="h-9 w-full rounded-[9px] border border-border bg-card pr-3 pl-9 text-[13px] transition-colors outline-none focus:border-ring/40 focus:ring-2 focus:ring-ring/25"
                                placeholder="Patient or exact Queue number"
                        /></label>
                        <OperationalSelect
                            v-model="draftFilters.priority"
                            label="Urgency"
                            :options="urgencyOptions"
                            trigger-class="h-9 w-36"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            :variant="live.callNext ? 'outline' : 'default'"
                            class="rounded-full max-lg:min-h-11"
                            :disabled="isApplyingFilters"
                            ><LoaderCircle
                                v-if="isApplyingFilters"
                                class="size-4 animate-spin"
                            />{{
                                isApplyingFilters ? 'Applying…' : 'Apply'
                            }}</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="rounded-full max-lg:min-h-11"
                            @click="clearFilters"
                            >Reset</Button
                        >
                        <span
                            class="text-[13px] text-muted-foreground"
                            data-testid="queue-live-hint"
                            >Urgent first, then by arrival ·
                            {{
                                isRefreshing
                                    ? 'Refreshing…'
                                    : 'Live · every 3 seconds'
                            }}</span
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="ml-auto rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:min-h-11"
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
                    <div
                        class="flex flex-wrap items-center gap-2.5"
                        data-testid="my-queue-tools"
                    >
                        <div
                            v-if="roomChoice"
                            class="flex min-w-0 flex-wrap items-center gap-2"
                            data-testid="doctor-room-choice"
                        >
                            <span
                                class="inline-flex min-h-9 items-center gap-2 rounded-full border bg-card py-0.5 pr-1 pl-3 text-[12.5px]"
                                :class="
                                    roomChoice.currentRoomId === null
                                        ? 'border-warning/25 bg-warning/10 text-warning-strong'
                                        : 'border-border text-foreground'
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
                                    :model-value="
                                        roomChoice.currentRoomId ?? ''
                                    "
                                    label="My room today"
                                    labelledby="doctor-room-label"
                                    :options="roomOptions"
                                    :disabled="
                                        roomSaving ||
                                        roomChoice.rooms.length === 0
                                    "
                                    trigger-class="h-7 w-52 rounded-full border-0 bg-muted"
                                    @update:model-value="chooseRoom"
                                />
                            </span>
                            <span
                                v-if="roomChoice.rooms.length === 0"
                                class="text-xs text-muted-foreground"
                                >No consultation rooms are set up for this
                                branch yet. Ask a supervisor to add them in
                                Waiting-room Display.</span
                            >
                            <span
                                v-else-if="roomChoice.currentRoomId === null"
                                class="text-xs text-warning-strong"
                                >Choose your room before calling. Call In stays
                                blocked until you do, so the TV can tell
                                patients where to go.</span
                            >
                            <InputError :message="roomError" />
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:min-h-11"
                            :aria-pressed="readyAlerts.chimeEnabled.value"
                            @click="readyAlerts.toggleChime"
                            >Notification sound:
                            {{
                                readyAlerts.chimeEnabled.value ? 'On' : 'Off'
                            }}</Button
                        >
                        <div v-if="live.callNext" class="ml-auto">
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
                                class="text-[13px] text-muted-foreground"
                                data-testid="held-call-next-note"
                            >
                                Call next is not offered on this tab. Choose Waiting to
                                call the next patient.
                            </p>
                        </div>
                    </div>
                    <!-- BIL-30 (Daniel): below the room row, one calm line. -->
                    <MySalesTarget
                        v-if="mySalesTarget"
                        :target="mySalesTarget"
                    />
                    <section
                        id="queue-board-card"
                        class="min-w-0 overflow-hidden rounded-[14px] border bg-card shadow-card"
                    >
                        <div
                            class="flex flex-col gap-1 px-4 py-2 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between"
                        >
                            <span
                                >{{ boardRows.length }} visible
                                {{
                                    boardRows.length === 1 ? 'entry' : 'entries'
                                }}</span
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
                <HelpfulInfoPanel
                    v-if="showHelpfulInfo"
                    class="flex"
                    v-bind="helpfulInfoProps"
                />
            </div>
        </template>
        <!-- The branch board (CA, CA Supervisor and others with branch scope) in the same demo MyQueue look as the doctor's
             own queue (owner, 3 Dec 2026): underline status strip, count tiles, one filter row, the quiet rows with the
             doctor named on each, and a right column with Call next, Rooms today and the helpful information. -->
        <template v-else>
            <div
                ref="tabStrip"
                class="-mt-1 min-w-0"
                data-testid="queue-tab-strip"
            >
                <OperationalTabs
                    :model-value="activeTab"
                    variant="underline"
                    label="Consultation Queue status"
                    :tabs="tabs"
                    @update:model-value="selectOperationalTab"
                />
            </div>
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
                    <MyQueueMetrics
                        :metrics="myQueueMetrics"
                        :active="activeTab"
                        @select="selectOperationalTab($event)"
                    />
                    <form
                        id="queue-filters"
                        class="flex flex-wrap items-center gap-2.5"
                        @submit.prevent="applyFilters"
                    >
                        <label
                            class="relative min-w-0 flex-[1_1_200px] sm:max-w-[300px]"
                            ><span class="sr-only"
                                >Search patients or queue numbers</span
                            ><Search
                                class="absolute top-2.5 left-3 size-4 text-muted-foreground" /><input
                                v-model="draftFilters.query"
                                autocomplete="off"
                                class="h-9 w-full rounded-[9px] border border-border bg-card pr-3 pl-9 text-[13px] transition-colors outline-none focus:border-ring/40 focus:ring-2 focus:ring-ring/25"
                                placeholder="Patient or exact Queue number"
                        /></label>
                        <OperationalSelect
                            v-model="draftFilters.priority"
                            label="Urgency"
                            :options="urgencyOptions"
                            trigger-class="h-9 w-36"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            :variant="live.callNext ? 'outline' : 'default'"
                            class="rounded-full max-lg:min-h-11"
                            :disabled="isApplyingFilters"
                            ><LoaderCircle
                                v-if="isApplyingFilters"
                                class="size-4 animate-spin"
                            />{{
                                isApplyingFilters ? 'Applying…' : 'Apply'
                            }}</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="rounded-full max-lg:min-h-11"
                            @click="clearFilters"
                            >Reset</Button
                        >
                        <span
                            class="text-[13px] text-muted-foreground"
                            data-testid="queue-live-hint"
                            >Urgent first, then by arrival ·
                            {{
                                isRefreshing
                                    ? 'Refreshing…'
                                    : 'Live · every 3 seconds'
                            }}</span
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:min-h-11"
                            :aria-pressed="readyAlerts.chimeEnabled.value"
                            @click="readyAlerts.toggleChime"
                            >Notification sound:
                            {{
                                readyAlerts.chimeEnabled.value ? 'On' : 'Off'
                            }}</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="ml-auto rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:min-h-11"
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
                            class="text-xs text-muted-foreground"
                            >No consultation rooms are set up for this branch
                            yet. Ask a supervisor to add them in Waiting-room
                            Display.</span
                        >
                        <span
                            v-else-if="roomChoice.currentRoomId === null"
                            class="text-xs"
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
                        class="min-w-0 overflow-hidden rounded-[14px] border bg-card shadow-card"
                    >
                        <div
                            class="flex flex-col gap-1 px-4 py-2 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between"
                        >
                            <span class="flex gap-3"
                                ><span
                                    >{{ boardRows.length }} visible
                                    {{
                                        boardRows.length === 1
                                            ? 'entry'
                                            : 'entries'
                                    }}</span
                                ><span>Branch scope</span></span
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
                        class="flex flex-col gap-3 rounded-[14px] border bg-card p-5 shadow-card max-xl:order-first"
                    >
                        <h2 class="text-base font-semibold">Call next</h2>
                        <div
                            v-if="live.scope === 'branch'"
                            role="group"
                            aria-label="Doctor"
                            class="flex flex-wrap gap-2"
                            data-testid="call-next-doctors"
                        >
                            <button
                                v-for="option in doctorOptions"
                                :key="option.value"
                                type="button"
                                class="min-h-11 rounded-full border px-4 text-sm lg:min-h-9"
                                :class="
                                    draftFilters.doctor_id === option.value
                                        ? 'border-primary bg-primary/10 font-semibold text-foreground'
                                        : 'border-input bg-card text-foreground'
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
                    <RoomsTodayCard
                        v-if="live.scope === 'branch'"
                        :branch-id="live.branch.id"
                    />
                    <HelpfulInfoPanel
                        v-if="showHelpfulInfo"
                        class="flex"
                        v-bind="helpfulInfoProps"
                    />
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
