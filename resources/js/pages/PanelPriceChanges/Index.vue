<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { OperationalTabs } from '@/components/ui/tabs';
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

type Tab = 'propose' | 'waiting' | 'decided';
const tab = ref<Tab>(props.canPropose ? 'propose' : 'waiting');
const tabs = computed(() => [
    ...(props.canPropose
        ? [{ id: 'propose' as Tab, label: 'Propose a change' }]
        : []),
    // Owner rule: a count on a pill is a solid blue badge (OperationalTabs' pill variant draws it).
    {
        id: 'waiting' as Tab,
        label: 'Waiting for approval',
        count: props.waitingCount,
    },
    { id: 'decided' as Tab, label: 'Decided' },
]);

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
                tab.value = props.canApprove ? 'waiting' : 'propose';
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
    tab.value = 'propose';
    loadSelection();
};

const stale = computed(() =>
    errorMessages.value.some((m) => m.startsWith('The price changed')),
);

// One open action per row: approve, reject or withdraw.
const open = ref<{
    id: string;
    kind: 'approve' | 'reject' | 'withdraw';
} | null>(null);
const rejectReason = ref('');
const rejectNote = ref('');
const acting = ref(false);

const begin = (row: Proposal, kind: 'approve' | 'reject' | 'withdraw') => {
    open.value = { id: row.id, kind };
    rejectReason.value = '';
    rejectNote.value = '';
    nextTick(() => {
        const first = document.getElementById(
            kind === 'reject' ? `reason-${row.id}` : `confirm-${row.id}`,
        );

        first?.closest('form')?.scrollIntoView({ block: 'center' });
        first?.focus();
    });
};

const cancel = (row: Proposal) => {
    const kind = open.value?.kind;

    open.value = null;
    nextTick(() => document.getElementById(`start-${row.id}-${kind}`)?.focus());
};

const act = (row: Proposal) => {
    if (open.value === null || acting.value) {
        return;
    }

    const kind = open.value.kind;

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
const statusDot = (status: Proposal['status']) =>
    ({
        proposed: 'bg-warning',
        approved: 'bg-success',
        rejected: 'bg-destructive',
        withdrawn: 'bg-muted-foreground',
    })[status];

const turnPage = (value: number) =>
    router.get(
        '/panel-price-changes',
        value > 1 ? { decided_page: value } : {},
        { preserveScroll: true, replace: true },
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
        <p class="text-[13px] text-muted-foreground">
            A Panel Officer proposes a Panel price and someone else approves it.
            A new price applies to bills built on or after its start time; bills
            already built keep their price. Self-pay prices are not changed
            here.
        </p>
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

        <!-- The pill variant carries its own SlidingPill; the grey track around it is set here. -->
        <OperationalTabs
            variant="pill"
            class="w-fit max-w-full rounded-full bg-muted p-0.75"
            :model-value="tab"
            label="Panel price changes"
            :tabs="
                tabs.map((item) => ({
                    value: item.id,
                    label: item.label,
                    count: 'count' in item ? item.count : undefined,
                }))
            "
            @update:model-value="(value) => (tab = value as Tab)"
        />

        <!-- Page review 114, layout A (owner, 9 Dec 2026): the fields on the left, the current price, its history and
             the change being proposed on the right. -->
        <form
            v-if="tab === 'propose' && canPropose"
            class="grid items-start gap-4 rounded-2xl bg-card p-4 shadow-card lg:grid-cols-[minmax(0,1fr)_20rem] dark:ring-1 dark:ring-white/5"
            data-testid="propose-form"
            @submit.prevent="propose"
        >
            <div class="grid min-w-0 gap-3">
                <h2 class="text-base font-semibold">Propose a Panel price</h2>
                <div class="grid min-w-0 gap-1 text-[13px] font-medium">
                    <span id="pc-panel-label">Panel *</span>
                    <OperationalSelect
                        :model-value="form.book"
                        :options="[
                            { value: '', label: 'Choose a Panel' },
                            ...panels.map((b) => ({
                                value: b.id,
                                label: b.name,
                            })),
                        ]"
                        label="Panel"
                        labelledby="pc-panel-label"
                        trigger-class="h-9 w-full min-w-0"
                        @update:model-value="
                            (value) => {
                                form.book = String(value);
                                loadSelection();
                            }
                        "
                    />
                    <span
                        v-if="selection && !selection.hasPriceList"
                        class="text-xs font-normal text-muted-foreground"
                        data-testid="no-price-list"
                        >{{ noPriceListNote }}</span
                    >
                </div>
                <div class="grid min-w-0 gap-1 text-[13px] font-medium">
                    <span id="pc-charge-label">Charge *</span>
                    <OperationalSelect
                        :model-value="form.charge"
                        :options="[
                            { value: '', label: 'Choose a charge' },
                            ...charges.map((c) => ({
                                value: c.id,
                                label: `${c.name} (${c.code})`,
                            })),
                        ]"
                        label="Charge"
                        labelledby="pc-charge-label"
                        trigger-class="h-9 w-full min-w-0"
                        @update:model-value="
                            (value) => {
                                form.charge = String(value);
                                loadSelection();
                            }
                        "
                    />
                </div>
                <div class="grid items-start gap-3 sm:grid-cols-2">
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>New price (RM) *</span>
                        <Input
                            v-model="form.price"
                            inputmode="decimal"
                            autocomplete="off"
                            placeholder="0.00"
                            class="tabular-nums"
                            :aria-invalid="
                                errors.amount_sen ? 'true' : undefined
                            "
                        />
                        <span
                            v-if="errors.amount_sen"
                            class="text-xs font-normal text-destructive"
                            >{{ errors.amount_sen }}</span
                        >
                    </label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Agreement reference *</span>
                        <Input
                            v-model="form.reference"
                            maxlength="120"
                            autocomplete="off"
                            :aria-invalid="
                                errors.agreement_reference ? 'true' : undefined
                            "
                        />
                        <span
                            :class="
                                errors.agreement_reference
                                    ? 'text-xs font-normal text-destructive'
                                    : 'text-xs font-normal text-muted-foreground'
                            "
                            >{{
                                errors.agreement_reference ||
                                'Plain text, 3 to 120 characters. Do not enter patient details.'
                            }}</span
                        >
                    </label>
                </div>
                <div class="grid items-start gap-3 sm:grid-cols-2">
                    <div class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <label for="price-start-date">Starts on *</label>
                        <DateField id="price-start-date" v-model="form.date" />
                        <span class="text-xs font-normal text-muted-foreground"
                            >{{ branch.name }} time ({{
                                branch.timezone
                            }})</span
                        >
                        <span
                            v-if="datePast"
                            class="text-xs font-normal text-destructive"
                            >{{ 'Choose today or a later date.' }}</span
                        >
                        <span
                            v-else-if="errors.effective_date"
                            class="text-xs font-normal text-destructive"
                            >{{ errors.effective_date }}</span
                        >
                    </div>
                    <label
                        class="grid min-w-0 content-start gap-1 text-[13px] font-medium"
                    >
                        <span>Time</span>
                        <Input v-model="form.time" type="time" />
                    </label>
                </div>
                <p class="text-xs text-muted-foreground">
                    If the start has already passed when it is approved, the
                    price starts at approval.
                </p>
                <p
                    v-if="missing"
                    class="text-sm text-muted-foreground"
                    data-testid="propose-missing"
                >
                    {{ missing }}
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        type="submit"
                        class="rounded-full px-[22px] font-semibold max-sm:min-h-11"
                        :disabled="!canSubmit"
                    >
                        {{ form.busy ? 'Proposing…' : 'Propose price change' }}
                    </Button>
                    <Button
                        v-if="stale"
                        type="button"
                        variant="outline"
                        class="max-sm:min-h-11"
                        @click="loadSelection"
                        >Propose again</Button
                    >
                </div>
            </div>

            <section
                aria-label="Current Panel price"
                class="grid min-w-0 gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 text-sm dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))]"
                data-testid="current-price"
            >
                <template v-if="selection">
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Current price
                        </p>
                        <p class="text-[22px] font-semibold tabular-nums">
                            {{
                                selection.currentAmountSen === null
                                    ? 'No price yet'
                                    : myr(selection.currentAmountSen)
                            }}
                        </p>
                    </div>
                    <p
                        v-if="change"
                        class="rounded-xl bg-card/70 px-3 py-2 tabular-nums"
                        data-testid="price-change-line"
                    >
                        {{ myr(change.before) }} → {{ myr(priceSen ?? 0) }} ({{
                            sign(change.diff)
                        }}{{ myr(Math.abs(change.diff))
                        }}<template v-if="change.pct !== null"
                            >, {{ sign(change.diff)
                            }}{{ Math.abs(change.pct).toFixed(1) }}%</template
                        >)
                    </p>
                    <p
                        v-if="change?.large"
                        class="flex items-center gap-2 rounded-xl bg-warning-wash px-3 py-2 text-warning-strong"
                    >
                        <span
                            class="size-2 shrink-0 rounded-full bg-warning"
                            aria-hidden="true"
                        />
                        Large change. Check the agreement reference.
                    </p>
                    <ul
                        v-if="selection.history.length"
                        class="space-y-1 text-xs text-muted-foreground"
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
                </template>
                <p v-else class="text-muted-foreground">
                    Pick a Panel and a charge to see its current price and
                    history.
                </p>
            </section>
        </form>

        <template v-if="tab === 'waiting' || tab === 'decided'">
            <div
                v-if="tab === 'waiting' && canApprove && selectable.length > 0"
                class="space-y-2 rounded-2xl bg-card p-4 text-sm shadow-card dark:ring-1 dark:ring-white/5"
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
                        class="min-h-11 rounded-full px-[22px] font-semibold"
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
                <div
                    v-if="bulkOpen && selectedRows.length > 0"
                    class="space-y-2 rounded-xl bg-muted/50 p-3"
                    role="group"
                    aria-label="Confirm approval of the selected price changes"
                >
                    <p>
                        Approve {{ selectedRows.length }} price
                        {{ selectedRows.length === 1 ? 'change' : 'changes' }}?
                        Each one is checked on its own. Any that cannot be
                        approved are skipped. Review the refreshed lists and
                        reasons after approval.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            class="min-h-11"
                            :disabled="bulkActing"
                            @click="approveSelected"
                            >Confirm approval</Button
                        >
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11"
                            :disabled="bulkActing"
                            @click="bulkOpen = false"
                            >Cancel</Button
                        >
                    </div>
                </div>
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
            <ul
                v-else
                class="grid gap-2"
                :aria-label="
                    tab === 'waiting'
                        ? 'Waiting proposals'
                        : 'Decided proposals'
                "
            >
                <li
                    v-for="row in tab === 'waiting' ? waiting : decided"
                    :key="row.id"
                    class="space-y-2 rounded-2xl bg-card p-4 text-sm shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <label
                        v-if="tab === 'waiting' && canApprove && !row.mine"
                        class="flex min-h-11 items-center gap-2 text-xs"
                    >
                        <input
                            type="checkbox"
                            class="size-5"
                            :checked="selected.includes(row.id)"
                            :aria-label="`Select ${row.panelName} ${row.chargeName}`"
                            @change="toggleRow(row)"
                        />
                        Select for approval
                    </label>
                    <div
                        class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1"
                    >
                        <div class="min-w-0 space-y-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="min-w-0 font-medium wrap-anywhere"
                                    >{{ row.panelName }} ·
                                    {{ row.chargeName }}</span
                                >
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="statusChip(row.status)"
                                >
                                    <span
                                        class="size-2 shrink-0 rounded-full"
                                        :class="statusDot(row.status)"
                                        aria-hidden="true"
                                    />
                                    {{ statusWord(row.status) }}
                                </span>
                            </p>
                            <p
                                class="text-xs wrap-anywhere text-muted-foreground"
                            >
                                Starts {{ row.effectiveLabel }} · Reference:
                                {{ row.reference }} · Proposed by
                                {{ row.proposedBy }}, {{ row.proposedAtLabel }}
                            </p>
                            <p
                                v-if="row.decidedBy"
                                class="text-xs wrap-anywhere text-muted-foreground"
                            >
                                By {{ row.decidedBy }}, {{ row.decidedAtLabel
                                }}<template v-if="row.reasonLabel">
                                    · {{ row.reasonLabel }}</template
                                ><template
                                    v-if="
                                        row.status === 'approved' &&
                                        row.appliedLabel
                                    "
                                >
                                    · applies from
                                    {{ row.appliedLabel }}</template
                                >
                            </p>
                        </div>
                        <div class="sm:text-right">
                            <strong class="text-lg tabular-nums"
                                ><template v-if="row.oldAmountSen !== null"
                                    >{{ myr(row.oldAmountSen) }} → </template
                                >{{ myr(row.newAmountSen) }}</strong
                            >
                            <p
                                v-if="changeOf(row)"
                                class="text-xs text-muted-foreground tabular-nums"
                                data-testid="row-change"
                            >
                                Change: {{ sign(changeOf(row)!.diff)
                                }}{{ myr(Math.abs(changeOf(row)!.diff))
                                }}<template v-if="changeOf(row)!.pct !== null"
                                    >, {{ sign(changeOf(row)!.diff)
                                    }}{{
                                        pctText(changeOf(row)!.pct!)
                                    }}%</template
                                >
                            </p>
                        </div>
                    </div>
                    <p
                        v-if="row.status === 'proposed' && changeOf(row)?.large"
                        class="flex items-center gap-2 rounded-xl bg-warning-wash px-3 py-2 text-xs text-warning-strong"
                    >
                        <span
                            class="size-2 shrink-0 rounded-full bg-warning"
                            aria-hidden="true"
                        />
                        Large change. Check the agreement reference.
                    </p>
                    <p
                        v-if="row.status === 'proposed' && row.effectivePassed"
                        class="text-xs text-muted-foreground"
                    >
                        Start has passed: takes effect at approval.
                    </p>
                    <template v-if="row.status === 'proposed'">
                        <p
                            v-if="row.mine"
                            class="text-xs text-muted-foreground"
                        >
                            You proposed this. Someone else must decide.
                        </p>
                        <div
                            v-if="open?.id !== row.id"
                            class="flex flex-wrap gap-2"
                        >
                            <Button
                                v-if="canApprove && !row.mine"
                                type="button"
                                class="min-h-11 rounded-full px-5"
                                :id="`start-${row.id}-approve`"
                                @click="begin(row, 'approve')"
                                >Approve</Button
                            >
                            <Button
                                v-if="canApprove && !row.mine"
                                type="button"
                                variant="outline"
                                class="min-h-11 rounded-full px-5"
                                :id="`start-${row.id}-reject`"
                                @click="begin(row, 'reject')"
                                >Reject</Button
                            >
                            <Button
                                v-if="row.mine"
                                type="button"
                                variant="outline"
                                class="min-h-11 rounded-full px-5"
                                :id="`start-${row.id}-withdraw`"
                                @click="begin(row, 'withdraw')"
                                >Withdraw</Button
                            >
                        </div>
                        <form
                            v-else
                            class="grid max-w-xl gap-3 rounded-xl bg-muted/50 p-3"
                            @submit.prevent="act(row)"
                        >
                            <p v-if="open.kind === 'approve'" class="text-sm">
                                Approve {{ row.panelName }} ·
                                {{ row.chargeName }}:
                                <template v-if="row.oldAmountSen !== null"
                                    >{{ myr(row.oldAmountSen) }} → </template
                                >{{ myr(row.newAmountSen) }}, starting
                                {{ row.effectiveLabel }}.
                                <template v-if="changeOf(row)?.large"
                                    ><strong class="text-warning-strong"
                                        >Large change{{
                                            changeOf(row)!.pct !== null
                                                ? ` (${sign(changeOf(row)!.diff)}${pctText(changeOf(row)!.pct!)}%)`
                                                : ''
                                        }}.</strong
                                    >
                                    Check the agreement reference.
                                </template>
                                <template v-if="row.effectivePassed"
                                    >This will take effect now, at
                                    approval.</template
                                >
                            </p>
                            <template v-else-if="open.kind === 'reject'">
                                <div class="grid gap-1 text-[13px] font-medium">
                                    <span :id="`reason-label-${row.id}`"
                                        >Reason *</span
                                    >
                                    <OperationalSelect
                                        :id="`reason-${row.id}`"
                                        v-model="rejectReason"
                                        :options="
                                            Object.entries(rejectReasons).map(
                                                ([code, label]) => ({
                                                    value: code,
                                                    label,
                                                }),
                                            )
                                        "
                                        label="Reason"
                                        :labelledby="`reason-label-${row.id}`"
                                        placeholder="Choose a reason"
                                        trigger-class="h-9 w-full min-w-0 bg-card"
                                    />
                                </div>
                                <label
                                    class="grid gap-1 text-[13px] font-medium"
                                >
                                    <span>Note (optional)</span>
                                    <Textarea
                                        v-model="rejectNote"
                                        maxlength="200"
                                        rows="2"
                                        class="min-h-16"
                                    />
                                </label>
                            </template>
                            <p v-else class="text-sm">
                                Withdraw this proposal? Nothing changes in the
                                Panel price.
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    :id="`confirm-${row.id}`"
                                    type="submit"
                                    size="sm"
                                    class="max-sm:min-h-11"
                                    :variant="
                                        open.kind === 'reject'
                                            ? 'destructive'
                                            : 'default'
                                    "
                                    :disabled="
                                        acting ||
                                        (open.kind === 'reject' &&
                                            rejectReason === '')
                                    "
                                >
                                    {{
                                        open.kind === 'approve'
                                            ? 'Confirm approval'
                                            : open.kind === 'reject'
                                              ? 'Confirm rejection'
                                              : 'Confirm withdrawal'
                                    }}
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="max-sm:min-h-11"
                                    :disabled="acting"
                                    @click="cancel(row)"
                                    >Cancel</Button
                                >
                            </div>
                        </form>
                    </template>
                    <Button
                        v-else-if="
                            canPropose &&
                            (row.status === 'rejected' ||
                                row.status === 'withdrawn')
                        "
                        type="button"
                        variant="outline"
                        size="sm"
                        class="max-sm:min-h-11"
                        @click="proposeAgain(row)"
                        >Propose again</Button
                    >
                </li>
            </ul>
            <CompactPagination
                v-if="tab === 'decided' && decidedPagination.total > 0"
                :current-page="decidedPagination.page"
                :last-page="decidedPagination.lastPage"
                :total="decidedPagination.total"
                @change="turnPage"
            />
        </template>
    </main>
</template>
