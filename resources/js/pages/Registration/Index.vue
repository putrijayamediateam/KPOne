<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import PatientBoard from '@/components/patient-board/PatientBoard.vue';
import VisitCancellationDialog from '@/components/patient-board/VisitCancellationDialog.vue';
import BranchesTodayPanel from '@/components/registration/BranchesTodayPanel.vue';
import type { BranchesToday } from '@/components/registration/BranchesTodayPanel.vue';
import QrIntakeTable from '@/components/registration/QrIntakeTable.vue';
import { OperationalSelect } from '@/components/ui/select';
import { doctorDisplayName, formatDate } from '@/lib/presentation';
import {
    queuePresentationLabel,
    waitingDurationLabel,
    servingDurationLabel,
} from '@/lib/r1c2-presentation';
import type { PatientBoardRow, VisitOptions, VisitRow } from '@/types';
// Loaded only on the Dispensing tab (To prepare | Returns to check).
const DispensingSubTabs = defineAsyncComponent(
    () => import('@/components/registration/DispensingSubTabs.vue'),
);

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Patient Registration', href: '/registration' }],
    },
});

const props = defineProps<{
    visits: {
        data: VisitRow[];
        total: number;
        currentPage: number;
        lastPage: number;
        tabCounts?: Record<string, number>;
    };
    options: Pick<VisitOptions, 'branch' | 'doctors'>;
    canCreate: boolean;
    canCheckReturns: boolean;
    // REG-STAGE4: counts for every branch; null unless the account already sees all branches.
    branchesToday: BranchesToday | null;
    /** Clinic operation (owner, 21 Dec 2026): patients on Follow-ups due still to contact. */
    followUpsDue?: number | null;
    qrIntakes: {
        branch: { id: number; code: string; name: string };
        pendingCount: number;
        items: Array<{
            publicId: string;
            status: string;
            displayStatus:
                'pending' | 'reviewed' | 'rejected' | 'expired' | 'data_purged';
            submissionType: 'patient' | 'guardian';
            submittedAt: string;
            expiresAt: string;
            lockVersion: number;
            canVerify: boolean;
            visitUrl: string | null;
            summary: {
                name: string;
                age: number | null;
                purpose: string | null;
                complaint: string | null;
                duration: string | null;
            } | null;
        }>;
        history: { total: number; currentPage: number; lastPage: number };
    } | null;
    /** Prototype tiles: today's branch figures, unfiltered (sales only for billing viewers). */
    boardStats?: {
        visitsToday: number;
        waitingNow: number;
        averageWaitMinutes: number | null;
        notReady: number;
        salesTodaySen: number | null;
    } | null;
    /** Drawn blurred behind the Register visit dialog: no polling, nothing to click. */
    backdrop?: boolean;
    /** The tab a backdrop opens on (a pop-up's page URL carries no ?tab=). */
    tab?: string | null;
}>();
const page = usePage();
const fridgeLog = computed(() => page.props?.fridgeLog);

type BoardTab =
    | 'all'
    | 'waiting'
    | 'triage'
    | 'serving'
    | 'dispensary'
    | 'billing'
    | 'otc'
    | 'completed'
    | 'cancelled'
    | 'qr-intake';
const tabCounts = ref(props.visits.tabCounts);
const tabs = computed<
    Array<{ value: BoardTab; label: string; count?: number }>
>(() => [
    { value: 'all', label: 'Today', count: tabCounts.value?.all },
    { value: 'waiting', label: 'Waiting', count: tabCounts.value?.waiting },
    // TRI-1b: only for CA and CA Supervisor, whose board counts carry `triage` (the first load decides, so the tab
    // stays while a refresh fails).
    ...(tabCounts.value?.triage !== undefined ||
    props.visits?.tabCounts?.triage !== undefined
        ? [
              {
                  value: 'triage' as const,
                  label: 'Triage',
                  count: tabCounts.value?.triage,
              },
          ]
        : []),
    { value: 'serving', label: 'Serving Now', count: tabCounts.value?.serving },
    {
        value: 'dispensary',
        label: 'Dispensing',
        count: tabCounts.value?.dispensary,
    },
    {
        value: 'billing',
        label: 'Awaiting billing',
        count: tabCounts.value?.billing,
    },
    // Prototype OTC tab: shown when the server counts it.
    ...(tabCounts.value?.otc !== undefined
        ? [{ value: 'otc' as const, label: 'OTC', count: tabCounts.value?.otc }]
        : []),
    {
        value: 'completed',
        label: 'Completed',
        count: tabCounts.value?.completed,
    },
    {
        value: 'cancelled',
        label: 'Cancelled',
        count: tabCounts.value?.cancelled,
    },
    ...(props.qrIntakes
        ? [
              {
                  value: 'qr-intake' as const,
                  label: 'Check-in requests',
                  count: props.qrIntakes.pendingCount,
              },
          ]
        : []),
]);
const initialTab =
    props.tab ??
    new URLSearchParams(page.url.split('?', 2)[1] ?? '').get('tab');
const activeTab = ref<BoardTab>(
    initialTab === 'qr-intake' && props.qrIntakes
        ? 'qr-intake'
        : initialTab === 'triage' &&
            props.visits.tabCounts?.triage !== undefined
          ? 'triage'
          : [
                  'waiting',
                  'serving',
                  'dispensary',
                  'billing',
                  'otc',
                  'completed',
                  'cancelled',
              ].includes(initialTab ?? '')
            ? (initialTab as BoardTab)
            : 'all',
);
const rows = ref(props.visits.data);
const total = ref(props.visits.total);
const currentPage = ref(props.visits.currentPage);
const lastPage = ref(props.visits.lastPage);
const loading = ref(false);
const error = ref('');
const liveRefreshNotice = ref('');
const searchComposing = ref(false);
const busyKey = ref<string | null>(null);
const showMoreFilters = ref(false);
const cancellationRow = ref<PatientBoardRow | null>(null);
const cancelOpen = ref(false);
const today = new Intl.DateTimeFormat('en-CA', {
    timeZone: props.options.branch.timezone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
}).format(new Date());
const form = reactive({
    patient_query: '',
    doctor_id: '',
    visit_type: '',
    priority: '',
    coverage_type: '',
    board_status: (activeTab.value === 'triage' ? 'triage' : 'all') as BoardTab,
    date_from: today,
    date_to: today,
    // Owner, 21 Dec 2026: on today's board, open visits from earlier days stay listed as Carry-over.
    carry_over: true,
});
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
let searchGeneration = 0;
let appliedFilters = { ...form };
let pollTimer: ReturnType<typeof setTimeout> | undefined;
let requestController: AbortController | undefined;
let pollingEnabled = false;
let disposed = false;
let pollFailures = 0;
let pollingStopped = false;
const plannedTab = computed(() => false);
const isQrIntake = computed(() => activeTab.value === 'qr-intake');
const coverageOptions = [
    { value: '', label: 'All coverage' },
    { value: 'self_pay', label: 'Self-pay' },
    { value: 'panel', label: 'Panel' },
];
const urgencyOptions = [
    { value: '', label: 'All urgency' },
    { value: 'urgent', label: 'Urgent' },
    { value: 'normal', label: 'Normal' },
];
const visitTypeOptions = [
    { value: '', label: 'All' },
    { value: 'consultation', label: 'Consultation' },
    { value: 'otc', label: 'OTC' },
];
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
const boardEmptyMessage = computed(() => error.value || undefined);
const registrationDateLabel = computed(() =>
    form.date_from === form.date_to
        ? formatDate(form.date_from)
        : `${formatDate(form.date_from)}–${formatDate(form.date_to)}`,
);
const isCustomDateFilter = computed(
    () => form.date_from !== today || form.date_to !== today,
);
const boardRows = computed<PatientBoardRow[]>(() =>
    rows.value.map((visit) => {
        const status =
            visit.status === 'completed'
                ? { label: 'Completed', tone: 'neutral' as const }
                : visit.awaitingBilling
                  ? { label: 'Awaiting billing', tone: 'neutral' as const }
                  : visit.dispensaryStatus
                    ? {
                          label:
                              visit.dispensaryStatus === 'pending'
                                  ? 'Pending'
                                  : visit.dispensaryStatus ===
                                      'awaiting_doctor_check'
                                    ? "Waiting for doctor's check"
                                    : 'Dispensing',
                          tone:
                              visit.dispensaryStatus === 'pending'
                                  ? ('waiting' as const)
                                  : ('serving' as const),
                      }
                    : visit.status === 'cancelled'
                      ? { label: 'Cancelled', tone: 'cancelled' as const }
                      : visit.queueStatus === 'serving'
                        ? { label: 'Serving Now', tone: 'serving' as const }
                        : visit.queueStatus === 'waiting' &&
                            visit.triage?.triaged === false
                          ? // Owner, 20 Dec 2026: a new consultation goes to Triage first.
                            { label: 'Triage', tone: 'waiting' as const }
                          : visit.queueStatus === 'waiting'
                            ? { label: 'Waiting', tone: 'waiting' as const }
                            : visit.queueStatus === 'removed'
                              ? {
                                    label: queuePresentationLabel({
                                        status: 'removed',
                                        removalReason: visit.queueRemovalReason,
                                        visitStatus: visit.status,
                                    }),
                                    tone: 'removed' as const,
                                }
                              : {
                                    label: 'Registered',
                                    tone: 'neutral' as const,
                                };

        return {
            key: visit.visitNumber,
            canWhatsapp: visit.canWhatsapp,
            callRoom: visit.callRoom ?? null,
            details: visit.details ?? null,
            callHold: visit.callHold,
            triage: visit.triage,
            triageUrl:
                visit.triage?.triaged === false
                    ? ((visit as typeof visit & { triageUrl?: string | null })
                          .triageUrl ?? null)
                    : null,
            carryOver: visit.carryOver ?? false,
            patientName: visit.patientName,
            patientNumber: visit.patientNumber,
            patientAgeSex: visit.patientAgeSex ?? null,
            visitType: visit.visitType,
            visitNote: visit.visitNote ?? null,
            stepMinutes: visit.isHeld ? null : visit.durationMinutes,
            visitNumber: visit.visitNumber,
            queueNumber: visit.queueNumber,
            arrivedDate: formatDate(
                visit.registeredAtDate,
                props.options.branch.timezone,
            ),
            arrivedTime: compactTime(visit.registeredAt),
            visitNotes: visit.visitReasonExcerpt,
            doctorName: visit.doctorName,
            // Prototype: an OTC visit's coverage chip reads "OTC".
            coverageLabel:
                visit.visitType === 'otc' && visit.coverageLabel === 'Self-pay'
                    ? 'OTC'
                    : visit.coverageLabel,
            panelNote: visit.panelNote,
            durationLabel: visit.isHeld
                ? 'On Hold'
                : visit.dispensaryStatus
                  ? visit.durationMinutes === null
                      ? '—'
                      : `${visit.durationMinutes} min here`
                  : visit.queueStatus === 'serving'
                    ? servingDurationLabel(visit.durationMinutes)
                    : visit.queueStatus === 'waiting'
                      ? waitingDurationLabel(visit.durationMinutes)
                      : '—',
            waitingMinutes:
                !visit.isHeld && visit.queueStatus === 'waiting'
                    ? visit.durationMinutes
                    : null,
            priority: visit.priority,
            returnedFromDispensary: visit.returnedFromDispensary,
            dispensaryUrl: visit.dispensaryUrl,
            billingUrl: visit.billingUrl,
            historyUrl: visit.historyUrl,
            awaitingBilling: visit.awaitingBilling,
            completedAt: visit.completedAt,
            statusLabel: visit.isHeld ? 'On Hold' : status.label,
            statusTone: visit.isHeld ? ('held' as const) : status.tone,
            can: visit.can,
            source: visit,
        };
    }),
);

const clearBoard = () => {
    tabCounts.value = undefined;
    rows.value = [];
    total.value = 0;
    currentPage.value = 1;
    lastPage.value = 1;
};
const clearPollTimer = () => {
    if (pollTimer !== undefined) {
        clearTimeout(pollTimer);
        pollTimer = undefined;
    }
};
const pollProtected = () =>
    cancelOpen.value ||
    busyKey.value !== null ||
    searchComposing.value ||
    !!document.querySelector(
        '[role="menu"][data-state="open"], [role="dialog"]:not([data-state="closed"]), [role="alertdialog"]:not([data-state="closed"]), [role="listbox"][data-state="open"], dialog[open]',
    ) ||
    (!!document.activeElement?.matches(
        'input, textarea, select, [contenteditable]:not([contenteditable="false"]), [role="textbox"], [role="combobox"]',
    ) &&
        (document.activeElement.id !== 'registration-board-search' ||
            form.patient_query !== appliedFilters.patient_query));
const schedulePoll = () => {
    clearPollTimer();

    if (
        !pollingEnabled ||
        disposed ||
        document.hidden ||
        pollingStopped ||
        isQrIntake.value
    ) {
        return;
    }

    pollTimer = setTimeout(
        () => {
            pollTimer = undefined;
            void search(currentPage.value, true);
        },
        pollFailures ? Math.min(60_000, 10_000 * 2 ** pollFailures) : 10_000,
    );
};
const recordSearchFailure = (automatic: boolean, message: string) => {
    pollingStopped = ++pollFailures >= 3;

    if (automatic) {
        liveRefreshNotice.value =
            'Live refresh paused. Showing last successful results.' +
            (pollingStopped ? ' Press Search to try again.' : '');
    } else {
        error.value = message;
        clearBoard();
    }
};
// `force`: the visit pop-up saved a change and stays open, so the open dialog must not hold the refresh back.
const search = async (page = 1, automatic = false, force = false) => {
    if (disposed) {
        return;
    }

    if (
        automatic &&
        (!pollingEnabled ||
            document.hidden ||
            pollingStopped ||
            isQrIntake.value ||
            (!force && (requestController || pollProtected())))
    ) {
        schedulePoll();

        return;
    }

    const generation = ++searchGeneration;
    clearPollTimer();
    requestController?.abort();
    requestController = undefined;

    if (plannedTab.value) {
        clearBoard();
        loading.value = false;
        error.value = '';

        return;
    }

    if (!automatic) {
        appliedFilters = { ...form };
        pollFailures = 0;
        pollingStopped = false;
        error.value = '';
        liveRefreshNotice.value = '';
    }

    const request = new AbortController();
    requestController = request;
    loading.value = !automatic;

    try {
        const response = await fetch('/registration/search', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            signal: request.signal,
            body: JSON.stringify({ ...appliedFilters, page }),
        });
        const payload = await response.json();

        if (generation !== searchGeneration) {
            return;
        }

        if (disposed || (automatic && !force && pollProtected())) {
            return;
        }

        if (!response.ok) {
            const validationErrors = payload.errors as
                Record<string, string[]> | undefined;
            recordSearchFailure(
                automatic,
                payload.message ??
                    (validationErrors
                        ? Object.values(validationErrors)[0]?.[0]
                        : undefined) ??
                    'Registration search could not be completed.',
            );
            console.error(
                `Registration search failed with status ${response.status}`,
            );

            return;
        }

        tabCounts.value = payload.tabCounts;
        rows.value = payload.data;
        total.value = payload.total;
        currentPage.value = payload.currentPage;
        lastPage.value = payload.lastPage;
        error.value = '';
        liveRefreshNotice.value = '';
        pollFailures = 0;
    } catch (thrown) {
        if (generation === searchGeneration) {
            if (!disposed && (!automatic || !pollProtected())) {
                recordSearchFailure(
                    automatic,
                    'Registration search could not be completed.',
                );
                console.error('Registration search request failed', thrown);
            }
        }
    } finally {
        if (generation === searchGeneration) {
            if (!disposed) {
                if (requestController === request) {
                    requestController = undefined;
                }

                loading.value = false;
                schedulePoll();
            }
        }
    }
};
const selectTab = (tab: BoardTab) => {
    activeTab.value = tab;

    if (tab === 'qr-intake') {
        ++searchGeneration;
        clearPollTimer();
        requestController?.abort();
        requestController = undefined;
        loading.value = false;
        window.history.replaceState({}, '', '/registration?tab=qr-intake');

        return;
    }

    if (window.location.search !== '') {
        window.history.replaceState({}, '', '/registration');
    }

    form.board_status = tab;
    void search(1);
};
const advancedFilterCount = computed(
    () =>
        [form.priority, form.visit_type].filter(Boolean).length +
        (form.date_from !== today || form.date_to !== today ? 1 : 0),
);
const resetFilters = () => {
    Object.assign(form, {
        patient_query: '',
        doctor_id: '',
        visit_type: '',
        priority: '',
        coverage_type: '',
        board_status: activeTab.value,
        date_from: today,
        date_to: today,
    });
    showMoreFilters.value = false;
    void search(1);
};
const source = (row: PatientBoardRow) => row.source as VisitRow;
const refreshAppliedBoard = (force = false) => {
    pollFailures = 0;
    pollingStopped = false;
    // Wait for dialogs and busy controls to close; the existing automatic search
    // keeps the applied filters/page and checks typing, menus and stale responses.
    void nextTick(() => search(currentPage.value, true, force));
};
const runMutation = (
    row: PatientBoardRow,
    method: 'post' | 'patch',
    url: string,
    data: Record<string, number | string>,
) => {
    busyKey.value = row.key;
    let succeeded = false;
    router[method](url, data, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            succeeded = true;
        },
        onError: (errors) => {
            error.value =
                Object.values(errors)[0] ??
                'The action could not be completed.';
        },
        onFinish: () => {
            busyKey.value = null;

            if (succeeded) {
                refreshAppliedBoard();
            }
        },
    });
};
const sendToWaiting = (row: PatientBoardRow) =>
    runMutation(
        row,
        'post',
        `/visits/${encodeURIComponent(row.visitNumber)}/queue`,
        {
            expected_branch_id: props.options.branch.id,
            visit_lock_version: source(row).visitLockVersion,
            from: 'registration',
        },
    );
const callIn = (row: PatientBoardRow) =>
    runMutation(
        row,
        'patch',
        `/visits/${encodeURIComponent(row.visitNumber)}/queue/call`,
        {
            expected_branch_id: props.options.branch.id,
            visit_lock_version: source(row).visitLockVersion,
            queue_lock_version: source(row).queueLockVersion!,
            from: 'registration',
        },
    );
const openConsultation = (row: PatientBoardRow) =>
    runMutation(
        row,
        'post',
        `/visits/${encodeURIComponent(row.visitNumber)}/encounter`,
        {
            expected_branch_id: props.options.branch.id,
            visit_lock_version: source(row).visitLockVersion,
            queue_lock_version: source(row).queueLockVersion!,
        },
    );
// OTC: the CA opens the Dispensary case of an OTC visit (no doctor, queue or consultation).
const dispenseOtc = (row: PatientBoardRow) =>
    runMutation(
        row,
        'post',
        `/visits/${encodeURIComponent(row.visitNumber)}/dispense`,
        { expected_branch_id: props.options.branch.id },
    );
// OTC: announce the waiting patient's B number to the dispensary on the TV. Dispense does not need a call first.
const callOtcToDispensary = (row: PatientBoardRow) =>
    runMutation(
        row,
        'post',
        `/visits/${encodeURIComponent(row.visitNumber)}/otc-queue/call`,
        { expected_branch_id: props.options.branch.id },
    );
const requestCancellation = (row: PatientBoardRow) => {
    cancellationRow.value = row;
    cancelOpen.value = true;
};
const changeQrHistoryPage = (qrHistoryPage: number) => {
    // router.reload() always preserves scroll and component state; that is the
    // point of "reload" versus a full visit.
    router.reload({
        only: ['qrIntakes'],
        data: { qr_history_page: qrHistoryPage },
    });
};
const handleVisibility = () => {
    if (!pollingEnabled || disposed) {
        return;
    }

    if (document.hidden) {
        ++searchGeneration;
        clearPollTimer();
        requestController?.abort();
        requestController = undefined;
        loading.value = false;
    } else if (!pollingStopped) {
        void search(currentPage.value, true);
    }
};
onMounted(() => {
    // Browser polling requires a document lifecycle; SSR/non-DOM rendering has none.
    if (
        typeof document === 'undefined' ||
        typeof document.addEventListener !== 'function' ||
        typeof document.removeEventListener !== 'function'
    ) {
        return;
    }

    if (props.backdrop) {
        return;
    }

    // Clean Look rail links open a board tab (?tab=dispensary, ?tab=billing): load that tab's rows at once.
    if (activeTab.value !== 'all' && activeTab.value !== 'qr-intake') {
        form.board_status = activeTab.value;
        void search(1);
    }

    pollingEnabled = true;
    document.addEventListener('visibilitychange', handleVisibility);
    schedulePoll();
});
onBeforeUnmount(() => {
    disposed = true;
    pollingEnabled = false;
    ++searchGeneration;
    clearPollTimer();
    requestController?.abort();
    requestController = undefined;

    if (typeof document !== 'undefined') {
        document.removeEventListener?.('visibilitychange', handleVisibility);
    }
});
// CL3 (Clean Look stage 3, owner 28 Nov 2026): the demo layout. Everything below is computed in the browser from what
// the page already receives; no request, permission or payload changes.
// "Today" is the board (value 'all', so it also answers to the board's first tab); Online Check-in Requests keeps its own tab.
// REG-STAGE4: "My branch" (the board) or "All branches" (counts only). Offered only when the server sent the counts.
const branchScope = ref<'mine' | 'all'>('mine');
const showAllBranches = computed(
    () => props.branchesToday !== null && branchScope.value === 'all',
);
// The patient board itself (not All branches, Online Check-in Requests or a planned tab): the island and the board show.
const onBoard = computed(
    () =>
        !(showAllBranches.value && props.branchesToday) &&
        !(isQrIntake.value && props.qrIntakes) &&
        !plannedTab.value,
);
let branchesTimer: number | undefined;
const stopBranchesTimer = () => {
    if (branchesTimer !== undefined) {
        window.clearInterval(branchesTimer);
        branchesTimer = undefined;
    }
};
watch(showAllBranches, (on) => {
    stopBranchesTimer();

    if (on) {
        // The board refreshes through its own search; the all-branch counts reload on their own every 30 seconds.
        branchesTimer = window.setInterval(() => {
            if (!document.hidden) {
                router.reload({ only: ['branchesToday'] });
            }
        }, 30000);
    }
});
onBeforeUnmount(stopBranchesTimer);
const viewTabs = computed(() => [
    { value: 'all', label: 'Registration board', count: tabCounts.value?.all },
    ...tabs.value.filter((tab) => tab.value === 'qr-intake'),
]);
const statusTabs = computed(() =>
    tabs.value.filter((tab) => tab.value !== 'qr-intake'),
);
const selectView = (value: string) => {
    // Choosing Today or Online Check-in Requests leaves the all-branch counts, so the tab the person pressed is the one they see.
    branchScope.value = 'mine';

    return selectTab(
        value === 'qr-intake'
            ? 'qr-intake'
            : form.board_status === 'qr-intake'
              ? 'all'
              : form.board_status,
    );
};
const permissions = computed<string[]>(
    () =>
        (page as { props?: { auth?: { permissions?: string[] } | null } }).props
            ?.auth?.permissions ?? [],
);
// Owner, 7 Dec 2026: the CA may close the helpful information to give the board the full width.
// Redesign round 2 (owner, 9 Dec 2026, layout B): the board opens with the helpful information folded away.
const can = (...names: string[]) =>
    names.some((name) => permissions.value.includes(name));
// Demo right panel: each card folds with its chevron; "Good to know" starts folded.
const chooseDoctor = (id: number | '') => {
    form.doctor_id = id === '' ? '' : String(id);
    void search(1);
};
// The Filters badge counts every choice inside Filters, the doctor included.
const moreFilterCount = computed(
    () =>
        advancedFilterCount.value +
        (form.coverage_type ? 1 : 0) +
        (form.doctor_id !== '' ? 1 : 0),
);
// Page review (owner, 7 Dec 2026, layout C): the filters apply at once, like the doctor pills.
const filterGroups = [
    { key: 'coverage_type', label: 'Coverage', options: coverageOptions },
    { key: 'priority', label: 'Urgency', options: urgencyOptions },
    { key: 'visit_type', label: 'Visit type', options: visitTypeOptions },
] as const;
const chooseFilter = (
    key: 'coverage_type' | 'priority' | 'visit_type',
    value: string,
) => {
    form[key] = value;
    void search(1);
};
const chooseDates = (range: { from: string; to: string }) => {
    form.date_from = range.from;
    form.date_to = range.to;
    void search(1);
};
// Steps one day back or forward, never past the branch's today; UTC arithmetic keeps the day exact.
const shiftDay = (days: number) => {
    const day = new Date(`${form.date_from}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);
    const next = day.toISOString().slice(0, 10);

    if (next > today) {
        return;
    }

    chooseDates({ from: next, to: next });
};
const backToToday = () => chooseDates({ from: today, to: today });
const dayLabel = computed(() =>
    form.date_from === today ? 'Today' : registrationDateLabel.value,
);
// The filters in use, in words, so the CA sees at once why the board is short.
const activeFilters = computed(() =>
    [
        props.options.doctors.find(
            (doctor) => String(doctor.id) === String(form.doctor_id),
        )?.name,
        ...filterGroups.map(
            (group) =>
                group.options.find(
                    (option) =>
                        option.value && option.value === form[group.key],
                )?.label,
        ),
        isCustomDateFilter.value ? registrationDateLabel.value : undefined,
    ].filter((word): word is string => !!word),
);
// Prototype tiles (rebuilt 21 Dec 2026): Visits today, Waiting now, Average wait to doctor, Not ready to call and,
// for billing viewers, Sales so far today. Branch figures for today, not the filtered board.
const ringgit = (sen: number) =>
    `RM ${(sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const kpis = computed(() => {
    const stats = props.boardStats;

    if (!stats) {
        return [];
    }

    return [
        {
            label: 'Visits today',
            value: String(stats.visitsToday),
            ink: 'text-[#1d1d1f] dark:text-foreground',
        },
        {
            label: 'Waiting now',
            value: String(stats.waitingNow),
            ink: 'text-[#1a4fa0] dark:text-blue-300',
        },
        {
            label: 'Average wait to doctor',
            value:
                stats.averageWaitMinutes === null
                    ? '—'
                    : `${stats.averageWaitMinutes} min`,
            ink: 'text-[#1d1d1f] dark:text-foreground',
        },
        {
            label: 'Not ready to call',
            value: String(stats.notReady),
            ink: 'text-[#a3121c] dark:text-red-300',
        },
        ...(stats.salesTodaySen === null
            ? []
            : [
                  {
                      label: 'Sales so far today',
                      value: ringgit(stats.salesTodaySen),
                      ink: 'text-[#1d7a3a] dark:text-green-300',
                  },
              ]),
    ];
});
// Prototype filter panel: quick dates as pills (Last 90 days is left out: the board allows 31 days at most).
const shiftIso = (iso: string, days: number) => {
    const day = new Date(`${iso}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);

    return day.toISOString().slice(0, 10);
};
const quickDates = computed(() => {
    const d = new Date(`${today}T00:00:00Z`);
    const weekday = (d.getUTCDay() + 6) % 7; // Monday = 0
    const lastWeekStart = shiftIso(today, -weekday - 7);
    const firstOfMonth = `${today.slice(0, 8)}01`;
    const lastMonthEnd = shiftIso(firstOfMonth, -1);

    return [
        { label: 'Today', from: today, to: today },
        { label: 'Last 7 days', from: shiftIso(today, -6), to: today },
        {
            label: 'Last week',
            from: lastWeekStart,
            to: shiftIso(lastWeekStart, 6),
        },
        {
            label: 'Last month',
            from: `${lastMonthEnd.slice(0, 8)}01`,
            to: lastMonthEnd,
        },
    ];
});
const pillClass = (on: boolean) =>
    on
        ? 'border-[#006ae0] bg-[#006ae0] text-white'
        : 'border-black/15 bg-white text-[#1d1d1f] dark:border-white/15 dark:bg-transparent dark:text-foreground';
const clearAll = () => resetFilters();
</script>

<template>
    <Head v-if="!backdrop" title="Patient Registration" />
    <!-- Rebuilt 21 Dec 2026 (owner: "same as the prototype, from font to button"): the prototype's Registration board,
         its sizes, colours and borders, on the real board's data and actions. -->
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 pt-[22px] pb-10 text-[14px] leading-[1.45] text-[#1d1d1f] sm:px-[26px] dark:text-foreground"
    >
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1
                    class="m-0 text-[26px] leading-[1.15] font-bold text-foreground"
                >
                    {{
                        isQrIntake ? 'Check-in requests' : 'Registration board'
                    }}
                </h1>
                <div
                    class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400"
                >
                    {{
                        isQrIntake
                            ? 'Patients who filled the QR form on their phone'
                            : 'Every patient in the branch today, from registration to payment'
                    }}
                </div>
            </div>
            <div class="w-40">
                <OperationalSelect
                    label="Branch"
                    trigger-class="border-0 !h-[38px] !rounded-[10px] !border-[1px] border-solid !border-[#007aff] !bg-white font-bold shadow-[0_1px_4px_rgba(0,0,0,0.08)] dark:!bg-card"
                    :model-value="branchScope"
                    :options="[
                        { value: 'mine', label: options.branch.name },
                        ...(branchesToday
                            ? [{ value: 'all', label: 'All branches' }]
                            : []),
                    ]"
                    @update:model-value="branchScope = $event as 'mine' | 'all'"
                />
            </div>
        </header>

        <nav
            aria-label="Registration"
            class="flex flex-wrap gap-0.5 self-start rounded-full bg-black/[0.06] p-1 max-sm:rounded-3xl dark:bg-white/10"
        >
            <button
                v-for="tab in viewTabs"
                :key="tab.value"
                type="button"
                :data-tab="tab.value"
                class="flex items-center gap-2 rounded-full px-[18px] py-[9px] text-[14px] font-bold max-sm:px-[11px] max-sm:text-[13px]"
                :class="
                    (isQrIntake ? 'qr-intake' : 'all') === tab.value &&
                    !showAllBranches
                        ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                        : 'text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400 dark:hover:text-foreground'
                "
                :aria-current="
                    (isQrIntake ? 'qr-intake' : 'all') === tab.value
                        ? 'page'
                        : undefined
                "
                @click="selectView(tab.value)"
            >
                {{ tab.label
                }}<span
                    v-if="tab.count !== undefined && tab.count !== null"
                    class="rounded-full bg-[#006ae0] px-2 py-px text-xs text-white tabular-nums"
                    >{{ tab.count }}</span
                >
            </button>
            <!-- Clinic operation (owner, 21 Dec 2026): Follow-ups due, patients the doctor asked to come back. -->
            <Link
                v-if="can('visits.create.branch')"
                href="/follow-ups"
                class="flex items-center gap-2 rounded-full px-[18px] py-[9px] text-[14px] font-bold text-[#6e6e73] hover:text-[#1d1d1f] max-sm:px-[11px] max-sm:text-[13px] dark:text-zinc-400 dark:hover:text-foreground"
                >Follow-ups due<span
                    v-if="followUpsDue"
                    class="rounded-full bg-[#006ae0] px-2 py-px text-xs text-white tabular-nums"
                    >{{ followUpsDue }}</span
                ></Link
            >
            <Link
                v-if="can('patients.search.organisation')"
                href="/patients"
                class="flex items-center gap-2 rounded-full px-[18px] py-[9px] text-[14px] font-bold text-[#6e6e73] hover:text-[#1d1d1f] max-sm:px-[11px] max-sm:text-[13px] dark:text-zinc-400 dark:hover:text-foreground"
                >Patients</Link
            >
            <Link
                v-if="fridgeLog"
                href="/fridge-log"
                class="flex items-center gap-2 rounded-full px-[18px] py-[9px] text-[14px] font-bold text-[#6e6e73] hover:text-[#1d1d1f] max-sm:px-[11px] max-sm:text-[13px] dark:text-zinc-400 dark:hover:text-foreground"
                >Fridge log<span
                    v-if="fridgeLog.due"
                    class="rounded-full bg-[#006ae0] px-2 py-px text-xs text-white tabular-nums"
                    >{{ fridgeLog.due }}</span
                ></Link
            >
        </nav>

        <div
            v-if="onBoard && kpis.length"
            data-testid="registration-tiles"
            class="grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-2.5"
        >
            <div
                v-for="k in kpis"
                :key="k.label"
                class="rounded-2xl bg-white px-3.5 py-3 shadow-[0_1px_2px_rgba(0,0,0,0.04)] dark:bg-card dark:ring-1 dark:ring-white/10"
            >
                <div class="text-xs text-[#6e6e73] dark:text-zinc-400">
                    {{ k.label }}
                </div>
                <div class="text-[22px] font-bold tabular-nums" :class="k.ink">
                    {{ k.value }}
                </div>
            </div>
        </div>

        <BranchesTodayPanel
            v-if="showAllBranches && branchesToday"
            :today="branchesToday"
        />

        <QrIntakeTable
            v-else-if="isQrIntake && qrIntakes"
            :branch="qrIntakes.branch"
            :items="qrIntakes.items"
            :history="qrIntakes.history"
            @history-page-change="changeQrHistoryPage"
        />

        <section
            v-else
            class="rounded-[18px] bg-white p-3.5 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] dark:bg-card dark:ring-1 dark:ring-white/10"
        >
            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div
                    role="tablist"
                    aria-label="Patient board status"
                    class="flex flex-wrap gap-0.5 rounded-full bg-black/[0.06] p-[3px] dark:bg-white/10"
                >
                    <button
                        v-for="tab in statusTabs"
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
                        @click="selectTab(tab.value)"
                    >
                        {{ tab.label }}
                        <span
                            class="inline-block min-w-5 rounded-full px-1.5 text-center text-[11px] tabular-nums"
                            :class="
                                activeTab === tab.value
                                    ? 'bg-[#007aff] text-white'
                                    : 'bg-black/[0.08] text-[#3a3a3c] dark:bg-white/10 dark:text-zinc-300'
                            "
                            >{{ tab.count ?? '·' }}</span
                        >
                    </button>
                </div>
                <Link
                    v-if="canCreate"
                    href="/registration/create"
                    class="rounded-full bg-[#006ae0] px-[18px] py-2.5 font-semibold text-white hover:bg-[#005bc4]"
                    >+ Register visit</Link
                >
            </div>
            <DispensingSubTabs
                v-if="
                    activeTab === 'dispensary' &&
                    canCheckReturns &&
                    can('dispensary.view.branch')
                "
                class="mt-3"
                current="prepare"
                :prepare-count="tabCounts?.dispensary ?? null"
            />
            <form
                class="mt-3 flex flex-wrap gap-2.5"
                @submit.prevent="search(1)"
            >
                <label
                    class="flex h-[38px] flex-[1_1_220px] items-center gap-2 rounded-full border border-[#8a8a93] px-3.5 dark:border-white/25"
                >
                    <span class="sr-only">Search patients</span>
                    <Search class="size-4 shrink-0 text-[#6e6e73]" />
                    <input
                        id="registration-board-search"
                        v-model="form.patient_query"
                        type="search"
                        autocomplete="off"
                        class="min-w-0 flex-1 border-0 bg-transparent outline-none"
                        placeholder="Patient name or exact Patient No."
                        @compositionstart="searchComposing = true"
                        @compositionend="searchComposing = false"
                    />
                </label>
                <span
                    v-if="form.date_from === form.date_to"
                    class="inline-flex h-[38px] items-center gap-1 rounded-full border border-[#c7c7cc] bg-white px-1 dark:border-white/20 dark:bg-card"
                    ><button
                        type="button"
                        aria-label="Previous day"
                        class="px-2 py-1 font-bold"
                        :disabled="loading"
                        @click="shiftDay(-1)"
                    >
                        ‹</button
                    ><span
                        class="min-w-[70px] text-center text-[13px] font-bold"
                        >{{ dayLabel }}</span
                    ><button
                        type="button"
                        aria-label="Next day"
                        class="px-2 py-1 font-bold"
                        :class="
                            form.date_from >= today
                                ? 'text-[#c7c7cc] dark:text-zinc-600'
                                : ''
                        "
                        :disabled="loading || form.date_from >= today"
                        @click="shiftDay(1)"
                    >
                        ›
                    </button></span
                >
                <span
                    v-else
                    class="inline-flex h-[38px] items-center rounded-full border border-[#c7c7cc] bg-white px-3 text-[13px] font-bold dark:border-white/20 dark:bg-card"
                    >{{ registrationDateLabel }}</span
                >
                <button
                    v-if="isCustomDateFilter"
                    type="button"
                    class="text-[13px] font-bold text-[#006ae0]"
                    @click="backToToday"
                >
                    Back to today
                </button>
                <button
                    type="button"
                    class="inline-flex h-[38px] items-center gap-1.5 rounded-full border bg-white px-3.5 font-bold dark:bg-card"
                    :class="
                        showMoreFilters || moreFilterCount
                            ? 'border-[#006ae0]'
                            : 'border-[#c7c7cc] dark:border-white/20'
                    "
                    :aria-expanded="showMoreFilters ? 'true' : 'false'"
                    aria-controls="registration-filters"
                    @click="showMoreFilters = !showMoreFilters"
                >
                    Filters<span
                        v-if="moreFilterCount"
                        class="rounded-full bg-[#006ae0] px-[7px] text-xs text-white"
                        >{{ moreFilterCount }}</span
                    >
                </button>
            </form>
            <div
                v-if="showMoreFilters"
                id="registration-filters"
                class="mt-2.5 flex flex-col gap-2.5 rounded-[14px] border border-black/[0.08] bg-white p-3.5 shadow-[0_6px_24px_rgba(0,0,0,0.12)] dark:border-white/10 dark:bg-card"
            >
                <div
                    role="group"
                    aria-label="Doctor"
                    class="flex flex-wrap items-center gap-1.5"
                >
                    <span
                        class="w-[90px] text-xs font-semibold text-[#6e6e73] dark:text-zinc-400"
                        >Doctor</span
                    >
                    <button
                        v-for="doctor in [
                            { id: '' as const, name: 'All doctors' },
                            ...options.doctors,
                        ]"
                        :key="doctor.id"
                        type="button"
                        class="rounded-full border px-3 py-1.5 text-[13px] font-semibold"
                        :class="
                            pillClass(
                                String(form.doctor_id) === String(doctor.id),
                            )
                        "
                        :aria-pressed="
                            String(form.doctor_id) === String(doctor.id)
                                ? 'true'
                                : 'false'
                        "
                        @click="chooseDoctor(doctor.id)"
                    >
                        {{
                            doctor.id === ''
                                ? doctor.name
                                : doctorDisplayName(doctor.name)
                        }}
                    </button>
                </div>
                <div
                    v-for="group in filterGroups"
                    :key="group.key"
                    role="group"
                    :aria-label="group.label"
                    class="flex flex-wrap items-center gap-1.5"
                >
                    <span
                        class="w-[90px] text-xs font-semibold text-[#6e6e73] dark:text-zinc-400"
                        >{{ group.label }}</span
                    >
                    <button
                        v-for="option in group.options"
                        :key="option.value"
                        type="button"
                        class="rounded-full border px-3 py-1.5 text-[13px] font-semibold"
                        :class="pillClass(form[group.key] === option.value)"
                        :aria-pressed="
                            form[group.key] === option.value ? 'true' : 'false'
                        "
                        @click="chooseFilter(group.key, option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <div
                    role="group"
                    aria-label="Quick dates"
                    class="flex flex-wrap items-center gap-1.5"
                >
                    <span
                        class="w-[90px] text-xs font-semibold text-[#6e6e73] dark:text-zinc-400"
                        >Quick dates</span
                    >
                    <button
                        v-for="range in quickDates"
                        :key="range.label"
                        type="button"
                        class="rounded-full border px-3 py-1.5 text-[13px] font-semibold"
                        :class="
                            pillClass(
                                form.date_from === range.from &&
                                    form.date_to === range.to,
                            )
                        "
                        @click="chooseDates(range)"
                    >
                        {{ range.label }}
                    </button>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <span
                        class="w-[90px] text-xs font-semibold text-[#6e6e73] dark:text-zinc-400"
                        >Dates</span
                    >
                    <input
                        type="date"
                        aria-label="From"
                        class="h-10 w-40 rounded-[10px] border-[1px] border-solid border-[#c7c7cc] bg-white px-3 dark:border-white/20 dark:bg-card"
                        :max="today"
                        :value="form.date_from"
                        @change="
                            chooseDates({
                                from: ($event.target as HTMLInputElement).value,
                                to: form.date_to,
                            })
                        "
                    /><span>to</span
                    ><input
                        type="date"
                        aria-label="To"
                        class="h-10 w-40 rounded-[10px] border-[1px] border-solid border-[#c7c7cc] bg-white px-3 dark:border-white/20 dark:bg-card"
                        :max="today"
                        :value="form.date_to"
                        @change="
                            chooseDates({
                                from: form.date_from,
                                to: ($event.target as HTMLInputElement).value,
                            })
                        "
                    />
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-xs text-[#6e6e73] dark:text-zinc-400"
                        >Filters apply at once.</span
                    >
                    <button
                        type="button"
                        class="text-[13px] font-bold text-[#a3121c] dark:text-red-300"
                        @click="clearAll"
                    >
                        Clear all
                    </button>
                </div>
            </div>
            <div
                v-if="activeFilters.length"
                class="mt-2 rounded-[10px] bg-[#e8f0fe] px-2.5 py-1.5 text-[13px] text-[#1a4fa0] dark:bg-blue-500/15 dark:text-blue-200"
            >
                <b>Filtered board · counts follow the filters:</b>
                {{ activeFilters.join(' · ') }}
            </div>
            <InputError class="mt-2" :message="error" />
            <p
                v-if="liveRefreshNotice"
                role="status"
                class="mt-2 text-xs text-[#6e6e73]"
            >
                {{ liveRefreshNotice }}
            </p>
            <PatientBoard
                class="mt-2.5"
                :branch-id="options.branch.id"
                from="registration"
                layout="rows"
                :direct-work="
                    activeTab === 'dispensary' || activeTab === 'billing'
                "
                :rows="boardRows"
                :busy-key="busyKey"
                :empty-message="
                    boardEmptyMessage ??
                    (activeTab === 'triage'
                        ? 'Every waiting consultation has a triage.'
                        : undefined)
                "
                @send-to-waiting="sendToWaiting"
                @readiness-changed="refreshAppliedBoard"
                @visit-saved="refreshAppliedBoard(true)"
                @call="callIn"
                @open-consultation="openConsultation"
                @dispense="dispenseOtc"
                @call-dispensary="callOtcToDispensary"
                @cancel="requestCancellation"
            />
            <div v-if="lastPage > 1" class="mt-2 flex justify-end gap-2">
                <button
                    type="button"
                    class="rounded-full border border-black/15 bg-white px-3 py-1.5 text-[13px] font-semibold disabled:opacity-40 dark:border-white/15 dark:bg-card"
                    :disabled="currentPage === 1"
                    @click="search(currentPage - 1)"
                >
                    Previous
                </button>
                <button
                    type="button"
                    class="rounded-full border border-black/15 bg-white px-3 py-1.5 text-[13px] font-semibold disabled:opacity-40 dark:border-white/15 dark:bg-card"
                    :disabled="currentPage === lastPage"
                    @click="search(currentPage + 1)"
                >
                    Next
                </button>
            </div>
        </section>

        <VisitCancellationDialog
            v-model:open="cancelOpen"
            :row="cancellationRow"
            :branch-id="options.branch.id"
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
        />
    </main>
</template>
