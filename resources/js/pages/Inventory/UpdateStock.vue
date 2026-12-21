<script setup lang="ts">
/**
 * Inventory rebuild, Menu 2 (owner, 15 Dec 2026): Update stock asks "what happened?" and opens the page that records
 * it, with the medicine carried over (owner pick A: a card per choice). Step 1 (owner, 15 Dec 2026): pick or scan the
 * medicine, see its batches here (owner pick C: medicine on the left, choices on the right), report an issue on a batch without leaving, and come back after saving. Each choice
 * shows only to people who may use it; each page and the report form check again on the server.
 */
import { Head, router } from '@inertiajs/vue3';
import {
    ArrowDownToLine,
    ArrowLeftRight,
    ArrowUpFromLine,
    ClipboardCheck,
    Flag,
    PackageCheck,
    Syringe,
    Trash2,
} from '@lucide/vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import DifferenceRowMenu from '@/components/inventory/DifferenceRowMenu.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import ReportDifferenceSheet from '@/components/inventory/ReportDifferenceSheet.vue';
import type {
    DifferenceState,
    DifferenceTarget,
} from '@/components/inventory/ReportDifferenceSheet.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { FROM_UPDATE_STOCK_KEY } from '@/lib/inventory-hubs';
import type { ScannedSku } from '@/lib/scan';
import { trimQuantity } from '@/lib/supplier-terms';

type BatchRow = {
    batchNumber: string;
    expiryDate: string | null;
    location: string;
    quantity: string;
    stockUnit: string;
    availabilityStatus?: string;
    difference?: DifferenceState;
};
type Medicine = {
    publicId: string;
    code: string;
    name: string | null;
    unit: string;
    onHand: string;
    rows: BatchRow[];
};

const props = defineProps<{
    branchName: string;
    expectedBranchId: number;
    q: string;
    medicine: Medicine | null;
    waiting: number;
    can: {
        recordUsage: boolean;
        writeOff: boolean;
        count: boolean;
        report: boolean;
        receive?: boolean;
        transfer?: boolean;
    };
}>();

// Prototype (owner, 18 Dec 2026): Stock adjustment has three types, Stock in, Stock out with a reason, and Transfer. Each
// reason opens the page that records it; stock still enters only by receiving or a count, and leaves only by a recorded reason.
type Kind = 'in' | 'out' | 'transfer';
const KINDS: {
    key: Kind;
    title: string;
    hint: string;
    icon: typeof Syringe;
}[] = [
    {
        key: 'in',
        title: 'Stock in',
        hint: 'Stock arrived or the shelf has more.',
        icon: ArrowDownToLine,
    },
    {
        key: 'out',
        title: 'Stock out',
        hint: 'Stock left the shelf, with a reason.',
        icon: ArrowUpFromLine,
    },
    {
        key: 'transfer',
        title: 'Transfer',
        hint: 'Send or ask for stock.',
        icon: ArrowLeftRight,
    },
];

type Choice = {
    key:
        | 'receive'
        | 'count_in'
        | 'usage'
        | 'waste'
        | 'writeoff'
        | 'count'
        | 'report'
        | 'transfer';
    kind: Kind;
    title: string;
    hint: string;
    href: string;
    icon: typeof Syringe;
};
const ALL: (Choice & { allowed: boolean })[] = [
    {
        key: 'receive',
        kind: 'in',
        title: 'Received from the Central store',
        hint: 'Count what arrived on a store request and receive it.',
        href: '/inventory/transfers',
        icon: PackageCheck,
        allowed: props.can.receive === true,
    },
    {
        key: 'count_in',
        kind: 'in',
        title: 'Shelf has more than the system',
        hint: 'Count the shelf. A difference waits for approval.',
        href: '/inventory/counts',
        icon: ClipboardCheck,
        allowed: props.can.count,
    },
    {
        key: 'usage',
        kind: 'out',
        title: 'Used in the treatment room',
        hint: 'Stock used on a patient.',
        href: '/inventory/treatment-usage',
        icon: Syringe,
        allowed: props.can.recordUsage,
    },
    {
        key: 'waste',
        kind: 'out',
        title: 'Wasted in the treatment room',
        hint: 'Stock spilt, opened or spoilt while preparing it.',
        href: '/inventory/treatment-usage',
        icon: Syringe,
        allowed: props.can.recordUsage,
    },
    {
        key: 'writeoff',
        kind: 'out',
        title: 'Damaged, expired or lost',
        hint: 'Take stock out as a write-off. A second person approves it.',
        href: '/inventory/writeoffs',
        icon: Trash2,
        allowed: props.can.writeOff,
    },
    {
        key: 'count',
        kind: 'out',
        title: 'Shelf has less than the system',
        hint: 'Count the shelf. A difference waits for approval.',
        href: '/inventory/counts',
        icon: ClipboardCheck,
        allowed: props.can.count,
    },
    {
        key: 'report',
        kind: 'out',
        title: 'Report an issue',
        hint: 'Tell your supervisor about a batch. You pick the batch next.',
        href: '',
        icon: Flag,
        allowed: props.can.report,
    },
    {
        key: 'transfer',
        kind: 'transfer',
        title: 'Send or request stock',
        hint: 'Request from the Central store, or send what was asked for.',
        href: '/inventory/transfers',
        icon: ArrowLeftRight,
        allowed: props.can.transfer === true,
    },
];
const allowed = ALL.filter((choice) => choice.allowed);
const kinds = KINDS.filter((kind) =>
    allowed.some((choice) => choice.kind === kind.key),
);
const kind = ref<Kind | null>(kinds.length === 1 ? kinds[0].key : null);
const choices = computed(() =>
    allowed.filter((choice) => choice.kind === kind.value),
);
function pickKind(next: Kind): void {
    kind.value = next;
    const only = allowed.filter((choice) => choice.kind === next);
    picked.value = only.length === 1 ? only[0].key : null;
}

const sku = ref<string | number>(props.medicine?.publicId ?? '');
const skuOptions = computed(() =>
    props.medicine
        ? [
              {
                  value: props.medicine.publicId,
                  label: `${props.medicine.code} · ${props.medicine.name ?? ''}`,
              },
          ]
        : [],
);
const picked = ref<Choice['key'] | null>(
    choices.value.length === 1 ? choices.value[0].key : null,
);
const pickedChoice = computed(
    () => choices.value.find((choice) => choice.key === picked.value) ?? null,
);
const needsMedicine = computed(
    () => picked.value === 'report' && !props.medicine,
);

onMounted(() => sessionStorage.removeItem(FROM_UPDATE_STOCK_KEY));

function loadMedicine(publicId: string | number): void {
    router.get(
        '/inventory/update-stock',
        publicId === '' ? {} : { sku: String(publicId) },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
function chooseSku(value: string | number): void {
    sku.value = value;
    loadMedicine(value);
}
function scanned(found: ScannedSku): void {
    chooseSku(found.public_id);
}

const batches = ref<HTMLElement | null>(null);
function go(): void {
    const choice = pickedChoice.value;

    if (!choice || needsMedicine.value) {
        return;
    }

    if (choice.key === 'report') {
        void nextTick(() =>
            batches.value?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            }),
        );

        return;
    }

    const text = props.medicine?.code ?? props.q.trim();
    const query = new URLSearchParams({ from: 'update-stock' });

    // Treatment usage reads `q` as a filter on past entries; its record view searches stock with `stock_q`.
    if (choice.href === '/inventory/treatment-usage') {
        query.set('view', 'stock');

        if (choice.key === 'waste') {
            query.set('kind', 'waste');
        }

        if (text !== '') {
            query.set('stock_q', text);
        }
    } else if (text !== '') {
        query.set('q', text);
    }

    router.visit(`${choice.href}?${query.toString()}`);
}

const reportTarget = ref<DifferenceTarget | null>(null);
let reportTrigger: HTMLElement | null = null;
function openReport(row: BatchRow, trigger: HTMLElement | null): void {
    if (!row.difference || !props.medicine) {
        return;
    }

    reportTrigger = trigger;
    reportTarget.value = {
        medicine: props.medicine.name ?? props.medicine.code,
        batch: row.batchNumber,
        expiry: row.expiryDate ?? '',
        location: row.location,
        quantity: row.quantity,
        unit: row.stockUnit,
        difference: row.difference,
    };
}
async function closeReport(): Promise<void> {
    reportTarget.value = null;
    await nextTick();
    reportTrigger?.focus();
}
const quantity = (value: string, unit: string) =>
    `${trimQuantity(value)} ${unit}`;
</script>

<template>
    <Head title="Stock adjustment" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory" hide-branch :description="branchName">
        </PageHeader>
        <InventoryHubTabs
            hub="movement"
            current="update"
            :counts="{ transfer: waiting }"
        />

        <EmptyState
            v-if="allowed.length === 0"
            title="Nothing to update here"
            description="Your role cannot record stock changes at this branch."
        />

        <section
            v-else
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]"
            data-testid="update-stock-form"
        >
            <!-- Medicine: pick from the list or scan the box. -->
            <div
                class="space-y-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                data-testid="update-stock-medicine"
            >
                <h2 class="flex items-center gap-2 text-sm font-semibold">
                    Medicine
                    <span class="font-normal text-muted-foreground"
                        >(optional for most choices)</span
                    >
                </h2>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-0 flex-1 basis-64">
                        <InventorySearchSelect
                            :model-value="sku"
                            label="Medicine"
                            :show-label="false"
                            :options="skuOptions"
                            kind="skus"
                            context="operations"
                            :expected-branch-id="expectedBranchId"
                            @update:model-value="chooseSku"
                        />
                    </div>
                    <Button
                        v-if="medicine"
                        type="button"
                        variant="ghost"
                        class="min-h-11"
                        @click="chooseSku('')"
                        >Clear</Button
                    >
                </div>
                <ScanInput
                    context="search"
                    refocus-key="update-stock"
                    @found="scanned"
                />

                <div
                    v-if="medicine"
                    ref="batches"
                    class="space-y-2 border-t border-border pt-3"
                    data-testid="update-stock-batches"
                >
                    <p class="text-sm">
                        <span class="font-semibold">{{
                            medicine.name ?? medicine.code
                        }}</span>
                        <span class="text-muted-foreground">
                            · {{ medicine.code }} ·
                            {{ quantity(medicine.onHand, medicine.unit) }} on
                            hand at {{ branchName }}</span
                        >
                    </p>
                    <p
                        v-if="picked === 'report'"
                        class="text-[13px] text-muted-foreground"
                    >
                        Open the ⋯ menu on the batch with the problem and choose
                        Report a difference.
                    </p>
                    <ul
                        v-if="medicine.rows.length > 0"
                        class="divide-y divide-border rounded-xl border border-border"
                    >
                        <li
                            v-for="row in medicine.rows"
                            :key="`${row.batchNumber}-${row.location}`"
                            class="flex flex-wrap items-center gap-x-4 gap-y-1 px-3 py-2 text-[13px]"
                        >
                            <span class="font-medium">{{
                                row.batchNumber
                            }}</span>
                            <span class="text-muted-foreground"
                                >Expires {{ row.expiryDate ?? '-' }}</span
                            >
                            <span class="text-muted-foreground">{{
                                row.location
                            }}</span>
                            <span class="tabular-nums">{{
                                quantity(row.quantity, row.stockUnit)
                            }}</span>
                            <StatusBadge
                                v-if="row.difference?.openCount"
                                status="count_open"
                                label="Count open"
                            />
                            <span class="ml-auto">
                                <DifferenceRowMenu
                                    v-if="can.report && row.difference"
                                    :difference="row.difference"
                                    :label="medicine.name ?? medicine.code"
                                    @report="
                                        (trigger) => openReport(row, trigger)
                                    "
                                />
                            </span>
                        </li>
                    </ul>
                    <p v-else class="text-[13px] text-muted-foreground">
                        No stock of this medicine at {{ branchName }}.
                    </p>
                </div>
            </div>

            <!-- What happened? -->
            <div
                class="space-y-4 rounded-2xl bg-card p-4 shadow-card sm:p-5 lg:sticky lg:top-4 dark:ring-1 dark:ring-white/5"
            >
                <fieldset data-testid="stock-adjustment-type">
                    <legend
                        class="mb-2 flex items-center gap-2 text-sm font-semibold"
                    >
                        Type
                    </legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="option in kinds"
                            :key="option.key"
                            class="flex cursor-pointer flex-col gap-1 rounded-xl border p-3 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                            :class="
                                kind === option.key
                                    ? 'border-primary bg-primary/5'
                                    : 'border-border hover:bg-muted/50'
                            "
                            :data-testid="`stock-adjustment-type-${option.key}`"
                        >
                            <input
                                type="radio"
                                name="stock-adjustment-type"
                                :value="option.key"
                                :checked="kind === option.key"
                                class="sr-only"
                                @change="pickKind(option.key)"
                            />
                            <span class="flex items-center gap-2 font-medium"
                                ><component
                                    :is="option.icon"
                                    class="size-4 text-primary"
                                    aria-hidden="true"
                                />{{ option.title }}</span
                            >
                            <span class="text-xs text-muted-foreground">{{
                                option.hint
                            }}</span>
                        </label>
                    </div>
                </fieldset>
                <fieldset v-if="kind">
                    <legend
                        class="mb-2 flex items-center gap-2 text-sm font-semibold"
                    >
                        {{ kind === 'out' ? 'Reason' : 'What happened?' }}
                    </legend>
                    <div class="grid gap-3">
                        <label
                            v-for="choice in choices"
                            :key="choice.key"
                            class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                            :class="
                                picked === choice.key
                                    ? 'border-primary bg-primary/5'
                                    : 'border-border hover:bg-muted/50'
                            "
                            :data-testid="`update-stock-choice-${choice.key}`"
                        >
                            <input
                                v-model="picked"
                                type="radio"
                                name="update-stock-choice"
                                :value="choice.key"
                                class="sr-only"
                            />
                            <component
                                :is="choice.icon"
                                class="mt-0.5 size-5 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span class="min-w-0">
                                <span class="block font-medium">{{
                                    choice.title
                                }}</span>
                                <span
                                    class="block text-[13px] text-muted-foreground"
                                    >{{ choice.hint }}</span
                                >
                            </span>
                        </label>
                    </div>
                </fieldset>

                <p
                    v-if="needsMedicine"
                    role="status"
                    class="text-[13px] text-muted-foreground"
                >
                    Pick or scan the medicine first, then choose its batch.
                </p>
                <div class="flex items-center gap-2">
                    <Button
                        type="button"
                        class="min-h-11"
                        :disabled="!pickedChoice || needsMedicine"
                        data-testid="update-stock-continue"
                        @click="go"
                        >{{
                            picked === 'report'
                                ? 'Show the batches'
                                : 'Continue'
                        }}</Button
                    >
                </div>
            </div>
        </section>

        <ReportDifferenceSheet
            v-if="can.report"
            :target="reportTarget"
            :expected-branch-id="expectedBranchId"
            return-to="update-stock"
            :return-query="medicine ? { sku: medicine.publicId } : {}"
            @closed="closeReport"
        />
    </main>
</template>
