<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryEmpty from '@/components/inventory/InventoryEmpty.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { CompactPagination } from '@/components/ui/pagination';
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
    dispensed?: { bills: number; quantity: string };
};
type BatchOption = {
    publicId: string;
    batchNumber: string;
    expiry: string | null;
    recalled: boolean;
    onHand: { branch: string; quantity: string }[];
};

const props = defineProps<{
    // Owner, 21 Dec 2026: shown as a card on the Holds & recalls page.
    embedded?: boolean;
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

const visit = (query: { tab?: string; page?: number }) =>
    router.get(
        props.embedded ? '/inventory/batch-holds' : '/inventory/recalls',
        props.embedded
            ? { recall_tab: query.tab ?? '', recall_page: query.page ?? 1 }
            : query,
        { preserveScroll: true, preserveState: true },
    );
// Where the recalled batches are now: "Cheras 10 · Puchong 6", summed per branch.
const whereNow = (recall: Recall): string => {
    const per = new Map<string, number>();

    for (const where of recall.whereIs) {
        const branch = props.recalls.allBranches
            ? where.branch
            : props.recalls.branchName;
        per.set(
            branch,
            Math.round(
                ((per.get(branch) ?? 0) + Number(where.quantity)) * 1000,
            ) / 1000,
        );
    }

    return per.size
        ? [...per].map(([branch, qty]) => `${branch} ${qty}`).join(' · ')
        : 'None left';
};
// Affected bills: the medicine's records for the recalled batch (the dispensed lines), as Movement opens them.
const affectedHref = (recall: Recall): string => {
    const query = new URLSearchParams({ search: recall.skuCode });

    if (recall.batches.length === 1) {
        query.set('batch', recall.batches[0].batchNumber);
    }

    return `/inventory/activity?${query.toString()}`;
};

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
            from: props.embedded ? 'holds' : null,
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
            from: props.embedded ? 'holds' : null,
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
// The prototype's yellow line: "Now at: Cheras 240 · Puchong 30", the ticked batches summed per branch.
const totalOnHand = (option: BatchOption): string =>
    String(
        Math.round(
            option.onHand.reduce((t, o) => t + Number(o.quantity), 0) * 1000,
        ) / 1000,
    );
const nowAtLine = computed(() => {
    const per = new Map<string, number>();

    for (const option of selectedOptions.value) {
        for (const o of option.onHand) {
            per.set(
                o.branch,
                Math.round(
                    ((per.get(o.branch) ?? 0) + Number(o.quantity)) * 1000,
                ) / 1000,
            );
        }
    }

    return per.size
        ? `Now at: ${[...per].map(([b, q]) => `${b} ${q}`).join(' · ')}`
        : 'Now at: none on hand';
});
defineExpose({ openStart });
// Prototype: "33 bottles"; the stored unit is singular.
const unitWord = (recall: {
    stockUnit: string;
    dispensed?: { quantity?: string } | null;
}): string => {
    const unit = recall.stockUnit.toLowerCase();

    return Number(recall.dispensed?.quantity ?? 0) === 1 || unit.endsWith('s')
        ? unit
        : `${unit}s`;
};
</script>

<template>
    <!-- Owner, 21 Dec 2026 (prototype): one card with the recalls as a table: batch, reason, since, where it is now,
             what was already dispensed, status, and Release, Return to supplier, Write off and Affected bills. -->
    <section
        class="flex flex-col gap-2.5 rounded-[18px] bg-card p-4 text-sm shadow-card dark:ring-1 dark:ring-white/5"
        aria-labelledby="recalls-title"
        data-testid="recalls-card"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <h2 id="recalls-title" class="text-base font-bold">
                    Batch holds and recalls
                </h2>
                <p class="text-xs text-muted-foreground">
                    A held batch cannot be dispensed at any branch. "Affected
                    bills" lists the bills that already took it.
                </p>
            </div>
            <button
                v-if="recalls.can.start"
                type="button"
                class="inline-flex min-h-11 items-center rounded-full border border-[#c7141f]/35 bg-card px-4 text-sm font-semibold text-[#c7141f] hover:bg-[#c7141f]/5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9 dark:text-red-300"
                data-testid="recall-start"
                @click="openStart"
            >
                Hold a batch
            </button>
        </div>
        <InventoryEmpty
            v-if="!recalls.recalls.rows.length"
            :good="recalls.tab === 'active'"
            :title="
                recalls.tab === 'active'
                    ? 'No batch is under a recall.'
                    : 'No recall has been lifted yet.'
            "
        />
        <div v-else class="overflow-x-auto">
            <table
                class="w-full min-w-[860px] border-collapse text-[13px]"
                aria-label="Recalls"
            >
                <thead>
                    <tr class="text-left text-muted-foreground">
                        <th class="p-2 font-medium">Batch</th>
                        <th class="p-2 font-medium">Reason</th>
                        <th class="p-2 font-medium">Since</th>
                        <th class="p-2 font-medium">Current location</th>
                        <th class="p-2 font-medium">Already dispensed</th>
                        <th class="p-2 font-medium">Status</th>
                        <th class="p-2 font-medium">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="recall in recalls.recalls.rows"
                        :key="recall.publicId"
                        class="border-t border-black/[0.07] align-top dark:border-white/10"
                        data-testid="recall-card"
                    >
                        <td class="px-2 py-[9px]">
                            <span class="block font-semibold">{{
                                recall.skuCode
                            }}</span>
                            <span class="block text-xs text-muted-foreground"
                                >{{ recall.medicine }} ·
                                {{
                                    recall.batches.length > 3
                                        ? batchWord(recall.batches.length)
                                        : `batch ${recall.batches.map((b) => b.batchNumber).join(', ')}`
                                }}</span
                            >
                        </td>
                        <td class="px-2 py-[9px]">
                            <span class="block">{{
                                reasons[recall.reason] ?? recall.reason
                            }}</span>
                            <span
                                v-if="recall.reference || recall.note"
                                class="block text-xs break-words text-muted-foreground"
                                >{{
                                    [recall.reference, recall.note]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}</span
                            >
                        </td>
                        <td
                            class="px-2 py-[9px] whitespace-nowrap"
                            :title="`${recall.startedOn} · ${recall.startedBy}`"
                        >
                            {{
                                recall.startedOn
                                    .split(',')[0]
                                    .replace(/ \d{4}$/, '')
                            }}
                        </td>
                        <td class="px-2 py-[9px] text-xs">
                            {{ whereNow(recall) }}
                        </td>
                        <td class="px-2 py-[9px] text-xs">
                            {{ recall.dispensed?.bills ?? 0 }}
                            {{
                                (recall.dispensed?.bills ?? 0) === 1
                                    ? 'bill'
                                    : 'bills'
                            }},
                            {{ recall.dispensed?.quantity ?? '0' }}
                            {{ unitWord(recall) }}
                        </td>
                        <td class="px-2 py-[9px]">
                            <span
                                class="rounded-full px-[9px] py-0.5 text-xs font-semibold"
                                :class="
                                    recall.status === 'active'
                                        ? 'bg-[#c7141f]/10 text-[#c7141f] dark:text-red-300'
                                        : 'bg-black/5 text-muted-foreground dark:bg-white/10'
                                "
                                >{{
                                    recall.status === 'active'
                                        ? 'On hold, all branches'
                                        : `Lifted ${recall.liftedOn?.split(',')[0] ?? ''}`
                                }}</span
                            >
                            <span
                                v-if="
                                    recall.status === 'lifted' &&
                                    recall.liftReason
                                "
                                class="mt-1 block text-xs text-muted-foreground"
                                >{{
                                    liftReasons[recall.liftReason] ??
                                    recall.liftReason
                                }}</span
                            >
                        </td>
                        <td class="px-2 py-[9px]">
                            <div
                                class="flex justify-end gap-1.5 whitespace-nowrap"
                                data-testid="recall-next-steps"
                            >
                                <template
                                    v-if="
                                        recalls.can.lift &&
                                        recall.status === 'active'
                                    "
                                >
                                    <button
                                        type="button"
                                        :disabled="recall.startedByYou"
                                        :title="
                                            recall.startedByYou
                                                ? 'You started this recall, so another person must lift it.'
                                                : undefined
                                        "
                                        class="inline-flex min-h-9 items-center rounded-full border border-primary/35 bg-card px-3 py-[5px] text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:opacity-50 lg:min-h-0"
                                        :aria-label="`Lift the recall of ${recall.medicine}`"
                                        @click="openLift(recall)"
                                    >
                                        Release
                                    </button>
                                </template>
                                <template v-if="recall.status === 'active'">
                                    <Link
                                        v-if="recalls.can.returnToSupplier"
                                        href="/inventory/supplier-returns"
                                        class="inline-flex min-h-9 items-center rounded-full border border-primary/35 bg-card px-3 py-[5px] text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:opacity-50 lg:min-h-0"
                                        >Return to supplier</Link
                                    >
                                    <Link
                                        v-if="recalls.can.writeOff"
                                        href="/inventory/writeoffs"
                                        class="inline-flex min-h-9 items-center rounded-full border border-primary/35 bg-card px-3 py-[5px] text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:opacity-50 lg:min-h-0"
                                        >Write off stock</Link
                                    >
                                </template>
                                <span
                                    v-if="
                                        !recalls.can.writeOff &&
                                        !recalls.can.returnToSupplier &&
                                        !recalls.can.lift
                                    "
                                    class="self-center text-xs text-muted-foreground"
                                    data-testid="recall-read-only"
                                    >Read only.</span
                                >
                                <Link
                                    :href="affectedHref(recall)"
                                    class="inline-flex min-h-9 items-center rounded-full border border-primary/35 bg-card px-3 py-[5px] text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:opacity-50 lg:min-h-0"
                                    >Affected bills</Link
                                >
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div
            class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
        >
            <button
                type="button"
                class="rounded-md font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                data-testid="recall-tab-switch"
                @click="
                    visit({
                        tab: recalls.tab === 'active' ? 'lifted' : 'active',
                    })
                "
            >
                {{
                    recalls.tab === 'active'
                        ? `Show lifted recalls (${recalls.counts.lifted})`
                        : `Show active recalls (${recalls.counts.active})`
                }}
            </button>
            <span
                >A Director starts a recall. A Director or Finance Officer
                releases it, never the person who started it.</span
            >
        </div>
        <CompactPagination
            v-if="recalls.recalls.lastPage > 1"
            :current-page="recalls.recalls.page"
            :last-page="recalls.recalls.lastPage"
            :total="recalls.recalls.total"
            @change="(page) => visit({ tab: recalls.tab, page })"
        />
    </section>

    <!-- Owner, 22 Dec 2026 ("fix bagi sama mcm prototype"): the prototype's "Hold a batch" pop-up: product and
         batches in one grey card, reason chips, What happened, a yellow line on where the batches are, and a sticky
         red "Hold at every branch". min-w-0 keeps every field inside the box (the old dialog spilled to the right). -->
    <Dialog v-model:open="startOpen">
        <DialogContent
            class="max-h-[calc(100dvh-2rem)] gap-0 overflow-y-auto rounded-[22px] p-0 sm:max-w-[560px]"
            data-testid="recall-dialog"
        >
            <DialogHeader class="px-5 pt-4 pb-2">
                <DialogTitle class="text-[19px] font-bold"
                    >Hold a batch</DialogTitle
                >
                <DialogDescription class="sr-only"
                    >The ticked batches are blocked at every branch until
                    another person lifts the recall. No stock
                    moves.</DialogDescription
                >
            </DialogHeader>
            <form class="min-w-0" novalidate @submit.prevent="submitStart">
                <div class="flex min-w-0 flex-col gap-2.5 px-5 pb-3">
                    <p
                        v-if="startGeneral"
                        role="alert"
                        class="rounded-[14px] bg-destructive/10 px-3 py-2.5 text-[13px] font-medium text-destructive"
                    >
                        {{ startGeneral }}
                    </p>
                    <div
                        class="flex min-w-0 flex-col gap-2 rounded-[18px] bg-muted/60 px-3.5 py-3"
                    >
                        <p class="text-[13px] text-muted-foreground">Product</p>
                        <InventorySearchSelect
                            id="recall-sku"
                            :show-label="false"
                            v-model="start.sku"
                            label="Product"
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
                            class="min-w-0 space-y-2"
                            :aria-invalid="
                                startErrors.batch_public_ids
                                    ? 'true'
                                    : undefined
                            "
                            :aria-describedby="
                                startErrors.batch_public_ids
                                    ? 'recall-batches-error'
                                    : undefined
                            "
                        >
                            <legend class="text-[13px] text-muted-foreground">
                                Batch (SKU)
                            </legend>
                            <ul
                                v-if="selectedOptions.length"
                                class="flex flex-wrap gap-1.5"
                                aria-label="Ticked batches"
                            >
                                <li
                                    v-for="option in selectedOptions"
                                    :key="option.publicId"
                                    class="flex items-center gap-1 rounded-full bg-card pl-3 text-[13px] font-medium"
                                >
                                    {{ option.batchNumber }}
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        class="size-9 rounded-full"
                                        :aria-label="`Remove batch ${option.batchNumber}`"
                                        @click="unselect(option.publicId)"
                                        >×</Button
                                    >
                                </li>
                            </ul>
                            <Input
                                v-if="options.length > BATCH_CAP"
                                v-model="batchSearch"
                                type="search"
                                class="min-h-10"
                                aria-label="Search batches by number"
                                placeholder="Search batches by number"
                            />
                            <p
                                v-if="options.length > BATCH_CAP"
                                class="text-xs text-muted-foreground"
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
                                This product has no batches.
                            </p>
                            <label
                                v-for="option in visibleOptions"
                                :key="option.publicId"
                                class="flex min-h-10 items-center gap-3 rounded-full border border-input bg-card px-3.5 py-2 text-[14px]"
                                :class="option.recalled ? 'opacity-60' : ''"
                            >
                                <input
                                    v-model="start.batches"
                                    type="checkbox"
                                    class="size-4 shrink-0"
                                    :value="option.publicId"
                                    :disabled="option.recalled"
                                />
                                <span class="min-w-0 truncate">
                                    <span class="font-medium">{{
                                        option.batchNumber
                                    }}</span
                                    ><span
                                        v-if="option.expiry"
                                        class="text-muted-foreground"
                                    >
                                        · exp {{ option.expiry }}</span
                                    ><span class="text-muted-foreground">
                                        ·
                                        {{
                                            option.recalled
                                                ? 'Already recalled'
                                                : `${totalOnHand(option)} left`
                                        }}</span
                                    >
                                </span>
                            </label>
                            <InputError
                                id="recall-batches-error"
                                :message="startErrors.batch_public_ids"
                            />
                        </fieldset>
                    </div>
                    <div
                        class="flex flex-wrap items-center gap-1.5"
                        role="group"
                        aria-label="Reason"
                        :aria-describedby="
                            startErrors.reason
                                ? 'recall-reason-error'
                                : undefined
                        "
                    >
                        <span class="mr-1 text-[13px] text-muted-foreground"
                            >Reason</span
                        >
                        <button
                            v-for="(label, value) in reasons"
                            :key="value"
                            type="button"
                            class="rounded-full border px-3 py-1.5 text-[13px] font-medium"
                            :class="
                                start.reason === value
                                    ? 'border-primary/45 bg-primary/10 text-primary'
                                    : 'border-input bg-card'
                            "
                            :aria-pressed="start.reason === value"
                            @click="start.reason = value"
                        >
                            {{ label }}
                        </button>
                    </div>
                    <InputError
                        id="recall-reason-error"
                        :message="startErrors.reason"
                    />
                    <label class="flex flex-col gap-1.5" for="recall-note"
                        ><span class="text-[13px] text-muted-foreground"
                            >What happened{{
                                start.reason === 'other' ? '' : ' (optional)'
                            }}</span
                        ></label
                    >
                    <Input
                        id="recall-note"
                        v-model="start.note"
                        maxlength="300"
                        class="min-h-10"
                        placeholder="What the notice or the staff found"
                        :aria-describedby="
                            startErrors.note ? 'recall-note-error' : undefined
                        "
                        :aria-invalid="startErrors.note ? 'true' : undefined"
                    />
                    <InputError
                        id="recall-note-error"
                        :message="startErrors.note"
                    />
                    <label class="flex flex-col gap-1.5" for="recall-reference"
                        ><span class="text-[13px] text-muted-foreground"
                            >Notice reference (optional)</span
                        ></label
                    >
                    <Input
                        id="recall-reference"
                        v-model="start.reference"
                        maxlength="60"
                        class="min-h-10"
                        placeholder="e.g. supplier notice number"
                        :aria-describedby="
                            startErrors.reference
                                ? 'recall-reference-hint recall-reference-error'
                                : 'recall-reference-hint'
                        "
                    />
                    <p
                        id="recall-reference-hint"
                        class="text-xs text-muted-foreground"
                    >
                        No patient names or IC numbers. Only those who start or
                        lift recalls see it.
                    </p>
                    <InputError
                        id="recall-reference-error"
                        :message="startErrors.reference"
                    />
                    <div
                        v-if="start.batches.length"
                        class="rounded-[14px] bg-warning-wash px-3 py-2.5 text-[13px] text-warning-strong"
                        data-testid="recall-confirm"
                    >
                        <p class="font-semibold">{{ nowAtLine }}</p>
                        <p>
                            {{ startSummary }} "Affected bills" lists the bills
                            that already took it, for the doctor to decide on
                            follow-up.
                        </p>
                    </div>
                </div>
                <div
                    class="sticky bottom-0 flex gap-2.5 border-t bg-card px-5 py-3"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1 rounded-full font-semibold lg:min-h-10"
                        @click="startOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        variant="destructive"
                        class="min-h-11 flex-[2] rounded-full font-semibold lg:min-h-10"
                        :disabled="busy"
                        >Hold at every branch</Button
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
                <p id="lift-note-hint" class="text-sm text-muted-foreground">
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
                <InputError id="lift-note-error" :message="liftErrors.note" />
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
</template>
