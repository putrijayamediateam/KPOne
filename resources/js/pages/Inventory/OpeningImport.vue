<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InputError from '@/components/InputError.vue';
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

// The file stays in this browser tab: it is checked, then sent again to record. KPOne never stores it.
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

const stepLabel = computed(() =>
    props.import.recorded > 0 && !checked.value
        ? 'Step 3 of 3 · recorded'
        : checked.value
          ? 'Step 2 of 3 · check the rows'
          : file.value
            ? 'Step 1 of 3 · check the file'
            : 'Step 1 of 3 · choose a file',
);
const ready = computed(
    () => checked.value !== null && checked.value.errors === 0,
);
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
</script>

<template>
    <Head title="Import opening stock" />
    <main
        class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 text-sm lg:grid lg:grid-flow-row-dense lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start lg:px-8 lg:[&>*]:col-span-2"
    >
        <BackLink
            href="/inventory/readiness"
            label="Pilot
            readiness"
        />
        <PageHeader
            title="Import opening stock"
            :description="`${props.import.branchName} · Record this branch's opening stock from one CSV. Check it first: every row is recorded, or none.`"
        />
        <p
            class="rounded-xl bg-warning-wash p-4 text-sm text-foreground"
            data-testid="opening-import-notice"
        >
            Synthetic data only. Not a Yezza data migration. Each opening still
            needs sign-off on Pilot readiness by someone other than you.
        </p>

        <section
            v-if="props.import.recorded > 0 && !checked"
            class="space-y-2 rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-1!"
            role="status"
            data-testid="opening-import-success"
        >
            <h2 class="text-[15px] font-semibold">
                {{ props.import.recorded }} opening
                {{ props.import.recorded === 1 ? 'line' : 'lines' }} recorded
            </h2>
            <p class="text-sm">
                Each one now needs sign-off by someone other than you.
            </p>
            <ActionLink
                href="/inventory/readiness"
                variant="outline"
                class="min-h-11 lg:min-h-9"
                >Go to Pilot readiness for sign-off</ActionLink
            >
        </section>

        <!-- CL3 (demo layout): from lg the file description is a panel on the right and the form a card on the left. -->
        <section
            class="space-y-3 rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-2! lg:row-span-3"
        >
            <h2 class="text-[15px] font-semibold">The file</h2>
            <p class="text-sm">
                A CSV with these columns, in this order, up to
                {{ props.import.maxRows }} rows:
            </p>
            <ul class="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-1">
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
            class="space-y-2 rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-2!"
            aria-labelledby="opening-signoff-heading"
        >
            <h2 id="opening-signoff-heading" class="text-[15px] font-semibold">
                Independent sign-off
            </h2>
            <p class="text-[12.5px] text-muted-foreground">
                You record. Sign-off is by someone other than you, on Pilot
                readiness.
            </p>
            <ActionLink
                href="/inventory/readiness"
                variant="outline"
                class="min-h-11 w-full rounded-full border-0 bg-muted hover:bg-muted/70 lg:min-h-9"
                >Pilot readiness</ActionLink
            >
            <ActionLink
                href="/inventory/skus"
                variant="outline"
                class="min-h-11 w-full rounded-full border-0 bg-muted hover:bg-muted/70 lg:min-h-9"
                >SKUs</ActionLink
            >
        </section>
        <details
            class="rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-2!"
            open
        >
            <summary class="cursor-pointer text-[15px] font-semibold">
                About this page
            </summary>
            <p class="pt-2 text-[12.5px] text-muted-foreground">
                Check a CSV of opening stock and record the openings. Synthetic
                data only. Not a Yezza data migration.
            </p>
        </details>
        <details
            class="rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-2!"
        >
            <summary class="cursor-pointer text-[15px] font-semibold">
                Related pages
            </summary>
            <div class="flex flex-col gap-2 pt-2">
                <ActionLink
                    href="/inventory/readiness"
                    variant="outline"
                    class="min-h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:min-h-9"
                    >Pilot readiness</ActionLink
                >
                <ActionLink
                    href="/inventory/skus"
                    variant="outline"
                    class="min-h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:min-h-9"
                    >SKUs</ActionLink
                >
            </div>
        </details>
        <section
            class="space-y-3 rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-1!"
        >
            <div class="flex flex-wrap items-center gap-2.5">
                <h2 class="text-[17px] font-semibold">
                    Import opening stock · {{ props.import.branchName }}
                </h2>
                <span
                    class="rounded-full bg-info-wash px-2.5 py-0.5 text-xs font-semibold text-info"
                    data-testid="opening-import-step"
                    >{{ stepLabel }}</span
                >
            </div>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="check"
            >
                <Button
                    as-child
                    variant="outline"
                    class="min-h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:min-h-9"
                    ><a href="/inventory/opening-import/template"
                        >Download the template</a
                    ></Button
                >
                <div class="grid min-w-0 flex-1 gap-2 text-[13px] font-medium">
                    <span id="opening-import-file-label">CSV file</span>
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
                    type="submit"
                    variant="outline"
                    class="min-h-11 w-full rounded-full border-0 bg-muted hover:bg-muted/70 sm:w-auto lg:min-h-9"
                    :disabled="checking || !file"
                    >Check file</Button
                >
            </form>
            <InputError id="opening-import-error" :message="fileError" />
        </section>
        <section
            v-if="!checked"
            class="space-y-2 rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-1!"
            aria-labelledby="opening-import-placeholder"
        >
            <h2
                id="opening-import-placeholder"
                class="text-[15px] font-semibold"
            >
                Checked rows
            </h2>
            <p class="text-muted-foreground">
                Choose a CSV file and press Check file. Nothing is recorded by
                checking.
            </p>
        </section>

        <section
            v-if="checked"
            class="space-y-3 rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-1!"
            aria-labelledby="opening-import-result"
        >
            <h2 id="opening-import-result" class="text-[15px] font-semibold">
                {{ checked.rows.length }}
                {{ checked.rows.length === 1 ? 'row' : 'rows' }} checked
            </h2>
            <p
                v-if="checked.errors > 0"
                class="font-medium text-destructive"
                role="alert"
            >
                {{ checked.errors }}
                {{ checked.errors === 1 ? 'row has' : 'rows have' }} a problem.
                Fix the file and check it again. Nothing is recorded until every
                row is OK.
            </p>
            <div
                v-else
                class="flex flex-wrap items-center gap-3 rounded-[10px] bg-card-quiet p-3"
            >
                <p class="min-w-0 flex-1 text-sm">
                    Every row is OK. Recording adds
                    {{ checked.rows.length }} opening
                    {{ checked.rows.length === 1 ? 'line' : 'lines' }} and
                    {{ checked.newBatches }} new
                    {{ checked.newBatches === 1 ? 'batch' : 'batches' }}.
                </p>
                <Button
                    type="button"
                    class="min-h-11 w-full sm:w-auto lg:min-h-9"
                    :disabled="recording || !ready"
                    data-testid="opening-import-record"
                    @click="askToRecord"
                    >Record {{ checked.rows.length }}
                    {{
                        checked.rows.length === 1 ? 'opening' : 'openings'
                    }}</Button
                >
            </div>
            <div
                class="hidden rounded-t-[10px] border border-b-0 px-3 py-2 text-[11.5px] font-medium text-muted-foreground md:grid md:grid-cols-[64px_minmax(0,1.6fr)_minmax(0,1.2fr)_96px_minmax(0,1fr)_minmax(0,1fr)_72px] md:items-baseline md:gap-x-3"
                aria-hidden="true"
            >
                <span>Row</span><span>SKU · location</span><span>Batch</span
                ><span>Expiry</span><span>Quantity</span><span>Unit cost</span
                ><span>Result</span>
            </div>
            <ul
                class="divide-y overflow-hidden rounded-[10px] border md:mt-0! md:rounded-t-none"
                aria-label="Checked rows"
            >
                <li
                    v-for="row in checked.rows"
                    :key="row.line"
                    class="p-3 text-sm"
                    :class="row.problems.length ? 'bg-destructive/10' : ''"
                >
                    <div
                        class="flex flex-wrap items-baseline gap-x-3 gap-y-1 md:grid md:grid-cols-[64px_minmax(0,1.6fr)_minmax(0,1.2fr)_96px_minmax(0,1fr)_minmax(0,1fr)_72px] md:items-baseline md:gap-x-3"
                    >
                        <span class="text-muted-foreground"
                            >Row {{ row.line }}</span
                        >
                        <span class="font-medium break-words"
                            >{{ row.sku }} · {{ row.location }}</span
                        >
                        <span class="break-words"
                            >Batch {{ row.batch_number }}
                            <span
                                v-if="row.new_batch && !row.problems.length"
                                class="ml-1 rounded-lg bg-muted px-2 py-0.5 text-xs font-medium"
                                >New batch</span
                            ></span
                        >
                        <span
                            >Exp
                            {{
                                /^\d{4}-\d{2}-\d{2}$/.test(row.expiry_date)
                                    ? formatDate(row.expiry_date)
                                    : row.expiry_date
                            }}</span
                        >
                        <span class="tabular-nums"
                            >{{ trimQuantity(row.quantity) }}
                            {{ row.stock_unit ?? '' }}</span
                        >
                        <span
                            v-if="row.unit_cost_sen !== null"
                            class="text-muted-foreground tabular-nums"
                            >RM {{ formatRinggit(row.unit_cost_sen) }} a
                            unit</span
                        >
                        <span v-else class="hidden md:block"></span>
                        <span
                            v-if="!row.problems.length"
                            class="ml-auto font-medium md:ml-0"
                            >OK</span
                        >
                        <span
                            v-else
                            class="ml-auto font-medium text-destructive md:ml-0"
                            >Problem</span
                        >
                    </div>
                    <ul
                        v-if="row.problems.length"
                        class="mt-1 list-disc pl-5 text-destructive"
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
