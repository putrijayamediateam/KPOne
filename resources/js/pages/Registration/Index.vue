<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Search, SlidersHorizontal, X } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import InputError from '@/components/InputError.vue';
import DateRangePicker from '@/components/insights/DateRangePicker.vue';
import PatientBoard from '@/components/patient-board/PatientBoard.vue';
import VisitCancellationDialog from '@/components/patient-board/VisitCancellationDialog.vue';
import BranchesTodayPanel from '@/components/registration/BranchesTodayPanel.vue';
import type { BranchesToday } from '@/components/registration/BranchesTodayPanel.vue';
import QrIntakeTable from '@/components/registration/QrIntakeTable.vue';
import { Button } from '@/components/ui/button';
import { OperationalSelect } from '@/components/ui/select';
import SlideToggle from '@/components/ui/slide/SlideToggle.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import { openRow } from '@/composables/useRowLink';
import { formatDate } from '@/lib/presentation';
import {
    queuePresentationLabel,
    waitingDurationLabel,
    servingDurationLabel,
} from '@/lib/r1c2-presentation';
import type { PatientBoardRow, VisitOptions, VisitRow } from '@/types';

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
    // REG-STAGE4: counts for every branch; null unless the account already sees all branches.
    branchesToday: BranchesToday | null;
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
    /** Drawn blurred behind the Register visit dialog: no polling, nothing to click. */
    backdrop?: boolean;
}>();
const page = usePage();

type BoardTab =
    | 'all'
    | 'waiting'
    | 'triage'
    | 'serving'
    | 'dispensary'
    | 'billing'
    | 'completed'
    | 'cancelled'
    | 'qr-intake';
const tabCounts = ref(props.visits.tabCounts);
const tabs = computed<
    Array<{ value: BoardTab; label: string; count?: number }>
>(() => [
    { value: 'all', label: 'All', count: tabCounts.value?.all },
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
const initialTab = new URLSearchParams(page.url.split('?', 2)[1] ?? '').get(
    'tab',
);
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
const doctorOptions = computed(() => [
    { value: '', label: 'All doctors' },
    ...props.options.doctors.map((doctor) => ({
        value: doctor.id,
        label: doctor.name,
    })),
]);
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
const headerDateLabel = computed(() =>
    form.date_from === form.date_to
        ? new Date(`${form.date_from}T00:00:00`).toLocaleDateString('en-GB', {
              weekday: 'long',
              day: 'numeric',
              month: 'short',
          })
        : registrationDateLabel.value,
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
                            : { label: 'Registered', tone: 'neutral' as const };

        return {
            key: visit.visitNumber,
            canWhatsapp: visit.canWhatsapp,
            callRoom: visit.callRoom ?? null,
            details: visit.details ?? null,
            callHold: visit.callHold,
            triage: visit.triage,
            patientName: visit.patientName,
            patientNumber: visit.patientNumber,
            visitNumber: visit.visitNumber,
            queueNumber: visit.queueNumber,
            arrivedDate: formatDate(
                visit.registeredAtDate,
                props.options.branch.timezone,
            ),
            arrivedTime: compactTime(visit.registeredAt),
            visitNotes: visit.visitReasonExcerpt,
            doctorName: visit.doctorName,
            coverageLabel: visit.coverageLabel,
            panelNote: visit.panelNote,
            durationLabel: visit.isHeld
                ? 'On Hold'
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

const triageRows = computed(() =>
    rows.value.map((visit) => ({
        key: visit.visitNumber,
        patientName: visit.patientName,
        patientNumber: visit.patientNumber,
        queueNumber: visit.queueNumber,
        arrivedTime: compactTime(visit.registeredAt),
        waitingLabel: waitingDurationLabel(visit.durationMinutes),
        doctorName: visit.doctorName,
        priority: visit.priority,
        triageUrl:
            (visit as VisitRow & { triageUrl?: string | null }).triageUrl ??
            null,
    })),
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
const search = async (page = 1, automatic = false) => {
    if (disposed) {
        return;
    }

    if (
        automatic &&
        (!pollingEnabled ||
            document.hidden ||
            pollingStopped ||
            isQrIntake.value ||
            requestController ||
            pollProtected())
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

        if (disposed || (automatic && pollProtected())) {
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
const selectOperationalTab = (value: string) => selectTab(value as BoardTab);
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
const refreshAppliedBoard = () => {
    pollFailures = 0;
    pollingStopped = false;
    // Wait for dialogs and busy controls to close; the existing automatic search
    // keeps the applied filters/page and checks typing, menus and stale responses.
    void nextTick(() => search(currentPage.value, true));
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
        void search(1, true);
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
const showPanel = ref(false);
const can = (...names: string[]) =>
    names.some((name) => permissions.value.includes(name));
// Demo right panel: each card folds with its chevron; "Good to know" starts folded.
const foldedCards = ref<string[]>(['know']);
const isCardOpen = (key: string) => !foldedCards.value.includes(key);
const toggleCard = (key: string) => {
    foldedCards.value = isCardOpen(key)
        ? [...foldedCards.value, key]
        : foldedCards.value.filter((item) => item !== key);
};
const chooseDoctor = (id: number | '') => {
    form.doctor_id = id === '' ? '' : String(id);
    void search(1);
};
// Counts on the doctor chips only when the whole list is on this page and no doctor is chosen, so a count is never a
// guess from one page of many.
const doctorCounts = computed<Record<string, number> | null>(() => {
    if (lastPage.value > 1 || form.doctor_id !== '' || error.value) {
        return null;
    }

    return rows.value.reduce<Record<string, number>>((counts, visit) => {
        if (visit.doctorName) {
            counts[visit.doctorName] = (counts[visit.doctorName] ?? 0) + 1;
        }

        return counts;
    }, {});
});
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
const initials = (name: string) => {
    const words = name
        .replace(/^dr\.?\s+/i, '')
        .split(/\s+/)
        .filter(Boolean);

    return `${words[0]?.[0] ?? ''}${words.length > 1 ? (words.at(-1)?.[0] ?? '') : ''}`.toUpperCase();
};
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
// The tab counts follow every filter, so the island shows its counts only while the board is unfiltered for today.
const unfiltered = computed(
    () =>
        !form.patient_query &&
        form.doctor_id === '' &&
        !form.coverage_type &&
        !form.priority &&
        !form.visit_type &&
        form.date_from === today &&
        form.date_to === today,
);
// Redesign round 2 (owner, 9 Dec 2026, layout B): the counter's day in one light island above the board. Today's
// counts only (they follow the filters, like the status pills), each a shortcut to its status tab.
const islandStats = computed(() =>
    (
        [
            {
                tab: 'waiting',
                label: 'Waiting',
                count: tabCounts.value?.waiting,
            },
            {
                tab: 'serving',
                label: 'With doctors',
                count: tabCounts.value?.serving,
            },
            {
                tab: 'dispensary',
                label: 'At dispensary',
                count: tabCounts.value?.dispensary,
            },
            {
                tab: 'billing',
                label: 'To bill',
                count: tabCounts.value?.billing,
            },
        ] as const
    ).filter(
        (item) =>
            item.count !== undefined &&
            statusTabs.value.some((tab) => tab.value === item.tab),
    ),
);
const waitingLongest = computed(() =>
    boardRows.value
        .filter((row) => typeof row.waitingMinutes === 'number')
        .sort((a, b) => (b.waitingMinutes ?? 0) - (a.waitingMinutes ?? 0))
        .slice(0, 3),
);
const relatedPages = computed(() =>
    [
        {
            label: 'Consultation queue',
            href: '/queue',
            show: can('queue.view.own', 'queue.view.branch'),
        },
        {
            label: 'Patient directory',
            href: '/patients',
            show: can('patients.search.organisation'),
        },
        {
            label: 'Merge requests',
            href: '/patient-merges',
            show: can(
                'patients.merge.propose.organisation',
                'patients.merge.approve.organisation',
            ),
        },
        {
            label: 'Registration settings',
            href: '/registration-settings',
            show: can('catalogue.settings.manage.organisation'),
        },
    ].filter((item) => item.show),
);
</script>

<template>
    <Head v-if="!backdrop" title="Patient Registration" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- CL3 (demo Registration): title, branch and date line, the one main action; then the view tabs. -->
        <header class="flex flex-col gap-3.5">
            <div class="flex flex-wrap items-center gap-3">
                <h1
                    class="text-[26px] font-semibold tracking-[-0.02em] text-foreground"
                >
                    Registration
                </h1>
                <div
                    v-if="branchesToday"
                    role="group"
                    aria-label="Branch view"
                    class="inline-flex gap-0.5 rounded-full bg-muted p-[3px]"
                >
                    <SlidingPill />
                    <button
                        v-for="option in [
                            { value: 'mine', label: 'My branch' },
                            { value: 'all', label: 'All branches' },
                        ] as const"
                        :key="option.value"
                        type="button"
                        :aria-pressed="branchScope === option.value"
                        class="min-h-11 rounded-full px-3.5 text-[13px] font-semibold text-muted-foreground transition-colors lg:min-h-[30px]"
                        :class="
                            branchScope === option.value
                                ? 'bg-background text-foreground shadow-sm'
                                : 'hover:text-foreground'
                        "
                        @click="branchScope = option.value"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <span class="text-[13px] text-muted-foreground">
                    {{ options.branch.name }} · {{ headerDateLabel }}
                </span>
                <Button
                    v-if="canCreate && !onBoard && !(isQrIntake && qrIntakes)"
                    as-child
                    class="ml-auto shrink-0"
                    ><Link href="/registration/create"
                        >Register visit</Link
                    ></Button
                >
            </div>
            <!-- Owner, 7 Dec 2026: Today, Online Check-in Requests and Patients are one pill group, the same as on the
                 Patients page, so the white pill slides between all three (into Patients and back across the page). -->
            <nav
                aria-label="Registration"
                class="flex flex-wrap items-center gap-1.5"
            >
                <SlidingPill remember="registration-views" />
                <button
                    v-for="tab in viewTabs"
                    :key="tab.value"
                    type="button"
                    :data-tab="tab.value"
                    class="inline-flex min-h-11 items-center rounded-full px-3.5 text-[13.5px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-[34px]"
                    :class="
                        (isQrIntake ? 'qr-intake' : 'all') === tab.value
                            ? 'bg-card text-foreground shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)]'
                            : 'text-muted-foreground hover:text-foreground'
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
                        class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        >{{ tab.count }}</span
                    >
                </button>
                <Link
                    v-if="can('patients.search.organisation')"
                    href="/patients"
                    class="inline-flex min-h-11 items-center rounded-full px-3.5 text-[13.5px] font-medium text-muted-foreground hover:text-foreground lg:min-h-[34px]"
                    >Patients</Link
                >
                <!-- Redesign round 2 (owner, 9 Dec 2026, layout B): the counter's dark island (the same look as the doctor's queue) at the right end of the view tabs,
                     where Register visit used to sit, so the row is full and the board starts higher. -->
                <div
                    v-if="onBoard"
                    data-testid="registration-island"
                    class="ml-auto flex max-w-full flex-wrap items-center gap-x-1 gap-y-1 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-2 text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 sm:min-h-11 dark:bg-[#2c2c2e]"
                >
                    <template v-if="unfiltered">
                        <button
                            v-for="item in islandStats"
                            :key="item.tab"
                            type="button"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-2.5 text-[13px] transition-colors hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:outline-none lg:min-h-9"
                            :class="item.count ? 'text-white' : 'text-white/60'"
                            @click="selectOperationalTab(item.tab)"
                        >
                            <span class="text-white/60">{{ item.label }}</span>
                            <span
                                class="font-semibold tabular-nums"
                                :class="item.count ? 'text-[#64b5ff]' : ''"
                                >{{ item.count }}</span
                            >
                        </button>
                    </template>
                    <span v-else class="px-2.5 text-[13px] text-white/60"
                        >Filtered board · counts follow the filters</span
                    >
                    <Button
                        v-if="canCreate"
                        as-child
                        class="ml-1 min-h-11 rounded-full lg:min-h-9"
                        ><Link href="/registration/create"
                            >Register visit</Link
                        ></Button
                    >
                </div>
                <div
                    v-else-if="isQrIntake && qrIntakes"
                    id="registration-qr-island"
                    class="ml-auto flex max-w-full max-sm:w-full"
                ></div>
            </nav>
        </header>

        <BranchesTodayPanel
            v-if="showAllBranches && branchesToday"
            :today="branchesToday"
        />

        <QrIntakeTable
            v-else-if="isQrIntake && qrIntakes"
            :branch="qrIntakes.branch"
            :items="qrIntakes.items"
            :history="qrIntakes.history"
            :can-create="canCreate"
            @history-page-change="changeQrHistoryPage"
        />

        <div
            v-else-if="plannedTab"
            class="rounded-lg border bg-card px-4 py-12 text-center shadow-card"
        >
            <h2 class="font-semibold">
                {{
                    activeTab === 'dispensary'
                        ? 'Dispensary'
                        : 'Completed Visits'
                }}
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Planned workflow — not available yet. No Patient records are
                represented in this state.
            </p>
        </div>

        <div v-else class="flex flex-wrap items-start gap-4">
            <div class="flex min-w-0 flex-[999_1_640px] flex-col gap-3">
                <!-- Page review (owner, 7 Dec 2026, layout C): one soft card holds the search, the day, the doctors, the
                     filters and the status pills. Every choice is a sliding pill and applies at once. -->
                <div
                    class="flex flex-col gap-3 rounded-2xl bg-card p-3 shadow-card dark:ring-1 dark:ring-white/10"
                >
                    <form
                        class="flex flex-col gap-3"
                        @submit.prevent="search(1)"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="relative min-w-0 flex-[1_1_280px]">
                                <span class="sr-only">Search patients</span>
                                <Search
                                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <input
                                    id="registration-board-search"
                                    v-model="form.patient_query"
                                    type="search"
                                    autocomplete="off"
                                    @compositionstart="searchComposing = true"
                                    @compositionend="searchComposing = false"
                                    class="h-10 w-full rounded-xl border border-input bg-card pr-3 pl-9 text-[14px] transition-colors outline-none hover:border-foreground/25 focus:ring-2 focus:ring-ring max-lg:h-11"
                                    placeholder="Patient name or exact Patient No."
                                />
                            </label>
                            <div
                                role="group"
                                aria-label="Day"
                                class="flex items-center gap-0.5"
                            >
                                <template
                                    v-if="form.date_from === form.date_to"
                                >
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        class="rounded-full max-lg:size-11"
                                        aria-label="Previous day"
                                        :disabled="loading"
                                        @click="shiftDay(-1)"
                                        ><ChevronDown class="size-4 rotate-90"
                                    /></Button>
                                    <span
                                        class="min-w-24 px-1 text-center text-[13.5px] font-semibold"
                                        >{{ dayLabel }}</span
                                    >
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        class="rounded-full max-lg:size-11"
                                        aria-label="Next day"
                                        :disabled="
                                            loading || form.date_from >= today
                                        "
                                        @click="shiftDay(1)"
                                        ><ChevronDown class="size-4 -rotate-90"
                                    /></Button>
                                </template>
                                <template v-else>
                                    <span
                                        class="px-2 text-[13.5px] font-semibold"
                                        >{{ registrationDateLabel }}</span
                                    >
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        class="rounded-full max-lg:size-11"
                                        aria-label="Back to today"
                                        @click="backToToday"
                                        ><X class="size-4"
                                    /></Button>
                                </template>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="rounded-full max-lg:min-h-11"
                                :aria-expanded="
                                    showMoreFilters ? 'true' : 'false'
                                "
                                aria-controls="registration-filters"
                                @click="showMoreFilters = !showMoreFilters"
                            >
                                <SlidersHorizontal class="size-4" /> Filters
                                <span
                                    v-if="moreFilterCount"
                                    class="tabular-nums"
                                    >· {{ moreFilterCount }}</span
                                ><ChevronDown
                                    class="size-3.5 transition-transform"
                                    :class="showMoreFilters ? 'rotate-180' : ''"
                                />
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                class="rounded-full max-lg:min-h-11"
                                :aria-expanded="showPanel ? 'true' : 'false'"
                                aria-controls="registration-helpful-info"
                                @click="showPanel = !showPanel"
                                >{{
                                    showPanel
                                        ? 'Hide helpful info'
                                        : 'Show helpful info'
                                }}</Button
                            >
                        </div>
                        <!-- Phones: the Doctor list with Apply, as before; larger screens choose the doctor in Filters. -->
                        <div class="flex w-full items-center gap-2 lg:hidden">
                            <div class="min-w-0 flex-1 sm:max-w-56">
                                <OperationalSelect
                                    trigger-class="min-h-11"
                                    v-model="form.doctor_id"
                                    label="Doctor"
                                    :options="doctorOptions"
                                />
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                :disabled="loading"
                                class="min-h-11"
                                >Apply</Button
                            >
                        </div>
                        <SlideToggle>
                            <div
                                v-if="showMoreFilters"
                                id="registration-filters"
                                class="flex flex-wrap items-center gap-x-5 gap-y-3 border-t pt-3"
                            >
                                <!-- Larger screens: the doctor pills sit first in Filters (owner, 7 Dec 2026); phones keep the Doctor list above. -->
                                <div
                                    class="hidden w-full items-center gap-2 lg:flex"
                                >
                                    <span
                                        class="text-[13px] text-muted-foreground"
                                        >Doctor</span
                                    >
                                    <div
                                        role="group"
                                        aria-label="Doctor"
                                        class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                                    >
                                        <SlidingPill />
                                        <button
                                            v-for="doctor in [
                                                {
                                                    id: '' as const,
                                                    name: 'All doctors',
                                                },
                                                ...options.doctors,
                                            ]"
                                            :key="doctor.id"
                                            type="button"
                                            class="inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 text-[13px] text-muted-foreground transition-colors hover:text-foreground aria-pressed:text-foreground"
                                            :aria-pressed="
                                                String(form.doctor_id) ===
                                                String(doctor.id)
                                                    ? 'true'
                                                    : 'false'
                                            "
                                            @click="chooseDoctor(doctor.id)"
                                        >
                                            <span
                                                v-if="doctor.id !== ''"
                                                aria-hidden="true"
                                                class="grid size-5 place-items-center rounded-full bg-primary/12 text-xs font-semibold text-primary"
                                                >{{
                                                    initials(doctor.name)
                                                }}</span
                                            >{{ doctor.name
                                            }}<span
                                                v-if="
                                                    doctor.id !== '' &&
                                                    doctorCounts &&
                                                    doctorCounts[doctor.name]
                                                "
                                                class="text-muted-foreground tabular-nums"
                                                >{{
                                                    doctorCounts[doctor.name]
                                                }}</span
                                            >
                                        </button>
                                    </div>
                                </div>
                                <div
                                    v-for="group in filterGroups"
                                    :key="group.key"
                                    class="flex items-center gap-2"
                                >
                                    <span
                                        class="text-[13px] text-muted-foreground"
                                        >{{ group.label }}</span
                                    >
                                    <div
                                        role="group"
                                        :aria-label="group.label"
                                        class="relative inline-flex items-center gap-0.5 rounded-full bg-muted p-1"
                                    >
                                        <SlidingPill />
                                        <button
                                            v-for="option in group.options"
                                            :key="option.value"
                                            type="button"
                                            class="inline-flex min-h-11 items-center rounded-full px-3 text-[13px] text-muted-foreground transition-colors hover:text-foreground aria-pressed:text-foreground lg:min-h-8"
                                            :aria-pressed="
                                                form[group.key] === option.value
                                                    ? 'true'
                                                    : 'false'
                                            "
                                            @click="
                                                chooseFilter(
                                                    group.key,
                                                    option.value,
                                                )
                                            "
                                        >
                                            {{
                                                option.value
                                                    ? option.label
                                                    : 'All'
                                            }}
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span
                                        class="text-[13px] text-muted-foreground"
                                        >Dates</span
                                    >
                                    <DateRangePicker
                                        :from="form.date_from"
                                        :to="form.date_to"
                                        :preset-ids="[
                                            'today',
                                            'yesterday',
                                            'last-7-days',
                                            'last-30-days',
                                            'this-week',
                                            'last-week',
                                            'this-month',
                                            'last-month',
                                            'custom',
                                        ]"
                                        :max-days="30"
                                        @change="chooseDates"
                                    />
                                </div>
                            </div>
                        </SlideToggle>
                        <InputError :message="error" />
                    </form>

                    <!-- The status pills: the board's existing tabs and server counts. On phones the strip scrolls sideways,
                         so its right edge fades to show there is more. -->
                    <div
                        class="min-w-0 border-t pt-3 max-sm:[mask-image:linear-gradient(to_right,#000_70%,transparent)]"
                    >
                        <OperationalTabs
                            class="min-w-0"
                            variant="segmented"
                            :model-value="activeTab"
                            label="Patient board status"
                            :tabs="statusTabs"
                            @update:model-value="selectOperationalTab"
                        />
                    </div>
                    <p
                        v-if="activeFilters.length"
                        class="px-1 text-[12.5px] text-muted-foreground"
                    >
                        Showing {{ activeFilters.join(' · ') }} ·
                        <button
                            type="button"
                            class="font-medium text-primary hover:underline max-lg:min-h-11"
                            @click="resetFilters"
                        >
                            Clear all
                        </button>
                    </p>
                </div>

                <p
                    v-if="liveRefreshNotice"
                    role="status"
                    class="text-xs text-muted-foreground"
                >
                    {{ liveRefreshNotice }}
                </p>

                <section
                    class="overflow-hidden rounded-2xl bg-card shadow-card xl:min-h-[calc(100dvh-18.5rem)] dark:ring-1 dark:ring-white/10"
                >
                    <div
                        class="flex items-center justify-between px-4 py-3 text-[12.5px] text-muted-foreground"
                    >
                        <span
                            >{{ total }} Visit{{ total === 1 ? '' : 's' }}
                            <span
                                v-if="isCustomDateFilter"
                                class="text-foreground/70"
                                >· {{ registrationDateLabel }}</span
                            ></span
                        ><span>25 per page</span>
                    </div>
                    <!-- TRI-1b: consultations waiting with no triage yet, longest wait first. No zone or reading here. -->
                    <div v-if="activeTab === 'triage'">
                        <p
                            v-if="triageRows.length === 0"
                            class="px-4 py-10 text-center text-sm text-muted-foreground"
                        >
                            {{
                                boardEmptyMessage ??
                                'Every waiting consultation has a triage.'
                            }}
                        </p>
                        <table v-else class="hidden w-full text-sm md:table">
                            <caption class="sr-only">
                                Consultations waiting for triage, longest wait
                                first
                            </caption>
                            <thead
                                class="border-y bg-card-quiet text-left text-[13px] font-semibold text-muted-foreground"
                            >
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        Queue
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        Patient
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        Arrived
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        Waiting
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        Doctor
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2 font-medium"
                                    >
                                        <span class="sr-only">Action</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in triageRows"
                                    :key="row.key"
                                    class="border-b last:border-b-0"
                                    :class="
                                        row.triageUrl
                                            ? 'cursor-pointer hover:bg-muted/40'
                                            : ''
                                    "
                                    @click="openRow($event, row.triageUrl)"
                                >
                                    <td
                                        class="px-3 py-2 font-semibold tabular-nums"
                                    >
                                        {{ row.queueNumber ?? '—' }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="font-medium">{{
                                            row.patientName
                                        }}</span>
                                        <span
                                            class="ml-2 text-xs text-muted-foreground"
                                            >{{ row.patientNumber }}</span
                                        >
                                        <span
                                            v-if="row.priority === 'urgent'"
                                            class="ml-2 rounded-full border border-destructive/25 bg-destructive/10 px-2 py-0.5 text-xs font-medium text-destructive"
                                            >Urgent</span
                                        >
                                    </td>
                                    <td class="px-3 py-2 tabular-nums">
                                        {{ row.arrivedTime }}
                                    </td>
                                    <td class="px-3 py-2">
                                        {{ row.waitingLabel }}
                                    </td>
                                    <td class="px-3 py-2">
                                        {{ row.doctorName ?? '—' }}
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <Button
                                            v-if="row.triageUrl"
                                            as-child
                                            size="sm"
                                            variant="outline"
                                            class="max-lg:h-11"
                                            ><Link
                                                :href="row.triageUrl"
                                                :aria-label="`Triage ${row.patientName}`"
                                                >Triage</Link
                                            ></Button
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <ul
                            v-if="triageRows.length"
                            class="divide-y md:hidden"
                            aria-label="Consultations waiting for triage"
                        >
                            <li
                                v-for="row in triageRows"
                                :key="row.key"
                                class="flex items-center gap-3 px-3 py-3"
                                :class="
                                    row.triageUrl
                                        ? 'cursor-pointer hover:bg-muted/40'
                                        : ''
                                "
                                @click="openRow($event, row.triageUrl)"
                            >
                                <span
                                    class="w-14 shrink-0 font-semibold tabular-nums"
                                    >{{ row.queueNumber ?? '—' }}</span
                                >
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium">
                                        {{ row.patientName }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ row.patientNumber }} ·
                                        {{ row.waitingLabel
                                        }}<span
                                            v-if="row.priority === 'urgent'"
                                        >
                                            · Urgent</span
                                        >
                                    </p>
                                </div>
                                <Button
                                    v-if="row.triageUrl"
                                    as-child
                                    variant="outline"
                                    class="h-11 shrink-0"
                                    ><Link
                                        :href="row.triageUrl"
                                        :aria-label="`Triage ${row.patientName}`"
                                        >Triage</Link
                                    ></Button
                                >
                            </li>
                        </ul>
                    </div>
                    <PatientBoard
                        v-else
                        :branch-id="options.branch.id"
                        from="registration"
                        layout="rows"
                        :rows="boardRows"
                        :busy-key="busyKey"
                        :empty-message="boardEmptyMessage"
                        @send-to-waiting="sendToWaiting"
                        @readiness-changed="refreshAppliedBoard"
                        @call="callIn"
                        @open-consultation="openConsultation"
                        @dispense="dispenseOtc"
                        @call-dispensary="callOtcToDispensary"
                        @cancel="requestCancellation"
                    />
                    <div
                        v-if="lastPage > 1"
                        class="flex justify-end gap-2 border-t p-3"
                    >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="currentPage === 1"
                            @click="search(currentPage - 1)"
                            >Previous</Button
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="currentPage === lastPage"
                            @click="search(currentPage + 1)"
                            >Next</Button
                        >
                    </div>
                </section>
            </div>

            <!-- CL3: helpful information beside the board (demo right panel), from data already on the page. -->
            <Transition name="helpful-panel">
                <aside
                    v-if="showPanel"
                    id="registration-helpful-info"
                    aria-label="Helpful information"
                    class="flex w-full min-w-0 flex-[1_1_280px] flex-col gap-3 lg:max-w-[320px]"
                >
                    <section
                        v-if="waitingLongest.length"
                        class="rounded-[14px] border bg-card px-4 py-2 shadow-card"
                    >
                        <h2 class="text-[13.5px] font-semibold">
                            <button
                                type="button"
                                class="flex min-h-9 w-full cursor-pointer items-center justify-between gap-2 text-left max-lg:min-h-11"
                                :aria-expanded="
                                    isCardOpen('longest') ? 'true' : 'false'
                                "
                                @click="toggleCard('longest')"
                            >
                                <span>Waiting longest</span>
                                <ChevronDown
                                    class="size-4 shrink-0 text-muted-foreground transition-transform"
                                    :class="
                                        isCardOpen('longest')
                                            ? 'rotate-180'
                                            : ''
                                    "
                                />
                            </button>
                        </h2>
                        <SlideToggle>
                            <ul
                                v-if="isCardOpen('longest')"
                                class="mt-1 text-[13px]"
                            >
                                <li
                                    v-for="row in waitingLongest"
                                    :key="row.key"
                                    class="flex min-h-9 items-center justify-between gap-3 border-t"
                                >
                                    <span class="min-w-0 truncate"
                                        >{{ row.queueNumber ?? '—' }}
                                        {{ row.patientName }}</span
                                    >
                                    <span class="shrink-0 tabular-nums">{{
                                        row.durationLabel
                                    }}</span>
                                </li>
                            </ul>
                        </SlideToggle>
                    </section>
                    <section
                        v-if="relatedPages.length"
                        class="rounded-[14px] border bg-card px-4 py-2 shadow-card"
                    >
                        <h2 class="text-[13.5px] font-semibold">
                            <button
                                type="button"
                                class="flex min-h-9 w-full cursor-pointer items-center justify-between gap-2 text-left max-lg:min-h-11"
                                :aria-expanded="
                                    isCardOpen('related') ? 'true' : 'false'
                                "
                                @click="toggleCard('related')"
                            >
                                <span>Related pages</span>
                                <ChevronDown
                                    class="size-4 shrink-0 text-muted-foreground transition-transform"
                                    :class="
                                        isCardOpen('related')
                                            ? 'rotate-180'
                                            : ''
                                    "
                                />
                            </button>
                        </h2>
                        <SlideToggle>
                            <ul
                                v-if="isCardOpen('related')"
                                class="mt-1 text-[13px]"
                            >
                                <li
                                    v-for="item in relatedPages"
                                    :key="item.href"
                                    class="border-t"
                                >
                                    <Link
                                        :href="item.href"
                                        class="flex min-h-11 items-center text-info hover:underline lg:min-h-9"
                                        >{{ item.label }}</Link
                                    >
                                </li>
                            </ul>
                        </SlideToggle>
                    </section>
                    <section
                        class="rounded-[14px] border bg-card px-4 py-2 shadow-card"
                    >
                        <h2 class="text-[13.5px] font-semibold">
                            <button
                                type="button"
                                class="flex min-h-9 w-full cursor-pointer items-center justify-between gap-2 text-left max-lg:min-h-11"
                                :aria-expanded="
                                    isCardOpen('know') ? 'true' : 'false'
                                "
                                @click="toggleCard('know')"
                            >
                                <span>Good to know</span>
                                <ChevronDown
                                    class="size-4 shrink-0 text-muted-foreground transition-transform"
                                    :class="
                                        isCardOpen('know') ? 'rotate-180' : ''
                                    "
                                />
                            </button>
                        </h2>
                        <SlideToggle>
                            <p
                                v-if="isCardOpen('know')"
                                class="mt-1 text-[13px] text-muted-foreground"
                            >
                                Search before creating a patient. A Panel
                                patient can wait as "not ready to call" until
                                the Panel confirms.
                            </p>
                        </SlideToggle>
                    </section>
                </aside>
            </Transition>
        </div>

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
