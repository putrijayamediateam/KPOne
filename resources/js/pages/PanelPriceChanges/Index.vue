<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';
import { myr } from '@/types/billing';

type Proposal = {
    id: string;
    panelName: string;
    panelKey: string;
    chargeId: string;
    chargeName: string;
    oldAmountSen: number | null;
    newAmountSen: number;
    reference: string;
    effectiveLabel: string;
    effectivePassed: boolean;
    status: 'proposed' | 'approved' | 'rejected' | 'withdrawn';
    proposedBy: string | null;
    proposedAtLabel: string;
    decidedBy: string | null;
    decidedAtLabel: string | null;
    reasonLabel: string | null;
    appliedLabel: string | null;
    mine: boolean;
    lockVersion: number;
};

const props = defineProps<{
    branch: { id: number; name: string; timezone: string };
    canPropose: boolean;
    canApprove: boolean;
    panels: { id: string; name: string }[];
    charges: { id: string; name: string; code: string; type: string }[];
    selection: {
        hasPriceList: boolean;
        version: number;
        currentAmountSen: number | null;
        history: {
            version: number;
            amountSen: number;
            effectiveLabel: string;
            scheduled: boolean;
        }[];
        openProposal: boolean;
    } | null;
    waiting: Proposal[];
    waitingCount: number;
    decided: Proposal[];
    decidedPagination: { page: number; lastPage: number; total: number };
    rejectReasons: Record<string, string>;
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const errorMessages = computed(() => [
    ...new Set(
        Object.values(errors.value).filter((message): message is string =>
            Boolean(message),
        ),
    ),
]);

// Billing and Panel page 9 (owner, 28 Dec 2026): laid out like the prototype. Proposing is a pop-up over the lists.
type Tab = 'waiting' | 'decided';
const tab = ref<Tab>('waiting');
const tabs = computed(() => [
    { id: 'waiting' as Tab, label: 'Waiting', count: props.waitingCount },
    { id: 'decided' as Tab, label: 'Decided', count: 0 },
]);
const proposing = ref(false);

// The prototype's 10px boxes; the leading 0 border escapes the global pill field style.
const box =
    'h-10 w-full rounded-[10px] border-0 !border-[1px] border-[#d2d2d7] bg-card px-3 text-[15px] font-normal outline-none focus-visible:border-primary dark:border-white/15';

const form = reactive({
    book: '',
    charge: '',
    price: '',
    reference: '',
    date: '',
    time: '00:00',
    busy: false,
    key: crypto.randomUUID(),
});

const loadSelection = () => {
    if (form.book === '' || form.charge === '') {
        return;
    }

    router.get(
        '/panel-price-changes',
        { panel: form.book, charge: form.charge },
        {
            only: ['selection'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

const priceSen = computed<number | null>(() => {
    const text = form.price.trim();

    if (!/^\d+(\.\d{1,2})?$/.test(text)) {
        return null;
    }

    return Math.round(Number(text) * 100);
});

const change = computed(() => {
    const before = props.selection?.currentAmountSen ?? null;

    if (priceSen.value === null || before === null) {
        return null;
    }

    const diff = priceSen.value - before;
    const pct = before === 0 ? null : (diff / before) * 100;

    return { before, diff, pct, large: pct !== null && Math.abs(pct) > 25 };
});

const sign = (value: number) => (value >= 0 ? '+' : '−');

const referenceOk = computed(() => {
    const length = form.reference.trim().length;

    return length >= 3 && length <= 120;
});

const todayIso = computed(() =>
    new Intl.DateTimeFormat('en-CA', {
        timeZone: props.branch.timezone,
    }).format(new Date()),
);
const datePast = computed(() => form.date !== '' && form.date < todayIso.value);

const missing = computed(() => {
    if (form.book === '') {
        return 'Pick a Panel to continue.';
    }

    if (form.charge === '') {
        return 'Pick a charge to continue.';
    }

    if (props.selection?.openProposal) {
        return 'A change for this Panel and charge is already waiting for a decision.';
    }

    if (priceSen.value === null) {
        return 'Enter the new price, for example 14.50. Type 0.00 if it is free.';
    }

    if (!referenceOk.value) {
        return 'Enter the agreement reference, 3 to 120 characters.';
    }

    if (form.date === '') {
        return 'Pick the date the price starts.';
    }

    if (datePast.value) {
        return 'Choose today or a later date.';
    }

    return '';
});
const canSubmit = computed(() => missing.value === '' && !form.busy);

const propose = () => {
    if (!canSubmit.value || props.selection === null) {
        return;
    }

    form.busy = true;
    router.post(
        '/panel-price-changes',
        {
            expected_branch_id: props.branch.id,
            expected_version: props.selection.version,
            panel: form.book,
            charge: form.charge,
            amount_sen: priceSen.value,
            agreement_reference: form.reference,
            effective_date: form.date,
            effective_time: form.time || '00:00',
            idempotency_key: form.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                form.price = '';
                form.reference = '';
                form.date = '';
                form.time = '00:00';
                form.key = crypto.randomUUID();
                proposing.value = false;
                tab.value = 'waiting';
                loadSelection();
            },
            onFinish: () => {
                form.busy = false;
            },
        },
    );
};

const proposeAgain = (row: Proposal) => {
    form.book = row.panelKey;
    form.charge = row.chargeId;
    proposing.value = true;
    loadSelection();
};

const stale = computed(() =>
    errorMessages.value.some((m) => m.startsWith('The price changed')),
);

// One open action at a time: approve, reject or withdraw, each in its own pop-up.
const open = ref<{
    row: Proposal;
    kind: 'approve' | 'reject' | 'withdraw';
} | null>(null);
const rejectReason = ref('');
const rejectNote = ref('');
const acting = ref(false);

const begin = (row: Proposal, kind: 'approve' | 'reject' | 'withdraw') => {
    open.value = { row, kind };
    rejectReason.value = '';
    rejectNote.value = '';
};
const close = () => {
    if (!acting.value) {
        open.value = null;
    }
};

const act = () => {
    if (open.value === null || acting.value) {
        return;
    }

    const { row, kind } = open.value;

    if (kind === 'reject' && rejectReason.value === '') {
        return;
    }

    acting.value = true;
    router.post(
        `/panel-price-changes/${row.id}/${kind}`,
        {
            expected_branch_id: props.branch.id,
            lock_version: row.lockVersion,
            ...(kind === 'reject'
                ? { reason_code: rejectReason.value, note: rejectNote.value }
                : {}),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = null;
            },
            // A wrong reason or note stays in the pop-up; any other refusal shows on the page with the refreshed lists.
            onError: (failed) => {
                if (!failed.note && !failed.reason_code) {
                    open.value = null;
                }
            },
            onFinish: () => {
                acting.value = false;
            },
        },
    );
};

// PNL-30: approve the ticked waiting proposals in one press. Each is checked on its own on the server.
const selected = ref<string[]>([]);
const bulkOpen = ref(false);
const bulkActing = ref(false);
const selectable = computed(() => props.waiting.filter((row) => !row.mine));
const selectedRows = computed(() =>
    selectable.value.filter((row) => selected.value.includes(row.id)),
);
const allSelected = computed(
    () =>
        selectable.value.length > 0 &&
        selectedRows.value.length === selectable.value.length,
);
const toggleAll = () => {
    selected.value = allSelected.value ? [] : selectable.value.map((r) => r.id);
    bulkOpen.value = false;
};
const toggleRow = (row: Proposal) => {
    selected.value = selected.value.includes(row.id)
        ? selected.value.filter((id) => id !== row.id)
        : [...selected.value, row.id];
    bulkOpen.value = false;
};
const approveSelected = () => {
    if (bulkActing.value || selectedRows.value.length === 0) {
        return;
    }

    bulkActing.value = true;
    router.post(
        '/panel-price-changes/approve-selected',
        {
            expected_branch_id: props.branch.id,
            items: selectedRows.value.map((row) => ({
                id: row.id,
                lock_version: row.lockVersion,
            })),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selected.value = [];
                bulkOpen.value = false;
            },
            onError: (errors) => {
                if (errors.bulk) {
                    selected.value = [];
                    bulkOpen.value = false;
                }
            },
            onFinish: () => {
                bulkActing.value = false;
            },
        },
    );
};

const changeOf = (row: Proposal) => {
    if (row.oldAmountSen === null) {
        return null;
    }

    const diff = row.newAmountSen - row.oldAmountSen;
    const pct = row.oldAmountSen === 0 ? null : (diff / row.oldAmountSen) * 100;

    return {
        diff,
        pct,
        large: pct !== null && Math.abs(pct) > 25,
    };
};
const pctText = (value: number) =>
    Math.abs(value) >= 1000
        ? Math.round(Math.abs(value)).toLocaleString('en-MY')
        : Math.abs(value).toFixed(1);

// The big card of the approve, withdraw and reject questions: which price, and what it becomes.
const priceHero = computed(() => {
    const row = open.value?.row;

    return row
        ? {
              label: 'Panel price',
              value: `${row.oldAmountSen === null ? '' : `${myr(row.oldAmountSen)} → `}${myr(row.newAmountSen)}`,
              detail: `${row.panelName} · ${row.chargeName}`,
          }
        : undefined;
});
const approveText = computed(() => {
    const row = open.value?.row;

    if (!row) {
        return '';
    }

    const change = changeOf(row);
    const pct =
        change && change.pct !== null
            ? ` (${sign(change.diff)}${pctText(change.pct)}%)`
            : '';

    return [
        `It starts ${row.effectiveLabel}.`,
        change?.large
            ? `Large change${pct}. Check the agreement reference.`
            : '',
        row.effectivePassed ? 'This will take effect now, at approval.' : '',
    ]
        .filter(Boolean)
        .join(' ');
});

const statusWord = (status: Proposal['status']) =>
    ({
        proposed: 'Waiting',
        approved: 'Approved',
        rejected: 'Rejected',
        withdrawn: 'Withdrawn',
    })[status];
// Kept on one line so the PNL test can read it whole.
const noPriceListNote =
    'This Panel has no price list yet. It is created when someone else approves this.';
const statusChip = (status: Proposal['status']) =>
    ({
        proposed: 'bg-warning-wash text-warning-strong',
        approved: 'bg-success-wash text-success',
        rejected: 'bg-destructive/10 text-destructive',
        withdrawn: 'bg-muted text-muted-foreground',
    })[status];
const turnPage = (value: number) =>
    router.get(
        '/panel-price-changes',
        value > 1 ? { decided_page: value } : {},
        { preserveScroll: true, preserveState: true, replace: true },
    );
</script>

<template>
    <Head title="Panel price changes" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- Same header as the other Panel setup hub pages, so the tab bar stays in one place. -->
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel setup
            </h1>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ branch.name }}
            </p>
        </header>
        <PanelHubTabs hub="setup" current="prices" />
        <template v-if="!proposing">
            <p
                v-for="message in errorMessages"
                :key="message"
                :class="
                    message.startsWith('The price changed')
                        ? 'bg-warning-wash text-warning-strong'
                        : 'bg-destructive/10 text-destructive'
                "
                class="rounded-xl px-3 py-2 text-sm"
                role="alert"
            >
                {{ message }}
            </p>
        </template>

        <section
            class="space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
        >
            <div>
                <h2 class="text-[16px] font-semibold">Panel price changes</h2>
                <p class="text-[13px] text-muted-foreground">
                    A Panel Officer proposes a Panel price and someone else
                    approves it. A new price applies to bills built on or after
                    its start time; bills already built keep their price.
                    Self-pay prices are not changed here.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="item in tabs"
                    :key="item.id"
                    type="button"
                    variant="outline"
                    class="h-10 rounded-full px-4 font-semibold"
                    :class="
                        tab === item.id &&
                        'border-foreground! bg-foreground! text-background! hover:bg-foreground/90!'
                    "
                    :aria-pressed="tab === item.id"
                    @click="tab = item.id"
                >
                    {{ item.label }}
                    <span
                        v-if="item.count"
                        class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-[12px] font-semibold text-primary-foreground tabular-nums"
                        >{{ item.count }}</span
                    >
                </Button>
                <Button
                    v-if="canPropose"
                    type="button"
                    class="h-10 rounded-full px-5 font-semibold"
                    @click="proposing = true"
                >
                    Propose a Panel price
                </Button>
            </div>
        </section>

        <section
            class="space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
        >
            <h2 class="text-[16px] font-semibold">
                {{
                    tab === 'waiting'
                        ? 'Waiting proposals'
                        : 'Decided proposals'
                }}
            </h2>
            <div
                v-if="tab === 'waiting' && canApprove && selectable.length > 0"
                class="space-y-1 text-[13.5px]"
                data-testid="bulk-approve"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="flex min-h-11 items-center gap-2">
                        <input
                            type="checkbox"
                            class="size-5"
                            :checked="allSelected"
                            @change="toggleAll"
                        />
                        Select all {{ selectable.length }} that someone else
                        proposed
                    </label>
                    <Button
                        type="button"
                        class="h-10 rounded-full px-5 font-semibold"
                        :disabled="selectedRows.length === 0 || bulkActing"
                        @click="bulkOpen = true"
                        >Approve selected ({{ selectedRows.length }})</Button
                    >
                </div>
                <p
                    v-if="waitingCount > waiting.length"
                    class="text-xs text-muted-foreground"
                >
                    Showing the oldest {{ waiting.length }} of
                    {{ waitingCount }} waiting. Approve these and the next ones
                    appear.
                </p>
            </div>
            <EmptyState
                v-if="(tab === 'waiting' ? waiting : decided).length === 0"
                :title="
                    tab === 'waiting'
                        ? 'No proposals are waiting.'
                        : 'Nothing has been decided yet.'
                "
                description="Proposed Panel price changes appear here."
            />
            <!-- Phones: one block per proposal, two facts a line, so nothing scrolls sideways. -->
            <table
                v-else
                class="w-full text-[13.5px] max-md:block"
                :aria-label="
                    tab === 'waiting'
                        ? 'Waiting proposals'
                        : 'Decided proposals'
                "
            >
                <thead class="max-md:hidden">
                    <tr
                        class="border-b text-left text-[12.5px] text-muted-foreground [&_th]:py-2.5 [&_th]:pr-3 [&_th]:font-medium"
                    >
                        <th v-if="tab === 'waiting' && canApprove">
                            <span class="sr-only">Select</span>
                        </th>
                        <th>Panel</th>
                        <th>Charge</th>
                        <th>Current Panel price</th>
                        <th>New price</th>
                        <th>Starts</th>
                        <th>Agreement reference</th>
                        <th>Proposed by</th>
                        <th v-if="tab === 'decided'">Decision</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y max-md:block">
                    <tr
                        v-for="row in tab === 'waiting' ? waiting : decided"
                        :key="row.id"
                        class="align-middle max-md:grid max-md:grid-cols-2 max-md:gap-x-3 max-md:gap-y-2 max-md:py-3 [&_td]:py-3 [&_td]:pr-3 max-md:[&_td]:p-0"
                    >
                        <td
                            v-if="tab === 'waiting' && canApprove"
                            class="w-9 max-md:col-span-2 max-md:w-auto"
                        >
                            <label
                                v-if="
                                    tab === 'waiting' && canApprove && !row.mine
                                "
                                class="flex min-h-11 items-center"
                            >
                                <input
                                    type="checkbox"
                                    class="size-5"
                                    :checked="selected.includes(row.id)"
                                    :aria-label="`Select ${row.panelName} ${row.chargeName}`"
                                    @change="toggleRow(row)"
                                />
                            </label>
                        </td>
                        <td class="wrap-anywhere">{{ row.panelName }}</td>
                        <td class="font-semibold wrap-anywhere">
                            {{ row.chargeName }}
                        </td>
                        <td class="tabular-nums">
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Current Panel price
                            </div>
                            {{
                                row.oldAmountSen === null
                                    ? 'No price yet'
                                    : myr(row.oldAmountSen)
                            }}
                        </td>
                        <td>
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                New price
                            </div>
                            <strong
                                class="font-semibold whitespace-nowrap tabular-nums"
                                >{{ myr(row.newAmountSen) }}</strong
                            >
                            <p
                                v-if="changeOf(row)"
                                class="text-[12.5px] text-muted-foreground tabular-nums"
                                data-testid="row-change"
                            >
                                {{ sign(changeOf(row)!.diff)
                                }}{{ myr(Math.abs(changeOf(row)!.diff))
                                }}<template v-if="changeOf(row)!.pct !== null"
                                    >, {{ sign(changeOf(row)!.diff)
                                    }}{{
                                        pctText(changeOf(row)!.pct!)
                                    }}%</template
                                >
                            </p>
                            <p
                                v-if="
                                    row.status === 'proposed' &&
                                    changeOf(row)?.large
                                "
                                class="mt-1 rounded-[8px] bg-warning-wash px-2 py-1 text-[12px] text-warning-strong"
                            >
                                Large change. Check the agreement reference.
                            </p>
                        </td>
                        <td>
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Starts
                            </div>
                            {{ row.effectiveLabel }}
                            <p
                                v-if="
                                    row.status === 'proposed' &&
                                    row.effectivePassed
                                "
                                class="text-[12.5px] text-muted-foreground"
                            >
                                Start has passed: takes effect at approval.
                            </p>
                            <p
                                v-if="
                                    row.status === 'approved' &&
                                    row.appliedLabel
                                "
                                class="text-[12.5px] text-muted-foreground"
                            >
                                Applies from {{ row.appliedLabel }}
                            </p>
                        </td>
                        <td class="wrap-anywhere">
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Agreement reference
                            </div>
                            {{ row.reference }}
                        </td>
                        <td>
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Proposed by
                            </div>
                            {{ row.proposedBy }}
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ row.proposedAtLabel }}
                            </p>
                            <p
                                v-if="row.status === 'proposed' && row.mine"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                You proposed this. Someone else must decide.
                            </p>
                        </td>
                        <td v-if="tab === 'decided'">
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-[12px] font-semibold"
                                :class="statusChip(row.status)"
                                >{{ statusWord(row.status) }}</span
                            >
                            <p
                                v-if="row.decidedBy"
                                class="mt-1 text-[12.5px] text-muted-foreground"
                            >
                                {{ row.decidedBy }}, {{ row.decidedAtLabel }}
                            </p>
                            <p
                                v-if="row.reasonLabel"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                {{ row.reasonLabel }}
                            </p>
                        </td>
                        <td class="max-md:col-span-2">
                            <div class="flex gap-2 md:justify-end">
                                <template v-if="row.status === 'proposed'">
                                    <Button
                                        v-if="canApprove && !row.mine"
                                        type="button"
                                        class="h-9 rounded-full px-4 font-semibold max-lg:min-h-11"
                                        :aria-label="`Approve ${row.panelName} ${row.chargeName}`"
                                        @click="begin(row, 'approve')"
                                        >Approve</Button
                                    >
                                    <Button
                                        v-if="canApprove && !row.mine"
                                        type="button"
                                        variant="outline"
                                        class="h-9 rounded-full px-4 font-semibold max-lg:min-h-11"
                                        :aria-label="`Reject ${row.panelName} ${row.chargeName}`"
                                        @click="begin(row, 'reject')"
                                        >Reject</Button
                                    >
                                    <Button
                                        v-if="row.mine"
                                        type="button"
                                        variant="outline"
                                        class="h-9 rounded-full px-4 font-semibold max-lg:min-h-11"
                                        :aria-label="`Withdraw ${row.panelName} ${row.chargeName}`"
                                        @click="begin(row, 'withdraw')"
                                        >Withdraw</Button
                                    >
                                </template>
                                <Button
                                    v-else-if="
                                        canPropose &&
                                        (row.status === 'rejected' ||
                                            row.status === 'withdrawn')
                                    "
                                    type="button"
                                    variant="outline"
                                    class="h-9 rounded-full px-4 font-semibold max-lg:min-h-11"
                                    @click="proposeAgain(row)"
                                    >Propose again</Button
                                >
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <CompactPagination
                v-if="tab === 'decided' && decidedPagination.total > 0"
                :current-page="decidedPagination.page"
                :last-page="decidedPagination.lastPage"
                :total="decidedPagination.total"
                @change="turnPage"
            />
        </section>

        <Dialog
            v-if="canPropose"
            :open="proposing"
            @update:open="!form.busy && (proposing = $event)"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[640px]">
                <DialogTitle>Propose a Panel price</DialogTitle>
                <ConfirmHero
                    label="Panel price"
                    value="New price"
                    detail="Pick a Panel and a charge to see its current price"
                />
                <form data-testid="propose-form" @submit.prevent="propose">
                    <div class="form-panel">
                        <DialogDescription
                            >Pick a Panel and a charge to see its current price
                            and history.</DialogDescription
                        >
                        <p
                            v-for="message in errorMessages"
                            :key="message"
                            :class="
                                message.startsWith('The price changed')
                                    ? 'bg-warning-wash text-warning-strong'
                                    : 'bg-destructive/10 text-destructive'
                            "
                            class="rounded-xl px-3 py-2 text-sm"
                            role="alert"
                        >
                            {{ message }}
                        </p>
                        <div class="grid items-start gap-3 sm:grid-cols-2">
                            <label
                                class="grid min-w-0 gap-1 text-[13px] font-medium"
                            >
                                <span>Panel *</span>
                                <select
                                    v-model="form.book"
                                    :class="box"
                                    @change="loadSelection"
                                >
                                    <option value="">Choose a Panel</option>
                                    <option
                                        v-for="b in panels"
                                        :key="b.id"
                                        :value="b.id"
                                    >
                                        {{ b.name }}
                                    </option>
                                </select>
                                <span
                                    v-if="selection && !selection.hasPriceList"
                                    class="text-xs font-normal text-muted-foreground"
                                    data-testid="no-price-list"
                                    >{{ noPriceListNote }}</span
                                >
                            </label>
                            <label
                                class="grid min-w-0 gap-1 text-[13px] font-medium"
                            >
                                <span>Charge *</span>
                                <select
                                    v-model="form.charge"
                                    :class="box"
                                    @change="loadSelection"
                                >
                                    <option value="">Choose a charge</option>
                                    <option
                                        v-for="c in charges"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ c.name }} ({{ c.code }})
                                    </option>
                                </select>
                            </label>
                        </div>
                        <section
                            v-if="selection && form.book && form.charge"
                            aria-label="Current Panel price"
                            class="space-y-2 rounded-[12px] bg-[#f5f6f8] px-3.5 py-3 text-[13.5px] dark:bg-white/5"
                            data-testid="current-price"
                        >
                            <p>
                                Current Panel price:
                                <strong class="tabular-nums">{{
                                    selection.currentAmountSen === null
                                        ? 'No price yet'
                                        : myr(selection.currentAmountSen)
                                }}</strong>
                            </p>
                            <p
                                v-if="change"
                                class="tabular-nums"
                                data-testid="price-change-line"
                            >
                                {{ myr(change.before) }} →
                                {{ myr(priceSen ?? 0) }} ({{ sign(change.diff)
                                }}{{ myr(Math.abs(change.diff))
                                }}<template v-if="change.pct !== null"
                                    >, {{ sign(change.diff)
                                    }}{{
                                        Math.abs(change.pct).toFixed(1)
                                    }}%</template
                                >)
                            </p>
                            <p
                                v-if="change?.large"
                                class="rounded-[8px] bg-warning-wash px-2.5 py-1.5 text-warning-strong"
                            >
                                Large change. Check the agreement reference.
                            </p>
                            <ul
                                v-if="selection.history.length"
                                class="space-y-1 border-t pt-2 text-[12.5px] text-muted-foreground"
                                aria-label="Price history"
                            >
                                <li
                                    v-for="h in selection.history"
                                    :key="h.version"
                                    class="flex justify-between gap-2"
                                >
                                    <span
                                        >Version {{ h.version }} · from
                                        {{ h.effectiveLabel
                                        }}<template v-if="h.scheduled">
                                            (scheduled)</template
                                        ></span
                                    >
                                    <span class="tabular-nums">{{
                                        myr(h.amountSen)
                                    }}</span>
                                </li>
                            </ul>
                        </section>
                        <div class="grid items-start gap-3 sm:grid-cols-2">
                            <label
                                class="grid min-w-0 gap-1 text-[13px] font-medium"
                            >
                                <span>New price (RM) *</span>
                                <Input
                                    v-model="form.price"
                                    inputmode="decimal"
                                    autocomplete="off"
                                    placeholder="0.00"
                                    class="tabular-nums"
                                    :class="box"
                                    :aria-invalid="
                                        errors.amount_sen ? 'true' : undefined
                                    "
                                />
                            </label>
                            <label
                                class="grid min-w-0 gap-1 text-[13px] font-medium"
                            >
                                <span>Agreement reference *</span>
                                <Input
                                    v-model="form.reference"
                                    maxlength="120"
                                    autocomplete="off"
                                    :class="box"
                                    :aria-invalid="
                                        errors.agreement_reference
                                            ? 'true'
                                            : undefined
                                    "
                                />
                                <span
                                    class="text-xs font-normal text-muted-foreground"
                                    >{{
                                        errors.agreement_reference ||
                                        'Plain text, 3 to 120 characters. Do not enter patient details.'
                                    }}</span
                                >
                            </label>
                            <div
                                class="grid min-w-0 gap-1 text-[13px] font-medium"
                            >
                                <label for="price-start-date"
                                    >Starts on *</label
                                >
                                <DateField
                                    id="price-start-date"
                                    v-model="form.date"
                                    look="box"
                                />
                                <span
                                    v-if="datePast"
                                    class="text-xs font-normal text-destructive"
                                    >{{ 'Choose today or a later date.' }}</span
                                >
                                <span
                                    class="text-xs font-normal text-muted-foreground"
                                    >{{ branch.name }} time ({{
                                        branch.timezone
                                    }}). If the start has already passed when it
                                    is approved, the price starts at
                                    approval.</span
                                >
                            </div>
                            <label
                                class="grid min-w-0 content-start gap-1 text-[13px] font-medium"
                            >
                                <span>Time</span>
                                <Input
                                    v-model="form.time"
                                    type="time"
                                    :class="box"
                                />
                            </label>
                        </div>
                        <p
                            v-if="missing"
                            class="text-[13px] text-muted-foreground"
                            data-testid="propose-missing"
                        >
                            {{ missing }}
                        </p>
                        <div class="form-more">
                            <Button
                                v-if="stale"
                                type="button"
                                variant="outline"
                                @click="loadSelection"
                                >Propose again</Button
                            >
                        </div>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.busy"
                            @click="proposing = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="!canSubmit">{{
                            form.busy ? 'Proposing…' : 'Propose price change'
                        }}</Button>
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <Dialog
            :open="open?.kind === 'reject'"
            @update:open="!$event && close()"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                v-if="open"
            >
                <DialogTitle>Reject this price change?</DialogTitle>
                <ConfirmHero
                    :label="`${open.row.panelName} · ${open.row.chargeName}`"
                    :value="myr(open.row.newAmountSen)"
                    :detail="`From ${open.row.effectiveLabel} · the Panel Officer sees your reason`"
                    destructive
                />
                <form @submit.prevent="act">
                    <div class="form-panel">
                        <DialogDescription
                            >The Panel Officer sees your
                            reason.</DialogDescription
                        >
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Reason *</span>
                            <select v-model="rejectReason" :class="box">
                                <option value="" disabled>
                                    Choose a reason
                                </option>
                                <option
                                    v-for="(label, code) in rejectReasons"
                                    :key="code"
                                    :value="code"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>{{
                                rejectReason === 'other'
                                    ? 'Note *'
                                    : 'Note (optional)'
                            }}</span>
                            <Textarea
                                v-model="rejectNote"
                                maxlength="200"
                                rows="3"
                                class="rounded-[10px]! !border-[1px] border-0 border-[#d2d2d7] text-[15px] dark:border-white/15"
                            />
                            <span
                                v-if="errors.note || errors.reason_code"
                                role="alert"
                                class="text-xs font-normal text-destructive"
                                >{{ errors.note || errors.reason_code }}</span
                            >
                        </label>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="acting"
                            @click="close"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="acting || rejectReason === ''"
                            >Reject</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <OperationalConfirmDialog
            :open="open?.kind === 'approve'"
            title="Approve this price change?"
            :description="approveText"
            :hero="priceHero"
            confirm-label="Approve"
            processing-label="Approving…"
            :processing="acting"
            @update:open="!$event && close()"
            @confirm="act"
        />
        <OperationalConfirmDialog
            :open="open?.kind === 'withdraw'"
            title="Withdraw this proposal?"
            description="Nothing changes in the Panel price."
            :hero="priceHero"
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
            destructive
            :processing="acting"
            @update:open="!$event && close()"
            @confirm="act"
        />
        <OperationalConfirmDialog
            :open="bulkOpen && selectedRows.length > 0"
            title="Approve the selected price changes?"
            :hero="{
                label: 'Panel prices',
                value: `${selectedRows.length} price ${selectedRows.length === 1 ? 'change' : 'changes'}`,
                detail: [...new Set(selectedRows.map((r) => r.panelName))].join(
                    ' · ',
                ),
            }"
            description="Each one is checked on its own. Any that cannot be approved are skipped. Review the refreshed lists and reasons after approval."
            confirm-label="Confirm approval"
            processing-label="Approving…"
            :processing="bulkActing"
            @update:open="bulkOpen = $event"
            @confirm="approveSelected"
        />
    </main>
</template>
