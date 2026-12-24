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
    DialogTitle,
} from '@/components/ui/dialog';
import { OperationalSelect } from '@/components/ui/select';
import { useCallReadinessAlerts } from '@/composables/useCallReadinessAlerts';
import { useTreatmentDoneAlerts } from '@/composables/useTreatmentDoneAlerts';
import { completedShownLine, servingShownLine } from '@/lib/completed-tab';
import { formatDate } from '@/lib/presentation';
import {
    applyQueueFilters,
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
const callNextOpen = ref(false);
const soundLabel = computed(
    () =>
        `Notification sound: ${readyAlerts.chimeEnabled.value ? 'On' : 'Off'}`,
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
    patientAgeSex: row.patientAgeSex ?? null,
    doctorRoom: row.doctorRoom ?? null,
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
    // Rebuild page 8 (prototype "Duration"): minutes at this step; a held or completed row shows none.
    stepMinutes:
        !row.isHeld && (row.status === 'waiting' || row.status === 'serving')
            ? elapsedMinutes(row)
            : null,
    carryOver:
        row.status === 'waiting' &&
        row.operationalDate !== live.value.operationalDate,
    priority: row.priority,
    returnedFromDispensary: row.returnedFromDispensary,
    dispensaryCheckWaiting: row.dispensaryCheckWaiting,
    statusLabel: row.isHeld
        ? row.isHeldTooLong
            ? 'On Hold · 30+ min'
            : 'On Hold'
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
    <!-- Rebuild page 8 (owner, 22 Dec 2026: "same as the prototype, from font to button"): the prototype's Consultation
         queue, the same card as the Registration board: status pills with grey counts, Call next and the sound on the
         right (the doctor's room today before them), the search and urgency pills, then the rows. -->
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 pt-[22px] pb-10 text-[14px] leading-[1.45] text-[#1d1d1f] sm:px-[26px] dark:text-foreground"
    >
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1
                    class="m-0 text-[26px] leading-[1.15] font-bold text-foreground"
                >
                    Consultation queue
                </h1>
                <div
                    class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400"
                    data-testid="queue-subtitle"
                >
                    A doctor sees only their own patients. Everyone else sees
                    all doctors.
                </div>
            </div>
            <div class="w-40">
                <OperationalSelect
                    label="Branch"
                    trigger-class="border-0 !h-[38px] !rounded-[10px] !border-[1px] border-solid !border-[#007aff] !bg-white font-bold shadow-[0_1px_4px_rgba(0,0,0,0.08)] dark:!bg-card"
                    :model-value="live.branch.id"
                    :options="[
                        { value: live.branch.id, label: live.branch.name },
                    ]"
                />
            </div>
        </header>
        <RedZoneAlertBanner
            v-if="
                page.props.auth.permissions.includes('queue.call.own') ||
                page.props.auth.permissions.includes(
                    'visits.triage.record.branch',
                )
            "
            :branch-id="live.branch.id"
        />
        <MySalesTarget v-if="mySalesTarget" :target="mySalesTarget" />
        <section
            id="queue-board-card"
            class="min-w-0 rounded-[18px] bg-white p-3.5 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] dark:bg-card dark:ring-1 dark:ring-white/10"
            data-testid="queue-filter-card"
        >
            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div
                    ref="tabStrip"
                    role="tablist"
                    aria-label="Consultation Queue status"
                    class="flex flex-wrap gap-0.5 rounded-full bg-black/[0.06] p-[3px] dark:bg-white/10"
                    data-testid="queue-tab-strip"
                >
                    <button
                        v-for="tab in tabs"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        :data-tab="tab.value"
                        :aria-selected="activeTab === tab.value"
                        class="rounded-full px-[11px] py-1.5 text-[13px] font-semibold"
                        :class="
                            activeTab === tab.value
                                ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                                : 'text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400 dark:hover:text-foreground'
                        "
                        @click="selectOperationalTab(tab.value)"
                    >
                        {{ tab.label }}
                        <span
                            class="inline-block min-w-5 rounded-full px-1.5 text-center text-xs tabular-nums"
                            :class="
                                activeTab === tab.value
                                    ? 'bg-[#007aff] text-white'
                                    : 'bg-black/[0.08] text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300'
                            "
                            >{{ tab.count ?? '·' }}</span
                        >
                        <span
                            v-if="tab.badge"
                            class="ml-1 rounded-full bg-[#fff4dc] px-1.5 text-xs font-bold text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300"
                            ><span aria-hidden="true">{{ tab.badge.text }}</span
                            ><span class="sr-only">{{
                                tab.badge.srLabel
                            }}</span></span
                        >
                    </button>
                </div>
                <div
                    class="flex flex-wrap items-center gap-2"
                    data-testid="my-queue-tools"
                >
                    <div
                        v-if="roomChoice"
                        class="w-[200px]"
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
                            trigger-class="border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] !bg-white font-normal shadow-none dark:!border-white/20 dark:!bg-card"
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
                        class="[&_[data-testid=call-next-button]]:h-10 [&_[data-testid=call-next-button]]:rounded-full [&_[data-testid=call-next-button]]:bg-[#006ae0] [&_[data-testid=call-next-button]]:px-[18px] [&_[data-testid=call-next-button]]:font-semibold [&_[data-testid=call-next-reason]]:sr-only"
                    >
                        <CallNextControl
                            :block="live.callNext"
                            :branch-id="live.branch.id"
                            :busy="busyKey !== null"
                            :refresh="refreshBoard"
                            @processing="busyKey = $event ? 'call-next' : null"
                        />
                    </div>
                    <button
                        v-else-if="
                            live.scope === 'branch' &&
                            live.callNext &&
                            activeTab !== 'held'
                        "
                        type="button"
                        class="inline-flex h-10 items-center gap-2 rounded-full bg-[#006ae0] px-[18px] font-semibold text-white hover:bg-[#005bc4]"
                        data-testid="call-next-open"
                        @click="callNextOpen = true"
                    >
                        <PhoneCall class="size-4" />Call next
                    </button>
                    <button
                        type="button"
                        class="inline-flex size-10 items-center justify-center rounded-full border border-[#c7c7cc] bg-white dark:border-white/20 dark:bg-card"
                        :aria-pressed="readyAlerts.chimeEnabled.value"
                        :aria-label="soundLabel"
                        :title="soundLabel"
                        @click="readyAlerts.toggleChime"
                    >
                        <Volume2
                            v-if="readyAlerts.chimeEnabled.value"
                            class="size-[18px] text-[#006ae0]"
                        />
                        <VolumeX
                            v-else
                            class="size-[18px] text-[#6e6e73] dark:text-zinc-400"
                        />
                    </button>
                </div>
            </div>
            <!-- Rebuild page 8: the prototype has no words beside Call next, so why it cannot call shows on a line here. -->
            <p
                v-if="
                    live.scope === 'own' &&
                    live.callNext &&
                    live.callNext.state !== 'ready' &&
                    live.callNext.reason &&
                    activeTab !== 'held'
                "
                aria-hidden="true"
                class="mt-2 text-xs text-[#6e6e73] dark:text-zinc-400"
                data-testid="call-next-why"
            >
                {{ live.callNext.reason }}
            </p>
            <p
                v-if="roomChoice && roomChoice.rooms.length === 0"
                class="mt-2 text-xs text-[#6e6e73] dark:text-zinc-400"
            >
                No consultation rooms are set up for this branch yet. Ask a
                supervisor to add them in Display settings.
            </p>
            <p
                v-else-if="roomChoice && roomChoice.currentRoomId === null"
                class="mt-2 rounded-[10px] bg-warning/10 px-3 py-1.5 text-xs text-warning-strong"
            >
                Choose your room before calling. Call In stays blocked until you
                do, so the TV can tell patients where to go.
            </p>
            <InputError :message="roomError" />
            <form
                id="queue-filters"
                class="mt-3 flex flex-wrap gap-2.5"
                @submit.prevent="applyFilters"
            >
                <label
                    class="flex h-[38px] flex-[1_1_220px] items-center gap-2 rounded-full border border-[#c7c7cc] px-3.5 dark:border-white/25"
                >
                    <span class="sr-only"
                        >Search patients or queue numbers</span
                    >
                    <Search class="size-4 shrink-0 text-[#6e6e73]" />
                    <input
                        v-model="draftFilters.query"
                        type="search"
                        autocomplete="off"
                        class="min-w-0 flex-1 border-0 bg-transparent outline-none"
                        placeholder="Patient or exact Queue number"
                    />
                </label>
                <div
                    role="group"
                    aria-label="Urgency"
                    class="inline-flex items-center gap-0.5 rounded-full bg-black/[0.06] p-[3px] dark:bg-white/10"
                >
                    <button
                        v-for="option in urgencyOptions"
                        :key="option.value"
                        type="button"
                        class="rounded-full px-3 py-1.5 text-[13px] font-semibold"
                        :class="
                            draftFilters.priority === option.value
                                ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                                : 'text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400 dark:hover:text-foreground'
                        "
                        :aria-pressed="
                            draftFilters.priority === option.value
                                ? 'true'
                                : 'false'
                        "
                        :disabled="isApplyingFilters"
                        @click="chooseUrgency(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <InputError class="basis-full" :message="error" />
            </form>
            <!-- prettier-ignore -->
            <p
                v-if="activeTab === 'held'"
                class="mt-2.5 rounded-[10px] bg-black/[0.04] px-3 py-1.5 text-[13px] dark:bg-white/5"
                data-testid="held-call-next-note"
            >
                Call next is not offered on this tab. Choose Waiting to
                call the next patient. <span data-testid="held-resume-note">Resume a held consultation from its consultation page.</span>
            </p>
            <PatientBoard
                class="mt-2.5"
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
                class="border-t border-black/[0.07] px-2.5 pt-2 text-xs text-muted-foreground dark:border-white/10"
                data-testid="completed-shown-count"
            >
                {{ completedLine }}
            </p>
            <p
                v-if="servingLine"
                class="border-t border-black/[0.07] px-2.5 pt-2 text-xs text-muted-foreground dark:border-white/10"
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
            <DialogContent
                class="gap-3 rounded-[20px] p-5 sm:max-w-[440px]"
                data-testid="call-next-dialog"
            >
                <div>
                    <DialogTitle class="text-[19px] font-bold"
                        >Call next</DialogTitle
                    >
                    <DialogDescription
                        class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400"
                        >Today before carry-over, urgent first, not-ready
                        skipped</DialogDescription
                    >
                </div>
                <div
                    class="flex min-w-0 flex-col gap-1.5 text-[12px] font-semibold"
                    data-testid="call-next-doctors"
                >
                    <span id="call-next-doctor-label">For which doctor</span>
                    <OperationalSelect
                        :model-value="draftFilters.doctor_id"
                        label="For which doctor"
                        labelledby="call-next-doctor-label"
                        placeholder="Choose a doctor"
                        :options="doctorOptions.slice(1)"
                        :disabled="isApplyingFilters"
                        trigger-class="!h-10 !rounded-[10px] border-0 bg-white px-3 text-[14px] font-normal shadow-none ring-1 ring-[#c7c7cc] dark:bg-card dark:ring-white/20"
                        @update:model-value="chooseDoctor"
                    />
                </div>
                <p
                    v-if="
                        live.callNext &&
                        live.callNext.state !== 'ready' &&
                        live.callNext.reason
                    "
                    aria-hidden="true"
                    class="text-[13px] text-[#6e6e73] dark:text-zinc-400"
                    data-testid="call-next-why-dialog"
                >
                    {{ live.callNext.reason }}
                </p>
                <div
                    v-if="live.callNext"
                    class="flex min-w-0 items-center justify-end gap-2 [&_[data-testid=call-next-button]]:h-10 [&_[data-testid=call-next-button]]:rounded-full [&_[data-testid=call-next-button]]:bg-[#006ae0] [&_[data-testid=call-next-button]]:px-[18px] [&_[data-testid=call-next-button]]:font-semibold [&_[data-testid=call-next-reason]]:sr-only"
                >
                    <CallNextControl
                        :block="live.callNext"
                        :branch-id="live.branch.id"
                        :busy="busyKey !== null"
                        :refresh="refreshBoard"
                        @processing="busyKey = $event ? 'call-next' : null"
                    />
                    <button
                        type="button"
                        class="order-first h-10 shrink-0 rounded-full border border-black/15 px-4 text-[13px] font-bold dark:border-white/20"
                        @click="callNextOpen = false"
                    >
                        Cancel
                    </button>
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
