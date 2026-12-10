<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubLinks from '@/components/inventory/InventoryHubLinks.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { StatusBadge } from '@/components/ui/status';
import { requestJson } from '@/lib/json-client';

// STK-25: a recall blocks named batches of one SKU at every branch at once. It moves no stock.
type Where = {
    branch: string;
    location: string;
    returns: boolean;
    batchNumber: string;
    skuCode: string;
    stockUnit: string;
    quantity: string;
};
type Recall = {
    publicId: string;
    medicine: string;
    skuCode: string;
    stockUnit: string;
    reason: string;
    reference: string | null;
    status: 'active' | 'lifted';
    lockVersion: number;
    note: string | null;
    startedBy: string;
    startedOn: string;
    startedByYou: boolean;
    liftedBy: string | null;
    liftedOn: string | null;
    liftReason: string | null;
    liftNote: string | null;
    batches: { key: string; batchNumber: string; expiry: string | null }[];
    whereIs: Where[];
};
type BatchOption = {
    publicId: string;
    batchNumber: string;
    expiry: string | null;
    recalled: boolean;
    onHand: { branch: string; quantity: string }[];
};

const props = defineProps<{
    recalls: {
        expectedBranchId: number;
        branchName: string;
        tab: 'active' | 'lifted';
        can: {
            start: boolean;
            lift: boolean;
            writeOff: boolean;
            returnToSupplier: boolean;
        };
        allBranches: boolean;
        counts: { active: number; lifted: number };
        recalls: {
            page: number;
            lastPage: number;
            total: number;
            rows: Recall[];
        };
    };
}>();

const reasons: Record<string, string> = {
    supplier_recall: 'Supplier recall',
    regulator_notice: 'Regulator notice',
    quality_issue: 'Quality issue',
    other: 'Other',
};
const liftReasons: Record<string, string> = {
    supplier_cleared: 'Supplier cleared the batch',
    recall_withdrawn: 'Recall withdrawn',
    recalled_in_error: 'Recalled in error',
    other: 'Other',
};

const visit = (query: Record<string, string | number>) =>
    router.get('/inventory/recalls', query, {
        preserveScroll: true,
        preserveState: true,
    });

// Errors with no field of their own show at the top of the open dialog.
const generalError = (bag: Record<string, string>, fields: string[]) =>
    Object.entries(bag).find(([key]) => !fields.includes(key))?.[1] ?? null;

// Start a recall.
const startOpen = ref(false);
const start = reactive({
    sku: '' as string | number,
    batches: [] as string[],
    reason: '',
    reference: '',
    note: '',
    key: crypto.randomUUID(),
});
const options = ref<BatchOption[]>([]);
// Daniel: search the SKU's batches instead of a long list; at most 10 shown, ticked ones stay as chips.
const batchSearch = ref('');
const BATCH_CAP = 10;
const matchingOptions = computed(() => {
    const term = batchSearch.value.trim().toLowerCase();

    return term
        ? options.value.filter((o) =>
              o.batchNumber.toLowerCase().includes(term),
          )
        : options.value;
});
const visibleOptions = computed(() =>
    matchingOptions.value.slice(0, BATCH_CAP),
);
const selectedOptions = computed(() =>
    options.value.filter((o) => start.batches.includes(o.publicId)),
);
const unselect = (publicId: string) =>
    (start.batches = start.batches.filter((id) => id !== publicId));
const optionsError = ref('');
const startErrors = ref<Record<string, string>>({});
const busy = ref(false);
let batchRequest = 0;
watch(
    () => start.sku,
    async (sku) => {
        const request = ++batchRequest;
        start.batches = [];
        batchSearch.value = '';
        options.value = [];
        optionsError.value = '';

        if (!sku) {
            return;
        }

        try {
            const response = await requestJson<{ data: BatchOption[] }>(
                `/inventory/recalls/batches?sku=${encodeURIComponent(String(sku))}`,
            );

            // A slower answer for an SKU chosen earlier is ignored.
            if (request === batchRequest) {
                options.value = response.data;
            }
        } catch {
            if (request !== batchRequest) {
                return;
            }

            optionsError.value =
                'The batches could not be loaded. Choose the SKU again.';
        }
    },
);
const openStart = () => {
    start.sku = '';
    start.batches = [];
    start.reason = '';
    start.reference = '';
    start.note = '';
    start.key = crypto.randomUUID();
    startErrors.value = {};
    startOpen.value = true;
};
// An error goes away as soon as its field is changed.
watch(
    () => start.batches.length,
    () => delete startErrors.value.batch_public_ids,
);
watch(
    () => start.reason,
    () => {
        delete startErrors.value.reason;
        delete startErrors.value.note;
    },
);
watch(
    () => start.note,
    () => delete startErrors.value.note,
);
watch(
    () => start.sku,
    () => delete startErrors.value.sku_public_id,
);
const startFields = [
    'sku_public_id',
    'batch_public_ids',
    'reason',
    'reference',
    'note',
];
const submitStart = () => {
    startErrors.value = {};

    if (!start.sku) {
        startErrors.value.sku_public_id = 'Choose the SKU.';
    }

    if (!start.batches.length) {
        startErrors.value.batch_public_ids = 'Tick at least one batch.';
    }

    if (!start.reason) {
        startErrors.value.reason = 'Choose a reason.';
    } else if (start.reason === 'other' && !start.note.trim()) {
        startErrors.value.note = 'Add a note to explain the recall.';
    }

    if (Object.keys(startErrors.value).length) {
        return;
    }

    router.post(
        '/inventory/recalls',
        {
            expected_branch_id: props.recalls.expectedBranchId,
            idempotency_key: start.key,
            sku_public_id: start.sku,
            batch_public_ids: start.batches,
            reason: start.reason,
            reference: start.reference.trim() || null,
            note: start.note.trim() || null,
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => (startOpen.value = false),
            onError: (bag) => {
                startErrors.value = bag as Record<string, string>;
                start.key = crypto.randomUUID();
            },
        },
    );
};
const startGeneral = computed(() =>
    generalError(startErrors.value, startFields),
);

// Lift a recall.
const lifting = ref<Recall | null>(null);
const lift = reactive({ reason: '', note: '', key: crypto.randomUUID() });
const liftErrors = ref<Record<string, string>>({});
watch(
    () => lift.reason,
    () => {
        delete liftErrors.value.reason;
        delete liftErrors.value.note;
    },
);
watch(
    () => lift.note,
    () => delete liftErrors.value.note,
);
const openLift = (recall: Recall) => {
    lift.reason = '';
    lift.note = '';
    lift.key = crypto.randomUUID();
    liftErrors.value = {};
    lifting.value = recall;
};
const submitLift = () => {
    const recall = lifting.value;

    if (!recall) {
        return;
    }

    liftErrors.value = {};

    if (!lift.reason) {
        liftErrors.value.reason = 'Choose a reason.';
    } else if (lift.reason === 'other' && !lift.note.trim()) {
        liftErrors.value.note =
            'Add a note to explain why the recall is lifted.';
    }

    if (Object.keys(liftErrors.value).length) {
        return;
    }

    router.post(
        `/inventory/recalls/${recall.publicId}/lift`,
        {
            expected_branch_id: props.recalls.expectedBranchId,
            lock_version: recall.lockVersion,
            retry_key: lift.key,
            reason: lift.reason,
            note: lift.note.trim() || null,
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => (lifting.value = null),
            onError: (bag) =>
                (liftErrors.value = bag as Record<string, string>),
        },
    );
};
const liftGeneral = computed(
    () =>
        generalError(liftErrors.value, ['reason', 'note', 'retry_key']) ??
        liftErrors.value.retry_key ??
        null,
);
const batchWord = (n: number) => (n === 1 ? '1 batch' : `${n} batches`);
// "N batches at M branches will be blocked": M counts the places holding the ticked batches now.
const startSummary = computed(() => {
    const places = new Set(
        selectedOptions.value.flatMap((o) => o.onHand.map((h) => h.branch)),
    ).size;

    return places
        ? `${batchWord(start.batches.length)} at ${places === 1 ? '1 branch' : `${places} branches`} will be blocked.`
        : `${batchWord(start.batches.length)} will be blocked. None is on hand now.`;
});
const liftBatches = computed(() => {
    const names = lifting.value?.batches.map((b) => b.batchNumber) ?? [];

    return names.length > 3
        ? batchWord(names.length)
        : `${names.length === 1 ? 'Batch' : 'Batches'} ${names.join(', ')}`;
});
// Page review 56 (owner pick 9 Dec 2026, layout B): Active and Lifted are count tiles, like page 55.
const tabs = computed(() => [
    {
        value: 'active' as const,
        label: 'Active',
        count: props.recalls.counts.active,
        hint: 'Batches blocked at every branch',
    },
    {
        value: 'lifted' as const,
        label: 'Lifted',
        count: props.recalls.counts.lifted,
        hint: 'Batches usable again',
    },
]);
const aboutOpen = ref(false);
// CL3: the recall shown beside the list from xl (browser state only); the first one until another is chosen.
const selectedId = ref<string | null>(null);
const selectedRecall = computed(
    () =>
        props.recalls.recalls.rows.find(
            (recall) => recall.publicId === selectedId.value,
        ) ??
        props.recalls.recalls.rows[0] ??
        null,
);
// On a phone the chosen recall sits below the list, so bring it into view after a tap.
const choose = (id: string) => {
    selectedId.value = id;

    if (!window.matchMedia('(min-width: 1024px)').matches) {
        nextTick(() =>
            document
                .querySelector('[data-testid="recall-card"]:not(.hidden)')
                ?.scrollIntoView({ behavior: 'smooth', block: 'start' }),
        );
    }
};
</script>

<template>
    <Head title="Recalls" />
    <main class="w-full space-y-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6">
        <PageHeader
            class="text-base"
            title="Safety"
            :description="recalls.branchName"
        >
            <template #actions>
                <InventoryHubLinks current="safety" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="safety" current="recalls" />

        <section
            class="flex flex-col gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Recall status"
            data-testid="recalls-hero"
        >
            <div
                class="grid grid-cols-1 items-stretch gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:gap-3"
            >
                <div
                    class="contents"
                    role="radiogroup"
                    aria-label="Recall status"
                    data-testid="recall-tiles"
                >
                    <button
                        v-for="tile in tabs"
                        :key="tile.value"
                        type="button"
                        role="radio"
                        :aria-checked="recalls.tab === tile.value"
                        class="flex w-full min-w-0 cursor-pointer flex-col gap-0.5 rounded-xl px-3 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            recalls.tab === tile.value
                                ? 'bg-card ring-2 ring-primary/60'
                                : 'bg-card/70 hover:bg-card'
                        "
                        @click="visit({ tab: tile.value })"
                    >
                        <span
                            class="flex items-center gap-1.5 font-semibold whitespace-nowrap"
                            >{{ tile.label
                            }}<span
                                class="rounded-full bg-primary px-1.5 text-[11px] leading-[18px] font-semibold text-primary-foreground tabular-nums"
                                >{{ tile.count }}</span
                            ></span
                        >
                        <span class="truncate text-xs text-muted-foreground">{{
                            tile.hint
                        }}</span>
                    </button>
                </div>
                <Button
                    v-if="recalls.can.start"
                    type="button"
                    class="min-h-11 self-center rounded-full px-[22px] font-semibold lg:min-h-9"
                    data-testid="recall-start"
                    @click="openStart"
                    >Start a recall</Button
                >
            </div>
            <button
                type="button"
                class="inline-flex min-h-11 items-center gap-1.5 self-start rounded-full px-2 text-[13px] text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                :aria-expanded="aboutOpen"
                aria-controls="recalls-about"
                @click="aboutOpen = !aboutOpen"
            >
                <Info class="size-4" aria-hidden="true" />
                {{ aboutOpen ? 'Hide' : 'About this page' }}
            </button>
            <div
                v-show="aboutOpen"
                id="recalls-about"
                class="space-y-1 rounded-xl bg-card/70 px-4 py-3 text-[12.5px] text-muted-foreground"
                data-testid="hub-page-note"
            >
                <p>
                    {{
                        `A recall blocks named batches at every branch. It moves no stock. ${recalls.allBranches ? 'Stock is shown for every branch.' : `Stock is shown for ${recalls.branchName}.`}`
                    }}
                </p>
                <p>
                    After a lift the batches can be used again at every branch,
                    unless something else blocks them. A Director starts a
                    recall. A Director or Finance Officer lifts it, never the
                    person who started it.
                </p>
            </div>
        </section>
        <p
            v-if="!recalls.recalls.rows.length"
            class="rounded-2xl bg-card p-6 text-center text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
        >
            {{
                recalls.tab === 'active'
                    ? 'No batch is under a recall.'
                    : 'No recall has been lifted yet.'
            }}
        </p>
        <!-- Page review 56: the list of recalls beside the chosen recall, its stock and its next steps. -->
        <div
            v-else
            class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 lg:grid-cols-[300px_minmax(0,1fr)]"
        >
            <nav
                aria-label="Choose a recall"
                class="flex flex-col rounded-2xl bg-card p-2 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <button
                    v-for="recall in recalls.recalls.rows"
                    :key="recall.publicId"
                    type="button"
                    class="flex min-h-11 w-full items-center gap-2.5 rounded-xl px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        selectedRecall?.publicId === recall.publicId
                            ? 'row-chosen'
                            : 'hover:bg-muted/60'
                    "
                    :aria-pressed="selectedRecall?.publicId === recall.publicId"
                    @click="choose(recall.publicId)"
                >
                    <span class="min-w-0 flex-1">
                        <span
                            class="block break-words"
                            :class="
                                selectedRecall?.publicId === recall.publicId
                                    ? 'font-semibold'
                                    : 'font-medium'
                            "
                            >{{ recall.medicine }}</span
                        >
                        <span class="block text-xs text-muted-foreground"
                            >{{ recall.skuCode }} ·
                            {{ batchWord(recall.batches.length) }}</span
                        >
                    </span>
                    <StatusBadge
                        :status="recall.status"
                        :label="
                            recall.status === 'active' ? 'Recalled' : 'Lifted'
                        "
                        :tone="
                            recall.status === 'active' ? 'danger' : 'neutral'
                        "
                    />
                </button>
            </nav>
            <ul class="min-w-0 space-y-3" aria-label="Recalls">
                <li
                    v-for="recall in recalls.recalls.rows"
                    :key="recall.publicId"
                    class="space-y-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                    :class="{
                        hidden: selectedRecall?.publicId !== recall.publicId,
                    }"
                    data-testid="recall-card"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <h2 class="font-semibold break-words">
                                {{ recall.medicine }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{ recall.skuCode }} ·
                                {{ batchWord(recall.batches.length) }}
                            </p>
                        </div>
                        <StatusBadge
                            :status="recall.status"
                            :label="
                                recall.status === 'active'
                                    ? 'Recalled'
                                    : 'Lifted'
                            "
                            :tone="
                                recall.status === 'active'
                                    ? 'danger'
                                    : 'neutral'
                            "
                        />
                    </div>
                    <ul
                        class="flex flex-wrap gap-2"
                        aria-label="Recalled batches"
                    >
                        <li
                            v-for="batch in recall.batches"
                            :key="batch.key"
                            class="rounded-full bg-muted px-3 py-1 text-[13px]"
                        >
                            {{ batch.batchNumber
                            }}<span
                                v-if="batch.expiry"
                                class="text-muted-foreground"
                            >
                                · exp {{ batch.expiry }}</span
                            >
                        </li>
                    </ul>
                    <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="me-1 inline font-medium">Reason:</dt>
                            <dd class="inline">
                                {{ reasons[recall.reason] ?? recall.reason
                                }}<template v-if="recall.reference">
                                    · {{ recall.reference }}</template
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="me-1 inline font-medium">Started:</dt>
                            <dd class="inline">
                                {{ recall.startedOn }} by {{ recall.startedBy }}
                            </dd>
                        </div>
                        <div v-if="recall.note" class="sm:col-span-2">
                            <dt class="me-1 inline font-medium">Note:</dt>
                            <dd class="inline break-words">
                                {{ recall.note }}
                            </dd>
                        </div>
                        <div
                            v-if="recall.status === 'lifted'"
                            class="sm:col-span-2"
                        >
                            <dt class="me-1 inline font-medium">Lifted:</dt>
                            <dd class="inline">
                                {{ recall.liftedOn }} by {{ recall.liftedBy }} ·
                                {{
                                    liftReasons[recall.liftReason ?? ''] ??
                                    recall.liftReason
                                }}<template v-if="recall.liftNote">
                                    · {{ recall.liftNote }}</template
                                >
                            </dd>
                        </div>
                    </dl>

                    <section
                        v-if="recall.status === 'active'"
                        class="space-y-2"
                        :aria-label="`Where ${recall.medicine} is`"
                    >
                        <h3 class="text-sm font-semibold">Where it is now</h3>
                        <p
                            v-if="!recall.whereIs.length"
                            class="text-sm text-muted-foreground"
                        >
                            No stock of these batches is on hand{{
                                recalls.allBranches
                                    ? ''
                                    : ` at ${recalls.branchName}`
                            }}.
                        </p>
                        <div v-else class="overflow-x-auto">
                            <div
                                class="hidden min-w-[520px] grid-cols-[0.8fr_1.2fr_1.7fr_0.8fr] gap-3 px-1 pb-1.5 text-xs font-medium text-muted-foreground sm:grid"
                                aria-hidden="true"
                            >
                                <span>Branch</span><span>Location</span
                                ><span>Batch</span
                                ><span class="text-right">On hand</span>
                            </div>
                            <ul class="min-w-[520px] divide-y text-sm">
                                <li
                                    v-for="(where, index) in recall.whereIs"
                                    :key="index"
                                    class="grid min-h-11 grid-cols-[0.8fr_1.2fr_1.7fr_0.8fr] items-center gap-3 px-1 py-2"
                                >
                                    <span class="min-w-0 break-words">{{
                                        recalls.allBranches
                                            ? where.branch
                                            : recalls.branchName
                                    }}</span>
                                    <span class="min-w-0 break-words"
                                        >{{ where.location
                                        }}<span
                                            v-if="where.returns"
                                            class="text-muted-foreground"
                                        >
                                            (patient returns)</span
                                        ></span
                                    >
                                    <span class="text-muted-foreground"
                                        >{{ where.skuCode }} ·
                                        {{ where.batchNumber }}</span
                                    >
                                    <span
                                        class="text-right font-semibold tabular-nums"
                                        >{{ where.quantity }}
                                        {{ where.stockUnit }}</span
                                    >
                                </li>
                            </ul>
                        </div>
                    </section>
                    <div
                        class="flex flex-col gap-3 border-t border-border/60 pt-3"
                        data-testid="recall-next-steps"
                    >
                        <template
                            v-if="
                                recalls.can.lift && recall.status === 'active'
                            "
                        >
                            <p
                                v-if="recall.startedByYou"
                                class="text-[12.5px] text-warning"
                            >
                                You started this recall, so another person must
                                lift it.
                            </p>
                            <Button
                                v-else
                                type="button"
                                class="min-h-11 self-start rounded-full px-[22px] font-semibold lg:min-h-9"
                                :aria-label="`Lift the recall of ${recall.medicine}`"
                                @click="openLift(recall)"
                                >Lift recall</Button
                            >
                        </template>
                        <p
                            v-if="
                                !recalls.can.writeOff &&
                                !recalls.can.returnToSupplier &&
                                !recalls.can.lift
                            "
                            class="text-sm text-muted-foreground"
                            data-testid="recall-read-only"
                        >
                            Read only. A CA Supervisor writes off or returns
                            this stock.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <ActionLink
                                v-if="recalls.can.writeOff"
                                href="/inventory/writeoffs"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-9"
                                >Write off stock</ActionLink
                            >
                            <ActionLink
                                v-if="recalls.can.returnToSupplier"
                                href="/inventory/supplier-returns"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-9"
                                >Return to supplier</ActionLink
                            >
                            <ActionLink
                                href="/inventory/batch-holds"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-9"
                                >Batch safety holds</ActionLink
                            >
                        </div>
                    </div>
                </li>
            </ul>
        </div>
        <CompactPagination
            v-if="recalls.recalls.lastPage > 1"
            :current-page="recalls.recalls.page"
            :last-page="recalls.recalls.lastPage"
            :total="recalls.recalls.total"
            @change="(page) => visit({ tab: recalls.tab, page })"
        />

        <Dialog v-model:open="startOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Start a recall</DialogTitle>
                    <DialogDescription
                        >The ticked batches are blocked at every branch until
                        another person lifts the recall. No stock
                        moves.</DialogDescription
                    >
                </DialogHeader>
                <form
                    class="space-y-3"
                    novalidate
                    @submit.prevent="submitStart"
                >
                    <p
                        v-if="startGeneral"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ startGeneral }}
                    </p>
                    <p class="text-sm font-medium">SKU</p>
                    <InventorySearchSelect
                        id="recall-sku"
                        :show-label="false"
                        v-model="start.sku"
                        label="SKU"
                        :options="[]"
                        kind="skus"
                        context="operations"
                        :expected-branch-id="recalls.expectedBranchId"
                    />
                    <InputError
                        id="recall-sku-error"
                        :message="startErrors.sku_public_id"
                    />
                    <fieldset
                        v-if="start.sku"
                        class="space-y-2"
                        :aria-invalid="
                            startErrors.batch_public_ids ? 'true' : undefined
                        "
                        :aria-describedby="
                            startErrors.batch_public_ids
                                ? 'recall-batches-error'
                                : undefined
                        "
                    >
                        <legend class="text-sm font-medium">Batches</legend>
                        <p class="text-sm text-muted-foreground">
                            Every batch of this item with a ticked number is
                            blocked, in any pack size.
                        </p>
                        <ul
                            v-if="selectedOptions.length"
                            class="flex flex-wrap gap-2"
                            aria-label="Ticked batches"
                        >
                            <li
                                v-for="option in selectedOptions"
                                :key="option.publicId"
                                class="flex items-center gap-1 rounded-md border bg-muted pl-2 text-sm"
                            >
                                {{ option.batchNumber }}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    class="size-11 lg:size-9"
                                    :aria-label="`Remove batch ${option.batchNumber}`"
                                    @click="unselect(option.publicId)"
                                    >×</Button
                                >
                            </li>
                        </ul>
                        <Input
                            v-model="batchSearch"
                            type="search"
                            class="min-h-11"
                            aria-label="Search batches by number"
                            placeholder="Search batches by number"
                        />
                        <p
                            v-if="options.length"
                            class="text-sm text-muted-foreground"
                            data-testid="recall-batches-showing"
                        >
                            Showing {{ visibleOptions.length }} of
                            {{ matchingOptions.length }}
                            {{
                                matchingOptions.length === 1
                                    ? 'batch'
                                    : 'batches'
                            }}
                        </p>
                        <p
                            v-if="optionsError"
                            role="alert"
                            class="text-sm text-destructive"
                        >
                            {{ optionsError }}
                        </p>
                        <p
                            v-else-if="!options.length"
                            class="text-sm text-muted-foreground"
                        >
                            This SKU has no batches.
                        </p>
                        <label
                            v-for="option in visibleOptions"
                            :key="option.publicId"
                            class="flex min-h-11 items-start gap-3 rounded-[10px] border border-input p-2 text-sm"
                            :class="option.recalled ? 'opacity-60' : ''"
                        >
                            <input
                                v-model="start.batches"
                                type="checkbox"
                                class="mt-1 size-4"
                                :value="option.publicId"
                                :disabled="option.recalled"
                            />
                            <span class="min-w-0">
                                <span class="font-medium">{{
                                    option.batchNumber
                                }}</span
                                ><span
                                    v-if="option.expiry"
                                    class="text-muted-foreground"
                                >
                                    · exp {{ option.expiry }}</span
                                >
                                <span
                                    v-if="option.recalled"
                                    class="block text-muted-foreground"
                                    >Already recalled</span
                                >
                                <span
                                    v-else
                                    class="block text-muted-foreground"
                                    >{{
                                        option.onHand.length
                                            ? option.onHand
                                                  .map(
                                                      (o) =>
                                                          `${o.branch}: ${o.quantity}`,
                                                  )
                                                  .join(' · ')
                                            : 'None on hand'
                                    }}</span
                                >
                            </span>
                        </label>
                        <InputError
                            id="recall-batches-error"
                            :message="startErrors.batch_public_ids"
                        />
                    </fieldset>
                    <label class="block text-sm font-medium" for="recall-reason"
                        >Reason</label
                    >
                    <select
                        id="recall-reason"
                        v-model="start.reason"
                        class="min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground"
                        :aria-invalid="startErrors.reason ? 'true' : undefined"
                        :aria-describedby="
                            startErrors.reason
                                ? 'recall-reason-error'
                                : undefined
                        "
                    >
                        <option value="" disabled>Choose a reason</option>
                        <option
                            v-for="(label, value) in reasons"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select>
                    <InputError
                        id="recall-reason-error"
                        :message="startErrors.reason"
                    />
                    <label
                        class="block text-sm font-medium"
                        for="recall-reference"
                        >Notice reference (optional)</label
                    >
                    <p
                        id="recall-reference-hint"
                        class="text-sm text-muted-foreground"
                    >
                        The supplier's or regulator's notice number. No patient
                        names or IC numbers. Only those who start or lift
                        recalls see it.
                    </p>
                    <Input
                        id="recall-reference"
                        v-model="start.reference"
                        maxlength="60"
                        class="min-h-11"
                        :aria-describedby="
                            startErrors.reference
                                ? 'recall-reference-hint recall-reference-error'
                                : 'recall-reference-hint'
                        "
                    />
                    <InputError
                        id="recall-reference-error"
                        :message="startErrors.reference"
                    />
                    <label class="block text-sm font-medium" for="recall-note"
                        >Note{{
                            start.reason === 'other' ? '' : ' (optional)'
                        }}</label
                    >
                    <p
                        id="recall-note-hint"
                        class="text-sm text-muted-foreground"
                    >
                        No patient names or IC numbers.
                    </p>
                    <textarea
                        id="recall-note"
                        v-model="start.note"
                        maxlength="300"
                        rows="3"
                        class="w-full rounded-[10px] border border-input bg-field-fill p-3 text-sm text-foreground"
                        :aria-describedby="
                            startErrors.note
                                ? 'recall-note-hint recall-note-error'
                                : 'recall-note-hint'
                        "
                        :aria-invalid="startErrors.note ? 'true' : undefined"
                    />
                    <InputError
                        id="recall-note-error"
                        :message="startErrors.note"
                    />
                    <p
                        v-if="start.batches.length"
                        class="rounded-xl border border-warning/25 bg-warning-wash p-3 text-sm font-medium text-warning-strong"
                        data-testid="recall-confirm"
                    >
                        {{ startSummary }}
                    </p>
                    <div
                        class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 lg:min-h-9"
                            @click="startOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            variant="destructive"
                            class="min-h-11 lg:min-h-9"
                            :disabled="busy"
                            >Start recall</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="lifting !== null"
            @update:open="(open) => !open && (lifting = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Lift recall</DialogTitle>
                    <DialogDescription
                        >{{ lifting?.medicine }}. {{ liftBatches }} can be used
                        again at every branch, unless something else blocks
                        it.</DialogDescription
                    >
                </DialogHeader>
                <form class="space-y-3" novalidate @submit.prevent="submitLift">
                    <p
                        v-if="liftGeneral"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ liftGeneral }}
                    </p>
                    <label class="block text-sm font-medium" for="lift-reason"
                        >Reason</label
                    >
                    <select
                        id="lift-reason"
                        v-model="lift.reason"
                        class="min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground"
                        :aria-invalid="liftErrors.reason ? 'true' : undefined"
                        :aria-describedby="
                            liftErrors.reason ? 'lift-reason-error' : undefined
                        "
                    >
                        <option value="" disabled>Choose a reason</option>
                        <option
                            v-for="(label, value) in liftReasons"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select>
                    <InputError
                        id="lift-reason-error"
                        :message="liftErrors.reason"
                    />
                    <label class="block text-sm font-medium" for="lift-note"
                        >Note{{
                            lift.reason === 'other' ? '' : ' (optional)'
                        }}</label
                    >
                    <p
                        id="lift-note-hint"
                        class="text-sm text-muted-foreground"
                    >
                        No patient names or IC numbers.
                    </p>
                    <textarea
                        id="lift-note"
                        v-model="lift.note"
                        maxlength="300"
                        rows="3"
                        class="w-full rounded-[10px] border border-input bg-field-fill p-3 text-sm text-foreground"
                        :aria-describedby="
                            liftErrors.note
                                ? 'lift-note-hint lift-note-error'
                                : 'lift-note-hint'
                        "
                        :aria-invalid="liftErrors.note ? 'true' : undefined"
                    />
                    <InputError
                        id="lift-note-error"
                        :message="liftErrors.note"
                    />
                    <div
                        class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 lg:min-h-9"
                            @click="lifting = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="min-h-11 lg:min-h-9"
                            :disabled="busy"
                            >Lift recall</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
