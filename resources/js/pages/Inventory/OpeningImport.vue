<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed, ref } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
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
    };
}>();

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
    'Synthetic data only. Not a Yezza data migration. Each opening still needs sign-off on Pilot readiness by someone other than you.';
const steps = ['Choose a file', 'Check every row', 'Record openings'];
const fileOpen = ref(false);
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
            :description="props.import.branchName"
        >
            <template #actions>
                <ActionLink
                    v-if="holds('inventory.references.manage.organisation')"
                    href="/inventory/setup"
                    variant="outline"
                    class="min-h-11 rounded-full lg:min-h-9"
                    data-testid="opening-add-medicine"
                    >Add medicine to stock</ActionLink
                >
                <ActionLink
                    href="/inventory/readiness"
                    variant="outline"
                    class="min-h-11 rounded-full lg:min-h-9"
                    data-testid="opening-readiness"
                    >Readiness</ActionLink
                >
            </template>
        </PageHeader>
        <InventoryHubTabs hub="setup" current="opening" />

        <section
            class="flex flex-col gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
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
                <ActionLink
                    href="/inventory/readiness"
                    variant="default"
                    class="min-h-11 lg:min-h-9"
                    >Go to Pilot readiness for sign-off</ActionLink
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
            :title="`Record ${recordCount} opening ${recordCount === 1 ? 'line' : 'lines'} at ${props.import.branchName}?`"
            description="They cannot be edited afterwards. Each still needs sign-off by someone other than you."
            :confirm-label="`Record ${recordCount === 1 ? 'opening' : 'openings'}`"
            processing-label="Recording…"
            :processing="recording"
            @confirm="record"
        />
    </main>
</template>
