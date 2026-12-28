<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Camera, History, Info, ScanBarcode, X } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import BackToUpdateStock from '@/components/inventory/BackToUpdateStock.vue';
import CaseReturnLine from '@/components/inventory/CaseReturnLine.vue';
import CsvDownloadButton from '@/components/inventory/CsvDownloadButton.vue';
import InventoryEmpty from '@/components/inventory/InventoryEmpty.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import ReturnCaseDialog from '@/components/inventory/ReturnCaseDialog.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { openRow } from '@/composables/useRowLink';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type { ScannedSku } from '@/lib/scan';
import { trimQuantity } from '@/lib/supplier-terms';
type Target = {
    id: number;
    /** Left out in count mode (STK-23 blind counts). */
    quantity?: string;
    lock_version: number;
    sku_code: string;
    stock_unit: string;
    batch_number: string;
    expiry_date: string;
    location: string;
    item?: string;
};
type Action = {
    id: number;
    action: string;
    state: string;
    actor_user_id: number;
    /** Left out while a count or recount waits (STK-23 blind counts). */
    quantity?: string | null;
    lock_version: number;
    movement_id: number | null;
    created_at: string;
    /** Owner pick A (28 Dec 2026): who did it, by the staff-directory rule ("You", a name or "Staff member"). */
    by?: string | null;
};
type Case = {
    id: number;
    public_id: string;
    balance_id: number;
    /** Left out while a count or recount waits (STK-23 blind counts). */
    expected_quantity?: string;
    expected_balance_version: number;
    current_balance_version: number;
    proposer_user_id: number;
    kind: string;
    reason: string;
    quantity?: string | null;
    disposal_reference: string | null;
    blind: boolean;
    state: string;
    lock_version: number;
    sku_code: string;
    stock_unit: string;
    batch_number: string;
    location: string;
    expiry_date?: string | null;
    /** Run test (owner, 21 Dec 2026): WO-2612-004, the item, the branch and when it was recorded. */
    number?: string | null;
    item?: string | null;
    place?: string;
    recordedAt?: string;
    history: Action[];
    canCount: boolean;
    canApprove: boolean;
    canReverse: boolean;
    /** STK-61: the same people as Approve may send it back. */
    canReturn?: boolean;
    decideHint?: string | null;
    returned?: {
        reason: string;
        by: string | null;
        at: string;
        note?: string;
    } | null;
    /** STK-45: difference reports on this case. The rough count and note arrive only for the approver. */
    reports?: DifferenceReportLine[];
    /** Left out while a count or recount waits (STK-23 blind counts). */
    last_quantity?: string | null;
    /** CL3: the people behind the case, by the staff-directory rule ("You", a name or "Staff member"). */
    people?: {
        proposer: string | null;
        counter: string | null;
        recounter: string | null;
        approver: string | null;
    };
};
type DifferenceReportLine = {
    reporter: string;
    observed: string;
    roughQuantity?: string | null;
    note?: string | null;
};
const observedLabels: Record<string, string> = {
    fewer: 'Fewer than KPJaya shows',
    more: 'More than KPJaya shows',
    damaged_or_expired: 'Some are damaged or expired',
    unsure: 'Not sure; please count it',
};
type CycleRow = {
    skuPublicId: string;
    skuCode: string;
    item: string;
    locationPublicId: string;
    location: string;
    class: 'A' | 'B' | 'C';
    lastCounted: string | null;
    dueOn: string | null;
    overdueDays: number | null;
    open: boolean;
};
type Page<T> = { rows: T[]; total: number; page: number; lastPage: number };
const props = defineProps<{
    canDownload?: boolean;
    stock: {
        branchId: number;
        branchName: string;
        mode: 'count' | 'writeoff';
        q: string;
        state: string;
        legacyLimit: string;
        canPropose: boolean;
        cases: Page<Case>;
        targets: Page<Target>;
        cycle?: Page<CycleRow> & {
            intervals: Record<'A' | 'B' | 'C', number>;
            lookBackDays: number;
            classes?: Array<{
                class: 'A' | 'B' | 'C';
                items: number;
                everyDays: number;
                next: string | null;
            }>;
            dueByClass: Array<{
                class: 'A' | 'B' | 'C';
                count: number;
                names: string[];
                due: string;
                open: boolean;
            }>;
        };
        takes?: {
            schedule: Array<{
                branchId: number | null;
                branch: string;
                central?: boolean;
                canStart?: boolean;
                frequency: string;
                last: string | null;
                next: string;
                state: 'overdue' | 'today' | 'upcoming';
                active: boolean;
            }>;
            past: Array<{
                ref: string;
                branch: string;
                date: string;
                items: number;
                diffs: number;
                net: string;
                by: string;
            }>;
        };
    };
    differenceReports?: {
        rows: Array<{
            id: number;
            item: string;
            skuCode: string;
            batchNumber: string;
            location: string;
            observed: string;
            reportedAt: string;
        }>;
        total: number;
    };
    patientReturns?: {
        total: number;
        rows: Array<{
            publicId: string;
            medicine: string;
            quantity: string;
            unit: string;
            recordedAt: string;
            controlled: boolean;
        }>;
    } | null;
}>();
const observedWords: Record<string, string> = {
    fewer: 'Fewer than the screen',
    more: 'More than the screen',
    damaged_or_expired: 'Damaged or expired',
    unsure: 'Not sure',
};
const title =
    props.stock.mode === 'count'
        ? 'Stock count (governed)'
        : 'Write-off (governed)';
const path =
    props.stock.mode === 'count' ? '/inventory/counts' : '/inventory/writeoffs';
const states: Record<string, string> = {
    awaiting_count: 'Counter must enter the first count',
    awaiting_recount: 'A different counter must recount',
    awaiting_approval:
        'Independent CA Supervisor, Finance Officer or Director approval required',
    closed_zero: 'Closed: zero variance, no stock movement',
    posted: 'Posted: immutable movement recorded',
    returned: 'Returned: nothing moved in stock',
};
const caseChip = (
    row: Case,
): { label: string; tone: 'warning' | 'success' | 'neutral' } =>
    row.kind === 'reversal' && row.state === 'awaiting_approval'
        ? { label: 'Reversal proposed', tone: 'neutral' }
        : row.state === 'awaiting_approval'
          ? { label: 'Waiting for approval', tone: 'warning' }
          : row.state === 'posted'
            ? { label: 'Posted', tone: 'success' }
            : row.state === 'returned'
              ? { label: 'Returned', tone: 'neutral' }
              : { label: states[row.state] ?? row.state, tone: 'neutral' };
// Page 13 (prototype chips).
const chipTone: Record<'warning' | 'success' | 'neutral', string> = {
    warning:
        'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/20 dark:text-amber-200',
    success:
        'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/20 dark:text-green-200',
    neutral: 'bg-muted text-muted-foreground',
};
const q = ref(props.stock.q);
const state = ref(props.stock.state);
const open = ref(false);
const history = ref<Case | null>(null);
const returning = ref<Case | null>(null);
const label = ref('');
// Owner pick A (28 Dec 2026): the count pop-up shows the medicine as a card, not a code line.
const subject = ref<{
    item: string;
    code: string;
    batch: string;
    place: string;
    expiry: string;
    unit: string;
} | null>(null);
const historyWords: Record<string, string> = {
    created: 'Count started',
    counted: 'Counted',
    recounted: 'Recounted',
    approved: 'Approved and posted',
    returned: 'Sent back',
};
const historyTitle = (entry: Action) => {
    const word =
        props.stock.mode !== 'count' && entry.action === 'created'
            ? 'Proposed'
            : (historyWords[entry.action] ?? entry.action.replaceAll('_', ' '));
    const quantity =
        entry.quantity !== null && entry.quantity !== undefined
            ? ` ${trimQuantity(entry.quantity)} ${history.value?.stock_unit ?? ''}`
            : '';

    return `${word}${quantity}`.trim();
};
const endpoint = ref('');
const operation = ref('');
// Owner, 28 Dec 2026 (upgrade 4): the A, B, C table only shows once this branch holds stock to count.
const hasClassItems = computed(() =>
    (props.stock.cycle?.classes ?? []).some((line) => line.items > 0),
);
const isCountEntry = computed(() =>
    ['counted', 'recounted'].includes(operation.value),
);
const form = useForm({
    expected_branch_id: props.stock.branchId,
    lock_version: 0,
    retry_key: '',
    balance_id: 0,
    balance_version: 0,
    unit: '',
    quantity: '',
    reason: 'expired',
    disposal_reference: '',
    reverses_case_id: 0,
    return_to: props.stock.mode,
});
function scanned(sku: ScannedSku) {
    q.value = sku.sku_code;
    search();
}
function search(page = 1, targets = 1, cycle = props.stock.cycle?.page ?? 1) {
    router.get(
        path,
        {
            q: q.value,
            state: state.value,
            page,
            targets_page: targets,
            ...(props.stock.mode === 'count' ? { cycle_page: cycle } : {}),
            view: view.value,
            ...(sheetPopup.value ? { sheet: 1 } : {}),
        },
        { preserveScroll: true },
    );
}
// STK-23: open STK-5 count cases for every batch of a SKU at a location.
const starting = ref<string | null>(null);
// UI parity: "Start count" on a class opens the detailed counts due list, where each item starts its own blind count.
function showDue() {
    view.value = 'due';
    // Owner, 22 Dec 2026: the count opens in the Stock take pop-up.
    sheetPopup.value = props.stock.mode === 'count';
    void nextTick(() =>
        document
            .getElementById('counts-due-heading')
            ?.scrollIntoView({ block: 'start' }),
    );
}
// Run test fix (owner, 21 Dec 2026): the class row's Start count opens the blind count for every due item of that class.
function startClass(cls: string, central = false) {
    if (starting.value) {
        return;
    }

    starting.value = `class:${cls}`;
    router.post(
        '/inventory/counts/cycle',
        {
            expected_branch_id: props.stock.branchId,
            retry_key: crypto.randomUUID(),
            class: cls,
            central,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (starting.value = null),
            onSuccess: () => showDue(),
        },
    );
}
// Run test (owner, 21 Dec 2026): the prototype's "Start stock take" opens a blind count for every stocked item here.
// Owner, 21 Dec 2026: the central store is counted like a branch.
function startTake(central = false) {
    startClass('all', central);
}
const takeChip = (state: string) =>
    state === 'overdue'
        ? 'bg-[#fdecec] text-[#c7141f] dark:bg-red-500/20 dark:text-red-200'
        : state === 'today'
          ? 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/20 dark:text-amber-200'
          : 'bg-muted text-muted-foreground';
const netLabel = (net: string) => {
    const value = trimQuantity(net);

    return value === '0'
        ? '0'
        : value.startsWith('-')
          ? value.replace('-', '−')
          : `+${value}`;
};
const netInk = (net: string) =>
    trimQuantity(net).startsWith('-')
        ? 'text-red-700 dark:text-red-300'
        : trimQuantity(net) === '0'
          ? ''
          : 'text-green-700 dark:text-green-300';
function startCount(row: CycleRow) {
    if (starting.value) {
        return;
    }

    starting.value = `${row.skuPublicId}:${row.locationPublicId}`;
    router.post(
        '/inventory/counts/cycle',
        {
            expected_branch_id: props.stock.branchId,
            retry_key: crypto.randomUUID(),
            sku_public_id: row.skuPublicId,
            location_public_id: row.locationPublicId,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (starting.value = null),
        },
    );
}
const cycleError = computed(
    () => (usePage().props.errors as Record<string, string> | undefined)?.cycle,
);
// Daniel: the list shows the 10 most overdue; "See all" pages through every row.
const dueCap = 10;
const showAllDue = ref((props.stock.cycle?.page ?? 1) > 1);
const visibleCycleRows = computed(() =>
    showAllDue.value
        ? (props.stock.cycle?.rows ?? [])
        : (props.stock.cycle?.rows ?? []).slice(0, dueCap),
);
// Daniel: amber from the due date (and never counted), red only from 30 days overdue; the words always say which.
const dueTone = (row: CycleRow) =>
    row.overdueDays !== null && row.overdueDays >= 30
        ? 'font-medium text-destructive'
        : 'font-medium text-warning-strong';
const dueLabel = (row: CycleRow) =>
    row.overdueDays === null
        ? 'Never counted'
        : row.overdueDays === 0
          ? 'Due today'
          : `${row.overdueDays} ${row.overdueDays === 1 ? 'day' : 'days'} overdue`;
function showTarget(row: Target) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.stock.branchId;
    form.retry_key = crypto.randomUUID();
    form.balance_id = row.id;
    form.balance_version = row.lock_version;
    form.unit = row.stock_unit;
    // Blind count: no on-hand quantity in count mode.
    subject.value = {
        item: row.item ?? row.sku_code,
        code: row.sku_code,
        batch: row.batch_number,
        place: row.location,
        expiry: row.expiry_date ?? '',
        unit: row.stock_unit,
    };
    label.value =
        row.quantity === undefined
            ? `${row.sku_code} · ${row.batch_number} · ${row.location}`
            : `${row.sku_code} · ${row.batch_number} · ${row.location} · On hand ${trimQuantity(row.quantity)} ${row.stock_unit}`;
    operation.value = props.stock.mode;
    endpoint.value = `/inventory/governed/${props.stock.mode}`;
    open.value = true;
}
function showCase(row: Case, action: string) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.stock.branchId;
    form.retry_key = crypto.randomUUID();
    form.lock_version = row.lock_version;
    form.unit = row.stock_unit;
    subject.value = {
        item: row.item ?? row.sku_code,
        code: row.sku_code,
        batch: row.batch_number,
        place: row.location,
        expiry: row.expiry_date ?? '',
        unit: row.stock_unit,
    };
    label.value = row.blind
        ? `${row.sku_code} · ${row.batch_number} · Count what is there; the expected quantity is not shown`
        : `${row.sku_code} · ${row.batch_number} · Snapshot ${trimQuantity(row.expected_quantity ?? '')} ${row.stock_unit}`;
    operation.value = action;

    if (action === 'reversal') {
        form.lock_version = 0;
        form.balance_id = row.balance_id;
        form.balance_version = row.current_balance_version;
        form.reverses_case_id = row.id;
        endpoint.value = '/inventory/governed/reversal';
    } else {
        endpoint.value = `/inventory/governed/${row.id}/${action}`;
    }

    open.value = true;
}
function submit() {
    form.transform((data) => {
        const common = {
            expected_branch_id: data.expected_branch_id,
            lock_version: data.lock_version,
            retry_key: data.retry_key,
        };

        if (operation.value === 'count') {
            return {
                ...common,
                balance_id: data.balance_id,
                balance_version: data.balance_version,
                unit: data.unit,
            };
        }

        if (operation.value === 'writeoff') {
            return {
                ...common,
                balance_id: data.balance_id,
                balance_version: data.balance_version,
                unit: data.unit,
                quantity: data.quantity,
                reason: data.reason,
                disposal_reference: data.disposal_reference,
            };
        }

        if (operation.value === 'reversal') {
            return {
                ...common,
                balance_id: data.balance_id,
                balance_version: data.balance_version,
                unit: data.unit,
                reverses_case_id: data.reverses_case_id,
            };
        }

        if (operation.value === 'approved') {
            return { ...common, return_to: props.stock.mode };
        }

        return {
            ...common,
            quantity: data.quantity,
            unit: data.unit,
            return_to: props.stock.mode,
        };
    }).post(endpoint.value, {
        preserveScroll: true,
        // Page 11: a count saved in the Stock take pop-up keeps the pop-up open.
        preserveState: true,
        onSuccess: () => {
            open.value = false;
            cardQuantity.value = '';
        },
    });
}
// Run test fix (21 Dec 2026): a count whose stock moved after the snapshot is closed as "stock changed", then started again.
function closeStale() {
    router.post(
        endpoint.value.replace(/\/(counted|recounted)$/, '/stale'),
        {
            expected_branch_id: form.expected_branch_id,
            lock_version: form.lock_version,
            retry_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                open.value = false;
                showDue();
            },
        },
    );
}
const page = usePage();
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        open.value = false;
        history.value = null;
        label.value = '';
        endpoint.value = '';
        q.value = '';
        state.value = '';
        form.reset();
        form.clearErrors();
    },
);
// TIDY-4: the case type in words, not its id or stored code.
const caseKindLabel = (kind: string) =>
    ({ count: 'Stock count', writeoff: 'Write-off', reversal: 'Reversal' })[
        kind
    ] ?? kind;
// CL3: the counts-due column shows on the count page only; the write-off page uses two columns.
// Port to the demo (count sheet): the count cases on this page as one sheet with a progress strip. Everything is
// derived from the cases already loaded; counting, recounting and approval use the same actions as before.
const sheetCases = computed(() =>
    props.stock.cases.rows.filter((row) => row.kind === 'count'),
);
const sheetProgress = computed(() => {
    const rows = sheetCases.value;
    const counted = rows.filter((row) => row.state !== 'awaiting_count').length;

    return {
        total: rows.length,
        counted,
        match: rows.filter((row) => row.state === 'closed_zero').length,
        differ: rows.filter((row) =>
            ['awaiting_approval', 'posted'].includes(row.state),
        ).length,
        recount: rows.filter((row) => row.state === 'awaiting_recount').length,
    };
});
// Only the next action on the sheet is filled; the others are outlined.
const nextCaseId = computed(
    () =>
        sheetCases.value.find((row) => row.canCount || row.canApprove)?.id ??
        null,
);
const tapClass = (row: Case) =>
    row.id === nextCaseId.value
        ? 'border-2 border-foreground'
        : 'border border-input';
const resultChip = (row: Case): { text: string; tone: string } => {
    switch (row.state) {
        case 'closed_zero':
            return {
                text: 'Matches',
                tone: 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/20 dark:text-green-200',
            };
        case 'awaiting_recount':
            return {
                text: 'Recount needed',
                tone: 'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/20 dark:text-blue-200',
            };
        case 'awaiting_approval':
            return {
                text: 'Awaiting approval',
                tone: 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/20 dark:text-amber-200',
            };
        case 'posted':
            return {
                text: 'Posted',
                tone: 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/20 dark:text-green-200',
            };
        case 'returned':
            return { text: 'Returned', tone: 'bg-muted text-muted-foreground' };
        default:
            return {
                text: 'Not counted',
                tone: 'bg-muted text-muted-foreground',
            };
    }
};
// CL3 (demo "Differences after recount"): counted cases on this page whose final count differs from the snapshot.
// Only cases whose counts are in carry quantities, so a blind count never shows here.
const differences = computed(() =>
    props.stock.cases.rows.flatMap((row) => {
        if (
            row.kind !== 'count' ||
            row.blind ||
            row.expected_quantity == null ||
            row.last_quantity == null
        ) {
            return [];
        }

        const diff =
            Math.round(
                (Number(row.last_quantity) - Number(row.expected_quantity)) *
                    1000,
            ) / 1000;

        return diff === 0 ? [] : [{ row, diff }];
    }),
);
const differenceOf = (row: Case) =>
    differences.value.find((entry) => entry.row.id === row.id)?.diff ?? null;

// Page review 54 (layout C): the hero tiles switch between the cases, the counts due and the targets. The view rides
// in the URL so a search or a page change keeps it; the server ignores it.
type View = 'cases' | 'due' | 'targets';
const urlView = new URLSearchParams(page.url.split('?')[1] ?? '').get('view');
// Owner, 22 Dec 2026: Stock take from the Stock list (?sheet=1) opens the count sheet as a centred pop-up.
// Page 11 (owner, 23 Dec 2026, prototype): the count sheet lives only in the pop-up, so an approvals link (?state=) or a
// Stock list link (?q=) opens it too.
const urlQuery = new URLSearchParams(page.url.split('?')[1] ?? '');
const sheetPopup = ref(
    props.stock.mode === 'count' &&
        (urlQuery.get('sheet') === '1' ||
            urlQuery.has('state') ||
            urlQuery.has('q')),
);
const closeSheetPopup = () => (sheetPopup.value = false);
const openSheet = () => {
    view.value = 'cases';
    sheetPopup.value = true;
};
// The prototype's blue card: the next count this person may enter, typed straight in (still blind).
const nextCount = computed(
    () => sheetCases.value.find((row) => row.canCount) ?? null,
);
const cardQuantity = ref('');
function saveCard() {
    const row = nextCount.value;

    if (!row) {
        return;
    }

    showCase(row, row.state === 'awaiting_count' ? 'counted' : 'recounted');
    open.value = false;
    form.quantity = cardQuantity.value;
    submit();
}
const notCounted = computed(
    () =>
        sheetCases.value.filter((row) => row.state === 'awaiting_count').length,
);
const countedPercent = computed(() =>
    sheetProgress.value.total === 0
        ? '0%'
        : `${Math.round((sheetProgress.value.counted / sheetProgress.value.total) * 100)}%`,
);
const whoOpen = ref(false);
// Prototype dates on the stock take cards: "26 Dec", no year.
const shortDate = (value: string) => formatDate(value).replace(/ \d{4}$/, '');
const classOpen = (cls: string) =>
    props.stock.cycle?.dueByClass.some(
        (line) => line.class === cls && line.open,
    ) ?? false;
// Run test (owner, 21 Dec 2026): the write-off page is the prototype's one list; new write-offs start in Stock adjustment.
const view = ref<View>(
    props.stock.mode === 'writeoff'
        ? 'cases'
        : urlView === 'cases' ||
            urlView === 'targets' ||
            (urlView === 'due' && props.stock.cycle)
          ? (urlView as View)
          : props.stock.cases.total > 0
            ? 'cases'
            : props.stock.mode === 'count' &&
                (props.stock.cycle?.total ?? 0) > 0
              ? 'due'
              : 'targets',
);
const tiles = computed(() => {
    const cases = {
        view: 'cases' as View,
        value: props.stock.cases.total,
        label: props.stock.mode === 'count' ? 'Count sheet' : 'Cases',
        status:
            props.stock.mode === 'count'
                ? `${sheetProgress.value.counted} of ${sheetProgress.value.total} counted · ${sheetProgress.value.differ} differ · ${sheetProgress.value.recount} to recount`
                : 'All on this page',
        warn: false,
    };
    const targets = {
        view: 'targets' as View,
        value: props.stock.targets.total,
        label:
            props.stock.mode === 'count'
                ? 'Snapshot targets'
                : 'Write-off targets',
        status:
            props.stock.mode === 'count'
                ? 'Take a snapshot to start a count'
                : 'Propose a write-off',
        warn: false,
    };

    if (props.stock.mode !== 'count' || !props.stock.cycle) {
        return [cases, targets];
    }

    const overdue = props.stock.cycle.rows.filter(
        (row) => row.overdueDays !== null && row.overdueDays >= 30,
    ).length;

    return [
        cases,
        {
            view: 'due' as View,
            value: props.stock.cycle.total,
            label: 'Counts due',
            status:
                props.stock.cycle.total === 0
                    ? 'Nothing is due'
                    : overdue > 0
                      ? `${overdue} 30 days or more overdue`
                      : 'Due or never counted',
            warn: props.stock.cycle.total > 0,
        },
        targets,
    ];
});
const aboutOpen = ref(false);
const scanOpen = ref(false);
const blindNote =
    'Blind count: the expected quantity shows to the approver once the counts are in.';
// The count page's status filter, in words (same server values as before).
const stateFilters: Record<string, string> = {
    awaiting_count: 'Needs first count',
    awaiting_recount: 'Needs recount',
    awaiting_approval: 'Waiting for approval',
    closed_zero: 'Matched, closed',
    posted: 'Posted',
    returned: 'Returned',
};
const peopleText = (row: Case, withProposer: boolean) =>
    (
        [
            withProposer ? ['Proposed by', row.people?.proposer] : null,
            ['Counted by', row.people?.counter],
            ['Recounted by', row.people?.recounter],
            ['Approved by', row.people?.approver],
        ].filter((entry) => entry && entry[1]) as [string, string][]
    )
        .map(([label, name]) => `${label} ${name}`)
        .join(' · ');
// The actions column is only wide when a row on this page can be approved or reversed (full class names, so Tailwind
// finds them).
const wideActions = computed(() =>
    props.stock.cases.rows.some((row) => row.canApprove || row.canReverse),
);
const countColumns = computed(() =>
    wideActions.value
        ? 'lg:grid-cols-[minmax(150px,2fr)_56px_130px_72px_124px_184px]'
        : 'lg:grid-cols-[minmax(180px,2fr)_56px_130px_84px_130px_48px]',
);
const writeoffColumns = computed(() =>
    wideActions.value
        ? 'lg:grid-cols-[100px_minmax(130px,1.4fr)_76px_72px_110px_minmax(130px,1.2fr)_140px_176px]'
        : 'lg:grid-cols-[100px_minmax(130px,1.4fr)_76px_72px_110px_minmax(130px,1.2fr)_140px_48px]',
);
// Owner, 9 Dec 2026: a click anywhere on a case row opens its evidence history (the clock button stays for keyboard
// users), through the shared row-link checks.
function openHistory(event: MouseEvent, row: Case) {
    openRow(event, () => (history.value = row));
}
// The cell shows the latest person; the tooltip lists everyone.
const latestPerson = (row: Case) =>
    row.people?.approver ??
    row.people?.recounter ??
    row.people?.counter ??
    row.people?.proposer ??
    '';
const dueColumns =
    'lg:grid-cols-[minmax(140px,1.2fr)_130px_minmax(150px,1.2fr)_84px_150px_minmax(140px,1fr)_130px]';
const targetColumns =
    'lg:grid-cols-[150px_minmax(120px,1fr)_minmax(170px,1.4fr)_130px_120px_160px]';
</script>

<template>
    <Head :title="title" />
    <main
        :data-mode="stock.mode"
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <BackToUpdateStock />
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="stock.branchName"
        >
            <template v-if="canDownload && stock.mode === 'count'" #actions>
                <CsvDownloadButton kind="count-results" />
            </template>
        </PageHeader>
        <InventoryHubTabs
            hub="control"
            :current="stock.mode === 'count' ? 'counts' : 'writeoffs'"
        />
        <!-- UI parity (owner, 20 Dec 2026): the prototype's "Reported differences" and "Patient returns" cards. -->
        <template v-if="stock.mode === 'writeoff'">
            <section
                class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
                data-testid="reported-differences"
            >
                <div>
                    <h2 class="text-base font-bold">Reported differences</h2>
                    <p class="text-xs text-muted-foreground">
                        Anyone who sees a difference on the shelf reports it
                        here. It changes no stock; a CA Supervisor, Branch
                        Manager, Finance or Director looks at it and counts if
                        needed.
                    </p>
                </div>
                <table
                    v-if="differenceReports && differenceReports.rows.length"
                    class="w-full text-left text-[13px]"
                >
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Batch</th>
                            <th class="px-2 py-2 font-medium">Location</th>
                            <th class="px-2 py-2 font-medium">What they saw</th>
                            <th class="px-2 py-2 font-medium">Reported</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Open</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="report in differenceReports.rows"
                            :key="report.id"
                            class="border-b last:border-b-0"
                        >
                            <td class="px-2 py-2.5 font-semibold">
                                {{ report.skuCode }} · {{ report.item }}
                            </td>
                            <td class="px-2 py-2.5">
                                {{ report.batchNumber }}
                            </td>
                            <td class="px-2 py-2.5">{{ report.location }}</td>
                            <td class="px-2 py-2.5">
                                {{
                                    observedWords[report.observed] ??
                                    report.observed
                                }}
                            </td>
                            <td class="px-2 py-2.5">{{ report.reportedAt }}</td>
                            <td class="px-2 py-2.5 text-right">
                                <Link
                                    :href="`/inventory/counts?q=${encodeURIComponent(report.skuCode)}`"
                                    class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-[13px] font-semibold hover:bg-muted/50"
                                    >Count</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <section
                v-if="patientReturns"
                class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
                data-testid="patient-returns"
            >
                <div>
                    <h2 class="text-base font-bold">Patient returns</h2>
                    <p class="text-xs text-muted-foreground">
                        Medicine a patient brings back. It never goes back to
                        stock: it is recorded and disposed (controlled medicine
                        also goes in the register).
                    </p>
                </div>
                <p
                    v-if="!patientReturns.rows.length"
                    class="text-[13px] text-muted-foreground"
                >
                    No patient returns wait for a check.
                </p>
                <table v-else class="w-full text-left text-[13px]">
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-2 py-2 font-medium">Recorded</th>
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Qty</th>
                            <th class="px-2 py-2 font-medium">Status</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Open</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in patientReturns.rows"
                            :key="item.publicId"
                            class="border-b last:border-b-0"
                        >
                            <td class="px-2 py-2.5">{{ item.recordedAt }}</td>
                            <td class="px-2 py-2.5 font-semibold">
                                {{ item.medicine }}
                            </td>
                            <td class="px-2 py-2.5 tabular-nums">
                                {{ item.quantity }} {{ item.unit }}
                            </td>
                            <td class="px-2 py-2.5">
                                <StatusBadge
                                    status="to_dispose"
                                    tone="warning"
                                    label="To check and dispose"
                                />
                            </td>
                            <td class="px-2 py-2.5 text-right">
                                <Link
                                    href="/dispensary/returns-to-check"
                                    class="inline-flex min-h-9 items-center rounded-full border px-3.5 text-[13px] font-semibold hover:bg-muted/50"
                                    >Check</Link
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </template>
        <!-- UI parity (owner, 20 Dec 2026): the prototype's "Cycle counts (ABC)" and "Counts due" cards come first. -->
        <template v-if="stock.mode === 'count' && stock.cycle?.classes">
            <section
                class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
                data-testid="cycle-classes"
            >
                <div>
                    <h2 class="text-base font-bold">Cycle counts (ABC)</h2>
                    <p
                        v-if="!hasClassItems"
                        class="text-xs text-muted-foreground"
                        data-testid="cycle-classes-empty"
                    >
                        No stock at this branch yet, so there is nothing to
                        count by class.
                    </p>
                    <p v-else class="text-xs text-muted-foreground">
                        Besides the full stock take: A items (most dispensed)
                        are counted every {{ stock.cycle.intervals.A }} days, B
                        every {{ stock.cycle.intervals.B }} days, C every
                        {{ stock.cycle.intervals.C }} days. Blind count, like
                        the full stock take.
                    </p>
                </div>
                <table
                    v-if="hasClassItems"
                    class="w-full border-collapse text-[13px]"
                >
                    <thead>
                        <tr>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Class
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Items
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Count every
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Next
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Status
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="line in stock.cycle.classes"
                            :key="line.class"
                            class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                        >
                            <td class="px-1.5 py-2.5 font-semibold">
                                {{ line.class }}
                            </td>
                            <td class="px-1.5 py-2.5">
                                {{ line.items }}
                                {{ line.items === 1 ? 'item' : 'items' }}
                            </td>
                            <td class="px-1.5 py-2.5">
                                {{ line.everyDays }} days
                            </td>
                            <td class="px-1.5 py-2.5">
                                {{ line.next ?? '—' }}
                            </td>
                            <td class="px-1.5 py-2.5">
                                <span
                                    v-if="classOpen(line.class)"
                                    class="rounded-full bg-[#e8f0fe] px-[9px] py-0.5 text-xs font-semibold text-[#1a4fa0] dark:bg-blue-500/20 dark:text-blue-200"
                                    >Counting</span
                                >
                            </td>
                            <td class="px-1.5 py-2 text-right">
                                <button
                                    v-if="stock.canPropose && line.items > 0"
                                    type="button"
                                    class="inline-flex h-auto min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 disabled:opacity-50 lg:min-h-0"
                                    :disabled="starting !== null"
                                    @click="startClass(line.class)"
                                >
                                    Start
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <section
                class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
                data-testid="counts-due-classes"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 class="text-base font-bold">Counts due</h2>
                        <p class="text-xs text-muted-foreground">
                            Counts the cycle plan says are due at this branch.
                            Start count opens the blind count.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 disabled:opacity-50 lg:min-h-0"
                        @click="whoOpen = true"
                    >
                        Who does what
                    </button>
                </div>
                <p
                    v-if="stock.cycle.dueByClass.length === 0"
                    class="text-[13px] text-muted-foreground"
                >
                    Nothing is due today.
                </p>
                <table v-else class="w-full border-collapse text-[13px]">
                    <thead>
                        <tr>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Class
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Items
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Due
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Status
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="line in stock.cycle.dueByClass"
                            :key="line.class"
                            class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                        >
                            <td class="px-1.5 py-2.5 font-semibold">
                                {{ line.class }}
                            </td>
                            <td class="px-1.5 py-2.5">
                                {{
                                    line.count <= 3
                                        ? line.names.join(', ')
                                        : `${line.count} items`
                                }}
                            </td>
                            <td class="px-1.5 py-2.5">{{ line.due }}</td>
                            <td class="px-1.5 py-2.5">
                                <span
                                    v-if="line.open"
                                    class="rounded-full bg-[#e8f0fe] px-[9px] py-0.5 text-xs font-semibold text-[#1a4fa0] dark:bg-blue-500/20 dark:text-blue-200"
                                    >Counting</span
                                >
                            </td>
                            <td class="px-1.5 py-2 text-right">
                                <button
                                    v-if="stock.canPropose && !line.open"
                                    type="button"
                                    class="inline-flex h-auto min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 disabled:opacity-50 lg:min-h-0"
                                    :disabled="starting !== null"
                                    @click="startClass(line.class)"
                                >
                                    Start count
                                </button>
                                <button
                                    v-else-if="line.open"
                                    type="button"
                                    class="inline-flex h-auto min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 disabled:opacity-50 lg:min-h-0"
                                    @click="openSheet"
                                >
                                    Open
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </template>

        <!-- Run test (owner, 21 Dec 2026): the prototype's Stock take cards per branch and its Past stock takes table, after the cycle count cards. -->
        <template v-if="stock.mode === 'count' && stock.takes">
            <div
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                data-testid="stock-take-schedule"
            >
                <div
                    v-for="card in stock.takes.schedule"
                    :key="card.branchId ?? 'central'"
                    class="flex flex-col gap-1.5 rounded-[18px] bg-card px-4 py-3.5 shadow-card ring-1 ring-foreground/[0.04]"
                >
                    <p class="font-bold">{{ card.branch }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ card.frequency }} ·
                        {{
                            card.last
                                ? `last ${shortDate(card.last)}`
                                : 'not done yet'
                        }}
                    </p>
                    <span
                        class="self-start rounded-full px-[9px] py-0.5 text-xs font-semibold"
                        :class="takeChip(card.state)"
                        >{{
                            card.state === 'overdue'
                                ? `Overdue since ${shortDate(card.next)}`
                                : card.state === 'today'
                                  ? 'Due today'
                                  : `Next ${shortDate(card.next)}`
                        }}</span
                    >
                    <button
                        v-if="
                            stock.canPropose &&
                            (card.active || (card.central && card.canStart))
                        "
                        type="button"
                        class="mt-1 inline-flex min-h-11 items-center justify-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[7px] text-[13px] font-semibold text-[#006ae0] hover:bg-primary/10 disabled:opacity-50 lg:min-h-0"
                        :disabled="starting !== null"
                        @click="startTake(card.central === true)"
                    >
                        Start stock take
                    </button>
                </div>
            </div>
            <section
                class="flex min-w-0 flex-col gap-2 rounded-[18px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                data-testid="past-stock-takes"
            >
                <h2 class="text-base font-bold">Past stock takes</h2>
                <InventoryEmpty
                    v-if="stock.takes.past.length === 0"
                    title="No finished stock take yet."
                />
                <div v-else class="overflow-x-auto">
                    <table class="w-full border-collapse text-[13px]">
                        <thead>
                            <tr>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Stock take
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Branch
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Date
                                </th>
                                <th
                                    class="px-1.5 py-[9px] !text-right text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Items counted
                                </th>
                                <th
                                    class="px-1.5 py-[9px] !text-right text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    With a difference
                                </th>
                                <th
                                    class="px-1.5 py-[9px] !text-right text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Net change
                                </th>
                                <th
                                    class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    Counted by
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="take in stock.takes.past"
                                :key="take.ref"
                                class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                            >
                                <td class="px-1.5 py-2.5 font-semibold">
                                    {{ take.ref }}
                                </td>
                                <td class="px-1.5 py-2.5">{{ take.branch }}</td>
                                <td class="px-1.5 py-2.5">
                                    {{ formatDate(take.date) }}
                                </td>
                                <td class="px-1.5 py-2.5 text-right">
                                    {{ take.items }}
                                </td>
                                <td class="px-1.5 py-2.5 text-right">
                                    {{ take.diffs }}
                                </td>
                                <td
                                    class="px-1.5 py-2.5 text-right font-bold"
                                    :class="netInk(take.net)"
                                >
                                    {{ netLabel(take.net) }}
                                </td>
                                <td
                                    class="px-1.5 py-2.5 text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    {{ take.by || '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>
        <!-- Owner, 22 Dec 2026 ("fix bagi sama mcm prototype"): Stock take (the header button, or ?sheet=1) shows the count
             sheet and counting in a centred pop-up; display: contents keeps the page layout otherwise. -->
        <!-- prettier-ignore -->
        <div :class="sheetPopup ? 'fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/30 p-2 backdrop-blur-[4px] sm:items-center sm:p-4' : stock.mode === 'count' ? 'hidden' : 'contents'" :role="sheetPopup ? 'dialog' : undefined" :aria-modal="sheetPopup ? 'true' : undefined" :aria-label="sheetPopup ? 'Stock take' : undefined" data-testid="stock-take-popup" @keydown.esc="closeSheetPopup" @click.self="closeSheetPopup"><div :class="sheetPopup ? 'flex max-h-[calc(100dvh-16px)] w-[min(820px,calc(100vw-16px))] flex-col overflow-hidden rounded-[22px] bg-card shadow-[0_18px_50px_rgba(0,0,0,0.18),0_1px_2px_rgba(0,0,0,0.06)] sm:max-h-[calc(100dvh-32px)]' : 'contents'"><div v-if="sheetPopup" class="flex flex-wrap items-center justify-between gap-2.5 px-5 pt-4 pb-2.5"><div><h2 class="text-[19px] font-bold">Stock take</h2><p class="text-xs text-[#6e6e73] dark:text-muted-foreground">Weekly or monthly. Stock is updated only when the count is finished.</p></div><div class="flex items-center gap-2"><span class="inline-flex h-9 items-center rounded-full border border-black/15 bg-black/[0.03] px-3.5 text-[13px] font-medium dark:border-white/20 dark:bg-white/5" aria-label="Branch">{{ stock.branchName }}</span><button type="button" aria-label="Close" class="inline-flex size-11 items-center justify-center rounded-full bg-black/5 hover:bg-black/10 lg:size-9 dark:bg-white/10" @click="closeSheetPopup"><X class="size-4" aria-hidden="true" /></button></div></div><div :class="sheetPopup ? 'flex min-h-0 flex-1 flex-col gap-2.5 overflow-y-auto px-5 pb-3' : 'contents'">
        <!-- Page 11 (owner, 23 Dec 2026, prototype): the scan row, the blue card for the next count, the progress bar,
             then the views as small pills; the rules sit behind About this page. -->
        <section
            v-if="stock.mode === 'count'"
            class="grid gap-2.5"
            aria-label="Stock control views"
            data-testid="governed-hero"
        >
            <form
                class="flex min-w-0 flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="search()"
            >
                <label class="min-w-[min(100%,18rem)] flex-1 basis-72 text-[0px]"
                    >Search SKU, batch or location<span
                        class="relative block text-sm"
                        ><ScanBarcode
                            class="pointer-events-none absolute top-1/2 left-3.5 size-[18px] -translate-y-1/2 text-[#6e6e73] dark:text-muted-foreground"
                            aria-hidden="true" /><input
                            v-model="q"
                            maxlength="100"
                            type="search"
                            placeholder="Scan barcode or type SKU / name"
                            class="h-11 w-full rounded-full !border-[1px] border-0 border-[#8a8a93] bg-card pr-4 pl-10 text-[15px] font-normal dark:border-white/25" /></span
                ></label>
                <button
                    type="submit"
                    class="inline-flex h-11 items-center rounded-full border border-black/15 px-4 text-sm font-semibold whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:border-white/20"
                >
                    Find
                </button>
                <button
                    type="button"
                    class="inline-flex h-11 items-center gap-2 rounded-full bg-[#1c1c1e] px-4 text-sm font-semibold whitespace-nowrap text-white hover:bg-[#1c1c1e]/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:bg-white dark:text-[#1c1c1e]"
                    :aria-expanded="scanOpen"
                    aria-controls="governed-scan"
                    @click="scanOpen = !scanOpen"
                >
                    <Camera class="size-4" aria-hidden="true" />Scan with
                    camera
                </button>
            </form>
            <div
                v-show="scanOpen"
                id="governed-scan"
                class="min-w-0 rounded-xl bg-muted/50 p-1"
            >
                <ScanInput
                    context="search"
                    :refocus-key="`governed-${stock.mode}`"
                    @found="scanned"
                />
            </div>
            <!-- The prototype's blue card, for the next count this person may enter. Still a blind count: no system quantity. -->
            <div
                v-if="nextCount"
                class="grid gap-2.5 rounded-[18px] bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-3.5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.28),rgba(0,98,204,0.12))]"
                data-testid="take-current"
            >
                <div class="flex flex-wrap justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-base font-bold">
                            {{ nextCount.item ?? nextCount.sku_code }}
                        </p>
                        <p class="text-xs text-[#3a3a3c] dark:text-muted-foreground">
                            {{ nextCount.sku_code }} ·
                            {{ nextCount.batch_number }} ·
                            {{ nextCount.location }}
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="text-xs text-[#3a3a3c] dark:text-muted-foreground">
                            System says
                        </p>
                        <p
                            class="text-[15px] font-semibold"
                            :title="blindNote"
                        >
                            Hidden (blind count)
                        </p>
                    </div>
                </div>
                <p class="font-semibold">
                    {{
                        nextCount.state === 'awaiting_count'
                            ? 'How many are on the shelf?'
                            : 'Recount: someone else counted first. How many are on the shelf?'
                    }}
                </p>
                <form
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="saveCard"
                >
                    <label class="flex flex-[0_1_150px] flex-col gap-1"
                        ><span class="text-xs text-[#3a3a3c] dark:text-muted-foreground"
                            >Counted ({{ nextCount.stock_unit }})</span
                        ><input
                            v-model="cardQuantity"
                            inputmode="decimal"
                            maxlength="16"
                            placeholder="Count"
                            class="h-11 rounded-full !border-[1px] border-0 border-[#8a8a93] bg-card px-3.5 text-[15px] dark:border-white/25"
                    /></label>
                    <button
                        type="submit"
                        class="inline-flex h-11 items-center rounded-full bg-[#006ae0] px-4 text-sm font-semibold text-white hover:bg-[#006ae0]/90 disabled:opacity-50"
                        :disabled="form.processing || cardQuantity.trim() === ''"
                    >
                        Save count
                    </button>
                </form>
                <template v-if="!open">
                    <InputError
                        v-for="(message, field) in form.errors"
                        :key="field"
                        :message="message"
                    />
                </template>
            </div>
            <div data-testid="take-progress">
                <div class="mb-1.5 flex flex-wrap justify-between gap-2 text-[13px]">
                    <span class="font-semibold"
                        >{{ sheetProgress.counted }} of
                        {{ sheetProgress.total }} counted at
                        {{ stock.branchName }}</span
                    ><span class="text-[#6e6e73] dark:text-muted-foreground">{{
                        sheetProgress.differ
                            ? `${sheetProgress.differ} with a difference`
                            : 'No differences yet'
                    }}</span>
                </div>
                <div class="h-2 rounded-lg bg-black/[0.07] dark:bg-white/10">
                    <div
                        class="h-2 rounded-lg bg-[#006ae0]"
                        :style="{ width: countedPercent }"
                    ></div>
                </div>
            </div>
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <div
                    class="relative inline-flex gap-0.5 rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Views"
                >
                    <SlidingPill />
                    <button
                        v-for="tile in tiles"
                        :key="tile.view"
                        type="button"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-xs font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                        :class="
                            view === tile.view
                                ? 'bg-card font-semibold shadow-card'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="view === tile.view"
                        :title="tile.status"
                        @click="view = tile.view"
                    >
                        {{ tile.label }}
                        <span
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-medium text-primary-foreground tabular-nums"
                            >{{ tile.value }}</span
                        >
                    </button>
                </div>
                <label class="flex items-center gap-2 sm:ml-auto"
                    ><span class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                        >Status</span
                    ><select
                        v-model="state"
                        class="min-h-11 max-w-full rounded-full border border-input bg-card px-3 text-xs lg:min-h-8"
                        @change="search()"
                    >
                        <option value="">All states</option>
                        <option
                            v-for="(text, key) in stateFilters"
                            :key="key"
                            :value="key"
                        >
                            {{ text }}
                        </option>
                    </select></label
                >
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-2 text-xs whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    :aria-expanded="aboutOpen"
                    aria-controls="governed-about"
                    @click="aboutOpen = !aboutOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ aboutOpen ? 'Hide' : 'About this page' }}
                </button>
            </div>
            <div
                v-show="aboutOpen"
                id="governed-about"
                class="grid gap-2 rounded-xl bg-muted/50 px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                <p class="rounded-xl bg-warning-wash p-3 text-warning">
                    Stock controls: {{ stock.legacyLimit }}
                </p>
                <p>
                    One saved snapshot per SKU, batch and location. Non-zero
                    variance always needs a different recounter and an
                    independent approver. No variance threshold or valuation.
                    Disposal references do not prove disposal. Held batches may
                    be counted and written off without releasing their hold.
                </p>
            </div>
        </section>

        <!-- Cases: the count sheet or the write-off cases. -->
        <section
            v-show="view === 'cases'"
            class="overflow-hidden"
            :class="
                stock.mode === 'count'
                    ? 'shrink-0 rounded-[14px] border border-black/[0.07] dark:border-white/10'
                    : 'rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5'
            "
            aria-labelledby="cases-heading"
            data-testid="governed-cases"
        >
            <div
                class="flex flex-wrap items-center gap-x-3 gap-y-2"
                :class="
                    stock.mode === 'count' && stock.cases.lastPage <= 1
                        ? ''
                        : 'px-4 py-3'
                "
            >
                <div v-if="stock.mode === 'writeoff'" class="w-full">
                    <h2 id="cases-heading" class="text-base font-bold">
                        Write-offs
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Stock out for Expired or Lost or damaged lands here
                        first. Another person (Branch Manager, CA Supervisor,
                        Finance or Director) approves it before stock leaves.
                        Start one with Stock adjustment › Stock out.
                    </p>
                </div>
                <h2 v-else id="cases-heading" class="sr-only">Count sheet</h2>
                <p
                    v-if="stock.mode === 'count' && stock.cases.lastPage > 1"
                    class="text-xs text-muted-foreground"
                    data-testid="sheet-progress"
                >
                    {{ sheetProgress.match }} match ·
                    {{ sheetProgress.recount }} to recount · Page
                    {{ stock.cases.page }} of {{ stock.cases.lastPage }} · 25
                    per page
                </p>
            </div>
            <div
                v-if="stock.cases.rows.length"
                class="hidden gap-2.5 px-4 font-medium lg:grid"
                :class="
                    stock.mode === 'count'
                        ? [
                              countColumns,
                              'py-[9px] text-[13px] text-[#6e6e73] dark:text-muted-foreground',
                          ]
                        : [
                              writeoffColumns,
                              'border-t py-[9px] text-[13px] text-[#6e6e73] dark:text-muted-foreground',
                          ]
                "
                aria-hidden="true"
            >
                <template v-if="stock.mode === 'count'">
                    <span>Product / SKU</span><span class="text-right">System</span
                    ><span class="text-right">Counted</span
                    ><span class="text-right">Difference</span><span>Status</span
                    ><span></span>
                </template>
                <template v-else>
                    <span>No.</span><span>SKU</span><span>Branch</span
                    ><span>Qty</span><span>Reason</span><span>Recorded by</span
                    ><span>Status</span><span></span>
                </template>
            </div>
            <ul class="divide-y border-t" aria-label="Cases">
                <template v-if="stock.mode === 'count'">
                    <li
                        v-for="row in stock.cases.rows"
                        :key="row.id"
                        class="cursor-pointer px-4 py-3 hover:bg-muted/40 lg:py-2.5"
                        @click="openHistory($event, row)"
                    >
                        <div
                            class="grid gap-1 lg:items-center lg:gap-2.5"
                            :class="countColumns"
                        >
                            <span class="min-w-0"
                                ><span
                                    class="block font-semibold lg:truncate"
                                    :title="row.item ?? row.sku_code"
                                    >{{ row.item ?? row.sku_code }}</span
                                ><span
                                    class="block text-xs text-[#6e6e73] lg:truncate dark:text-muted-foreground"
                                    :title="`${row.sku_code} · ${row.batch_number} · ${row.location}`"
                                    >{{ row.sku_code }} · {{ row.batch_number }} ·
                                    {{ row.location }}</span
                                ><span
                                    v-if="latestPerson(row)"
                                    class="block text-xs text-[#6e6e73] lg:truncate dark:text-muted-foreground"
                                    :title="peopleText(row, true)"
                                    data-testid="case-people"
                                    >Latest by {{ latestPerson(row) }}</span
                                ></span
                            >
                            <span
                                v-if="row.blind"
                                class="text-muted-foreground lg:text-right"
                                :title="blindNote"
                                data-testid="blind-count"
                                ><span class="lg:hidden">{{ blindNote }}</span
                                ><span class="max-lg:hidden">Blind</span></span
                            >
                            <span
                                v-else
                                class="tabular-nums lg:truncate lg:text-right"
                                ><span class="text-muted-foreground lg:sr-only"
                                    >System </span
                                >{{ trimQuantity(row.expected_quantity ?? '') }}
                                {{ row.stock_unit }}</span
                            >
                            <span
                                class="flex items-center justify-end gap-1.5 font-semibold whitespace-nowrap tabular-nums max-lg:hidden"
                                ><span>
                                    <button
                                        v-if="
                                            row.canCount &&
                                            row.state === 'awaiting_count'
                                        "
                                        type="button"
                                        class="inline-flex min-h-9 items-center justify-center rounded-full px-2.5 text-xs font-medium whitespace-nowrap hover:bg-accent"
                                        :class="tapClass(row)"
                                        @click="showCase(row, 'counted')"
                                    >
                                        Tap to enter
                                    </button>
                                    <template v-else-if="row.blind">{{
                                        row.state === 'awaiting_count'
                                            ? '—'
                                            : 'Counted'
                                    }}</template
                                    ><template v-else>{{
                                        row.last_quantity
                                            ? trimQuantity(row.last_quantity)
                                            : '—'
                                    }}</template>
                                </span>
                                <span
                                    class="text-muted-foreground"
                                    aria-hidden="true"
                                    >/</span
                                ><span class="text-muted-foreground">
                                    <button
                                        v-if="
                                            row.canCount &&
                                            row.state === 'awaiting_recount'
                                        "
                                        type="button"
                                        class="inline-flex min-h-9 items-center justify-center rounded-full px-2.5 text-xs font-medium whitespace-nowrap text-foreground hover:bg-accent"
                                        :class="tapClass(row)"
                                        @click="showCase(row, 'recounted')"
                                    >
                                        Tap to enter
                                    </button>
                                    <template v-else>{{
                                        [
                                            'awaiting_approval',
                                            'closed_zero',
                                            'posted',
                                        ].includes(row.state)
                                            ? 'Counted'
                                            : '—'
                                    }}</template>
                                </span></span
                            >
                            <span
                                class="font-bold tabular-nums lg:text-right"
                                :class="
                                    (differenceOf(row) ?? 0) < 0
                                        ? 'text-[#c7141f] dark:text-red-300'
                                        : 'text-[#1d7a3a] dark:text-green-300'
                                "
                                >{{
                                    differenceOf(row) !== null
                                        ? netLabel(String(differenceOf(row)))
                                        : row.state === 'closed_zero'
                                          ? 'OK'
                                          : ''
                                }}</span
                            >
                            <span>
                                <span
                                    class="inline-flex w-fit items-center rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                    :class="resultChip(row).tone"
                                    :title="states[row.state]"
                                    >{{ resultChip(row).text }}</span
                                >
                                <span
                                    class="ml-1 text-[12.5px] text-muted-foreground lg:hidden"
                                    >{{ states[row.state] }}</span
                                >
                            </span>
                            <span
                                class="mt-1 flex flex-wrap items-center gap-2 lg:mt-0 lg:flex-nowrap lg:justify-end"
                            >
                                <button
                                    v-if="row.canCount"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full px-3 text-sm font-medium whitespace-nowrap lg:hidden"
                                    :class="
                                        row.id === nextCaseId
                                            ? 'bg-primary text-primary-foreground hover:bg-primary/85'
                                            : 'border border-input hover:bg-accent'
                                    "
                                    @click="
                                        showCase(
                                            row,
                                            row.state === 'awaiting_count'
                                                ? 'counted'
                                                : 'recounted',
                                        )
                                    "
                                >
                                    {{
                                        row.state === 'awaiting_count'
                                            ? 'Enter count'
                                            : 'Independent recount'
                                    }}</button
                                ><button
                                    v-if="row.canApprove"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full px-3 text-sm font-medium whitespace-nowrap lg:min-h-9"
                                    :class="
                                        row.id === nextCaseId
                                            ? 'bg-primary text-primary-foreground hover:bg-primary/85'
                                            : 'border border-input hover:bg-accent'
                                    "
                                    @click="showCase(row, 'approved')"
                                >
                                    Approve</button
                                ><button
                                    v-if="row.canReturn"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                    data-testid="case-return"
                                    @click="returning = row"
                                >
                                    Reject</button
                                ><button
                                    v-if="row.canReverse"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                    @click="showCase(row, 'reversal')"
                                >
                                    Propose reversal</button
                                ><button
                                    type="button"
                                    class="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-8"
                                    aria-label="Evidence history"
                                    title="Evidence history"
                                    @click="history = row"
                                >
                                    <History
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                </button>
                            </span>
                        </div>
                        <div
                            v-if="
                                differenceOf(row) !== null ||
                                row.reports?.length ||
                                row.disposal_reference ||
                                row.returned ||
                                row.decideHint
                            "
                            class="mt-1.5 space-y-1 text-[12.5px]"
                        >
                            <p
                                v-if="differenceOf(row) !== null"
                                class="w-fit rounded-lg px-2 py-0.5 font-semibold tabular-nums"
                                :class="
                                    (differenceOf(row) ?? 0) < 0
                                        ? 'bg-destructive/10 text-destructive'
                                        : 'bg-muted'
                                "
                                data-testid="count-difference"
                            >
                                {{
                                    trimQuantity(
                                        String(
                                            Math.abs(differenceOf(row) ?? 0),
                                        ),
                                    )
                                }}
                                {{ row.stock_unit }}
                                {{
                                    (differenceOf(row) ?? 0) < 0
                                        ? 'short'
                                        : 'over'
                                }}
                                after recount
                            </p>
                            <ul
                                v-if="row.reports?.length"
                                class="space-y-1"
                                data-testid="difference-reports"
                            >
                                <li
                                    v-for="(report, index) in row.reports"
                                    :key="index"
                                    class="break-words"
                                >
                                    Reported by {{ report.reporter }}:
                                    {{
                                        observedLabels[report.observed] ??
                                        report.observed
                                    }}<span
                                        v-if="report.roughQuantity"
                                        class="text-muted-foreground"
                                    >
                                        · rough count
                                        {{ trimQuantity(report.roughQuantity) }}
                                        {{ row.stock_unit }}</span
                                    ><span
                                        v-if="report.note"
                                        class="block text-muted-foreground"
                                        >Note: {{ report.note }}</span
                                    >
                                </li>
                            </ul>
                            <CaseReturnLine
                                :returned="row.returned"
                                :decide-hint="row.decideHint"
                            />
                            <p
                                v-if="row.disposal_reference"
                                class="break-words text-muted-foreground"
                            >
                                Disposal reference:
                                {{ row.disposal_reference }} (referenced, not
                                proven)
                            </p>
                        </div>
                    </li>
                </template>
                <template v-else>
                    <li
                        v-for="row in stock.cases.rows"
                        :key="row.id"
                        class="cursor-pointer px-4 py-3 text-[13px] hover:bg-muted/40 lg:py-2.5"
                        @click="openHistory($event, row)"
                    >
                        <div
                            class="grid gap-1 lg:items-center lg:gap-2.5"
                            :class="writeoffColumns"
                        >
                            <span
                                class="font-semibold whitespace-nowrap tabular-nums"
                                ><span
                                    v-if="row.kind !== 'writeoff'"
                                    class="font-normal text-muted-foreground"
                                    >{{ caseKindLabel(row.kind) }}</span
                                >{{ row.number }}</span
                            >
                            <span class="min-w-0"
                                ><span
                                    class="block font-semibold lg:truncate"
                                    :title="row.batch_number"
                                    >{{ row.sku_code }}</span
                                ><span
                                    class="block text-xs text-[#6e6e73] lg:truncate dark:text-muted-foreground"
                                    >{{ row.item }}</span
                                ></span
                            >
                            <span class="lg:truncate">{{ row.place }}</span>
                            <span class="tabular-nums lg:truncate"
                                ><span class="text-muted-foreground lg:sr-only"
                                    >Qty </span
                                >{{
                                    row.quantity
                                        ? `${trimQuantity(row.quantity)} ${row.stock_unit}`
                                        : '—'
                                }}</span
                            >
                            <span>{{
                                row.reason === 'damaged'
                                    ? 'Lost or damaged'
                                    : formatInventoryReason(row.reason)
                            }}</span>
                            <span
                                class="min-w-0 text-xs text-[#6e6e73] lg:truncate dark:text-muted-foreground"
                                :title="peopleText(row, true)"
                                data-testid="case-people"
                                >{{ row.people?.proposer ?? 'Staff member'
                                }}<template v-if="row.recordedAt">
                                    · {{ shortDate(row.recordedAt) }}</template
                                ></span
                            >
                            <span :title="states[row.state]">
                                <span
                                    class="inline-flex rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                    :class="chipTone[caseChip(row).tone]"
                                    >{{ caseChip(row).label }}</span
                                >
                            </span>
                            <span
                                class="mt-1 flex flex-wrap items-center gap-2 lg:mt-0 lg:flex-nowrap lg:justify-end"
                            >
                                <button
                                    v-if="row.canCount"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                                    @click="
                                        showCase(
                                            row,
                                            row.state === 'awaiting_count'
                                                ? 'counted'
                                                : 'recounted',
                                        )
                                    "
                                >
                                    {{
                                        row.state === 'awaiting_count'
                                            ? 'Enter count'
                                            : 'Independent recount'
                                    }}</button
                                ><button
                                    v-if="row.canApprove"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                                    @click="showCase(row, 'approved')"
                                >
                                    Approve</button
                                ><button
                                    v-if="row.canReturn"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                    data-testid="case-return"
                                    @click="returning = row"
                                >
                                    Reject</button
                                ><button
                                    v-if="row.canReverse"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-[#006ae0] hover:bg-primary/10 lg:min-h-0"
                                    @click="showCase(row, 'reversal')"
                                >
                                    Propose reversal</button
                                ><button
                                    type="button"
                                    class="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-8"
                                    aria-label="Evidence history"
                                    title="Evidence history"
                                    @click="history = row"
                                >
                                    <History
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                </button>
                            </span>
                        </div>
                        <div class="mt-1.5 space-y-1 text-[12.5px]">
                            <p v-if="row.blind" data-testid="blind-count">
                                Blind count: the expected quantity shows to the
                                approver once the counts are in.
                            </p>
                            <ul
                                v-if="row.reports?.length"
                                class="space-y-1"
                                data-testid="difference-reports"
                            >
                                <li
                                    v-for="(report, index) in row.reports"
                                    :key="index"
                                    class="break-words"
                                >
                                    Reported by {{ report.reporter }}:
                                    {{
                                        observedLabels[report.observed] ??
                                        report.observed
                                    }}<span
                                        v-if="report.roughQuantity"
                                        class="text-muted-foreground"
                                    >
                                        · rough count
                                        {{ trimQuantity(report.roughQuantity) }}
                                        {{ row.stock_unit }}</span
                                    ><span
                                        v-if="report.note"
                                        class="block text-muted-foreground"
                                        >Note: {{ report.note }}</span
                                    >
                                </li>
                            </ul>
                            <CaseReturnLine
                                :returned="row.returned"
                                :decide-hint="row.decideHint"
                            />
                        </div>
                    </li>
                </template>
            </ul>
            <p
                v-if="!stock.cases.rows.length"
                class="border-t px-4 py-6 text-center text-muted-foreground"
            >
                No matching cases.
            </p>
            <div
                v-if="stock.cases.lastPage > 1"
                class="flex justify-between gap-2 border-t px-4 py-3"
            >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    :disabled="stock.cases.page <= 1"
                    @click="search(stock.cases.page - 1, stock.targets.page)"
                >
                    Previous cases</button
                ><button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    :disabled="stock.cases.page >= stock.cases.lastPage"
                    @click="search(stock.cases.page + 1, stock.targets.page)"
                >
                    Next cases
                </button>
            </div>
        </section>

        <!-- STK-23: counts due by class (count page only). -->
        <section
            v-if="stock.mode === 'count' && stock.cycle"
            v-show="view === 'due'"
            class="shrink-0 overflow-hidden rounded-[14px] border border-black/[0.07] dark:border-white/10"
            aria-labelledby="counts-due-heading"
            data-testid="counts-due"
        >
            <div class="space-y-1 px-4 py-3">
                <h2 id="counts-due-heading" class="text-[15px] font-semibold">
                    Items due, one by one ({{ stock.cycle.total }})
                </h2>
                <p class="text-[12.5px] text-muted-foreground">
                    Class A is counted every
                    {{ stock.cycle.intervals.A }} days, B every
                    {{ stock.cycle.intervals.B }} and C every
                    {{ stock.cycle.intervals.C }}. A class comes from how often
                    the item was dispensed here in the last
                    {{ stock.cycle.lookBackDays }} days; controlled medicines
                    are always A.
                </p>
                <p
                    v-if="stock.cycle.rows.length"
                    class="text-[12.5px] text-muted-foreground"
                    data-testid="counts-due-legend"
                >
                    Amber: due or up to 29 days overdue. Red: 30 days or more.
                </p>
                <InputError :message="cycleError" />
            </div>
            <p
                v-if="!stock.cycle.rows.length"
                class="border-t px-4 py-6 text-center text-muted-foreground"
            >
                Nothing is due for counting.
            </p>
            <template v-else>
                <div
                    class="hidden gap-3 border-t px-4 py-2 text-xs font-medium text-muted-foreground lg:grid"
                    :class="dueColumns"
                    aria-hidden="true"
                >
                    <span>Item</span><span>SKU</span><span>Location</span
                    ><span>Class</span><span>Due</span><span>Last counted</span
                    ><span></span>
                </div>
                <ul class="divide-y border-t" aria-label="Counts due">
                    <li
                        v-for="(row, index) in visibleCycleRows"
                        :key="`${row.skuPublicId}:${row.locationPublicId}`"
                        class="grid gap-1 px-4 py-3 lg:items-center lg:gap-3 lg:py-2"
                        :class="dueColumns"
                    >
                        <span
                            class="font-medium lg:truncate"
                            :title="row.item"
                            >{{ row.item }}</span
                        >
                        <span
                            class="text-muted-foreground lg:truncate"
                            :title="row.skuCode"
                            >{{ row.skuCode }}</span
                        >
                        <span
                            class="text-muted-foreground lg:truncate"
                            :title="row.location"
                            >{{ row.location }}</span
                        >
                        <span>
                            <StatusBadge
                                :status="`class-${row.class}`"
                                :label="`Class ${row.class}`"
                                :tone="row.class === 'A' ? 'accent' : 'neutral'"
                            />
                        </span>
                        <span
                            class="whitespace-nowrap"
                            :class="dueTone(row)"
                            data-testid="due-label"
                            >{{ dueLabel(row) }}</span
                        >
                        <span class="text-muted-foreground lg:truncate">{{
                            row.lastCounted
                                ? `Last counted ${row.lastCounted}`
                                : 'No completed count'
                        }}</span>
                        <span class="mt-1 lg:mt-0">
                            <span
                                v-if="row.open"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                Count open on the sheet
                            </span>
                            <button
                                v-else-if="stock.canPropose"
                                type="button"
                                class="min-h-11 w-full rounded-full px-3 text-[12.5px] font-medium disabled:opacity-40 sm:w-auto lg:min-h-[30px] xl:w-full"
                                :class="
                                    index === 0
                                        ? 'bg-primary text-primary-foreground'
                                        : 'border border-input hover:bg-accent'
                                "
                                :disabled="starting !== null"
                                :aria-busy="
                                    starting ===
                                    `${row.skuPublicId}:${row.locationPublicId}`
                                "
                                :aria-label="`Start count for ${row.skuCode} at ${row.location}`"
                                @click="startCount(row)"
                            >
                                Start count
                            </button>
                        </span>
                    </li>
                </ul>
                <p
                    v-if="!showAllDue && stock.cycle.total > dueCap"
                    class="border-t px-4 py-2 text-sm"
                    data-testid="due-cap"
                >
                    Showing {{ visibleCycleRows.length }} of
                    {{ stock.cycle.total }} ·
                    <button
                        type="button"
                        class="ml-1 inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        @click="showAllDue = true"
                    >
                        See all
                    </button>
                </p>
                <div
                    v-if="showAllDue && stock.cycle.lastPage > 1"
                    class="flex justify-between gap-2 border-t px-4 py-3"
                >
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                        :disabled="stock.cycle.page <= 1"
                        @click="
                            search(
                                stock.cases.page,
                                stock.targets.page,
                                stock.cycle.page - 1,
                            )
                        "
                    >
                        Previous counts due</button
                    ><button
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                        :disabled="stock.cycle.page >= stock.cycle.lastPage"
                        @click="
                            search(
                                stock.cases.page,
                                stock.targets.page,
                                stock.cycle.page + 1,
                            )
                        "
                    >
                        Next counts due
                    </button>
                </div>
            </template>
        </section>

        <!-- Targets: freeze a snapshot (count) or propose a write-off. -->
        <section
            v-if="stock.mode === 'count'"
            v-show="view === 'targets'"
            class="shrink-0 overflow-hidden rounded-[14px] border border-black/[0.07] dark:border-white/10"
            aria-labelledby="targets-heading"
            data-testid="governed-targets"
        >
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3">
                <h2 id="targets-heading" class="text-[15px] font-semibold">
                    {{
                        stock.mode === 'count'
                            ? 'Snapshot targets'
                            : 'Write-off targets'
                    }}
                </h2>
                <p class="text-[12.5px] text-muted-foreground">
                    {{ stock.targets.total }}
                    {{ stock.targets.total === 1 ? 'target' : 'targets' }} ·
                    Page {{ stock.targets.page }} of
                    {{ stock.targets.lastPage }} · 25 per page. Search finds
                    targets beyond this page.
                </p>
            </div>
            <div
                v-if="stock.targets.rows.length"
                class="hidden gap-3 border-t px-4 py-2 text-xs font-medium text-muted-foreground lg:grid"
                :class="targetColumns"
                aria-hidden="true"
            >
                <span>SKU</span><span>Batch</span><span>Location</span
                ><span>On hand</span><span>Expiry</span><span></span>
            </div>
            <ul class="divide-y border-t" aria-label="Targets">
                <li
                    v-for="row in stock.targets.rows"
                    :key="row.id"
                    class="grid gap-1 px-4 py-3 lg:items-center lg:gap-3 lg:py-2"
                    :class="targetColumns"
                >
                    <span
                        class="font-medium lg:truncate"
                        :title="row.sku_code"
                        >{{ row.sku_code }}</span
                    >
                    <span
                        class="text-muted-foreground lg:truncate"
                        :title="row.batch_number"
                        >{{ row.batch_number }}</span
                    >
                    <span
                        class="text-muted-foreground lg:truncate"
                        :title="row.location"
                        >{{ row.location }}</span
                    >
                    <span class="tabular-nums lg:truncate"
                        ><template v-if="row.quantity !== undefined"
                            ><span class="text-muted-foreground lg:sr-only"
                                >On hand </span
                            >{{ trimQuantity(row.quantity) }}
                            {{ row.stock_unit }}</template
                        ><span
                            v-else
                            class="text-muted-foreground max-lg:hidden"
                            >Blind</span
                        ></span
                    >
                    <span class="whitespace-nowrap"
                        ><span class="text-muted-foreground lg:sr-only"
                            >Expiry </span
                        >{{ formatDate(row.expiry_date) }}</span
                    >
                    <span class="mt-1 lg:mt-0 lg:text-right">
                        <button
                            v-if="stock.canPropose"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                            type="button"
                            @click="showTarget(row)"
                        >
                            {{
                                stock.mode === 'count'
                                    ? 'Take snapshot'
                                    : 'Propose write-off'
                            }}
                        </button>
                    </span>
                </li>
            </ul>
            <p
                v-if="!stock.targets.rows.length"
                class="border-t px-4 py-6 text-center text-muted-foreground"
            >
                No matching targets.
            </p>
            <div
                v-if="stock.targets.lastPage > 1"
                class="flex justify-between gap-2 border-t px-4 py-3"
            >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    :disabled="stock.targets.page <= 1"
                    @click="search(stock.cases.page, stock.targets.page - 1)"
                >
                    Previous targets</button
                ><button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    :disabled="stock.targets.page >= stock.targets.lastPage"
                    @click="search(stock.cases.page, stock.targets.page + 1)"
                >
                    Next targets
                </button>
            </div>
        </section>
        <!-- prettier-ignore -->
        </div><div v-if="sheetPopup" class="flex gap-2.5 border-t border-black/[0.08] px-5 py-3 dark:border-white/10"><button type="button" class="min-h-11 flex-1 rounded-full bg-black/5 px-3 text-sm font-semibold hover:bg-black/10 lg:min-h-10 dark:bg-white/10" @click="closeSheetPopup">Save and continue later</button><button type="button" class="min-h-11 flex-[2] rounded-full px-3 text-sm font-semibold text-white lg:min-h-10" :class="sheetProgress.counted ? 'bg-[#006ae0] hover:bg-[#006ae0]/90' : 'bg-[#8ab6ec] dark:bg-blue-500/40'" data-testid="take-finish" @click="closeSheetPopup">{{ notCounted === 0 ? 'Finish' : `Finish (${notCounted} not counted stay open)` }}</button></div></div></div>

        <Dialog v-model:open="open"
            ><DialogContent
                :show-close-button="false"
                class="max-h-[90dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>{{
                        operation === 'approved'
                            ? 'Independent approval and posting'
                            : operation === 'count'
                              ? 'Freeze stock snapshot'
                              : operation === 'writeoff'
                                ? 'Propose write-off'
                                : operation === 'reversal'
                                  ? 'Propose reversal'
                                  : operation === 'recounted'
                                    ? 'Record recount'
                                    : 'Record count'
                    }}</DialogTitle
                    ><DialogDescription>{{
                        isCountEntry
                            ? 'Count what is on the shelf. The system quantity is hidden.'
                            : 'What you save cannot be changed later. If the stock moved since the snapshot, the save is refused and nothing is posted.'
                    }}</DialogDescription></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="submit">
                    <div
                        v-if="isCountEntry && subject"
                        class="rounded-[12px] bg-[#f5f5f7] px-3.5 py-3 dark:bg-white/5"
                        data-testid="count-subject"
                    >
                        <p class="text-[15px] font-semibold break-words">
                            {{ subject.item }}
                        </p>
                        <p class="mt-0.5 text-[12.5px] text-muted-foreground">
                            {{ subject.code }} · {{ subject.place }}
                        </p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span
                                class="rounded-full bg-[#e8f0fe] px-2.5 py-0.5 text-xs font-semibold text-[#1a4fa0] dark:bg-[#1a4fa0]/30 dark:text-[#9cc0ff]"
                                >Batch {{ subject.batch }}</span
                            ><span
                                v-if="subject.expiry"
                                class="rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold"
                                >Exp {{ formatDate(subject.expiry) }}</span
                            >
                        </div>
                    </div>
                    <p v-else class="break-words">{{ label }}</p>
                    <label
                        v-if="
                            ['writeoff', 'counted', 'recounted'].includes(
                                operation,
                            )
                        "
                        class="block"
                        ><span class="text-xs font-semibold">{{
                            operation === 'writeoff'
                                ? 'Write-off quantity'
                                : 'How many did you count?'
                        }}</span
                        ><span class="relative mt-1.5 block"
                            ><input
                                v-model="form.quantity"
                                inputmode="decimal"
                                maxlength="16"
                                :class="
                                    isCountEntry
                                        ? 'min-h-16 w-full rounded-[12px] border border-input bg-field-fill px-24 text-center text-[28px] font-bold tabular-nums'
                                        : 'min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3'
                                "
                            /><span
                                v-if="isCountEntry && subject"
                                class="pointer-events-none absolute inset-y-0 right-4 flex items-center text-sm text-muted-foreground"
                                >{{ subject.unit }}</span
                            ></span
                        ></label
                    >
                    <p
                        v-if="isCountEntry"
                        class="text-xs text-muted-foreground"
                    >
                        Once saved it cannot be changed. If stock moved since
                        the count started, the save is refused.
                    </p>
                    <template v-if="operation === 'writeoff'"
                        ><label class="block"
                            ><span>Reason</span
                            ><select
                                v-model="form.reason"
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                            >
                                <option
                                    v-for="reason in [
                                        'expired',
                                        'damaged',
                                        'contaminated',
                                        'other_approved',
                                    ]"
                                    :key="reason"
                                    :value="reason"
                                >
                                    {{ reason.replaceAll('_', ' ') }}
                                </option>
                            </select></label
                        ><label class="block"
                            ><span>Disposal document or log reference</span
                            ><input
                                v-model="form.disposal_reference"
                                maxlength="200"
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                        /></label>
                        <p class="text-sm">
                            This records the reference only. KPJaya does not
                            prove physical disposal.
                        </p></template
                    >
                    <InputError
                        v-for="(message, field) in form.errors"
                        :key="field"
                        :message="message"
                    />
                    <Button
                        v-if="
                            (form.errors as Record<string, string>).snapshot &&
                            (operation === 'counted' ||
                                operation === 'recounted')
                        "
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        data-testid="close-stale-count"
                        :disabled="form.processing"
                        @click="closeStale"
                        >Close this count and take a new snapshot</Button
                    >
                    <div class="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                            @click="open = false"
                        >
                            Cancel</button
                        ><button
                            type="submit"
                            class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 text-sm font-medium whitespace-nowrap text-primary-foreground disabled:opacity-40 lg:min-h-9"
                            :disabled="form.processing"
                        >
                            {{
                                operation === 'approved'
                                    ? 'Approve and post movement'
                                    : isCountEntry
                                      ? 'Save count'
                                      : 'Save evidence'
                            }}
                        </button>
                    </div>
                </form></DialogContent
            ></Dialog
        >
        <!-- Page 11 (prototype pop-up): Who does what, the rules GovernedStockService and its permissions enforce. -->
        <Dialog v-model:open="whoOpen"
            ><DialogContent
                :show-close-button="false"
                class="sm:max-w-[480px]"
                data-testid="who-does-what"
                ><DialogHeader
                    ><DialogTitle>Who does what</DialogTitle
                    ><DialogDescription
                        >Stock take and cycle counts at this
                        branch.</DialogDescription
                    ></DialogHeader
                >
                <ul class="space-y-2 text-[13px]">
                    <li>
                        Count and recount: a CA Supervisor or Store Admin. The
                        recount is by someone other than the first counter.
                    </li>
                    <li>
                        Approve a difference: a CA Supervisor, Finance Officer
                        or Director who did not count, recount or report it.
                        Approval moves the stock at once.
                    </li>
                    <li>
                        Everyone else with Inventory can follow the counts here.
                    </li>
                </ul>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-black/5 px-4 text-sm font-semibold hover:bg-black/10 lg:min-h-9 dark:bg-white/10"
                    @click="whoOpen = false"
                >
                    Close
                </button></DialogContent
            ></Dialog
        >
        <ReturnCaseDialog
            :row="returning"
            :branch-id="stock.branchId"
            :mode="stock.mode"
            @close="returning = null"
        />
        <Dialog
            :open="history !== null"
            @update:open="
                (value) => {
                    if (!value) history = null;
                }
            "
            ><DialogContent
                :show-close-button="false"
                class="max-h-[90dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>{{
                        stock.mode === 'count'
                            ? 'Count history'
                            : 'Write-off history'
                    }}</DialogTitle
                    ><DialogDescription
                        >{{ history?.item ?? history?.sku_code }} · Batch
                        {{ history?.batch_number }}</DialogDescription
                    ></DialogHeader
                >
                <ol
                    class="relative ml-1.5 space-y-3 border-l-2 border-[#e5e5ea] pl-4 dark:border-white/10"
                    aria-label="History"
                >
                    <li
                        v-for="(entry, index) in [
                            ...(history?.history ?? []),
                        ].reverse()"
                        :key="entry.id"
                        class="relative"
                    >
                        <span
                            class="absolute top-1 -left-[23px] size-2.5 rounded-full"
                            :class="
                                index === 0
                                    ? 'bg-[#006ae0]'
                                    : 'bg-[#c7c7cc] dark:bg-white/30'
                            "
                            aria-hidden="true"
                        ></span>
                        <p class="text-[13.5px] font-semibold">
                            {{ historyTitle(entry) }}
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ entry.by ?? 'Staff member' }} ·
                            {{ formatDateTime(entry.created_at) }}
                        </p>
                        <p
                            v-if="index === 0"
                            class="mt-0.5 text-[12.5px] text-muted-foreground"
                        >
                            {{ states[entry.state] }}
                        </p>
                    </li>
                </ol>
                <p class="text-xs text-muted-foreground">
                    Every count and recount is kept. Nothing can be edited or
                    deleted.
                </p>
                <div class="flex justify-end">
                    <button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                        @click="history = null"
                    >
                        Close
                    </button>
                </div></DialogContent
            ></Dialog
        >
    </main>
</template>
