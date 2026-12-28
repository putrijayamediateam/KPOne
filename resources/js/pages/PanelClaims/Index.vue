<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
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
    /** Drawn blurred behind a claim's pop-up: no page title. */
    backdrop?: boolean;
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
            statusKey: string;
            overdue: boolean;
            quietDays: number | null;
            followUpDue: boolean;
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
// Billing and Panel page 6 (owner, 23 Dec 2026): one table, filtered by these pills like the Registration board.
const tabLabels: [string, string][] = [
    ['all', 'All'],
    ['todo', 'To do'],
    ['waiting', 'Waiting for Panel'],
    ['to_be_paid', 'To be paid'],
    ['done', 'Done'],
    ['invoices', 'Invoices'],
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
const invoiceMode = computed(() =>
    ['pending', 'invoices'].includes(props.work.filters.tab),
);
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
// Owner, 9 Dec 2026: a click anywhere on a desktop row opens it; the tick box, links and menu keep their own clicks.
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
// Page 6: late claims (past the Panel's due date, or quiet past its follow-up days) sit on top of the page, in red.
const late = (row: ClaimRow) => row.overdue || row.followUpDue;
const sortedClaims = computed(() =>
    [...props.work.claims.data].sort(
        (a, b) => Number(late(b)) - Number(late(a)),
    ),
);
const statusChip = (row: ClaimRow) => {
    if (row.overdue) {
        return { label: 'Overdue', tone: 'red' };
    }

    if (row.followUpDue) {
        return { label: 'Follow up now', tone: 'red' };
    }

    const tone: Record<string, string> = {
        prepared: 'blue',
        queried: 'amber',
        accepted: 'green',
        partially_accepted: 'amber',
        partially_paid: 'amber',
        rejected: 'red',
    };

    return { label: row.status, tone: tone[row.statusKey] ?? 'grey' };
};
const chipClass: Record<string, string> = {
    blue: 'bg-[#e6efff] text-[#1d5fd1] dark:bg-primary/15 dark:text-primary',
    red: 'bg-[#fdecec] text-[#c7141f] dark:bg-destructive/15 dark:text-destructive',
    amber: 'bg-[#fff4dc] text-[#8a5a00] dark:bg-warning/15 dark:text-warning',
    green: 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-success/15 dark:text-success',
    grey: 'bg-[#eef0f3] text-[#4b5563] dark:bg-white/10 dark:text-muted-foreground',
};
// "23 December 2026" reads "23 Dec 2026" in the table, as on the prototype.
const shortDate = (value: string | null) =>
    value?.replace(/^(\d+ )(\w{3})\w*( \d{4})$/, '$1$2$3') ?? '';
// To do: the claims on this page, totalled by Panel, so a Panel's claims go on its portal together.
const todoGroups = computed(() => {
    const groups = new Map<string, { count: number; sen: number }>();

    for (const row of props.work.claims.data) {
        const group = groups.get(row.panelName) ?? { count: 0, sen: 0 };
        group.count += 1;
        group.sen += row.claimAmountSen;
        groups.set(row.panelName, group);
    }

    return [...groups].map(([panel, group]) => ({ panel, ...group }));
});
const visitTypeLabel = (value: string) =>
    value === 'otc' ? 'OTC' : 'Consultation';
</script>

<template>
    <Head v-if="!backdrop" title="Panel claims" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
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
        <!-- Billing and Panel page 6 (owner, 23 Dec 2026): five grey tiles in one white card; same figures as before. -->
        <section
            aria-label="Panel claim figures"
            class="rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
            data-testid="claims-hero"
        >
            <dl
                class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5"
                data-testid="claims-strip"
            >
                <div
                    class="flex flex-col gap-0.5 rounded-[14px] bg-[#f5f6f8] px-3.5 py-3 dark:bg-white/5"
                    :title="countLabel(work.summary.outstanding.count, 'claim')"
                >
                    <dt class="text-[12.5px] text-muted-foreground">
                        Still to come from Panels
                    </dt>
                    <dd
                        class="text-[17px] font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ myr(work.summary.outstanding.amountSen) }}
                    </dd>
                </div>
                <div
                    class="flex flex-col gap-0.5 rounded-[14px] bg-[#f5f6f8] px-3.5 py-3 dark:bg-white/5"
                >
                    <dt class="text-[12.5px] text-muted-foreground">Overdue</dt>
                    <dd
                        class="text-[17px] font-semibold tabular-nums"
                        :class="
                            work.summary.overdue.count > 0 &&
                            'text-[#c7141f] dark:text-destructive'
                        "
                    >
                        {{ work.summary.overdue.count }}
                    </dd>
                </div>
                <div
                    v-for="[key, label] in [
                        ['approved', 'Approved'],
                        ['received', 'Received'],
                        ['rejected', 'Rejected'],
                    ] as const"
                    :key="key"
                    class="flex flex-col gap-0.5 rounded-[14px] bg-[#f5f6f8] px-3.5 py-3 dark:bg-white/5"
                >
                    <dt class="text-[12.5px] text-muted-foreground">
                        {{ label }}
                    </dt>
                    <dd
                        class="text-[17px] font-semibold whitespace-nowrap tabular-nums"
                        :class="{
                            'text-[#1d7a3a] dark:text-success':
                                key === 'approved',
                            'text-[#c7141f] dark:text-destructive':
                                key === 'rejected' &&
                                work.summary.rejected.amountSen > 0,
                        }"
                        :title="countLabel(work.summary[key].count, 'claim')"
                    >
                        {{ myr(work.summary[key].amountSen) }}
                    </dd>
                </div>
            </dl>
        </section>
        <section
            class="space-y-4 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <p class="min-w-0 pt-2 text-[13px] text-muted-foreground">
                    <template v-if="invoiceMode"
                        >Approved Panel invoices with no claim yet.</template
                    >
                    <template v-else-if="work.filters.tab === 'todo'"
                        >{{ countLabel(work.claims.total, 'claim') }} to submit
                        or answer, grouped by Panel.</template
                    >
                    <template v-else-if="work.filters.tab === 'waiting'"
                        >Submitted claims. Late ones are red and on
                        top.</template
                    >
                    <template v-else>Click a row to open the claim.</template>
                </p>
                <span class="ml-auto flex flex-wrap items-center gap-2">
                    <Button
                        v-if="work.waiting > 0"
                        type="button"
                        class="min-h-11 rounded-full px-5 lg:min-h-10"
                        :disabled="creatingWaiting"
                        :aria-label="waitingButtonLabel"
                        data-testid="waiting-invoices"
                        @click="confirmingWaiting = true"
                    >
                        Create claims for {{ work.waiting }} waiting
                        {{ work.waiting === 1 ? 'invoice' : 'invoices' }}
                    </Button>
                    <Button
                        v-if="invoiceMode"
                        type="button"
                        variant="secondary"
                        class="min-h-11 rounded-full lg:min-h-10"
                        :disabled="selectedRows.length === 0"
                        @click="jumpToBulkBar"
                    >
                        Claim ticked ({{ selectedRows.length }})
                    </Button>
                    <Button
                        v-else-if="packRows.length > 0"
                        type="button"
                        variant="secondary"
                        class="min-h-11 rounded-full lg:min-h-10"
                        @click="printPack"
                    >
                        Print pack ({{ packRows.length }})
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-10"
                        :aria-expanded="showFilters"
                        aria-controls="claims-filters"
                        @click="showFilters = !showFilters"
                    >
                        {{
                            showFilters
                                ? 'Hide filters'
                                : filtersActive
                                  ? 'Filters applied'
                                  : 'Filters'
                        }}
                    </Button>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="outline"
                                :class="'min-h-10 rounded-full'"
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
            <OperationalTabs
                variant="segmented"
                class="w-fit max-w-full"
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
            <div
                v-if="work.filters.tab === 'todo' && todoGroups.length"
                class="divide-y border-y text-[13.5px]"
                data-testid="todo-groups"
            >
                <p
                    v-for="group in todoGroups"
                    :key="group.panel"
                    class="flex justify-between gap-3 py-2.5"
                >
                    <span
                        >{{ group.panel }}:
                        {{ countLabel(group.count, 'claim') }}</span
                    >
                    <span class="tabular-nums">{{ myr(group.sen) }}</span>
                </p>
            </div>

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
                    <h2 class="text-[16px] font-semibold">
                        Invoices with no claim
                    </h2>
                    <p class="mb-2 text-[13px] text-muted-foreground">
                        Normally empty: approving a Panel share prepares its
                        claim by itself. These were approved before automatic
                        claims, or the system skipped them (held for correction,
                        reissued). The claim never includes clinical notes or
                        diagnoses.
                    </p>
                    <table class="w-full text-[13.5px]">
                        <thead>
                            <tr
                                class="border-b text-left text-[12.5px] text-muted-foreground"
                            >
                                <th class="w-11 py-2.5 pl-1">
                                    <Checkbox
                                        :model-value="headerState"
                                        :disabled="selectAllRows.length === 0"
                                        :aria-label="
                                            selectAllPanel
                                                ? `Select all ${selectAllPanel} invoices on this page`
                                                : 'Filter by one Panel to select all invoices on this page'
                                        "
                                        @update:model-value="
                                            () => toggleAll(!allSelected)
                                        "
                                    />
                                </th>
                                <th
                                    v-if="visibleColumns.invoiceNo"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Invoice number
                                </th>
                                <th
                                    v-if="visibleColumns.patient"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Name
                                </th>
                                <th
                                    v-if="visibleColumns.panel"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Panel
                                </th>
                                <th
                                    v-if="visibleColumns.doctor"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Doctor
                                </th>
                                <th
                                    v-if="visibleColumns.visitDate"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Visit date
                                </th>
                                <th
                                    v-if="visibleColumns.dueDate"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Due date
                                </th>
                                <th
                                    v-if="visibleColumns.amount"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Amount (RM)
                                </th>
                                <th
                                    v-if="visibleColumns.remarks"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Remark note
                                </th>
                                <th class="py-2.5" aria-label="Actions"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="row in work.eligible.data"
                                :key="row.allocationId"
                                class="cursor-pointer align-middle hover:bg-muted/40"
                                @click="
                                    pickRow($event, () =>
                                        openRow($event, row.invoiceUrl),
                                    )
                                "
                            >
                                <td class="py-3 pl-1">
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
                                </td>
                                <td
                                    v-if="visibleColumns.invoiceNo"
                                    class="py-3 pr-3 whitespace-nowrap"
                                >
                                    <a
                                        :href="row.invoiceUrl"
                                        class="font-semibold text-primary"
                                        >{{ row.invoiceNumber }}</a
                                    >
                                </td>
                                <td
                                    v-if="visibleColumns.patient"
                                    class="py-3 pr-3"
                                >
                                    <span class="block font-semibold">{{
                                        row.patientName
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ row.visitNumber }} ·
                                        {{
                                            visitTypeLabel(row.visitType)
                                        }}</span
                                    >
                                </td>
                                <td
                                    v-if="visibleColumns.panel"
                                    class="py-3 pr-3"
                                >
                                    {{ row.panelName }}
                                </td>
                                <td
                                    v-if="visibleColumns.doctor"
                                    class="py-3 pr-3"
                                >
                                    {{ row.doctorName ?? '—' }}
                                </td>
                                <td
                                    v-if="visibleColumns.visitDate"
                                    class="py-3 pr-3 whitespace-nowrap"
                                >
                                    {{ row.visitDate }}
                                </td>
                                <td
                                    v-if="visibleColumns.dueDate"
                                    class="py-3 pr-3 whitespace-nowrap"
                                >
                                    <span
                                        v-if="row.overdue"
                                        class="rounded-[8px] px-2 py-[3px] text-[12px] font-semibold"
                                        :class="chipClass.red"
                                        >{{ row.dueDate }} · Overdue</span
                                    >
                                    <template v-else>{{
                                        row.dueDate
                                    }}</template>
                                </td>
                                <td
                                    v-if="visibleColumns.amount"
                                    class="py-3 pr-3 whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(row.amountSen) }}
                                </td>
                                <td
                                    v-if="visibleColumns.remarks"
                                    class="py-3 pr-3"
                                >
                                    {{ row.remarkNote || '—' }}
                                </td>
                                <td class="py-3">
                                    <span
                                        class="flex flex-col items-end gap-1.5"
                                    >
                                        <a
                                            :href="row.invoiceUrl"
                                            class="inline-flex h-9 items-center rounded-full border px-3.5 text-[13px] font-semibold whitespace-nowrap hover:bg-muted"
                                            >View invoice</a
                                        >
                                        <Button
                                            type="button"
                                            size="sm"
                                            class="h-9 rounded-full px-3.5 whitespace-nowrap"
                                            @click="
                                                createClaim(row.allocationId)
                                            "
                                        >
                                            Create claim
                                        </Button>
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        class="mt-3 rounded-[12px] bg-[#f5f6f8] px-3.5 py-2.5 text-[13px] text-muted-foreground dark:bg-white/5"
                    >
                        Tick invoices of one Panel to claim them together
                    </p>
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
                    <table class="w-full text-[13.5px]">
                        <thead>
                            <tr
                                class="border-b text-left text-[12.5px] text-muted-foreground"
                            >
                                <th class="w-11 py-2.5 pl-1">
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
                                            () =>
                                                togglePackAll(!packAllSelected)
                                        "
                                    />
                                </th>
                                <th
                                    v-if="visibleColumns.claimNo"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Claim number
                                </th>
                                <th
                                    v-if="visibleColumns.panel"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Panel
                                </th>
                                <th
                                    v-if="visibleColumns.patient"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Name
                                </th>
                                <th
                                    v-if="visibleColumns.status"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Status
                                </th>
                                <th
                                    v-if="visibleColumns.date"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Date
                                </th>
                                <th
                                    v-if="visibleColumns.updatedBy"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Updated by
                                </th>
                                <th
                                    v-if="visibleColumns.remarks"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Remarks
                                </th>
                                <th
                                    v-if="visibleColumns.amount"
                                    class="py-2.5 pr-3 font-medium whitespace-nowrap"
                                >
                                    Amount (RM)
                                </th>
                                <th class="py-2.5">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="row in sortedClaims"
                                :key="row.publicId"
                                class="cursor-pointer align-middle"
                                :class="
                                    late(row)
                                        ? 'bg-[#fff4f4] hover:bg-[#ffecec] dark:bg-destructive/10'
                                        : 'hover:bg-muted/40'
                                "
                                @click="
                                    pickRow($event, () =>
                                        openRow($event, row.showUrl),
                                    )
                                "
                            >
                                <td class="py-3 pl-1">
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
                                </td>
                                <td
                                    v-if="visibleColumns.claimNo"
                                    class="py-3 pr-3 whitespace-nowrap"
                                >
                                    <a
                                        :href="row.showUrl"
                                        class="font-semibold text-primary"
                                        >Claim {{ row.claimNo }}</a
                                    >
                                </td>
                                <td
                                    v-if="visibleColumns.panel"
                                    class="py-3 pr-3"
                                >
                                    {{ row.panelName }}
                                </td>
                                <td
                                    v-if="visibleColumns.patient"
                                    class="py-3 pr-3"
                                >
                                    <span class="block font-semibold">{{
                                        row.patientName
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] whitespace-nowrap text-muted-foreground"
                                        >{{ row.invoiceNumber }}</span
                                    >
                                </td>
                                <td
                                    v-if="visibleColumns.status"
                                    class="py-3 pr-3"
                                >
                                    <span
                                        class="inline-block rounded-[8px] px-2 py-[3px] text-[12px] font-semibold"
                                        :class="chipClass[statusChip(row).tone]"
                                        >{{ statusChip(row).label }}</span
                                    >
                                    <span
                                        v-if="
                                            row.quietDays !== null &&
                                            row.statusKey !== 'prepared'
                                        "
                                        class="mt-0.5 block text-[12.5px] whitespace-nowrap text-muted-foreground"
                                        >No action {{ row.quietDays }}
                                        {{
                                            row.quietDays === 1 ? 'day' : 'days'
                                        }}</span
                                    >
                                </td>
                                <td
                                    v-if="visibleColumns.date"
                                    class="py-3 pr-3 whitespace-nowrap"
                                >
                                    {{ shortDate(row.createdAt) }}
                                </td>
                                <td
                                    v-if="visibleColumns.updatedBy"
                                    class="py-3 pr-3"
                                >
                                    {{ row.updatedBy ?? '—' }}
                                </td>
                                <td
                                    v-if="visibleColumns.remarks"
                                    class="py-3 pr-3"
                                >
                                    <span
                                        class="line-clamp-2"
                                        :title="row.remarks ?? undefined"
                                        >{{ row.remarks || '—' }}</span
                                    >
                                </td>
                                <td
                                    v-if="visibleColumns.amount"
                                    class="py-3 pr-3 whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(row.claimAmountSen) }}
                                </td>
                                <td
                                    class="py-3 text-right"
                                    role="group"
                                    :aria-label="`Actions for claim ${row.claimNo}`"
                                >
                                    <a
                                        v-if="row.followUpDue"
                                        :href="row.showUrl"
                                        class="inline-flex h-9 items-center rounded-full bg-primary px-3.5 text-[13px] font-semibold whitespace-nowrap text-primary-foreground hover:bg-primary/90"
                                        >Follow up</a
                                    >
                                    <a
                                        v-else-if="canMarkSubmitted(row.status)"
                                        :href="row.showUrl"
                                        class="inline-flex h-9 items-center rounded-full border px-3.5 text-[13px] font-semibold whitespace-nowrap hover:bg-muted"
                                        >Submit claim</a
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        class="mt-3 rounded-[12px] bg-[#f5f6f8] px-3.5 py-2.5 text-[13px] text-muted-foreground dark:bg-white/5"
                    >
                        Tick claims of one Panel to print them together. Prints
                        a cover page and one A4 page per claim, with IC or
                        passport numbers. Opening the pack is recorded. The
                        selection is kept when you change page.
                    </p>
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
