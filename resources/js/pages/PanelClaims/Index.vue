<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Search } from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import ClaimJourney from '@/components/panel/ClaimJourney.vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateField } from '@/components/ui/date-field';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { openRow } from '@/composables/useRowLink';
import { myr } from '@/types/billing';

type PageSet<T> = {
    data: T[];
    total: number;
    currentPage: number;
    lastPage: number;
};
type Figure = { count: number; amountSen: number };

type Props = {
    work: {
        branch: { id: number; name: string; today: string };
        summary: Record<
            | 'pending'
            | 'overdue'
            | 'approved'
            | 'received'
            | 'rejected'
            | 'outstanding',
            Figure
        >;
        tabs: Record<string, number>;
        panels: string[];
        panelCounts: Record<string, number>;
        selected: {
            publicId: string;
            claimNo: string;
            invoiceNumber: string;
            panelName: string;
            memberReference: string | null;
            status: string;
            showUrl: string;
            invoiceTotalSen: number;
            claimAmountSen: number;
            notClaimedSen: number;
            lines: {
                number: number;
                name: string;
                quantity: string;
                totalSen: number;
            }[];
            documents: { publicId: string; name: string; url: string }[];
            events: {
                type: string;
                amountSen: number | null;
                note: string | null;
                occurredAt: string;
                actor: string;
            }[];
        } | null;
        filters: {
            tab: string;
            range: string;
            from: string | null;
            to: string | null;
            panel: string;
            claimNo: string;
            amountMin: string;
            amountMax: string;
            invoiceNo: string;
            name: string;
            q: string;
            selected: string;
            doctor: string;
            visitType: string;
            visitFrom: string;
            visitTo: string;
            dueFrom: string;
            dueTo: string;
            diagnosis: string;
            treatment: string;
        };
        can: { clinicalFilters: boolean; recordRemittances?: boolean };
        eligible: PageSet<{
            allocationId: string;
            allocationLockVersion: number;
            invoiceLockVersion: number;
            patientName: string;
            visitNumber: string;
            invoiceNumber: string;
            invoiceUrl: string;
            panelName: string;
            panelCode: string;
            amountSen: number;
            invoiceTotalSen: number;
            visitType: string;
            doctorName: string | null;
            visitDate: string;
            visitDateIso: string;
            dueDate: string;
            overdue: boolean;
            remarkNote: string;
        }>;
        waiting: number;
        claims: PageSet<{
            publicId: string;
            claimNo: string;
            patientName: string;
            visitNumber: string;
            invoiceNumber: string;
            panelName: string;
            panelId: number;
            claimAmountSen: number;
            status: string;
            overdue: boolean;
            createdAt: string | null;
            updatedBy: string | null;
            remarks: string | null;
            showUrl: string;
        }>;
    };
};

const props = defineProps<Props>();

const rangeOptions = [
    { value: 'all', label: 'All time' },
    { value: 'yesterday', label: 'Yesterday' },
    { value: 'last_7_days', label: 'Last 7 days' },
    { value: 'last_30_days', label: 'Last 30 days' },
    { value: 'last_90_days', label: 'Last 90 days' },
    { value: 'this_week', label: 'This week' },
    { value: 'this_month', label: 'This month' },
    { value: 'this_year', label: 'This year' },
    { value: 'last_week', label: 'Last week' },
    { value: 'last_month', label: 'Last month' },
    { value: 'custom', label: 'Custom' },
];
const tabLabels: [string, string][] = [
    ['all', 'All'],
    ['pending', 'Pending'],
    ['overdue', 'Overdue'],
    ['submitted', 'Submitted'],
    ['approved', 'Approved'],
    ['rejected', 'Rejected'],
    ['received', 'Received'],
];
const claimColumns = [
    { key: 'amount', label: 'Amount' },
    { key: 'claimNo', label: 'Claim no' },
    { key: 'panel', label: 'Panel' },
    { key: 'patient', label: 'Patient name' },
    { key: 'status', label: 'Status' },
    { key: 'date', label: 'Date' },
    { key: 'updatedBy', label: 'Updated by' },
    { key: 'remarks', label: 'Remarks' },
] as const;
const invoiceColumns = [
    { key: 'amount', label: 'Amount' },
    { key: 'invoiceNo', label: 'Invoice no' },
    { key: 'panel', label: 'Panel' },
    { key: 'patient', label: 'Patient name' },
    { key: 'status', label: 'Status' },
    { key: 'visitDate', label: 'Visit date' },
    { key: 'dueDate', label: 'Due date' },
    { key: 'doctor', label: 'Doctor' },
    { key: 'remarks', label: 'Remark note' },
] as const;
type ColumnKey =
    | (typeof claimColumns)[number]['key']
    | (typeof invoiceColumns)[number]['key'];

const visitTypeOptions = [
    { value: '', label: 'All visit types' },
    { value: 'consultation', label: 'Consultation' },
    { value: 'otc', label: 'OTC' },
];
const draft = reactive({
    panel: props.work.filters.panel,
    claimNo: props.work.filters.claimNo,
    amountMin: props.work.filters.amountMin,
    amountMax: props.work.filters.amountMax,
    invoiceNo: props.work.filters.invoiceNo,
    name: props.work.filters.name,
    q: props.work.filters.q,
    doctor: props.work.filters.doctor,
    visitType: props.work.filters.visitType,
    visitFrom: props.work.filters.visitFrom,
    visitTo: props.work.filters.visitTo,
    dueFrom: props.work.filters.dueFrom,
    dueTo: props.work.filters.dueTo,
    diagnosis: props.work.filters.diagnosis,
    treatment: props.work.filters.treatment,
    from: props.work.filters.from ?? '',
    to: props.work.filters.to ?? '',
});
const visibleColumns = ref<Record<ColumnKey, boolean>>({
    amount: true,
    claimNo: true,
    invoiceNo: true,
    panel: true,
    patient: true,
    status: true,
    date: true,
    visitDate: true,
    dueDate: true,
    doctor: false,
    updatedBy: true,
    remarks: true,
});
// PNL-28a: Pending lists approved invoices with no claim; Overdue lists Prepared claims.
const invoiceMode = computed(() => props.work.filters.tab === 'pending');
const columnList = computed(() =>
    invoiceMode.value ? invoiceColumns : claimColumns,
);
const tabs = computed(() =>
    tabLabels.map(([value, label]) => ({
        value,
        label,
        count: props.work.tabs[value] ?? 0,
    })),
);
const panelOptions = computed(() => [
    { value: '', label: 'All Panels' },
    ...props.work.panels.map((name) => ({ value: name, label: name })),
]);
const filtersActive = computed(() =>
    [
        draft.panel,
        draft.claimNo,
        draft.amountMin,
        draft.amountMax,
        draft.invoiceNo,
        draft.name,
        draft.q,
        draft.doctor,
        draft.visitType,
        draft.visitFrom,
        draft.visitTo,
        draft.dueFrom,
        draft.dueTo,
        draft.diagnosis,
        draft.treatment,
    ].some((value) => value !== ''),
);

const showFilters = ref(false);
const selected = ref<Record<string, EligibleRow>>({});
type ClaimRow = Props['work']['claims']['data'][number];
const packSelected = ref<Record<string, ClaimRow>>({});
const query = (overrides: Record<string, string | number | null> = {}) => {
    const values: Record<string, string | number | null> = {
        tab: props.work.filters.tab,
        range: props.work.filters.range,
        from: draft.from,
        to: draft.to,
        panel: draft.panel,
        claim_no: draft.claimNo,
        amount_min: draft.amountMin,
        amount_max: draft.amountMax,
        invoice_no: draft.invoiceNo,
        name: draft.name,
        q: draft.q,
        selected: props.work.filters.selected,
        doctor: draft.doctor,
        visit_type: draft.visitType,
        visit_from: draft.visitFrom,
        visit_to: draft.visitTo,
        due_from: draft.dueFrom,
        due_to: draft.dueTo,
        diagnosis: draft.diagnosis,
        treatment: draft.treatment,
        ...overrides,
    };

    return Object.fromEntries(
        Object.entries(values).filter(
            ([key, value]) =>
                value !== '' &&
                value !== null &&
                !(key === 'tab' && value === 'all') &&
                !(key === 'range' && value === 'all'),
        ),
    );
};
// Any change of tab, filter or page starts a fresh bulk selection (see PNL-2 below).
type AutoClaimResult = {
    created: number;
    skipped: { invoiceNumber: string; code: string; reason: string }[];
    remaining: number;
};
const autoResult = ref<AutoClaimResult | null>(null);
const creatingWaiting = ref(false);
const page = usePage();
watch(
    () =>
        (page as unknown as { flash?: { autoClaimResult?: AutoClaimResult } })
            .flash?.autoClaimResult,
    (value) => {
        if (value) {
            autoResult.value = value;
        }
    },
    { immediate: true },
);
const waitingButtonLabel = computed(() => {
    if (creatingWaiting.value) {
        return 'Creating…';
    }

    const waiting = props.work.waiting;

    return waiting > 50
        ? `Create claims for the oldest 50 of ${waiting} waiting invoices`
        : `Create claims for ${waiting} waiting ${waiting === 1 ? 'invoice' : 'invoices'}`;
});
const confirmingWaiting = ref(false);
const createWaitingClaims = () => {
    confirmingWaiting.value = false;
    creatingWaiting.value = true;
    router.post(
        '/panel-claims/auto-create',
        { expected_branch_id: props.work.branch.id },
        {
            preserveScroll: true,
            onFinish: () => {
                creatingWaiting.value = false;
            },
        },
    );
};
const go = (overrides: Record<string, string | number | null> = {}) => {
    selected.value = {};
    router.get('/panel-claims', query(overrides), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};
// Log lines in the detail panel read as a sentence ("Claim prepared"), not the stored code.
const eventLabel = (type: string) => {
    const words = type.replace(/_/g, ' ');

    return words === 'created' || words === 'prepared' || words === 'submitted'
        ? `Claim ${words}`
        : words.charAt(0).toUpperCase() + words.slice(1);
};
// On a phone the panel sits below the list, so bring it into view when a claim is chosen.
const detailPanel = ref<HTMLElement | null>(null);
watch(
    () => props.work.selected?.publicId,
    async (id) => {
        if (id && window.matchMedia?.('(max-width: 1279px)').matches) {
            await nextTick();
            detailPanel.value?.scrollIntoView({ block: 'start' });
        }
    },
    { immediate: true, flush: 'post' },
);
// Owner, 9 Dec 2026: a click anywhere on a desktop row opens it in the side panel, as its name does; the tick box,
// links and menu keep their own clicks.
const pickRow = (event: MouseEvent, pick: () => void) => {
    const target = event.target as HTMLElement;

    if (
        !target.closest(
            'a, button, input, label, [role="checkbox"], [role="menuitem"]',
        ) &&
        !window.getSelection()?.toString()
    ) {
        pick();
    }
};
// Claims list detail panel: choose a claim (or close the panel) and stay on the same page of the list.
const selectClaim = (publicId: string | null) =>
    go({
        selected: publicId,
        claims_page: props.work.claims.currentPage,
    });
const resetFilters = () => {
    draft.panel = '';
    draft.claimNo = '';
    draft.amountMin = '';
    draft.amountMax = '';
    draft.invoiceNo = '';
    draft.name = '';
    draft.q = '';
    draft.doctor = '';
    draft.visitType = '';
    draft.visitFrom = '';
    draft.visitTo = '';
    draft.dueFrom = '';
    draft.dueTo = '';
    draft.diagnosis = '';
    draft.treatment = '';
    go({ claims_page: null, allocations_page: null });
};
const turnPage = (key: 'allocations_page' | 'claims_page', value: number) =>
    go({ [key]: value });

const error = ref('');
// PNL-12: "1 claim" / "2 claims", shared by the Submissions and Payouts cards.
const countLabel = (count: number, noun: 'claim' | 'invoice') =>
    `${count} ${noun}${count === 1 ? '' : 's'}`;
const createClaim = (allocationId: string) => {
    router.visit(
        `/panel-claims/allocations/${encodeURIComponent(allocationId)}/create`,
    );
};

// PNL-2: bulk claim creation for several invoices of one Panel. Each claim keeps its own idempotency key,
// so a retry after a refused batch reuses the same keys and never creates a duplicate.
type EligibleRow = Props['work']['eligible']['data'][number];
// Port 1:1: the middle pane lists the rows; the right pane shows the focused pending invoice (first row by default).
const focusedAllocation = ref<string | null>(null);
const focusedRow = computed(
    () =>
        props.work.eligible.data.find(
            (row) => row.allocationId === focusedAllocation.value,
        ) ??
        props.work.eligible.data[0] ??
        null,
);
const jumpToBulkBar = () =>
    document
        .querySelector('[data-testid="bulk-claim-bar"]')
        ?.scrollIntoView({ block: 'center' });
const bulkErrors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
// Every refusal of a batch is shown: per-invoice and date messages, remarks, a changed branch and
// the first per-item field error.
const bulkErrorMessages = computed(() => {
    const errors = bulkErrors.value;
    const keys = ['claims', 'submitted_date', 'remarks', 'expected_branch_id'];
    const itemKey = Object.keys(errors).find((key) =>
        key.startsWith('claims.'),
    );

    return [...keys, ...(itemKey ? [itemKey] : [])]
        .map((key) => errors[key])
        .filter((message): message is string => Boolean(message));
});
const bulkMax = 20;
const bulkKeys = new Map<string, string>();
const bulk = reactive({
    submittedDate: props.work.branch.today,
    remarks: '',
    busy: false,
});
const selectedRows = computed(() => Object.values(selected.value));
// The one-Panel rule compares the Panel's fixed code; the name is for display only (it can be renamed).
const selectedPanelCode = computed(
    () => selectedRows.value[0]?.panelCode ?? null,
);
const selectedPanel = computed(() => selectedRows.value[0]?.panelName ?? null);
const pagePanelCodes = computed(() => [
    ...new Set(props.work.eligible.data.map((row) => row.panelCode)),
]);
const selectAllPanelCode = computed(
    () =>
        selectedPanelCode.value ??
        (pagePanelCodes.value.length === 1 ? pagePanelCodes.value[0] : null),
);
const selectAllRows = computed(() =>
    props.work.eligible.data.filter(
        (row) => row.panelCode === selectAllPanelCode.value,
    ),
);
const selectAllPanel = computed(
    () => selectAllRows.value[0]?.panelName ?? null,
);
const atBulkMax = computed(() => selectedRows.value.length >= bulkMax);
const allSelected = computed(
    () =>
        selectAllRows.value.length > 0 &&
        selectAllRows.value.every((row) => selected.value[row.allocationId]),
);
// Fully ticked only when every row on this page is selected; a dash when some of them are.
const headerState = computed<boolean | 'indeterminate'>(() => {
    const rows = props.work.eligible.data;
    const ticked = rows.filter((row) => selected.value[row.allocationId]);

    if (ticked.length === 0) {
        return false;
    }

    return ticked.length === rows.length ? true : 'indeterminate';
});
const selectedTotalSen = computed(() =>
    selectedRows.value.reduce((sum, row) => sum + row.amountSen, 0),
);
const minSubmittedDate = computed(() =>
    selectedRows.value.reduce(
        (latest, row) =>
            row.visitDateIso > latest ? row.visitDateIso : latest,
        '',
    ),
);
const canSelect = (row: EligibleRow) =>
    selectedPanelCode.value === null ||
    row.panelCode === selectedPanelCode.value;
const lockedReason = (row: EligibleRow) =>
    canSelect(row)
        ? undefined
        : `Only invoices of ${selectedPanel.value} can be added to this batch`;
const toggleRow = (row: EligibleRow, value: boolean) => {
    const next = { ...selected.value };

    if (value && canSelect(row) && Object.keys(next).length < bulkMax) {
        next[row.allocationId] = row;
    } else {
        delete next[row.allocationId];
    }

    selected.value = next;
};
const toggleAll = (value: boolean) => {
    const next = { ...selected.value };

    for (const row of selectAllRows.value) {
        if (value && Object.keys(next).length < bulkMax) {
            next[row.allocationId] = row;
        } else if (!value) {
            delete next[row.allocationId];
        }
    }

    selected.value = next;
};
const clearSelection = () => {
    selected.value = {};
};

// PNL-8: tick claims of one Panel (at most 50) and print them as one pack: a cover page, then one page per claim.
const packMax = 50;
// The pack selection is kept across pages of the list, so up to 50 claims can be gathered; a new tab,
// date range or filter starts a fresh selection.
watch(
    () => JSON.stringify(props.work.filters),
    () => {
        packSelected.value = {};
    },
);
const packError = computed(() => bulkErrors.value.claims ?? null);
const packRows = computed(() => Object.values(packSelected.value));
const packPanelId = computed(() => packRows.value[0]?.panelId ?? null);
const packPanel = computed(() => packRows.value[0]?.panelName ?? null);
const packPagePanels = computed(() => [
    ...new Set(props.work.claims.data.map((row) => row.panelId)),
]);
const packAllPanelId = computed(
    () =>
        packPanelId.value ??
        (packPagePanels.value.length === 1 ? packPagePanels.value[0] : null),
);
const packAllRows = computed(() =>
    props.work.claims.data.filter(
        (row) => row.panelId === packAllPanelId.value,
    ),
);
const packAllPanel = computed(() => packAllRows.value[0]?.panelName ?? null);
const atPackMax = computed(() => packRows.value.length >= packMax);
const packAllSelected = computed(
    () =>
        packAllRows.value.length > 0 &&
        packAllRows.value.every((row) => packSelected.value[row.publicId]),
);
const packHeaderState = computed<boolean | 'indeterminate'>(() => {
    const rows = props.work.claims.data;
    const ticked = rows.filter((row) => packSelected.value[row.publicId]);

    if (ticked.length === 0) {
        return false;
    }

    return ticked.length === rows.length ? true : 'indeterminate';
});
const packTotalSen = computed(() =>
    packRows.value.reduce((sum, row) => sum + row.claimAmountSen, 0),
);
const canPack = (row: ClaimRow) =>
    packPanelId.value === null || row.panelId === packPanelId.value;
const packLockedReason = (row: ClaimRow) =>
    canPack(row)
        ? undefined
        : `Only claims of ${packPanel.value} can be added to this pack`;
const togglePackRow = (row: ClaimRow, value: boolean) => {
    const next = { ...packSelected.value };

    if (value && canPack(row) && Object.keys(next).length < packMax) {
        next[row.publicId] = row;
    } else {
        delete next[row.publicId];
    }

    packSelected.value = next;
};
const togglePackAll = (value: boolean) => {
    const next = { ...packSelected.value };

    for (const row of packAllRows.value) {
        if (value && Object.keys(next).length < packMax) {
            next[row.publicId] = row;
        } else if (!value) {
            delete next[row.publicId];
        }
    }

    packSelected.value = next;
};
const clearPack = async () => {
    packSelected.value = {};
    await nextTick();
    // Focus whichever "Select all" is on screen: the table header on wide
    // screens, the row above the cards on phones and tablets. A disabled one
    // (claims of several Panels on the page) cannot take focus, so fall back to
    // the first claim checkbox on screen that can still be ticked.
    const onScreen = (element: HTMLElement | null): element is HTMLElement =>
        element !== null &&
        element.offsetParent !== null &&
        !element.hasAttribute('disabled');
    const selectAll = ['pack-select-all', 'pack-select-all-phone']
        .map((id) => document.getElementById(id))
        .find(onScreen);
    const firstRow = Array.from(
        document.querySelectorAll<HTMLElement>(
            '[aria-label$="for a claim pack"]',
        ),
    ).find(onScreen);
    (selectAll ?? firstRow)?.focus();
};
const invoiceMeta = (row: EligibleRow) =>
    [
        visibleColumns.value.invoiceNo ? row.invoiceNumber : null,
        visibleColumns.value.panel ? row.panelName : null,
        visibleColumns.value.visitDate ? `visit ${row.visitDate}` : null,
        visibleColumns.value.doctor ? row.doctorName : null,
        visibleColumns.value.remarks && row.remarkNote
            ? `Remark: ${row.remarkNote}`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');
const claimMeta = (row: ClaimRow) =>
    [
        visibleColumns.value.claimNo ? `Claim ${row.claimNo}` : null,
        row.invoiceNumber,
        visibleColumns.value.panel ? row.panelName : null,
        visibleColumns.value.date ? row.createdAt : null,
        visibleColumns.value.updatedBy && row.updatedBy
            ? `by ${row.updatedBy}`
            : null,
        visibleColumns.value.remarks && row.remarks
            ? `Remarks: ${row.remarks}`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');
const printPack = () => {
    if (packRows.value.length === 0) {
        return;
    }

    router.get('/panel-claims/pack', {
        claims: packRows.value.map((row) => row.publicId),
    });
};
const keyFor = (allocationId: string) => {
    if (!bulkKeys.has(allocationId)) {
        bulkKeys.set(allocationId, crypto.randomUUID());
    }

    return bulkKeys.get(allocationId) as string;
};
const createSelectedClaims = () => {
    if (selectedRows.value.length === 0 || bulk.busy) {
        return;
    }

    bulk.busy = true;
    router.post(
        '/panel-claims/bulk',
        {
            expected_branch_id: props.work.branch.id,
            submitted_date: bulk.submittedDate,
            remarks: bulk.remarks,
            ...query({ allocations_page: props.work.eligible.currentPage }),
            claims: selectedRows.value.map((row) => ({
                allocation: row.allocationId,
                allocation_lock_version: row.allocationLockVersion,
                invoice_lock_version: row.invoiceLockVersion,
                idempotency_key: keyFor(row.allocationId),
            })),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selected.value = {};
                bulk.remarks = '';
            },
            onFinish: () => {
                bulk.busy = false;
            },
        },
    );
};
const canMarkSubmitted = (status: string) =>
    status === 'Prepared' || status === 'Panel query';
const visitTypeLabel = (value: string) =>
    value === 'otc' ? 'OTC' : 'Consultation';
</script>

<template>
    <Head title="Panel claims" />
    <main
        class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6 xl:grid xl:gap-4 xl:space-y-0 xl:[&>*]:col-span-full"
        :class="
            work.selected || invoiceMode
                ? 'xl:grid-cols-[12rem_minmax(0,1fr)_20rem]'
                : 'xl:grid-cols-[12rem_minmax(0,1fr)]'
        "
    >
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Panel claims
                </h1>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    {{ work.branch.name }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <template v-if="work.filters.range === 'custom'">
                    <span class="flex items-center gap-1.5">
                        <label
                            class="w-9 text-xs font-medium text-muted-foreground"
                            for="claims-from"
                            >From</label
                        >
                        <DateField
                            id="claims-from"
                            v-model="draft.from"
                            @change="go({ claims_page: null })"
                            class="w-40"
                        />
                    </span>
                    <span class="flex items-center gap-1.5">
                        <label
                            class="w-9 text-xs font-medium text-muted-foreground"
                            for="claims-to"
                            >To</label
                        >
                        <DateField
                            id="claims-to"
                            v-model="draft.to"
                            @change="go({ claims_page: null })"
                            class="w-40"
                        />
                    </span>
                </template>
                <form
                    role="search"
                    class="min-w-0"
                    @submit.prevent="
                        go({ claims_page: null, allocations_page: null })
                    "
                >
                    <label class="sr-only" for="claims-search"
                        >Search claim, invoice or patient</label
                    >
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="claims-search"
                            v-model="draft.q"
                            type="search"
                            maxlength="100"
                            placeholder="Search claim, invoice or patient"
                            class="h-11 w-80 max-w-full rounded-full border border-input bg-card pr-4 pl-9 text-sm"
                        />
                    </div>
                </form>
                <div class="w-44 max-w-full">
                    <OperationalSelect
                        :model-value="work.filters.range"
                        :options="rangeOptions"
                        label="Date range"
                        trigger-class="w-full"
                        @update:model-value="
                            (value) =>
                                go({ range: String(value), claims_page: null })
                        "
                    />
                </div>
            </div>
        </header>

        <p
            v-if="error"
            role="alert"
            class="rounded-2xl bg-destructive/10 px-4 py-3 text-sm text-destructive"
        >
            {{ error }}
        </p>

        <PanelHubTabs hub="claims" current="claims" />
        <!-- Page review 8 Dec 2026 (owner picked C): one blue top card with the money still to come, the other figures as
             tiles and the main next step (create claims for waiting invoices). Same data and handlers. -->
        <section
            aria-label="Panel claim figures"
            class="flex flex-col gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 lg:flex-row lg:items-center dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5"
            data-testid="claims-hero"
        >
            <dl class="contents">
                <div class="min-w-52">
                    <dt class="text-[13px] font-medium text-primary">
                        Still to come from Panels
                    </dt>
                    <dd
                        class="text-[26px] font-semibold tracking-[-0.02em] tabular-nums"
                    >
                        {{ myr(work.summary.outstanding.amountSen) }}
                    </dd>
                    <dd class="text-[12.5px] text-muted-foreground">
                        {{
                            countLabel(work.summary.outstanding.count, 'claim')
                        }}
                        ·
                        <span
                            :class="
                                work.summary.overdue.count > 0 &&
                                'font-medium text-destructive'
                            "
                            >{{ work.summary.overdue.count }} overdue</span
                        >
                    </dd>
                </div>
                <div
                    class="grid flex-1 grid-cols-2 gap-2 sm:grid-cols-4"
                    data-testid="claims-strip"
                >
                    <div
                        class="flex flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2.5"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            Invoices with no claim
                        </dt>
                        <dd
                            class="text-[17px] font-semibold tabular-nums"
                            :class="
                                work.summary.pending.count > 0
                                    ? 'text-warning-strong'
                                    : ''
                            "
                        >
                            {{ work.summary.pending.count }}
                        </dd>
                    </div>
                    <div
                        v-for="[key, label] in [
                            ['approved', 'Approved'],
                            ['received', 'Received'],
                            ['rejected', 'Rejected'],
                        ] as const"
                        :key="key"
                        class="flex flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2.5"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            {{ label }} ·
                            <span class="tabular-nums">{{
                                work.summary[key].count
                            }}</span>
                        </dt>
                        <dd
                            class="text-[17px] font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(work.summary[key].amountSen) }}
                        </dd>
                    </div>
                </div>
            </dl>
            <div
                v-if="work.waiting > 0"
                class="flex flex-col gap-1 lg:max-w-56 lg:items-end lg:text-right"
                data-testid="waiting-invoices"
            >
                <Button
                    type="button"
                    class="min-h-11 rounded-full px-5"
                    :disabled="creatingWaiting"
                    :aria-label="waitingButtonLabel"
                    @click="confirmingWaiting = true"
                >
                    Create claims
                </Button>
                <span class="text-[12.5px] text-muted-foreground">
                    {{ work.waiting }} approved
                    {{ work.waiting === 1 ? 'invoice has' : 'invoices have' }}
                    no claim yet. Creates a Prepared claim for each. Nothing is
                    submitted.
                </span>
            </div>
        </section>
        <!-- Clean Look stage 3: the demo's left rail (status with counts, then Panel) sits beside the list from 1024 px. Same filters and handlers as the tabs and the Panel select. -->
        <aside
            class="hidden xl:col-span-1! xl:col-start-1! xl:flex xl:flex-col xl:gap-3"
        >
            <nav
                aria-label="Claim status"
                class="flex flex-col gap-0.5 rounded-2xl bg-card px-3 py-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <span
                    class="px-2 pb-1 text-[12.5px] font-semibold text-muted-foreground"
                    >Status</span
                >
                <!-- Owner, 8 Dec 2026: the highlight slides to the picked status (and, below, the picked Panel). -->
                <div class="flex flex-col gap-0.5">
                    <SlidingPill pill-class="bg-accent" />
                    <button
                        v-for="tab in tabs"
                        :key="tab.value"
                        type="button"
                        :aria-pressed="work.filters.tab === tab.value"
                        class="flex min-h-11 items-center gap-2.5 rounded-xl px-2 text-left text-sm hover:bg-accent aria-pressed:bg-accent"
                        @click="
                            go({
                                tab: tab.value,
                                claims_page: null,
                                allocations_page: null,
                            })
                        "
                    >
                        <span class="flex-1">{{ tab.label }}</span>
                        <!-- Owner rule (playbook section 3): every count is the solid blue badge of the Registration board tabs, 0 too. -->
                        <span
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ tab.count }}</span
                        >
                    </button>
                </div>
                <span
                    class="px-2 pt-3 pb-1 text-[12.5px] font-semibold text-muted-foreground"
                    >Panel</span
                >
                <div class="flex flex-col gap-0.5">
                    <SlidingPill pill-class="bg-accent" />
                    <button
                        v-for="option in panelOptions"
                        :key="option.value"
                        type="button"
                        :aria-pressed="draft.panel === option.value"
                        class="flex min-h-11 items-center rounded-xl px-2 text-left text-sm hover:bg-accent aria-pressed:bg-accent"
                        @click="
                            draft.panel = option.value;
                            go({
                                panel: option.value,
                                claims_page: null,
                                allocations_page: null,
                            });
                        "
                    >
                        <span class="flex-1">{{ option.label }}</span>
                        <span
                            v-if="option.value !== ''"
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ work.panelCounts[option.value] ?? 0 }}</span
                        >
                    </button>
                </div>
            </nav>
        </aside>
        <section
            class="space-y-4 rounded-2xl bg-card p-4 shadow-card xl:col-span-1! xl:col-start-2! dark:ring-1 dark:ring-white/5"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <OperationalTabs
                    class="xl:hidden"
                    variant="pill"
                    :model-value="work.filters.tab"
                    :tabs="tabs"
                    label="Claim status"
                    @update:model-value="
                        (value) =>
                            go({
                                tab: value,
                                claims_page: null,
                                allocations_page: null,
                            })
                    "
                />
                <span class="ml-auto flex flex-wrap items-center gap-2">
                    <Button
                        v-if="invoiceMode"
                        type="button"
                        variant="secondary"
                        class="min-h-11 rounded-full lg:min-h-9"
                        :disabled="selectedRows.length === 0"
                        @click="jumpToBulkBar"
                    >
                        Claim ticked ({{ selectedRows.length }})
                    </Button>
                    <Button
                        v-else-if="packRows.length > 0"
                        type="button"
                        variant="secondary"
                        class="min-h-11 rounded-full lg:min-h-9"
                        @click="printPack"
                    >
                        Print pack ({{ packRows.length }})
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                class="hidden lg:inline-flex"
                                aria-label="Customize columns"
                            >
                                Columns
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-56">
                            <DropdownMenuLabel
                                >Customize column</DropdownMenuLabel
                            >
                            <DropdownMenuCheckboxItem
                                v-for="column in columnList"
                                :key="column.key"
                                :model-value="visibleColumns[column.key]"
                                @select.prevent
                                @update:model-value="
                                    (value) =>
                                        (visibleColumns[column.key] =
                                            Boolean(value))
                                "
                            >
                                {{ column.label }}
                            </DropdownMenuCheckboxItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </span>
            </div>

            <p
                v-if="work.filters.tab === 'pending'"
                class="text-sm text-muted-foreground"
            >
                Approved invoices with no claim. The claim never includes
                clinical notes or diagnoses.
            </p>
            <p
                v-else-if="work.filters.tab === 'overdue'"
                class="text-sm text-muted-foreground"
            >
                Prepared claims not submitted by the Panel's due date.
            </p>

            <section
                v-if="autoResult"
                class="space-y-2 rounded-2xl bg-muted/60 p-3 text-sm"
                data-testid="auto-claim-result"
                aria-label="Result"
            >
                <div class="flex items-start justify-between gap-3">
                    <p class="font-medium" role="status">
                        Created {{ autoResult.created }}
                        {{ autoResult.created === 1 ? 'claim' : 'claims' }}.
                        Skipped {{ autoResult.skipped.length }}.
                        <template v-if="autoResult.remaining > 0">
                            {{ autoResult.remaining }} still waiting — press
                            again.
                        </template>
                    </p>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="max-lg:min-h-11"
                        @click="autoResult = null"
                    >
                        Dismiss
                    </Button>
                </div>
                <ul v-if="autoResult.skipped.length > 0" class="space-y-1">
                    <li
                        v-for="item in autoResult.skipped"
                        :key="`${item.invoiceNumber}-${item.code}`"
                    >
                        <span class="font-mono text-xs">{{
                            item.invoiceNumber
                        }}</span>
                        ·
                        <span :title="item.code">{{ item.reason }}</span>
                    </li>
                </ul>
            </section>

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 rounded-full lg:min-h-9"
                    :aria-expanded="showFilters"
                    aria-controls="claims-filters"
                    @click="showFilters = !showFilters"
                >
                    {{ showFilters ? 'Hide filters' : 'Filters' }}
                </Button>
                <span
                    v-if="filtersActive && !showFilters"
                    class="text-[12.5px] text-muted-foreground"
                    >Filters applied</span
                >
            </div>
            <form
                v-show="showFilters"
                id="claims-filters"
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    go({ claims_page: null, allocations_page: null })
                "
            >
                <template v-if="invoiceMode">
                    <label class="text-xs font-medium text-muted-foreground">
                        <span>Invoice number</span>
                        <input
                            v-model="draft.invoiceNo"
                            class="mt-1 block h-9 w-32 rounded-md border bg-background px-2 text-sm"
                        />
                    </label>
                    <label class="text-xs font-medium text-muted-foreground">
                        <span>Name</span>
                        <input
                            v-model="draft.name"
                            class="mt-1 block h-9 w-40 rounded-md border bg-background px-2 text-sm"
                        />
                    </label>
                    <label class="text-xs font-medium text-muted-foreground">
                        <span>Doctor</span>
                        <input
                            v-model="draft.doctor"
                            class="mt-1 block h-9 w-36 rounded-md border bg-background px-2 text-sm"
                        />
                    </label>
                    <div class="text-xs font-medium text-muted-foreground">
                        <span class="block">Visit type</span>
                        <OperationalSelect
                            class="mt-1"
                            :model-value="draft.visitType"
                            :options="visitTypeOptions"
                            label="Visit type"
                            trigger-class="min-w-36"
                            @update:model-value="
                                (value) => {
                                    draft.visitType = String(value);
                                    go({
                                        claims_page: null,
                                        allocations_page: null,
                                    });
                                }
                            "
                        />
                    </div>
                    <label class="text-xs font-medium text-muted-foreground">
                        Visit date
                        <span class="mt-1 flex flex-wrap items-center gap-1">
                            <DateField
                                v-model="draft.visitFrom"
                                aria-label="Visit date from"
                                class="w-40"
                            />
                            <DateField
                                v-model="draft.visitTo"
                                aria-label="Visit date to"
                                class="w-40"
                            />
                        </span>
                    </label>
                    <label class="text-xs font-medium text-muted-foreground">
                        Due date
                        <span class="mt-1 flex flex-wrap items-center gap-1">
                            <DateField
                                v-model="draft.dueFrom"
                                aria-label="Due date from"
                                class="w-40"
                            />
                            <DateField
                                v-model="draft.dueTo"
                                aria-label="Due date to"
                                class="w-40"
                            />
                        </span>
                    </label>
                    <template v-if="work.can.clinicalFilters">
                        <label
                            class="text-xs font-medium text-muted-foreground"
                        >
                            <span>Diagnosis</span>
                            <input
                                v-model="draft.diagnosis"
                                class="mt-1 block h-9 w-40 rounded-md border bg-background px-2 text-sm"
                            />
                        </label>
                        <label
                            class="text-xs font-medium text-muted-foreground"
                        >
                            <span>Treatment</span>
                            <input
                                v-model="draft.treatment"
                                class="mt-1 block h-9 w-40 rounded-md border bg-background px-2 text-sm"
                            />
                        </label>
                    </template>
                </template>
                <template v-else>
                    <label class="text-xs font-medium text-muted-foreground">
                        Amount (RM)
                        <span class="mt-1 flex flex-wrap items-center gap-1">
                            <input
                                v-model="draft.amountMin"
                                inputmode="decimal"
                                placeholder="Min"
                                aria-label="Minimum amount"
                                class="h-9 w-24 rounded-md border bg-background px-2 text-sm"
                            />
                            <input
                                v-model="draft.amountMax"
                                inputmode="decimal"
                                placeholder="Max"
                                aria-label="Maximum amount"
                                class="h-9 w-24 rounded-md border bg-background px-2 text-sm"
                            />
                        </span>
                    </label>
                    <label class="text-xs font-medium text-muted-foreground">
                        <span>Claim number</span>
                        <input
                            v-model="draft.claimNo"
                            inputmode="numeric"
                            class="mt-1 block h-9 w-32 rounded-md border bg-background px-2 text-sm"
                        />
                    </label>
                    <label class="text-xs font-medium text-muted-foreground">
                        <span>Name</span>
                        <input
                            v-model="draft.name"
                            class="mt-1 block h-9 w-40 rounded-md border bg-background px-2 text-sm"
                        />
                    </label>
                </template>
                <div class="text-xs font-medium text-muted-foreground">
                    <span class="block">Panel</span>
                    <OperationalSelect
                        class="mt-1"
                        :model-value="draft.panel"
                        :options="panelOptions"
                        label="Panel"
                        trigger-class="min-w-40"
                        @update:model-value="
                            (value) => {
                                draft.panel = String(value);
                                go({
                                    claims_page: null,
                                    allocations_page: null,
                                });
                            }
                        "
                    />
                </div>
                <Button type="submit" variant="secondary" size="sm">
                    Apply
                </Button>
                <button
                    v-if="filtersActive"
                    type="button"
                    class="ml-auto text-sm text-muted-foreground underline"
                    @click="resetFilters"
                >
                    Reset filters
                </button>
            </form>

            <template v-if="invoiceMode">
                <section
                    v-if="selectedRows.length > 0"
                    class="space-y-3 rounded-xl border border-primary/30 bg-primary/5 p-4"
                    aria-label="Create claims for the selected invoices"
                    data-testid="bulk-claim-bar"
                >
                    <p class="text-sm font-medium wrap-anywhere">
                        {{ selectedRows.length }} invoice{{
                            selectedRows.length === 1 ? '' : 's'
                        }}
                        selected · {{ selectedPanel }} ·
                        {{ myr(selectedTotalSen) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Each invoice gets its own Submitted claim at its
                        approved amount, all with the same submitted date.
                        Submit them on the Panel's portal yourself; KPJaya sends
                        nothing. Add photos on each claim page afterwards. If
                        any invoice cannot be claimed, no claim is created. At
                        most
                        {{ bulkMax }} invoices at a time.
                    </p>
                    <div class="flex flex-wrap items-end gap-3">
                        <label
                            class="text-xs font-medium text-muted-foreground"
                        >
                            <span>Submitted date</span>
                            <DateField
                                v-model="bulk.submittedDate"
                                :min="minSubmittedDate || undefined"
                                :max="work.branch.today"
                                class="mt-1 w-44"
                            />
                        </label>
                        <label
                            class="min-w-0 flex-[1_1_16rem] text-xs font-medium text-muted-foreground"
                        >
                            <span>Remarks (optional)</span>
                            <input
                                v-model="bulk.remarks"
                                maxlength="500"
                                placeholder="The same remark goes on every claim"
                                class="mt-1 block h-9 w-full min-w-0 rounded-md border bg-background px-2 text-sm"
                            />
                        </label>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                :disabled="bulk.busy"
                                @click="createSelectedClaims"
                            >
                                Create {{ selectedRows.length }} claim{{
                                    selectedRows.length === 1 ? '' : 's'
                                }}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="bulk.busy"
                                @click="clearSelection"
                            >
                                Clear selection
                            </Button>
                        </div>
                    </div>
                    <p
                        v-if="atBulkMax"
                        class="text-sm text-amber-700 dark:text-amber-300"
                        role="status"
                    >
                        {{ bulkMax }} invoices selected, the most for one batch.
                        Create these claims first, then select more.
                    </p>
                    <p
                        v-for="message in bulkErrorMessages"
                        :key="message"
                        role="alert"
                        class="text-sm wrap-anywhere text-destructive"
                    >
                        {{ message }}
                    </p>
                </section>
                <EmptyState
                    v-if="work.eligible.data.length === 0"
                    title="No pending invoices"
                    description="Approved Panel invoices without a claim appear here. Change the date range or filters to see more."
                />
                <div
                    v-if="work.eligible.data.length > 0"
                    class="rounded-xl border bg-card lg:hidden"
                    data-testid="invoice-cards"
                >
                    <label
                        class="flex min-h-11 items-center gap-3 border-b px-3 py-1 text-sm"
                        :class="
                            selectAllRows.length === 0
                                ? 'text-muted-foreground'
                                : ''
                        "
                    >
                        <Checkbox
                            :model-value="headerState"
                            :disabled="selectAllRows.length === 0"
                            :aria-label="
                                selectAllPanel
                                    ? `Select all ${selectAllPanel} invoices on this page`
                                    : 'Filter by one Panel to select all invoices on this page'
                            "
                            @update:model-value="() => toggleAll(!allSelected)"
                        />
                        <span class="min-w-0 wrap-anywhere">
                            {{
                                selectAllPanel
                                    ? `Select all ${selectAllPanel} invoices on this page`
                                    : 'Filter by one Panel to select all invoices on this page'
                            }}
                        </span>
                    </label>
                    <ul
                        class="divide-y"
                        aria-label="Approved Panel invoices without a claim"
                    >
                        <li
                            v-for="row in work.eligible.data"
                            :key="row.allocationId"
                            class="grid min-w-0 cursor-pointer gap-1.5 p-3 text-sm hover:bg-muted/40"
                            @click="openRow($event, row.invoiceUrl)"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <label
                                    class="-ml-3 inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center"
                                >
                                    <Checkbox
                                        :model-value="
                                            Boolean(selected[row.allocationId])
                                        "
                                        :disabled="
                                            !canSelect(row) ||
                                            (atBulkMax &&
                                                !selected[row.allocationId])
                                        "
                                        :title="lockedReason(row)"
                                        :aria-label="`Select invoice ${row.invoiceNumber} for a bulk claim`"
                                        @update:model-value="
                                            (value) =>
                                                toggleRow(row, value === true)
                                        "
                                    />
                                </label>
                                <span
                                    class="min-w-0 truncate font-mono text-xs"
                                >
                                    {{ row.invoiceNumber }}
                                </span>
                                <span
                                    class="ml-auto font-medium whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(row.amountSen) }}
                                </span>
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            class="min-h-11 min-w-11 shrink-0"
                                            :aria-label="`More actions for invoice ${row.invoiceNumber}`"
                                        >
                                            …
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem as-child>
                                            <a :href="row.invoiceUrl"
                                                >View invoice</a
                                            >
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @select="
                                                createClaim(row.allocationId)
                                            "
                                        >
                                            Create claim
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                            <p class="wrap-anywhere text-muted-foreground">
                                {{ row.panelName }}
                            </p>
                            <p
                                class="font-medium wrap-anywhere text-foreground"
                            >
                                {{ row.patientName }}
                            </p>
                            <p
                                class="font-mono text-xs wrap-anywhere text-muted-foreground"
                            >
                                {{ row.visitNumber }} ·
                                {{ visitTypeLabel(row.visitType) }}
                            </p>
                            <div
                                class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                            >
                                <StatusBadge
                                    v-if="row.overdue"
                                    status="overdue"
                                    label="Overdue"
                                    tone="warning"
                                    dot
                                />
                                <span>Visit {{ row.visitDate }}</span>
                            </div>
                            <p
                                class="text-xs wrap-anywhere text-muted-foreground"
                            >
                                Due {{ row.dueDate
                                }}<template v-if="row.doctorName">
                                    · {{ row.doctorName }}</template
                                >
                            </p>
                            <p
                                v-if="row.remarkNote"
                                class="line-clamp-2 text-xs wrap-anywhere text-muted-foreground"
                            >
                                Remark note: {{ row.remarkNote }}
                            </p>
                        </li>
                    </ul>
                </div>
                <div
                    v-if="work.eligible.data.length > 0"
                    class="hidden lg:block"
                    role="region"
                    aria-label="Approved Panel invoices without a claim"
                >
                    <label
                        class="flex min-h-11 items-center gap-3 px-2 text-xs font-medium text-muted-foreground"
                    >
                        <Checkbox
                            :model-value="headerState"
                            :disabled="selectAllRows.length === 0"
                            :aria-label="
                                selectAllPanel
                                    ? `Select all ${selectAllPanel} invoices on this page`
                                    : 'Filter by one Panel to select all invoices on this page'
                            "
                            @update:model-value="() => toggleAll(!allSelected)"
                        />
                        <span
                            >Tick invoices of one Panel to claim them
                            together</span
                        >
                    </label>
                    <ul class="flex flex-col">
                        <li
                            v-for="row in work.eligible.data"
                            :key="row.allocationId"
                            class="grid min-h-14 cursor-pointer grid-cols-[2.75rem_minmax(0,1fr)_6.5rem_9rem_2.75rem] items-center gap-3 rounded-[14px] px-2.5 py-1.5"
                            :class="
                                focusedRow?.allocationId === row.allocationId
                                    ? 'row-chosen'
                                    : 'hover:bg-muted/40'
                            "
                            @click="
                                pickRow(
                                    $event,
                                    () =>
                                        (focusedAllocation = row.allocationId),
                                )
                            "
                        >
                            <label
                                class="inline-flex min-h-11 min-w-11 items-center justify-center"
                            >
                                <Checkbox
                                    :model-value="
                                        Boolean(selected[row.allocationId])
                                    "
                                    :disabled="
                                        !canSelect(row) ||
                                        (atBulkMax &&
                                            !selected[row.allocationId])
                                    "
                                    :title="lockedReason(row)"
                                    :aria-label="`Select invoice ${row.invoiceNumber} for a bulk claim`"
                                    @update:model-value="
                                        (value) =>
                                            toggleRow(row, value === true)
                                    "
                                />
                            </label>
                            <button
                                type="button"
                                class="min-h-11 min-w-0 text-left"
                                :aria-pressed="
                                    focusedRow?.allocationId ===
                                    row.allocationId
                                "
                                :aria-label="`Show invoice ${row.invoiceNumber} details`"
                                @click="focusedAllocation = row.allocationId"
                            >
                                <span
                                    class="block truncate font-medium text-foreground"
                                    :title="row.patientName"
                                    >{{ row.patientName }}</span
                                >
                                <span
                                    class="line-clamp-2 block text-xs text-muted-foreground"
                                    :title="invoiceMeta(row)"
                                    >{{ invoiceMeta(row) }}</span
                                >
                            </button>
                            <span
                                class="text-right font-semibold whitespace-nowrap tabular-nums"
                                >{{
                                    visibleColumns.amount
                                        ? myr(row.amountSen)
                                        : ''
                                }}</span
                            >
                            <span class="flex flex-col items-start gap-0.5">
                                <template v-if="visibleColumns.status"
                                    ><StatusBadge
                                        v-if="row.overdue"
                                        status="overdue"
                                        label="Overdue"
                                        tone="warning"
                                        dot />
                                    <StatusBadge
                                        v-else
                                        status="pending"
                                        label="Pending"
                                        tone="warning"
                                /></template>
                                <span
                                    class="text-xs whitespace-nowrap text-muted-foreground"
                                    >Due {{ row.dueDate }}</span
                                >
                            </span>

                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        class="min-h-11 min-w-11"
                                        :aria-label="`Actions for invoice ${row.invoiceNumber}`"
                                    >
                                        …
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem as-child>
                                        <a :href="row.invoiceUrl"
                                            >View invoice</a
                                        >
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        @select="createClaim(row.allocationId)"
                                    >
                                        Create claim
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </li>
                    </ul>
                </div>
                <CompactPagination
                    v-if="work.eligible.total > 0"
                    :current-page="work.eligible.currentPage"
                    :last-page="work.eligible.lastPage"
                    :total="work.eligible.total"
                    @change="(value) => turnPage('allocations_page', value)"
                />
            </template>
            <template v-else>
                <p
                    v-if="packError"
                    role="alert"
                    class="rounded-2xl bg-destructive/10 px-4 py-3 text-sm wrap-anywhere text-destructive"
                    data-testid="claim-pack-error"
                >
                    {{ packError }}
                </p>
                <section
                    v-if="packRows.length > 0"
                    class="flex flex-col gap-3 rounded-xl border border-primary/30 bg-primary/5 p-4 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between"
                    aria-label="Print the selected claims"
                    data-testid="claim-pack-bar"
                >
                    <div class="min-w-0 space-y-1">
                        <p class="text-sm font-medium wrap-anywhere">
                            {{ packRows.length }} claim{{
                                packRows.length === 1 ? '' : 's'
                            }}
                            selected · {{ packPanel }} ·
                            <span class="tabular-nums">{{
                                myr(packTotalSen)
                            }}</span>
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Prints a cover page and one A4 page per claim, with
                            IC or passport numbers. Opening the pack is
                            recorded. The selection is kept when you change
                            page.
                        </p>
                        <p
                            id="pack-panel-rule"
                            class="text-xs text-muted-foreground"
                        >
                            Only claims of {{ packPanel }} can be added to this
                            pack.
                        </p>
                        <p
                            v-if="atPackMax"
                            class="text-sm text-warning-strong"
                            role="status"
                        >
                            {{ packMax }} claims selected, the most for one
                            pack. Print these first, then select more.
                        </p>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <Button
                            type="button"
                            class="min-h-11 w-full sm:w-auto"
                            data-testid="claim-pack-print"
                            @click="printPack"
                        >
                            Print pack
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 w-full sm:w-auto"
                            @click="clearPack"
                        >
                            Clear
                        </Button>
                    </div>
                </section>
                <EmptyState
                    v-if="work.claims.data.length === 0"
                    :title="
                        work.filters.tab === 'overdue'
                            ? 'No overdue claims'
                            : 'No claims match'
                    "
                    description="Create a claim from the Pending tab, or change the tab, date range or filters."
                />
                <div
                    v-if="work.claims.data.length > 0"
                    class="rounded-xl border bg-card lg:hidden"
                    data-testid="claim-cards"
                >
                    <label
                        class="flex min-h-11 items-center gap-3 border-b px-3 py-1 text-sm"
                        :class="
                            packAllRows.length === 0
                                ? 'text-muted-foreground'
                                : ''
                        "
                    >
                        <Checkbox
                            id="pack-select-all-phone"
                            :model-value="packHeaderState"
                            :disabled="packAllRows.length === 0"
                            :aria-label="
                                packAllPanel
                                    ? `Select all ${packAllPanel} claims on this page`
                                    : 'Filter by one Panel to select all claims on this page'
                            "
                            @update:model-value="
                                () => togglePackAll(!packAllSelected)
                            "
                        />
                        <span class="min-w-0 wrap-anywhere">
                            {{
                                packAllPanel
                                    ? `Select all ${packAllPanel} claims on this page`
                                    : 'Filter by one Panel to select all claims on this page'
                            }}
                        </span>
                    </label>
                    <ul class="divide-y" aria-label="Panel claims">
                        <li
                            v-for="row in work.claims.data"
                            :key="row.publicId"
                            class="grid min-w-0 cursor-pointer gap-1.5 p-3 text-sm"
                            :class="
                                work.selected?.publicId === row.publicId
                                    ? 'row-chosen'
                                    : 'hover:bg-muted/40'
                            "
                            @click="openRow($event, row.showUrl)"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <label
                                    class="-ml-3 inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center"
                                >
                                    <Checkbox
                                        :model-value="
                                            Boolean(packSelected[row.publicId])
                                        "
                                        :disabled="
                                            !canPack(row) ||
                                            (atPackMax &&
                                                !packSelected[row.publicId])
                                        "
                                        :title="packLockedReason(row)"
                                        :aria-describedby="
                                            canPack(row)
                                                ? undefined
                                                : 'pack-panel-rule'
                                        "
                                        :aria-label="`Select claim ${row.claimNo} for a claim pack`"
                                        @update:model-value="
                                            (value) =>
                                                togglePackRow(
                                                    row,
                                                    value === true,
                                                )
                                        "
                                    />
                                </label>
                                <span class="min-w-0 truncate font-medium">
                                    Claim {{ row.claimNo }}
                                </span>
                                <span
                                    class="ml-auto font-medium whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(row.claimAmountSen) }}
                                </span>
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            class="min-h-11 min-w-11 shrink-0"
                                            :aria-label="`More actions for claim ${row.claimNo}`"
                                        >
                                            …
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem as-child>
                                            <a :href="row.showUrl"
                                                >View claim</a
                                            >
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="canMarkSubmitted(row.status)"
                                            as-child
                                        >
                                            <a :href="row.showUrl"
                                                >Submit claim (manual)</a
                                            >
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                            <div class="flex">
                                <StatusBadge
                                    v-if="row.overdue"
                                    status="overdue"
                                    label="Overdue"
                                    tone="warning"
                                    dot
                                />
                                <StatusBadge
                                    v-else
                                    :status="row.status"
                                    :tone="
                                        row.status === 'Prepared'
                                            ? 'neutral'
                                            : undefined
                                    "
                                    :dot="row.status === 'Prepared'"
                                />
                            </div>
                            <p class="wrap-anywhere text-muted-foreground">
                                {{ row.panelName }}
                            </p>
                            <p
                                class="font-medium wrap-anywhere text-foreground"
                            >
                                {{ row.patientName }}
                            </p>
                            <p
                                class="font-mono text-xs wrap-anywhere text-muted-foreground"
                            >
                                {{ row.visitNumber }} ·
                                {{ row.invoiceNumber }}
                            </p>
                            <div
                                class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                            >
                                <span>{{ row.createdAt }}</span>
                            </div>
                            <p
                                v-if="row.updatedBy"
                                class="text-xs wrap-anywhere text-muted-foreground"
                            >
                                Updated by {{ row.updatedBy }}
                            </p>
                            <p
                                v-if="row.remarks"
                                class="line-clamp-2 text-xs wrap-anywhere text-muted-foreground"
                            >
                                Remarks: {{ row.remarks }}
                            </p>
                        </li>
                    </ul>
                </div>
                <div
                    v-if="work.claims.data.length > 0"
                    class="hidden lg:block"
                    role="region"
                    aria-label="Panel claims"
                >
                    <label
                        class="flex min-h-11 items-center gap-3 px-2 text-xs font-medium text-muted-foreground"
                    >
                        <Checkbox
                            id="pack-select-all"
                            :model-value="packHeaderState"
                            :disabled="packAllRows.length === 0"
                            :aria-label="
                                packAllPanel
                                    ? `Select all ${packAllPanel} claims on this page`
                                    : 'Filter by one Panel to select all claims on this page'
                            "
                            @update:model-value="
                                () => togglePackAll(!packAllSelected)
                            "
                        />
                        <span
                            >Tick claims of one Panel to print them
                            together</span
                        >
                    </label>
                    <ul class="flex flex-col">
                        <li
                            v-for="row in work.claims.data"
                            :key="row.publicId"
                            class="grid min-h-14 cursor-pointer grid-cols-[2.75rem_minmax(0,1fr)_6.5rem_7rem_2.75rem] items-center gap-3 rounded-[14px] px-2.5 py-1.5"
                            :class="
                                work.selected?.publicId === row.publicId
                                    ? 'row-chosen'
                                    : 'hover:bg-muted/40'
                            "
                            @click="
                                pickRow($event, () => selectClaim(row.publicId))
                            "
                        >
                            <label
                                class="inline-flex min-h-11 min-w-11 items-center justify-center"
                            >
                                <Checkbox
                                    :model-value="
                                        Boolean(packSelected[row.publicId])
                                    "
                                    :disabled="
                                        !canPack(row) ||
                                        (atPackMax &&
                                            !packSelected[row.publicId])
                                    "
                                    :title="packLockedReason(row)"
                                    :aria-describedby="
                                        canPack(row)
                                            ? undefined
                                            : 'pack-panel-rule'
                                    "
                                    :aria-label="`Select claim ${row.claimNo} for a claim pack`"
                                    @update:model-value="
                                        (value) =>
                                            togglePackRow(row, value === true)
                                    "
                                />
                            </label>
                            <button
                                type="button"
                                class="min-h-11 min-w-0 text-left"
                                :aria-pressed="
                                    work.selected?.publicId === row.publicId
                                "
                                :aria-label="`Show claim ${row.claimNo} details`"
                                @click="selectClaim(row.publicId)"
                            >
                                <span
                                    class="block truncate font-medium text-foreground"
                                    :title="row.patientName"
                                    >{{ row.patientName }}</span
                                >
                                <span
                                    class="line-clamp-2 block text-xs text-muted-foreground"
                                    :title="claimMeta(row)"
                                    >{{ claimMeta(row) }}</span
                                >
                            </button>
                            <span
                                class="text-right font-semibold whitespace-nowrap tabular-nums"
                                >{{
                                    visibleColumns.amount
                                        ? myr(row.claimAmountSen)
                                        : ''
                                }}</span
                            >
                            <span v-if="visibleColumns.status">
                                <StatusBadge
                                    v-if="row.overdue"
                                    status="overdue"
                                    label="Overdue"
                                    tone="warning"
                                    dot
                                />
                                <StatusBadge
                                    v-else
                                    :status="row.status"
                                    :tone="
                                        row.status === 'Prepared'
                                            ? 'neutral'
                                            : undefined
                                    "
                                    :dot="row.status === 'Prepared'"
                                />
                            </span>
                            <span v-else />
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        class="min-h-11 min-w-11"
                                        :aria-label="`Actions for claim ${row.claimNo}`"
                                    >
                                        …
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem as-child>
                                        <a :href="row.showUrl">View claim</a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        v-if="canMarkSubmitted(row.status)"
                                        as-child
                                    >
                                        <a :href="row.showUrl"
                                            >Submit claim (manual)</a
                                        >
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </li>
                    </ul>
                </div>
                <CompactPagination
                    v-if="work.claims.total > 0"
                    :current-page="work.claims.currentPage"
                    :last-page="work.claims.lastPage"
                    :total="work.claims.total"
                    @change="(value) => turnPage('claims_page', value)"
                />
            </template>
        </section>
        <aside
            v-if="invoiceMode && focusedRow"
            aria-label="Invoice details"
            class="flex flex-col gap-3.5 max-xl:hidden xl:col-span-1! xl:col-start-3!"
        >
            <section
                class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[12.5px] text-muted-foreground"
                        >{{ focusedRow.invoiceNumber }} · visit
                        {{ focusedRow.visitDate }}</span
                    >
                    <StatusBadge
                        v-if="focusedRow.overdue"
                        status="overdue"
                        label="Overdue"
                        tone="warning"
                        dot
                    />
                </div>
                <h2 class="text-[19px] font-semibold tracking-[-0.02em]">
                    {{ focusedRow.patientName }}
                </h2>
                <p class="text-[12.5px] text-muted-foreground">
                    {{ focusedRow.panelName }} · {{ focusedRow.visitNumber }} ·
                    {{ visitTypeLabel(focusedRow.visitType)
                    }}<template v-if="focusedRow.doctorName">
                        · {{ focusedRow.doctorName }}</template
                    >
                </p>
                <dl class="text-sm">
                    <div
                        class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60"
                    >
                        <dt class="text-muted-foreground">Invoice total</dt>
                        <dd class="tabular-nums">
                            {{ myr(focusedRow.invoiceTotalSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60"
                    >
                        <dt class="font-semibold">Panel share</dt>
                        <dd class="text-[17px] font-bold tabular-nums">
                            {{ myr(focusedRow.amountSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex min-h-10 items-center justify-between gap-3"
                    >
                        <dt class="text-muted-foreground">Due date</dt>
                        <dd>{{ focusedRow.dueDate }}</dd>
                    </div>
                </dl>
                <p
                    v-if="focusedRow.remarkNote"
                    class="text-[12.5px] wrap-anywhere text-muted-foreground"
                >
                    Remark note: {{ focusedRow.remarkNote }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button
                        as-child
                        variant="secondary"
                        class="min-h-11 rounded-full"
                    >
                        <a :href="focusedRow.invoiceUrl">View invoice</a>
                    </Button>
                    <Button
                        type="button"
                        :variant="
                            selectedRows.length > 0 ? 'secondary' : 'default'
                        "
                        class="min-h-11 rounded-full"
                        @click="createClaim(focusedRow.allocationId)"
                    >
                        Create claim
                    </Button>
                </div>
            </section>
        </aside>
        <!-- Clean Look stage 3: the demo's detail panel for the chosen claim (same scope as the list; no patient identity fields). -->
        <aside
            v-if="work.selected"
            ref="detailPanel"
            aria-label="Claim details"
            class="flex flex-col gap-3.5 xl:col-span-1! xl:col-start-3!"
        >
            <section
                class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <div class="min-w-0">
                    <p class="text-[12.5px] text-muted-foreground">
                        Claim {{ work.selected.claimNo }} ·
                        {{ work.selected.invoiceNumber }}
                    </p>
                    <h2 class="text-lg font-semibold">
                        {{ work.selected.panelName }}
                    </h2>
                    <p
                        v-if="work.selected.memberReference"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        Member reference:
                        {{ work.selected.memberReference }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <StatusBadge :status="work.selected.status" />
                </div>
                <ClaimJourney :status="work.selected.status" />
                <ul class="divide-y divide-border/60 text-sm">
                    <li
                        v-for="line in work.selected.lines"
                        :key="line.number"
                        class="flex justify-between gap-3 py-2"
                    >
                        <span class="min-w-0"
                            >{{ line.name }} × {{ Number(line.quantity) }}</span
                        >
                        <span class="whitespace-nowrap tabular-nums">{{
                            myr(line.totalSen)
                        }}</span>
                    </li>
                </ul>
                <dl class="space-y-1 text-sm">
                    <div class="flex justify-between gap-3 font-semibold">
                        <dt>Panel share</dt>
                        <dd class="whitespace-nowrap tabular-nums">
                            {{ myr(work.selected.claimAmountSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex justify-between gap-3 text-[12.5px] text-muted-foreground"
                    >
                        <dt>Not claimed from the Panel</dt>
                        <dd class="whitespace-nowrap tabular-nums">
                            {{ myr(work.selected.notClaimedSen) }}
                        </dd>
                    </div>
                </dl>
                <details class="group rounded-xl bg-muted/50 px-3 py-2 text-sm">
                    <summary
                        class="flex min-h-9 cursor-pointer list-none items-center justify-between font-medium"
                    >
                        Photos ({{ work.selected.documents.length }})
                        <ChevronDown
                            aria-hidden="true"
                            class="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                        />
                    </summary>
                    <p
                        v-if="work.selected.documents.length === 0"
                        class="pb-1 text-muted-foreground"
                    >
                        No photos added.
                    </p>
                    <ul v-else class="space-y-1 pb-1">
                        <li
                            v-for="doc in work.selected.documents"
                            :key="doc.publicId"
                        >
                            <a
                                :href="doc.url"
                                class="underline underline-offset-2"
                                >{{ doc.name }}</a
                            >
                        </li>
                    </ul>
                </details>
                <details class="group rounded-xl bg-muted/50 px-3 py-2 text-sm">
                    <summary
                        class="flex min-h-9 cursor-pointer list-none items-center justify-between font-medium"
                    >
                        Logs ({{ work.selected.events.length }})
                        <ChevronDown
                            aria-hidden="true"
                            class="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                        />
                    </summary>
                    <ul class="space-y-2 pb-1">
                        <li
                            v-for="(event, index) in work.selected.events"
                            :key="index"
                        >
                            <span class="font-medium">{{
                                eventLabel(event.type)
                            }}</span>
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >{{ event.occurredAt }} ·
                                {{ event.actor }}</span
                            >
                            <span
                                v-if="event.note"
                                class="block text-[12.5px] text-muted-foreground"
                                >{{ event.note }}</span
                            >
                        </li>
                    </ul>
                </details>
                <div class="flex gap-2 pt-1">
                    <Button
                        as-child
                        class="min-h-11 flex-1 rounded-full lg:min-h-9"
                    >
                        <Link :href="work.selected.showUrl">Open claim</Link>
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        @click="selectClaim(null)"
                        >Close</Button
                    >
                </div>
            </section>
        </aside>
    </main>
    <OperationalConfirmDialog
        :open="confirmingWaiting"
        :title="
            Math.min(work.waiting, 50) === 1
                ? 'Create this claim?'
                : 'Create these claims?'
        "
        description="Nothing is submitted. Each claim stays Prepared until you submit it."
        :hero="{
            label: 'Waiting invoices',
            value: `${Math.min(work.waiting, 50)} ${Math.min(work.waiting, 50) === 1 ? 'claim' : 'claims'}`,
            detail: 'Status: Prepared',
        }"
        :confirm-label="`Create ${Math.min(work.waiting, 50)} ${Math.min(work.waiting, 50) === 1 ? 'claim' : 'claims'}`"
        @update:open="(v: boolean) => (confirmingWaiting = v)"
        @confirm="createWaitingClaims"
    />
</template>
