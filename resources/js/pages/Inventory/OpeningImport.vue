<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed, ref } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { formatDate } from '@/lib/presentation';
import { formatRinggit, trimQuantity } from '@/lib/supplier-terms';

type CheckedRow = {
    line: number;
    location: string;
    sku: string;
    stock_unit: string | null;
    batch_number: string;
    new_batch: boolean;
    expiry_date: string;
    quantity: string;
    unit_cost_sen: number | null;
    problems: string[];
};

const props = defineProps<{
    import: {
        branchName: string;
        expectedBranchId: number;
        columns: string[];
        maxRows: number;
        recorded: number;
        branches: {
            id: number;
            name: string;
            active: boolean;
            lines: number;
            signed: number;
            status: 'none' | 'signed' | 'wait';
            note: string;
        }[];
        checklist: {
            unitsToVerify: number;
            openingsToSign: number;
            sharedBarcodes: number;
        };
        pendingOpenings: {
            publicId: string;
            sku: string;
            unit: string;
            quantity: string;
            location: string;
            batch: string;
            expiry: string | null;
            canVerify: boolean;
        }[];
    };
}>();

// Run test fix (owner, 21 Dec 2026): Sign off happens in a pop-up on this card, as in the prototype, not on a separate page.
const signOpen = ref(false);
const signing = ref<string | null>(null);
const signKeys: Record<string, string> = {};
const signOff = (publicId: string, onDone?: () => void) => {
    signing.value = publicId;
    router.post(
        `/inventory/readiness/opening/${publicId}`,
        {
            expected_branch_id: props.import.expectedBranchId,
            lock_version: 0,
            retry_key: (signKeys[publicId] ??= crypto.randomUUID()),
            from: 'opening',
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                signing.value = null;
            },
            onSuccess: () => onDone?.(),
        },
    );
};
const signError = computed(
    () =>
        (usePage().props.errors as Record<string, string> | undefined)
            ?.default ?? '',
);
const signable = computed(() =>
    props.import.pendingOpenings.filter((row) => row.canVerify),
);
const signAll = () => {
    const next = signable.value[0];

    if (next) {
        signOff(next.publicId, () => signAll());
    }
};

// The file stays in this browser tab: it is checked, then sent again to record. KPJaya never stores it.
const file = ref<File | null>(null);
const checking = ref(false);
const recording = ref(false);
const checked = ref<{
    hash: string;
    errors: number;
    newBatches: number;
    rows: CheckedRow[];
} | null>(null);
const fileError = ref<string | undefined>();
const importKey = ref(crypto.randomUUID());

const csrf = (): string =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );

const choose = (event: Event) => {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    checked.value = null;
    fileError.value = undefined;
    importKey.value = crypto.randomUUID();
};

const check = async () => {
    if (!file.value) {
        fileError.value = 'Choose a CSV file.';

        return;
    }

    checking.value = true;
    fileError.value = undefined;
    checked.value = null;

    try {
        const body = new FormData();
        body.append(
            'expected_branch_id',
            String(props.import.expectedBranchId),
        );
        body.append('file', file.value);
        const response = await fetch('/inventory/opening-import/check', {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrf(),
            },
        });
        const payload = await response.json();

        if (!response.ok) {
            fileError.value =
                payload?.errors?.file?.[0] ??
                payload?.message ??
                'The file could not be checked.';

            return;
        }

        checked.value = payload;
    } catch {
        fileError.value = 'The file could not be checked. Try again.';
    } finally {
        checking.value = false;
    }
};

const ready = computed(
    () => checked.value !== null && checked.value.errors === 0,
);
// Page 52 (owner pick C, 9 Dec 2026): the blue card shows the three steps; the current one is ringed.
const done = computed(() => props.import.recorded > 0 && !checked.value);
const step = computed(() =>
    done.value || ready.value ? 3 : file.value ? 2 : 1,
);
const notice =
    'Synthetic data only. Not a Yezza data migration. Each opening still needs sign-off (Sign off on this card) by someone other than you.';
const steps = ['Choose a file', 'Check every row', 'Record openings'];
const fileOpen = ref(false);
// Prototype parity (owner, 20 Dec 2026): the upload steps open from Upload CSV on the active branch's row.
const uploadOpen = ref(props.import.recorded > 0);
const statusWords = {
    signed: [
        'Signed off',
        'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/15 dark:text-green-200',
    ],
    wait: [
        'Waiting for sign-off',
        'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-200',
    ],
    none: [
        'Not started',
        'bg-black/5 text-[#6e6e73] dark:bg-white/10 dark:text-muted-foreground',
    ],
} as const;
const readinessRows = computed(
    () =>
        [
            [
                'Barcodes shared by more than one SKU',
                props.import.checklist.sharedBarcodes,
            ],
            [
                'Opening counts waiting for an independent check',
                props.import.checklist.openingsToSign,
            ],
            [
                'SKUs whose base unit is not verified',
                props.import.checklist.unitsToVerify,
            ],
        ] as const,
);
const whyOpen = ref(false);
const resultColumns =
    'lg:grid-cols-[56px_minmax(170px,1.6fr)_minmax(150px,1.2fr)_110px_minmax(100px,0.8fr)_minmax(120px,0.8fr)_72px]';
// Daniel: ask before recording, because recorded openings cannot be edited.
const confirming = ref(false);
const recordCount = computed(() => checked.value?.rows.length ?? 0);
const askToRecord = () => {
    if (ready.value) {
        confirming.value = true;
    }
};
const record = () => {
    if (!file.value || !checked.value || !ready.value || recording.value) {
        return;
    }

    router.post(
        '/inventory/opening-import',
        {
            expected_branch_id: props.import.expectedBranchId,
            idempotency_key: importKey.value,
            file_hash: checked.value.hash,
            file: file.value,
        },
        {
            forceFormData: true,
            onStart: () => (recording.value = true),
            onSuccess: () => {
                // The page shows the success panel; a new import starts from a new file and a new key.
                checked.value = null;
                file.value = null;
                importKey.value = crypto.randomUUID();
            },
            onFinish: () => {
                recording.value = false;
                confirming.value = false;
            },
            onError: (errors) => {
                fileError.value =
                    errors.file ??
                    errors.idempotency_key ??
                    Object.values(errors)[0];
                checked.value = null;
            },
        },
    );
};
// Owner, 19 Dec 2026 (card, recommended): Add medicine to stock and Readiness left the Setup pills; they open from here.
const holds = (name: string) =>
    (
        (usePage().props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? []
    ).includes(name);
</script>

<template>
    <Head title="Import opening stock" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- Page 52 (owner pick C, 9 Dec 2026); Menu 8 (owner, 15 Dec 2026): the Opening stock tab of the Setup hub. -->
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="props.import.branchName"
        />
        <InventoryHubTabs hub="setup" current="opening" />

        <section
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            aria-labelledby="opening-branches-heading"
            data-testid="opening-branches"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2
                        id="opening-branches-heading"
                        class="text-base font-bold"
                    >
                        Opening stock
                    </h2>
                    <p
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        One-off, before a branch goes live: upload the count
                        sheet (batch, expiry, cost), then another person signs
                        it off. Batch and expiry cannot change after that.
                    </p>
                </div>
                <ActionLink
                    v-if="holds('inventory.references.manage.organisation')"
                    href="/inventory/setup"
                    variant="outline"
                    class="inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:h-auto lg:min-h-0"
                    data-testid="opening-add-medicine"
                    >Add medicine to stock</ActionLink
                >
            </div>
            <table class="w-full border-collapse text-[13px]">
                <thead>
                    <tr>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Branch
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Lines
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Note
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Status
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            <span class="sr-only">Action</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="branch in props.import.branches"
                        :key="branch.id"
                        class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                    >
                        <td class="px-1.5 py-2.5 align-middle font-semibold">
                            {{ branch.name }}
                        </td>
                        <td class="px-1.5 py-2.5 align-middle tabular-nums">
                            {{ branch.lines }}
                        </td>
                        <td class="px-1.5 py-2.5 align-middle">
                            {{ branch.note }}
                        </td>
                        <td class="px-1.5 py-2.5 align-middle">
                            <span
                                class="rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                :class="statusWords[branch.status][1]"
                                >{{ statusWords[branch.status][0] }}</span
                            >
                        </td>
                        <td class="px-1.5 py-2.5 text-right align-middle">
                            <template v-if="branch.active">
                                <Button
                                    v-if="branch.status === 'wait'"
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 lg:h-auto lg:min-h-0"
                                    data-testid="opening-sign-off"
                                    @click="signOpen = true"
                                    >Sign off</Button
                                >
                                <Button
                                    v-else
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 lg:h-auto lg:min-h-0"
                                    :aria-expanded="uploadOpen"
                                    aria-controls="opening-import-steps"
                                    data-testid="opening-upload-csv"
                                    @click="uploadOpen = !uploadOpen"
                                    >Upload CSV</Button
                                >
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
            <section
                v-show="uploadOpen"
                id="opening-import-steps"
                class="flex flex-col gap-3 rounded-2xl bg-muted/60 p-4"
                aria-label="Import opening stock"
                data-testid="opening-import-hero"
            >
                <ol
                    class="grid grid-cols-1 gap-2 sm:grid-cols-3 sm:gap-3"
                    data-testid="opening-import-step"
                >
                    <li
                        v-for="(label, index) in steps"
                        :key="label"
                        class="flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 text-[13px]"
                        :class="
                            step === index + 1
                                ? 'bg-card font-medium ring-2 ring-primary/60'
                                : 'bg-card/70 text-muted-foreground'
                        "
                        :aria-current="step === index + 1 ? 'step' : undefined"
                    >
                        <span
                            class="flex size-6 flex-none items-center justify-center rounded-full text-xs font-semibold"
                            :class="
                                step > index + 1 || (done && index === 2)
                                    ? 'bg-success-wash text-success'
                                    : 'bg-muted text-foreground'
                            "
                            aria-hidden="true"
                            >{{
                                step > index + 1 || (done && index === 2)
                                    ? '✓'
                                    : index + 1
                            }}</span
                        >
                        {{ label }}
                    </li>
                </ol>

                <div
                    v-if="done"
                    class="flex flex-wrap items-center gap-3 rounded-xl bg-card/70 px-3 py-2.5"
                    role="status"
                    data-testid="opening-import-success"
                >
                    <p class="min-w-0 flex-1">
                        <span class="font-semibold"
                            >{{ props.import.recorded }} opening
                            {{ props.import.recorded === 1 ? 'line' : 'lines' }}
                            recorded.</span
                        >
                        Each one now needs sign-off by someone other than you.
                    </p>
                    <Button
                        type="button"
                        class="min-h-11 rounded-full lg:min-h-9"
                        @click="signOpen = true"
                        >Sign off</Button
                    >
                </div>

                <form
                    class="flex flex-wrap items-center gap-2"
                    @submit.prevent="check"
                >
                    <div class="w-full min-w-0 sm:w-auto sm:flex-1">
                        <span id="opening-import-file-label" class="sr-only"
                            >CSV file</span
                        >
                        <FileChooseButton
                            id="opening-import-file"
                            accept=".csv,text/csv"
                            :label="
                                file ? 'Choose another file' : 'Choose CSV file'
                            "
                            :status="file ? file.name : 'No file chosen'"
                            status-id="opening-import-file-state"
                            aria-describedby="opening-import-error"
                            @change="choose"
                        />
                    </div>
                    <Button
                        as-child
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        ><a href="/inventory/opening-import/template"
                            >Download the template</a
                        ></Button
                    >
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-[13px] whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        :aria-expanded="fileOpen"
                        aria-controls="opening-import-file-rules"
                        @click="fileOpen = !fileOpen"
                    >
                        <Info class="size-4" aria-hidden="true" />
                        {{ fileOpen ? 'Hide' : 'What the file needs' }}
                    </button>
                    <Button
                        v-if="ready && checked"
                        type="button"
                        class="min-h-11 w-full rounded-full sm:w-auto lg:min-h-9"
                        :disabled="recording || !ready"
                        data-testid="opening-import-record"
                        @click="askToRecord"
                        >Record {{ checked.rows.length }}
                        {{
                            checked.rows.length === 1 ? 'opening' : 'openings'
                        }}</Button
                    >
                    <Button
                        v-else
                        type="submit"
                        class="min-h-11 w-full rounded-full sm:w-auto lg:min-h-9"
                        :disabled="checking || !file"
                        >{{ checking ? 'Checking…' : 'Check file' }}</Button
                    >
                </form>
                <InputError id="opening-import-error" :message="fileError" />
                <p
                    class="text-[13px] text-warning-strong"
                    data-testid="opening-import-notice"
                >
                    {{ notice }}
                </p>
            </section>
        </section>

        <section
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            aria-labelledby="opening-readiness-heading"
            data-testid="opening-readiness"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2
                        id="opening-readiness-heading"
                        class="text-base font-bold"
                    >
                        Readiness
                    </h2>
                    <p
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        Before a branch goes live: things to fix so stock is
                        right from day one.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    class="inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] hover:bg-primary/10 lg:h-auto lg:min-h-0"
                    :aria-expanded="whyOpen"
                    aria-controls="opening-readiness-why"
                    @click="whyOpen = !whyOpen"
                    >Why this matters</Button
                >
            </div>
            <p
                v-show="whyOpen"
                id="opening-readiness-why"
                class="text-[13px] text-muted-foreground"
            >
                A shared barcode opens the wrong item; an unchecked count or
                base unit puts the wrong quantity in stock.
            </p>
            <table class="w-full border-collapse text-[13px]">
                <thead>
                    <tr>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Check
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Count
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Status
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="[label, count] in readinessRows"
                        :key="label"
                        class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                    >
                        <td class="px-1.5 py-2.5 align-middle font-semibold">
                            <a
                                href="/inventory/readiness"
                                class="hover:underline"
                                >{{ label }}</a
                            >
                        </td>
                        <td class="px-1.5 py-2.5 align-middle tabular-nums">
                            {{ count }}
                        </td>
                        <td class="px-1.5 py-2.5 align-middle">
                            <span
                                class="rounded-full px-[9px] py-0.5 text-xs font-semibold"
                                :class="
                                    count
                                        ? 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-200'
                                        : 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/15 dark:text-green-200'
                                "
                                >{{ count ? 'To fix' : 'OK' }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section
            v-show="fileOpen"
            id="opening-import-file-rules"
            class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <h2 class="text-[15px] font-semibold">What the file needs</h2>
            <p class="mt-1 text-[13px] text-muted-foreground">
                A CSV with these columns, in this order, up to
                {{ props.import.maxRows }} rows. Checking records nothing.
            </p>
            <ul class="mt-2 grid gap-x-6 gap-y-1 text-[13px] sm:grid-cols-2">
                <li><code>location_code</code>: a location at this branch</li>
                <li><code>sku_code</code>: an active SKU</li>
                <li><code>batch_number</code>: new or existing</li>
                <li><code>expiry_date</code>: YYYY-MM-DD, after today</li>
                <li><code>quantity</code>: in the SKU's stock unit</li>
                <li data-testid="opening-import-cost-column">
                    <code>unit_cost</code> (optional): RM per stock unit. It
                    uses the weighted average cost policy approved by the
                    clinic's accountant.
                </li>
            </ul>
        </section>

        <section
            v-if="checked"
            class="flex min-w-0 flex-col gap-1 rounded-2xl bg-card px-3.5 pt-4 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="opening-import-result"
        >
            <div
                class="mx-1.5 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
            >
                <h2
                    id="opening-import-result"
                    class="text-[15px] font-semibold"
                >
                    {{ checked.rows.length }}
                    {{ checked.rows.length === 1 ? 'row' : 'rows' }} checked
                </h2>
                <p
                    v-if="checked.errors > 0"
                    class="font-medium text-destructive"
                    role="alert"
                >
                    {{ checked.errors }}
                    {{ checked.errors === 1 ? 'row has' : 'rows have' }} a
                    problem.
                    {{
                        'Fix the file and check it again. Nothing is recorded until every row is OK.'
                    }}
                </p>
                <p v-else class="text-[13px] text-muted-foreground">
                    Every row is OK. Recording adds
                    {{ checked.rows.length }} opening
                    {{ checked.rows.length === 1 ? 'line' : 'lines' }} and
                    {{ checked.newBatches }} new
                    {{ checked.newBatches === 1 ? 'batch' : 'batches' }}.
                </p>
            </div>
            <div
                class="mt-1 hidden gap-3 border-b border-border/60 px-2 pb-2 text-xs font-medium text-muted-foreground lg:grid"
                :class="resultColumns"
                aria-hidden="true"
            >
                <span>Row</span><span>SKU · location</span><span>Batch</span
                ><span>Expires</span><span>Quantity</span><span>Unit cost</span
                ><span>Result</span>
            </div>
            <ul aria-label="Checked rows">
                <li
                    v-for="row in checked.rows"
                    :key="row.line"
                    class="border-b border-border/60 px-2 py-2.5 last:border-b-0 lg:py-2"
                    :class="
                        row.problems.length
                            ? 'rounded-lg bg-destructive/10'
                            : ''
                    "
                >
                    <div
                        class="flex flex-wrap items-baseline gap-x-3 gap-y-1 lg:grid lg:items-center lg:gap-3"
                        :class="resultColumns"
                    >
                        <span class="text-muted-foreground tabular-nums"
                            ><span class="lg:sr-only">Row </span
                            >{{ row.line }}</span
                        >
                        <span
                            class="min-w-0 truncate font-medium"
                            :title="`${row.sku} · ${row.location}`"
                            >{{ row.sku }} · {{ row.location }}</span
                        >
                        <span class="flex min-w-0 items-center gap-1.5"
                            ><span class="truncate"
                                ><span class="lg:sr-only">Batch </span
                                >{{ row.batch_number }}</span
                            ><span
                                v-if="row.new_batch && !row.problems.length"
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                                >New batch</span
                            ></span
                        >
                        <span class="whitespace-nowrap"
                            ><span class="lg:sr-only">Expires </span
                            >{{
                                /^\d{4}-\d{2}-\d{2}$/.test(row.expiry_date)
                                    ? formatDate(row.expiry_date)
                                    : row.expiry_date
                            }}</span
                        >
                        <span class="truncate tabular-nums"
                            >{{ trimQuantity(row.quantity) }}
                            {{ row.stock_unit ?? '' }}</span
                        >
                        <span
                            v-if="row.unit_cost_sen !== null"
                            class="whitespace-nowrap text-muted-foreground tabular-nums"
                            >RM {{ formatRinggit(row.unit_cost_sen) }} a
                            unit</span
                        >
                        <span
                            v-else
                            class="hidden text-muted-foreground lg:block"
                            >—</span
                        >
                        <span
                            v-if="!row.problems.length"
                            class="ml-auto font-medium text-success lg:ml-0"
                            >OK</span
                        >
                        <span
                            v-else
                            class="ml-auto font-medium text-destructive lg:ml-0"
                            >Problem</span
                        >
                    </div>
                    <ul
                        v-if="row.problems.length"
                        class="mt-1 list-disc pl-5 text-destructive lg:pl-[76px]"
                    >
                        <li v-for="problem in row.problems" :key="problem">
                            {{ problem }}
                        </li>
                    </ul>
                </li>
            </ul>
        </section>
        <OperationalConfirmDialog
            v-model:open="confirming"
            title="Record this opening stock?"
            description="They cannot be edited afterwards. Each still needs sign-off by someone other than you."
            :hero="{
                label: 'Opening stock',
                value: `${recordCount} ${recordCount === 1 ? 'line' : 'lines'}`,
                detail: props.import.branchName,
            }"
            :confirm-label="`Record ${recordCount === 1 ? 'opening' : 'openings'}`"
            processing-label="Recording…"
            :processing="recording"
            @confirm="record"
        />
        <Dialog v-model:open="signOpen">
            <DialogContent
                class="max-h-[90vh] overflow-y-auto sm:max-w-2xl"
                data-testid="opening-sign-dialog"
            >
                <DialogHeader>
                    <DialogTitle>Sign off opening stock</DialogTitle>
                    <DialogDescription
                        >{{ props.import.branchName }}. Check each line against
                        the shelf. The person who recorded a line cannot sign it
                        off.</DialogDescription
                    >
                </DialogHeader>
                <p
                    v-if="props.import.checklist.unitsToVerify > 0"
                    class="rounded-xl bg-warning/10 px-3 py-2 text-[13px]"
                >
                    {{ props.import.checklist.unitsToVerify }} stock
                    {{
                        props.import.checklist.unitsToVerify === 1
                            ? 'unit'
                            : 'units'
                    }}
                    must be verified before their openings can be signed off.
                    <a
                        href="/inventory/readiness"
                        class="font-medium text-primary underline"
                        >Verify units</a
                    >
                </p>
                <InputError :message="signError" />
                <p
                    v-if="props.import.pendingOpenings.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Nothing is waiting for sign-off.
                </p>
                <ul v-else class="divide-y text-[13px]">
                    <li
                        v-for="row in props.import.pendingOpenings"
                        :key="row.publicId"
                        class="flex flex-wrap items-center justify-between gap-2 py-2"
                        data-testid="opening-sign-line"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="font-semibold">{{ row.sku }}</span>
                            · {{ row.location }} · batch {{ row.batch }} ·
                            expires {{ formatDate(row.expiry) }} ·
                            <span class="font-medium tabular-nums"
                                >{{ trimQuantity(row.quantity) }}
                                {{ row.unit }}</span
                            >
                        </span>
                        <Button
                            v-if="row.canVerify"
                            size="sm"
                            variant="outline"
                            class="rounded-full"
                            :disabled="signing !== null"
                            @click="signOff(row.publicId)"
                            >Sign off</Button
                        >
                        <span v-else class="text-xs text-muted-foreground"
                            >Another person signs this off</span
                        >
                    </li>
                </ul>
                <div class="flex justify-end">
                    <Button
                        v-if="signable.length > 1"
                        type="button"
                        class="rounded-full"
                        :disabled="signing !== null"
                        @click="signAll"
                        >Sign off all {{ signable.length }}</Button
                    >
                </div>
            </DialogContent>
        </Dialog>
    </main>
</template>
