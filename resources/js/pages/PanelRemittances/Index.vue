<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import PanelStatementHelper from '@/components/panel/PanelStatementHelper.vue';
import type { Statement } from '@/components/panel/PanelStatementHelper.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalTabs } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { myr } from '@/types/billing';

type OpenClaim = {
    publicId: string;
    claimNo: string;
    invoiceNumber: string;
    patientName: string;
    visitDate: string;
    acceptedSen: number;
    receivedSen: number;
    outstandingSen: number;
};
type Remittance = {
    publicId: string;
    number: string;
    advice: { name: string; type: 'pdf' | 'image' } | null;
    mine: boolean;
    reversedReason: string | null;
    panelName: string;
    amountSen: number;
    receivedDate: string;
    reference: string | null;
    recordedBy: string;
    reversed?: boolean;
    splits: {
        claimNo: string;
        invoiceNumber: string;
        patientName: string;
        amountSen: number;
    }[];
};

type Props = {
    branch: { id: number; name: string; today: string };
    panels: { code: string; name: string }[];
    filters: { panel: string };
    maxSplits: number;
    canReverse?: boolean;
    reasons: { code: string; label: string }[];
    owed: { code: string; name: string; claims: number; owedSen: number }[];
    list: {
        panel: string;
        dates: string;
        from: string;
        to: string;
        q: string;
        counts: { code: string; name: string; count: number }[];
        all: number;
        payments: number;
        totalSen: number;
        reversed: number;
    };
    statement?: Statement | null;
    statementLimits?: { maxRows: number; retentionDays: number };
    openClaims: OpenClaim[];
    openClaimsTruncated?: boolean;
    remittances: {
        data: Remittance[];
        total: number;
        currentPage: number;
        lastPage: number;
    };
};
const props = defineProps<Props>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const errorMessages = computed(() => {
    const keys = [
        'remittance',
        'panel',
        'amount_sen',
        'received_date',
        'reference',
        'splits',
        'expected_branch_id',
        'idempotency_key',
        'advice',
    ];
    const itemKey = Object.keys(errors.value).find((key) =>
        key.startsWith('splits.'),
    );

    return [...keys, ...(itemKey ? [itemKey] : [])]
        .map((key) => errors.value[key])
        .filter((message): message is string => Boolean(message));
});

// RM text to whole sen without floating point; null when the text is not a valid amount.
const toSen = (text: string): number | null => {
    const value = text.trim();

    if (value === '') {
        return 0;
    }

    const match = /^(\d{1,9})(?:\.(\d{1,2}))?$/.exec(value);

    if (!match) {
        return null;
    }

    return Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
};
const fromSen = (sen: number) =>
    `${Math.floor(sen / 100)}.${String(sen % 100).padStart(2, '0')}`;

const form = reactive({
    amount: '',
    receivedDate: props.branch.today,
    reference: '',
    busy: false,
});
const parts = ref<Record<string, string>>({});
// One key per payment; a retry after a refusal reuses it, so a payment is never recorded twice.
const idempotencyKey = ref(crypto.randomUUID());

// A new Panel starts a new split. When the list reloads (a refusal, paging the history), typed amounts are
// kept for claims that are still listed.
watch(
    () => props.filters.panel,
    () => {
        parts.value = {};
    },
);
watch(
    () => props.openClaims,
    (claims) => {
        const listed = new Set(claims.map((claim) => claim.publicId));
        parts.value = Object.fromEntries(
            Object.entries(parts.value).filter(([id]) => listed.has(id)),
        );
    },
);

const amountSen = computed(() => toSen(form.amount));
const partSen = (claim: OpenClaim) => toSen(parts.value[claim.publicId] ?? '');
const invalidParts = computed(() =>
    props.openClaims.filter((claim) => {
        const sen = partSen(claim);

        return sen === null || sen > claim.outstandingSen;
    }),
);
const splitRows = computed(() =>
    props.openClaims
        .map((claim) => ({ claim, sen: partSen(claim) ?? 0 }))
        .filter((row) => row.sen > 0),
);
const splitTotalSen = computed(() =>
    splitRows.value.reduce((sum, row) => sum + row.sen, 0),
);
// A claim that gets less than its unpaid balance is only partly paid by this payment.
const isPart = (claim: OpenClaim) => {
    const sen = partSen(claim) ?? 0;

    return sen > 0 && sen < claim.outstandingSen;
};
const leftSen = computed(() => (amountSen.value ?? 0) - splitTotalSen.value);
// The same running message as the Check card, shown beside the split table while the person types.
const splitMessage = computed(() =>
    amountSen.value === null
        ? 'Enter RM with up to two decimals'
        : !amountSen.value
          ? 'Enter the amount received'
          : leftSen.value === 0
            ? 'Fully split'
            : leftSen.value > 0
              ? `${myr(leftSen.value)} still to split`
              : `${myr(-leftSen.value)} over the payment`,
);
const canRecord = computed(
    () =>
        !form.busy &&
        props.filters.panel !== '' &&
        amountSen.value !== null &&
        amountSen.value > 0 &&
        invalidParts.value.length === 0 &&
        splitRows.value.length > 0 &&
        splitRows.value.length <= props.maxSplits &&
        leftSen.value === 0,
);

// Page 8: the list filters travel with every reload, so the recorded payments list stays as it was.
const listQuery = (over: Record<string, string | null> = {}) =>
    Object.fromEntries(
        Object.entries({
            list: props.list.panel,
            dates: props.list.dates === 'all' ? '' : props.list.dates,
            from: props.list.from,
            to: props.list.to,
            q: props.list.q,
            ...over,
        }).filter(([, value]) => value !== null && value !== ''),
    ) as Record<string, string>;
const visitList = (over: Record<string, string | null>) =>
    router.get('/panel-remittances', listQuery(over), {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
const choosePanel = (code: string) => {
    router.get(
        '/panel-remittances',
        { ...listQuery(), ...(code === '' ? {} : { panel: code }) },
        { preserveScroll: true, preserveState: true, replace: true },
    );
};
// Fills the oldest claims first with what is still unpaid, until the payment is used up.
const fillOldestFirst = () => {
    let left = amountSen.value ?? 0;
    const next: Record<string, string> = {};

    for (const claim of props.openClaims) {
        if (left <= 0) {
            break;
        }

        const take = Math.min(left, claim.outstandingSen);
        next[claim.publicId] = fromSen(take);
        left -= take;
    }

    parts.value = next;
};
const clearSplit = () => {
    parts.value = {};
};
// PNL-7: ticked statement rows fill the split; amounts already typed are replaced only after a confirmation.
const pendingStatementParts = ref<{ claim: string; sen: number }[] | null>(
    null,
);
const applyStatementParts = (rows: { claim: string; sen: number }[]) => {
    const listed = new Set(props.openClaims.map((claim) => claim.publicId));
    const usable = rows.filter((row) => listed.has(row.claim));
    parts.value = Object.fromEntries(
        usable.map((row) => [row.claim, fromSen(row.sen)]),
    );
    pendingStatementParts.value = null;
    toast.success(
        usable.length === rows.length
            ? 'Split filled from the statement. Check the total, then record the payment.'
            : `Split filled from the statement. ${rows.length - usable.length} of the claims are not in the list below; record this payment, then use the statement again.`,
    );
    nextTick(() => document.getElementById('split-summary')?.focus());
};
const useStatement = (rows: { claim: string; sen: number }[]) => {
    if (splitRows.value.length > 0) {
        pendingStatementParts.value = rows;

        return;
    }

    applyStatementParts(rows);
};
const turnPage = (value: number) =>
    router.get(
        '/panel-remittances',
        {
            ...listQuery(),
            ...(props.filters.panel ? { panel: props.filters.panel } : {}),
            page: value,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
const record = () => {
    if (!canRecord.value) {
        return;
    }

    form.busy = true;
    router.post(
        '/panel-remittances',
        {
            ...(advice.value ? { advice: advice.value } : {}),
            expected_branch_id: props.branch.id,
            idempotency_key: idempotencyKey.value,
            panel: props.filters.panel,
            amount_sen: amountSen.value,
            received_date: form.receivedDate,
            reference: form.reference,
            splits: splitRows.value.map((row) => ({
                claim: row.claim.publicId,
                amount_sen: row.sen,
            })),
        },
        {
            preserveScroll: true,
            preserveState: true,
            forceFormData: advice.value !== null,
            onSuccess: () => {
                form.amount = '';
                form.reference = '';
                parts.value = {};
                advice.value = null;
                recordOpen.value = false;
                idempotencyKey.value = crypto.randomUUID();
            },
            onFinish: () => {
                form.busy = false;
            },
        },
    );
};

// Page 8 (owner, 28 Dec 2026): the payment is entered in a pop-up, then split in a second step of the same pop-up.
const recordOpen = ref(false);
const step = ref<'details' | 'split'>('details');
const advice = ref<File | null>(null);
const detailsError = ref('');
const openRecord = (code = '') => {
    step.value = 'details';
    detailsError.value = '';
    recordOpen.value = true;

    if (code !== '' && code !== props.filters.panel) {
        choosePanel(code);
    }
};
const pickFile = (event: Event, set: (file: File | null) => void) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';

    if (file && file.size > 5 * 1024 * 1024) {
        toast.error('The file is larger than 5 MB.');

        return;
    }

    set(file);
};
const fileKind = (file: File) =>
    file.type === 'application/pdf'
        ? 'PDF'
        : file.type === 'image/png'
          ? 'PNG'
          : 'JPG';
const toSplit = () => {
    detailsError.value =
        props.filters.panel === ''
            ? 'Select a Panel.'
            : !amountSen.value
              ? 'Enter the amount received.'
              : '';

    if (detailsError.value === '') {
        step.value = 'split';
    }
};
const panelName = computed(
    () =>
        props.panels.find((panel) => panel.code === props.filters.panel)
            ?.name ?? '',
);
const receivedLabel = computed(() =>
    new Date(`${form.receivedDate}T00:00:00`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }),
);
const owedTile = (tile: Props['owed'][number]) => {
    if (tile.owedSen > 0) {
        openRecord(tile.code);
    } else {
        toast(`${tile.name} owes nothing on accepted claims.`);
    }
};
// Ticking a claim pays all that is still unpaid on it; unticking clears it.
const tickClaim = (claim: OpenClaim) => {
    parts.value = {
        ...parts.value,
        [claim.publicId]:
            (partSen(claim) ?? 0) > 0 ? '' : fromSen(claim.outstandingSen),
    };
};

// The recorded payments list: dates, search, Panel pills and the CSV, as on the prototype.
const datesLabel: Record<string, string> = {
    all: 'All dates',
    this_month: 'This month',
    last_month: 'Last month',
    custom: 'Choose dates',
};
const listOpen = ref<'dates' | 'search' | null>(null);
const listDraft = reactive({ dates: 'all', from: '', to: '', q: '' });
const openList = (which: 'dates' | 'search') => {
    Object.assign(listDraft, {
        dates: props.list.dates,
        from: props.list.from || props.branch.today,
        to: props.list.to || props.branch.today,
        q: props.list.q,
    });
    listOpen.value = which;
};
const applyList = () => {
    visitList({
        dates: listDraft.dates === 'all' ? null : listDraft.dates,
        from: listDraft.dates === 'custom' ? listDraft.from : null,
        to: listDraft.dates === 'custom' ? listDraft.to : null,
        q: listDraft.q.trim() || null,
        page: null,
    });
    listOpen.value = null;
};
const shownDates = computed(() =>
    props.list.dates === 'custom'
        ? `${props.list.from} to ${props.list.to}`
        : datesLabel[props.list.dates],
);
const listPanelName = computed(
    () =>
        props.list.counts.find((panel) => panel.code === props.list.panel)
            ?.name ?? 'All Panels',
);
const panelTabs = computed(() => [
    { value: '', label: 'All', count: props.list.all },
    ...props.list.counts.map((panel) => ({
        value: panel.code,
        label: panel.name,
        count: panel.count,
    })),
]);
const csvHref = computed(() => {
    const query = new URLSearchParams(listQuery()).toString();

    return `/panel-remittances/download${query ? `?${query}` : ''}`;
});
const chipClass = {
    green: 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-success/15 dark:text-success',
    grey: 'bg-[#eef0f3] text-[#4b5563] dark:bg-white/10 dark:text-muted-foreground',
};

// Remittance advice: view it in a pop-up, or attach one to a payment recorded without it.
const viewing = ref<Remittance | null>(null);
const attaching = ref<Remittance | null>(null);
const attachFile = ref<File | null>(null);
const attachBusy = ref(false);
const adviceUrl = (row: Remittance, download = false) =>
    `/panel-remittances/${row.publicId}/advice${download ? '?download=1' : ''}`;
const attach = () => {
    if (!attaching.value || !attachFile.value) {
        return;
    }

    attachBusy.value = true;
    router.post(
        `/panel-remittances/${attaching.value.publicId}/advice`,
        { expected_branch_id: props.branch.id, advice: attachFile.value },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                attaching.value = null;
                attachFile.value = null;
            },
            onFinish: () => {
                attachBusy.value = false;
            },
        },
    );
};

// Finance Officer: pick a payment to see its claims and reverse it here (the whole payment, never your own).
const pickedId = ref('');
const picked = computed(
    () =>
        props.remittances.data.find((row) => row.publicId === pickedId.value) ??
        props.remittances.data[0] ??
        null,
);
const reversing = ref(false);
const reverse = reactive({
    reason: '',
    note: '',
    ok: false,
    busy: false,
    key: crypto.randomUUID(),
});
const openReverse = () => {
    Object.assign(reverse, { reason: '', note: '', ok: false });
    reversing.value = true;
};
const sendReverse = () => {
    if (!picked.value) {
        return;
    }

    reverse.busy = true;
    router.post(
        '/panel-payment-corrections',
        {
            expected_branch_id: props.branch.id,
            idempotency_key: reverse.key,
            kind: 'remittance',
            target: picked.value.publicId,
            reason_code: reverse.reason,
            note: reverse.note,
            recording_error_only: reverse.ok,
            from: 'payments',
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                reversing.value = false;
                reverse.key = crypto.randomUUID();
            },
            onFinish: () => {
                reverse.busy = false;
            },
        },
    );
};
const fieldBox =
    'h-11 w-full rounded-[10px] border-0 !border-[1px] border-[#d2d2d7] bg-card px-3 text-[15px] outline-none focus-visible:border-primary dark:border-white/15';
</script>

<template>
    <Head title="Panel payments" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- Same header as the other Panel claims hub pages, so the tab bar stays in one place. -->
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel claims
            </h1>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ branch.name }}
            </p>
        </header>
        <PanelHubTabs hub="claims" current="payments" />

        <!-- Billing and Panel page 8 (owner, 28 Dec 2026): laid out like the prototype. -->
        <section
            class="rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
            aria-label="Still owed by each Panel"
            data-testid="still-owed"
        >
            <h2 class="text-[16px] font-semibold">Still owed by each Panel</h2>
            <p class="text-[13px] text-muted-foreground">
                Accepted claims not fully paid yet. Tap a Panel to record its
                payment; the Panel is already chosen.
            </p>
            <p
                v-if="owed.length === 0"
                class="mt-3 rounded-[14px] bg-[#f5f6f8] p-4 text-center text-[13px] text-muted-foreground dark:bg-white/5"
            >
                No active Panel yet.
            </p>
            <div
                v-else
                class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3"
            >
                <button
                    v-for="tile in owed"
                    :key="tile.code"
                    type="button"
                    class="rounded-[14px] border border-black/15 px-3 py-3 text-center hover:border-primary/60 dark:border-white/15"
                    :class="
                        tile.owedSen > 0
                            ? 'bg-card'
                            : 'bg-[#f5f5f7] dark:bg-white/5'
                    "
                    @click="owedTile(tile)"
                >
                    <span class="block text-[15px] font-semibold tabular-nums"
                        >{{ tile.name }} · {{ myr(tile.owedSen) }}</span
                    >
                    <span class="block text-[12.5px] text-muted-foreground">{{
                        tile.claims === 0
                            ? 'Nothing owed'
                            : `${tile.claims} ${tile.claims === 1 ? 'claim' : 'claims'} to be paid`
                    }}</span>
                </button>
            </div>
        </section>

        <section
            class="rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
            aria-label="Record a Panel payment"
        >
            <h2 class="text-[16px] font-semibold">Record a Panel payment</h2>
            <p class="text-[13px] text-muted-foreground">
                Enter the payment as it appears on the Panel's statement or bank
                transfer, then split it across that Panel's accepted claims. A
                recorded payment cannot be edited or deleted.
            </p>
            <Button
                type="button"
                class="mt-3 h-10 rounded-full px-5 font-semibold"
                data-testid="record-panel-payment"
                @click="openRecord()"
            >
                Record a Panel payment
            </Button>
        </section>

        <div
            class="grid min-w-0 items-start gap-4"
            :class="canReverse && 'lg:grid-cols-[minmax(0,1fr)_340px]'"
        >
            <section
                class="min-w-0 space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
                aria-label="Recorded Panel payments"
            >
                <div>
                    <h2 class="text-[16px] font-semibold">
                        Recorded Panel payments
                    </h2>
                    <p class="text-[13px] text-muted-foreground">
                        <template v-if="canReverse"
                            >Pick a payment to see its claims and reverse it.
                            Not a refund: nothing is paid back to the Panel. You
                            cannot reverse a payment you recorded.</template
                        >
                        <template v-else
                            >A payment recorded by mistake cannot be edited. The
                            Finance Officer or the Director reverses it, then
                            the correct payment is recorded again.</template
                        >
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="h-10 rounded-full px-4 font-semibold"
                        @click="openList('dates')"
                    >
                        Dates: {{ shownDates }}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        class="h-10 max-w-60 rounded-full px-4 font-semibold"
                        @click="openList('search')"
                    >
                        <span class="truncate">{{
                            list.q ? `Search: ${list.q}` : 'Search'
                        }}</span>
                    </Button>
                    <Button
                        as="a"
                        :href="csvHref"
                        variant="outline"
                        class="h-10 rounded-full px-4 font-semibold"
                        data-testid="payments-csv"
                    >
                        Download CSV
                    </Button>
                </div>
                <OperationalTabs
                    v-if="list.all > 0 || list.panel !== ''"
                    variant="segmented"
                    class="w-fit max-w-full"
                    :model-value="list.panel"
                    :tabs="panelTabs"
                    label="Panel"
                    @update:model-value="
                        (value) =>
                            visitList({ list: String(value), page: null })
                    "
                />
                <dl class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <div
                        class="rounded-[14px] bg-[#f5f6f8] px-3.5 py-3 dark:bg-white/5"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            {{ listPanelName }} · {{ shownDates }}
                        </dt>
                        <dd class="text-[17px] font-semibold tabular-nums">
                            {{ list.payments }}
                            {{ list.payments === 1 ? 'payment' : 'payments' }}
                        </dd>
                    </div>
                    <div
                        class="rounded-[14px] bg-[#f5f6f8] px-3.5 py-3 dark:bg-white/5"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            Total received
                        </dt>
                        <dd class="text-[17px] font-semibold tabular-nums">
                            {{ myr(list.totalSen) }}
                        </dd>
                    </div>
                    <div
                        class="rounded-[14px] bg-[#f5f6f8] px-3.5 py-3 dark:bg-white/5"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            Reversed (not counted)
                        </dt>
                        <dd class="text-[17px] font-semibold tabular-nums">
                            {{ list.reversed }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="remittances.data.length === 0"
                    class="rounded-[14px] bg-[#f5f6f8] p-6 text-center text-[13px] text-muted-foreground dark:bg-white/5"
                >
                    {{
                        list.panel || list.q || list.dates !== 'all'
                            ? 'No payments match these filters.'
                            : 'No Panel payment has been recorded at this branch yet.'
                    }}
                </p>
                <!-- Phones: one block per payment, two facts a line, so nothing scrolls sideways. -->
                <div v-else class="max-w-full overflow-x-auto">
                    <table class="w-full text-[13.5px] max-md:block">
                        <thead class="max-md:hidden">
                            <tr
                                class="border-b text-left text-[12.5px] text-muted-foreground [&_th]:py-2.5 [&_th]:pr-3 [&_th]:font-medium [&_th]:whitespace-nowrap"
                            >
                                <th class="pl-2">Payment</th>
                                <th>Panel</th>
                                <th v-if="!canReverse">Date received</th>
                                <th>Amount</th>
                                <th v-if="!canReverse">Claims</th>
                                <th>Remittance advice</th>
                                <th>Recorded by</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y max-md:block">
                            <tr
                                v-for="remittance in remittances.data"
                                :key="remittance.publicId"
                                class="align-middle max-md:grid max-md:grid-cols-2 max-md:gap-x-3 max-md:gap-y-2 max-md:py-3 [&_td]:py-3 [&_td]:pr-3 max-md:[&_td]:px-0 max-md:[&_td]:py-0"
                                :class="[
                                    canReverse &&
                                        'cursor-pointer hover:bg-muted/40',
                                    canReverse &&
                                        picked?.publicId ===
                                            remittance.publicId &&
                                        'bg-[#e8f0fe] hover:bg-[#e8f0fe] dark:bg-primary/15',
                                ]"
                                @click="
                                    canReverse &&
                                    (pickedId = remittance.publicId)
                                "
                            >
                                <td class="pl-2 whitespace-nowrap">
                                    <div class="font-semibold">
                                        {{ remittance.number }}
                                    </div>
                                    <div
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        {{
                                            canReverse
                                                ? remittance.receivedDate
                                                : remittance.reference || '—'
                                        }}
                                    </div>
                                </td>
                                <td>{{ remittance.panelName }}</td>
                                <td
                                    v-if="!canReverse"
                                    class="whitespace-nowrap"
                                >
                                    {{ remittance.receivedDate }}
                                </td>
                                <td
                                    class="whitespace-nowrap tabular-nums"
                                    :class="{
                                        'text-muted-foreground line-through':
                                            remittance.reversed,
                                    }"
                                >
                                    {{ myr(remittance.amountSen) }}
                                </td>
                                <td v-if="!canReverse">
                                    {{
                                        remittance.splits
                                            .map(
                                                (split) =>
                                                    `Claim ${split.claimNo}`,
                                            )
                                            .join(', ')
                                    }}
                                </td>
                                <td class="max-w-48">
                                    <template v-if="remittance.advice">
                                        <button
                                            type="button"
                                            class="font-semibold text-primary hover:underline"
                                            :aria-label="`View the remittance advice of ${remittance.number}`"
                                            @click.stop="viewing = remittance"
                                        >
                                            View
                                        </button>
                                        <div
                                            class="truncate text-[12.5px] text-muted-foreground"
                                            :title="remittance.advice.name"
                                        >
                                            {{ remittance.advice.name }}
                                        </div>
                                    </template>
                                    <template v-else-if="!remittance.reversed">
                                        <button
                                            type="button"
                                            class="font-semibold text-primary hover:underline"
                                            :aria-label="`Attach the remittance advice of ${remittance.number}`"
                                            @click.stop="
                                                attaching = remittance;
                                                attachFile = null;
                                            "
                                        >
                                            + Attach
                                        </button>
                                        <div
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            Not attached
                                        </div>
                                    </template>
                                    <span v-else>—</span>
                                </td>
                                <td>
                                    {{ remittance.recordedBy }}
                                    <div
                                        v-if="canReverse && remittance.mine"
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        You recorded it
                                    </div>
                                </td>
                                <td>
                                    <span
                                        class="inline-flex rounded-full px-2.5 py-0.5 text-[12.5px] font-semibold whitespace-nowrap"
                                        :class="
                                            remittance.reversed
                                                ? chipClass.grey
                                                : chipClass.green
                                        "
                                        >{{
                                            remittance.reversed
                                                ? 'Reversed'
                                                : 'Recorded'
                                        }}</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <CompactPagination
                    v-if="remittances.lastPage > 1"
                    :current-page="remittances.currentPage"
                    :last-page="remittances.lastPage"
                    :total="remittances.total"
                    @change="turnPage"
                />
            </section>

            <aside
                v-if="canReverse"
                class="space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
                aria-label="Chosen Panel payment"
                data-testid="chosen-payment"
            >
                <template v-if="picked">
                    <div>
                        <h2 class="text-[16px] font-semibold">
                            Chosen Panel payment
                        </h2>
                        <p class="text-[13px] text-muted-foreground">
                            {{ picked.number }} · {{ picked.panelName }} ·
                            {{ myr(picked.amountSen) }}
                        </p>
                    </div>
                    <div class="divide-y border-t text-[13.5px]">
                        <p class="py-2.5">Claims this payment counts on</p>
                        <p
                            v-for="split in picked.splits"
                            :key="split.claimNo"
                            class="flex justify-between gap-2 py-2.5"
                        >
                            <span class="min-w-0 wrap-anywhere"
                                >Claim {{ split.claimNo }} ·
                                {{ split.invoiceNumber }}</span
                            >
                            <span
                                class="tabular-nums"
                                :class="{
                                    'text-muted-foreground line-through':
                                        picked.reversed,
                                }"
                                >{{ myr(split.amountSen) }}</span
                            >
                        </p>
                    </div>
                    <p
                        class="rounded-[12px] bg-[#f5f6f8] px-3.5 py-2.5 text-[13px] dark:bg-white/5"
                    >
                        <template v-if="picked.reversed"
                            >Reversed{{
                                picked.reversedReason
                                    ? `: ${picked.reversedReason}`
                                    : ''
                            }}. It no longer counts as received.</template
                        >
                        <template v-else-if="picked.mine"
                            >You recorded this payment, so someone else must
                            reverse it.</template
                        >
                        <template v-else
                            >How this works: the payment stays listed as
                            reversed and no longer counts as received. Record
                            the correct payment again on the Panel payments page
                            or the claim page.</template
                        >
                    </p>
                    <Button
                        v-if="!picked.reversed && !picked.mine"
                        type="button"
                        variant="outline"
                        class="h-10 rounded-full border-destructive/40 px-4 font-semibold text-destructive hover:bg-destructive/10 hover:text-destructive"
                        @click="openReverse"
                    >
                        Reverse this payment
                    </Button>
                </template>
                <template v-else>
                    <h2 class="text-[16px] font-semibold">
                        Chosen Panel payment
                    </h2>
                    <p class="text-[13px] text-muted-foreground">
                        Pick a payment in the list to see its claims.
                    </p>
                </template>
            </aside>
        </div>

        <!-- Record a Panel payment: step 1 the payment as the Panel sent it, step 2 its split across claims. -->
        <Dialog
            :open="recordOpen"
            @update:open="!form.busy && !$event && (recordOpen = false)"
        >
            <DialogContent
                class="confirm-card form-card"
                :class="
                    step === 'split' ? 'sm:max-w-[980px]' : 'sm:max-w-[640px]'
                "
            >
                <DialogTitle>{{
                    step === 'details'
                        ? 'Record a Panel payment'
                        : 'Split the payment'
                }}</DialogTitle>
                <ConfirmHero
                    label="Payment received"
                    :value="amountSen === null ? 'New payment' : myr(amountSen)"
                    :detail="`${panelName || branch.name} · split across accepted claims`"
                />
                <form
                    v-if="step === 'details'"
                    data-testid="payment-details"
                    @submit.prevent="toSplit"
                >
                    <div class="form-panel">
                        <DialogDescription class="sr-only">{{
                            branch.name
                        }}</DialogDescription>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1 text-[13px] font-semibold">
                                <span>Panel *</span>
                                <select
                                    :value="filters.panel"
                                    :class="fieldBox"
                                    @change="
                                        choosePanel(
                                            ($event.target as HTMLSelectElement)
                                                .value,
                                        )
                                    "
                                >
                                    <option value="">Select a Panel</option>
                                    <option
                                        v-for="panel in panels"
                                        :key="panel.code"
                                        :value="panel.code"
                                    >
                                        {{ panel.name }}
                                    </option>
                                </select>
                            </label>
                            <label class="grid gap-1 text-[13px] font-semibold">
                                <span>Amount received (RM) *</span>
                                <input
                                    v-model="form.amount"
                                    inputmode="decimal"
                                    placeholder="0.00"
                                    :class="fieldBox"
                                />
                            </label>
                            <label class="grid gap-1 text-[13px] font-semibold">
                                <span>Date received *</span>
                                <DateField
                                    v-model="form.receivedDate"
                                    :max="branch.today"
                                    look="box"
                                />
                            </label>
                            <label class="grid gap-1 text-[13px] font-semibold">
                                <span>Payment reference (optional)</span>
                                <input
                                    v-model="form.reference"
                                    maxlength="100"
                                    :class="fieldBox"
                                />
                            </label>
                        </div>
                        <div class="grid gap-1">
                            <span class="text-[13px] font-semibold"
                                >Remittance advice (optional)</span
                            >
                            <div
                                class="flex items-center gap-3 rounded-[12px] border border-[#d2d2d7] p-3 dark:border-white/15"
                            >
                                <span
                                    class="grid size-10 shrink-0 place-items-center rounded-[10px] text-[18px]"
                                    :class="
                                        advice
                                            ? 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-success/15 dark:text-success'
                                            : 'bg-[#f5f6f8] text-muted-foreground dark:bg-white/5'
                                    "
                                    aria-hidden="true"
                                    >{{ advice ? '✓' : '📄' }}</span
                                >
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate text-[15px] font-semibold"
                                        >{{
                                            advice
                                                ? advice.name
                                                : 'No file chosen'
                                        }}</span
                                    >
                                    <span
                                        class="block text-[13px] text-muted-foreground"
                                        >{{
                                            advice
                                                ? `${fileKind(advice)} · ready to upload`
                                                : 'PDF, JPG or PNG'
                                        }}</span
                                    >
                                </span>
                                <label
                                    class="inline-flex h-10 cursor-pointer items-center rounded-full border px-4 text-[14px] font-semibold hover:bg-muted"
                                >
                                    {{ advice ? 'Change' : 'Choose file' }}
                                    <input
                                        type="file"
                                        class="sr-only"
                                        accept="application/pdf,image/jpeg,image/png"
                                        @change="
                                            pickFile(
                                                $event,
                                                (file) => (advice = file),
                                            )
                                        "
                                    />
                                </label>
                            </div>
                            <p class="text-[13px] text-muted-foreground">
                                The Panel's payment advice or statement: PDF,
                                JPG or PNG, up to 5 MB. Kept with this payment
                                and never deleted.
                            </p>
                        </div>
                        <p
                            v-if="detailsError"
                            role="alert"
                            class="rounded-[12px] bg-destructive/10 px-3 py-2 text-[13px] text-destructive"
                        >
                            {{ detailsError }}
                        </p>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="recordOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit">Split the payment</Button>
                    </div>
                </form>

                <div v-else class="form-body" aria-label="Split the payment">
                    <div class="form-panel">
                        <DialogDescription
                            >{{ panelName }} ·
                            {{ myr(amountSen ?? 0) }} received {{ receivedLabel
                            }}{{
                                form.reference ? ` · ${form.reference}` : ''
                            }}</DialogDescription
                        >
                        <section class="space-y-3">
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div>
                                    <h3 class="text-[15px] font-semibold">
                                        Accepted claims waiting for payment
                                    </h3>
                                    <p
                                        class="text-[13px] text-muted-foreground"
                                    >
                                        {{
                                            openClaims.length > 0
                                                ? 'Split across accepted claims'
                                                : 'This Panel has no accepted claims waiting for payment at this branch.'
                                        }}
                                    </p>
                                </div>
                                <div
                                    v-if="openClaims.length > 0"
                                    class="flex flex-wrap gap-2"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="h-9 rounded-full bg-card px-4 font-semibold"
                                        :disabled="!amountSen"
                                        @click="fillOldestFirst"
                                    >
                                        Fill oldest claims first
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="h-9 rounded-full bg-card px-4 font-semibold"
                                        @click="clearSplit"
                                    >
                                        Clear split
                                    </Button>
                                </div>
                            </div>
                            <template v-if="openClaims.length > 0">
                                <p
                                    v-if="openClaimsTruncated"
                                    class="rounded-xl bg-warning-wash px-3 py-2 text-sm text-warning-strong"
                                    role="status"
                                >
                                    Only the 200 oldest claims are listed.
                                    Record this payment, then the next claims
                                    will appear.
                                </p>
                                <dl
                                    class="divide-y rounded-xl bg-card text-[13.5px]"
                                >
                                    <div
                                        class="flex justify-between px-3 py-2.5"
                                    >
                                        <dt>Amount received</dt>
                                        <dd class="tabular-nums">
                                            {{ myr(amountSen ?? 0) }}
                                        </dd>
                                    </div>
                                    <div
                                        class="flex justify-between px-3 py-2.5"
                                    >
                                        <dt>Split so far</dt>
                                        <dd
                                            class="font-semibold tabular-nums"
                                            :class="
                                                leftSen === 0
                                                    ? ''
                                                    : 'text-[#c7141f] dark:text-destructive'
                                            "
                                        >
                                            {{ myr(splitTotalSen) }}
                                        </dd>
                                    </div>
                                </dl>
                                <!-- Phones and tablets: one card per claim so the amount box is always on screen (PNL-14: at 768 px the table cut the amount box off). -->
                                <ul
                                    class="divide-y rounded-xl border lg:hidden"
                                    aria-label="Accepted claims waiting for payment"
                                >
                                    <li
                                        v-for="claim in openClaims"
                                        :key="claim.publicId"
                                        class="grid gap-2 bg-card p-3 text-sm"
                                    >
                                        <div
                                            class="flex flex-wrap justify-between gap-2"
                                        >
                                            <span class="font-medium">
                                                Claim {{ claim.claimNo }}
                                            </span>
                                            <span
                                                class="font-mono text-xs text-muted-foreground"
                                            >
                                                {{ claim.invoiceNumber }}
                                            </span>
                                        </div>
                                        <p class="wrap-anywhere">
                                            {{ claim.patientName }} ·
                                            {{ claim.visitDate }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground tabular-nums"
                                        >
                                            Accepted
                                            {{ myr(claim.acceptedSen) }} ·
                                            Received
                                            {{ myr(claim.receivedSen) }}
                                        </p>
                                        <div
                                            class="flex flex-wrap items-end justify-between gap-2"
                                        >
                                            <span
                                                class="font-medium tabular-nums"
                                            >
                                                Unpaid
                                                {{ myr(claim.outstandingSen) }}
                                                <span
                                                    v-if="isPart(claim)"
                                                    class="ml-1 inline-flex items-center rounded-full bg-warning-wash px-2 py-0.5 text-xs font-semibold text-warning-strong"
                                                    >Part</span
                                                >
                                            </span>
                                            <!-- PNL-14 (Daniel): the box carries the same visible label as the table column. -->
                                            <label
                                                class="grid w-48 gap-1 text-xs font-medium text-muted-foreground"
                                                data-testid="split-card-payment-label"
                                            >
                                                <span>This payment (RM)</span>
                                                <input
                                                    v-model="
                                                        parts[claim.publicId]
                                                    "
                                                    inputmode="decimal"
                                                    placeholder="0.00"
                                                    :aria-label="`Amount of this payment for claim ${claim.claimNo}`"
                                                    :aria-invalid="
                                                        invalidParts.includes(
                                                            claim,
                                                        )
                                                    "
                                                    :aria-describedby="
                                                        invalidParts.includes(
                                                            claim,
                                                        )
                                                            ? 'split-amount-error'
                                                            : undefined
                                                    "
                                                    class="h-9 w-32 rounded-full border bg-background px-3 text-right text-sm text-foreground tabular-nums aria-invalid:border-destructive max-lg:h-11"
                                                />
                                            </label>
                                        </div>
                                    </li>
                                </ul>
                                <div
                                    class="relative hidden max-w-full overflow-x-auto rounded-xl border lg:block"
                                    role="region"
                                    aria-label="Accepted claims waiting for payment"
                                    tabindex="0"
                                >
                                    <table
                                        class="w-full bg-card text-left text-[13.5px]"
                                    >
                                        <thead
                                            class="border-b text-[12.5px] text-muted-foreground"
                                        >
                                            <tr
                                                class="[&_th]:px-3 [&_th]:py-2.5 [&_th]:font-medium"
                                            >
                                                <th scope="col" class="w-12">
                                                    Part
                                                </th>
                                                <th scope="col">
                                                    Claim · invoice
                                                </th>
                                                <th scope="col">
                                                    Patient · visit date
                                                </th>
                                                <th
                                                    scope="col"
                                                    class="text-right"
                                                >
                                                    Accepted
                                                </th>
                                                <th
                                                    scope="col"
                                                    class="text-right"
                                                >
                                                    Received
                                                </th>
                                                <th
                                                    scope="col"
                                                    class="text-right"
                                                >
                                                    Unpaid
                                                </th>
                                                <th
                                                    scope="col"
                                                    class="w-44 text-right"
                                                >
                                                    This payment (RM)
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody
                                            class="[&_td]:px-3 [&_td]:py-2.5 [&_tr]:border-b [&_tr:last-child]:border-0"
                                        >
                                            <tr
                                                v-for="claim in openClaims"
                                                :key="claim.publicId"
                                            >
                                                <td>
                                                    <input
                                                        type="checkbox"
                                                        class="size-4 accent-primary"
                                                        :checked="
                                                            (partSen(claim) ??
                                                                0) > 0
                                                        "
                                                        :aria-label="`Pay all that is unpaid on claim ${claim.claimNo}`"
                                                        @change="
                                                            tickClaim(claim)
                                                        "
                                                    />
                                                </td>
                                                <td class="whitespace-nowrap">
                                                    <div class="font-medium">
                                                        Claim
                                                        {{ claim.claimNo }}
                                                    </div>
                                                    <div
                                                        class="font-mono text-xs text-muted-foreground"
                                                    >
                                                        {{
                                                            claim.invoiceNumber
                                                        }}
                                                    </div>
                                                </td>
                                                <td class="min-w-0">
                                                    <div class="wrap-anywhere">
                                                        {{ claim.patientName }}
                                                    </div>
                                                    <div
                                                        class="text-xs text-muted-foreground"
                                                    >
                                                        {{ claim.visitDate }}
                                                    </div>
                                                </td>
                                                <td
                                                    class="text-right whitespace-nowrap tabular-nums"
                                                >
                                                    {{ myr(claim.acceptedSen) }}
                                                </td>
                                                <td
                                                    class="text-right whitespace-nowrap tabular-nums"
                                                >
                                                    {{ myr(claim.receivedSen) }}
                                                </td>
                                                <td
                                                    class="text-right font-medium whitespace-nowrap tabular-nums"
                                                >
                                                    {{
                                                        myr(
                                                            claim.outstandingSen,
                                                        )
                                                    }}
                                                </td>
                                                <td
                                                    class="text-right whitespace-nowrap"
                                                >
                                                    <span
                                                        v-if="isPart(claim)"
                                                        class="mr-2 inline-flex items-center rounded-full bg-warning-wash px-2 py-0.5 text-xs font-semibold text-warning-strong"
                                                        data-testid="split-part-chip"
                                                        >Part</span
                                                    >
                                                    <input
                                                        v-model="
                                                            parts[
                                                                claim.publicId
                                                            ]
                                                        "
                                                        inputmode="decimal"
                                                        placeholder="0.00"
                                                        :aria-label="`Amount of this payment for claim ${claim.claimNo}`"
                                                        :aria-invalid="
                                                            invalidParts.includes(
                                                                claim,
                                                            )
                                                        "
                                                        :aria-describedby="
                                                            invalidParts.includes(
                                                                claim,
                                                            )
                                                                ? 'split-amount-error'
                                                                : undefined
                                                        "
                                                        class="h-9 w-28 rounded-[10px] !border-[1px] border-0 border-input bg-card! px-3 text-right text-sm tabular-nums aria-invalid:border-destructive"
                                                    />
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <p
                                    v-if="invalidParts.length > 0"
                                    id="split-amount-error"
                                    class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                                    role="alert"
                                >
                                    Check the amounts for claim
                                    {{
                                        invalidParts
                                            .map((claim) => claim.claimNo)
                                            .join(', ')
                                    }}: enter RM with up to two decimals, no
                                    more than what is still unpaid.
                                </p>
                                <p
                                    v-if="splitRows.length > maxSplits"
                                    class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                                    role="alert"
                                >
                                    Split one payment across at most
                                    {{ maxSplits }} claims.
                                </p>
                            </template>
                        </section>
                        <PanelStatementHelper
                            v-if="openClaims.length > 0"
                            class="rounded-[16px] border-transparent bg-[#f5f6f8] dark:bg-white/5"
                            :branch-id="branch.id"
                            :panel="filters.panel"
                            :statement="statement ?? null"
                            :max-rows="statementLimits?.maxRows ?? 500"
                            :retention-days="
                                statementLimits?.retentionDays ?? 30
                            "
                            :error="errors.statement"
                            @use="useStatement"
                        />
                        <p
                            v-for="message in errorMessages"
                            :key="message"
                            role="alert"
                            class="rounded-xl bg-destructive/10 px-3 py-2 text-sm wrap-anywhere text-destructive"
                        >
                            {{ message }}
                        </p>
                        <!-- The running total stays right under the amounts being typed. -->
                        <div
                            id="split-summary"
                            tabindex="-1"
                            data-testid="split-summary"
                        >
                            <p
                                v-if="openClaims.length > 0"
                                class="mr-auto min-w-0 tabular-nums"
                            >
                                <span
                                    class="font-semibold"
                                    :class="
                                        !amountSen
                                            ? 'text-muted-foreground'
                                            : leftSen === 0
                                              ? 'text-success'
                                              : 'text-warning-strong'
                                    "
                                    data-testid="split-left-strip"
                                    >{{ splitMessage }}</span
                                >
                            </p>
                        </div>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.busy"
                            @click="step = 'details'"
                            >Back</Button
                        >
                        <Button
                            type="button"
                            :disabled="!canRecord"
                            @click="record"
                            >Record payment</Button
                        >
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Dates and Search for the recorded payments list. -->
        <Dialog
            :open="listOpen !== null"
            @update:open="!$event && (listOpen = null)"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>{{
                    listOpen === 'dates'
                        ? 'Recorded Panel payments'
                        : 'Search recorded payments'
                }}</DialogTitle>
                <ConfirmHero
                    label="Panel payments"
                    :value="listOpen === 'dates' ? 'Choose dates' : 'Search'"
                    :detail="
                        listOpen === 'dates'
                            ? 'Show payments received in'
                            : 'Payment reference, payment number or claim number'
                    "
                />
                <form @submit.prevent="applyList">
                    <div class="form-panel">
                        <DialogDescription class="sr-only">{{
                            listOpen === 'dates'
                                ? 'Show payments received in'
                                : 'Payment reference, payment number or claim number'
                        }}</DialogDescription>
                        <template v-if="listOpen === 'dates'">
                            <label class="grid gap-1 text-[13px] font-semibold">
                                <span>Date received *</span>
                                <select
                                    v-model="listDraft.dates"
                                    :class="fieldBox"
                                >
                                    <option
                                        v-for="(label, value) in datesLabel"
                                        :key="value"
                                        :value="value"
                                    >
                                        {{ label }}
                                    </option>
                                </select>
                            </label>
                            <div
                                v-if="listDraft.dates === 'custom'"
                                class="grid gap-3 sm:grid-cols-2"
                            >
                                <label
                                    class="grid gap-1 text-[13px] font-semibold"
                                >
                                    <span>From</span>
                                    <DateField
                                        v-model="listDraft.from"
                                        :max="branch.today"
                                        look="box"
                                    />
                                </label>
                                <label
                                    class="grid gap-1 text-[13px] font-semibold"
                                >
                                    <span>To</span>
                                    <DateField
                                        v-model="listDraft.to"
                                        :max="branch.today"
                                        look="box"
                                    />
                                </label>
                            </div>
                        </template>
                        <label class="grid gap-1 text-[13px] font-semibold">
                            <span>{{
                                listOpen === 'dates'
                                    ? 'Search payment reference or claim number'
                                    : 'Search'
                            }}</span>
                            <input
                                v-model="listDraft.q"
                                type="search"
                                maxlength="100"
                                :class="fieldBox"
                            />
                        </label>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="listOpen = null"
                        >
                            Cancel
                        </Button>
                        <Button type="submit">
                            {{
                                listOpen === 'dates'
                                    ? 'Show payments'
                                    : 'Search'
                            }}
                        </Button>
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <!-- View a remittance advice. -->
        <Dialog
            :open="viewing !== null"
            @update:open="!$event && (viewing = null)"
        >
            <DialogContent
                v-if="viewing && viewing.advice"
                class="max-h-[92dvh] overflow-y-auto rounded-[22px] p-6 sm:max-w-[760px]"
            >
                <div>
                    <DialogTitle class="text-[20px] font-bold"
                        >Remittance advice</DialogTitle
                    >
                    <DialogDescription class="text-[14px]"
                        >{{ viewing.number }} · {{ viewing.panelName }} ·
                        {{ myr(viewing.amountSen) }}</DialogDescription
                    >
                </div>
                <p
                    class="rounded-[12px] bg-[#f5f6f8] px-3.5 py-2.5 text-[13.5px] wrap-anywhere dark:bg-white/5"
                >
                    📄 {{ viewing.advice.name }} · kept with this payment, never
                    deleted
                </p>
                <div class="rounded-[16px] bg-[#ececf0] p-4 dark:bg-white/5">
                    <iframe
                        v-if="viewing.advice.type === 'pdf'"
                        :src="adviceUrl(viewing)"
                        title="Remittance advice"
                        class="h-[60dvh] w-full rounded-[8px] bg-white"
                    />
                    <img
                        v-else
                        :src="adviceUrl(viewing)"
                        alt="Remittance advice"
                        class="mx-auto max-h-[60dvh] rounded-[8px] bg-white shadow-sm"
                    />
                </div>
                <div class="flex justify-end gap-2 border-t pt-4">
                    <Button
                        type="button"
                        variant="outline"
                        class="h-11 rounded-full px-5 font-semibold"
                        @click="viewing = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        as="a"
                        :href="adviceUrl(viewing, true)"
                        class="h-11 rounded-full px-6 font-semibold"
                    >
                        Download
                    </Button>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Attach a remittance advice to a payment recorded without it. -->
        <Dialog
            :open="attaching !== null"
            @update:open="!attachBusy && !$event && (attaching = null)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                v-if="attaching"
            >
                <DialogTitle>Attach remittance advice</DialogTitle>
                <ConfirmHero
                    label="Panel payment"
                    :value="myr(attaching.amountSen)"
                    :detail="`${attaching.panelName} · ${attaching.number}`"
                />
                <form @submit.prevent="attach">
                    <div class="form-panel">
                        <DialogDescription class="sr-only"
                            >{{ attaching.number }} ·
                            {{ attaching.panelName }} ·
                            {{ myr(attaching.amountSen) }}</DialogDescription
                        >
                        <div
                            class="flex items-center gap-3 rounded-[12px] border border-[#d2d2d7] p-3 dark:border-white/15"
                        >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[15px] font-semibold"
                                    >{{
                                        attachFile
                                            ? attachFile.name
                                            : 'No file chosen'
                                    }}</span
                                >
                                <span
                                    class="block text-[13px] text-muted-foreground"
                                    >{{
                                        attachFile
                                            ? `${fileKind(attachFile)} · ready to upload`
                                            : 'PDF, JPG or PNG'
                                    }}</span
                                >
                            </span>
                            <label
                                class="inline-flex h-10 cursor-pointer items-center rounded-full border px-4 text-[14px] font-semibold hover:bg-muted"
                            >
                                {{ attachFile ? 'Change' : 'Choose file' }}
                                <input
                                    type="file"
                                    class="sr-only"
                                    accept="application/pdf,image/jpeg,image/png"
                                    @change="
                                        pickFile(
                                            $event,
                                            (file) => (attachFile = file),
                                        )
                                    "
                                />
                            </label>
                        </div>
                        <p class="text-[13px] text-muted-foreground">
                            PDF, JPG or PNG, up to 5 MB. Once attached it cannot
                            be removed; attach the right file.
                        </p>
                        <p
                            v-if="errors.advice"
                            role="alert"
                            class="rounded-[12px] bg-destructive/10 px-3 py-2 text-[13px] text-destructive"
                        >
                            {{ errors.advice }}
                        </p>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="attaching = null"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="!attachFile || attachBusy"
                        >
                            Attach
                        </Button>
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <!-- Reverse a whole Panel payment (Finance Officer; never the person who recorded it). -->
        <Dialog
            :open="reversing && picked !== null"
            @update:open="!reverse.busy && !$event && (reversing = false)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[560px]"
                v-if="picked"
            >
                <DialogTitle>Reverse this Panel payment?</DialogTitle>
                <ConfirmHero
                    label="Panel payment"
                    :value="myr(picked.amountSen)"
                    :detail="`${picked.panelName} · ${picked.number}`"
                    destructive
                />
                <form @submit.prevent="sendReverse">
                    <div class="form-panel">
                        <DialogDescription
                            >The payment stays listed as reversed and no longer
                            counts as received.</DialogDescription
                        >

                        <label class="grid gap-1 text-[13px] font-semibold">
                            <span>Reason *</span>
                            <select v-model="reverse.reason" :class="fieldBox">
                                <option value="" disabled>
                                    Choose a reason
                                </option>
                                <option
                                    v-for="reason in reasons"
                                    :key="reason.code"
                                    :value="reason.code"
                                >
                                    {{ reason.label }}
                                </option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-[13px] font-semibold">
                            <span>What was wrong *</span>
                            <Textarea
                                v-model="reverse.note"
                                maxlength="200"
                                rows="3"
                                class="rounded-[10px] !border-[1px] border-0 border-[#d2d2d7]"
                            />
                            <span
                                class="text-[12.5px] font-normal text-muted-foreground"
                                >Do not type patient or clinical details.</span
                            >
                        </label>
                        <label class="flex items-start gap-2 text-[13.5px]">
                            <input
                                v-model="reverse.ok"
                                type="checkbox"
                                class="mt-0.5 size-4 accent-primary"
                            />
                            <span
                                >This corrects a recording mistake. It is not a
                                refund.</span
                            >
                        </label>
                        <p
                            class="rounded-[12px] bg-[#f5f6f8] px-3.5 py-2.5 text-[13px] text-muted-foreground dark:bg-white/5"
                        >
                            Nothing is paid back to the Panel. The payment stays
                            listed as reversed, with all of its claims.
                        </p>
                        <p
                            v-for="key in [
                                'reason_code',
                                'note',
                                'recording_error_only',
                                'target',
                                'reversal',
                                'expected_branch_id',
                            ]"
                            v-show="errors[key]"
                            :key="key"
                            role="alert"
                            class="rounded-[12px] bg-destructive/10 px-3 py-2 text-[13px] text-destructive"
                        >
                            {{ errors[key] }}
                        </p>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="reversing = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="
                                reverse.busy ||
                                !reverse.reason ||
                                !reverse.note.trim() ||
                                !reverse.ok
                            "
                        >
                            Reverse payment
                        </Button>
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <OperationalConfirmDialog
            :open="pendingStatementParts !== null"
            title="Replace the current split?"
            description="Amounts you typed will be cleared."
            :hero="{ label: 'Payment to split', value: myr(amountSen ?? 0) }"
            confirm-label="Replace split"
            @update:open="
                (value) => {
                    if (!value) pendingStatementParts = null;
                }
            "
            @confirm="
                pendingStatementParts &&
                applyStatementParts(pendingStatementParts)
            "
        />
    </main>
</template>
