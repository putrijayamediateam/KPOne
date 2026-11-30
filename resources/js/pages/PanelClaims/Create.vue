<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { myr } from '@/types/billing';
import type { InvoiceAdjustmentSummary } from '@/types/billing';

const props = defineProps<{
    branch: { id: number; today: string };
    allocation: {
        publicId: string;
        lockVersion: number;
        invoiceLockVersion: number;
        panelName: string;
        amountSen: number;
        patientName: string;
        invoiceNumber: string;
        invoiceTotalSen: number;
        invoiceBreakdown: InvoiceAdjustmentSummary;
        visitDate: string;
        visitDateTime: string;
        lines: {
            id: number;
            name: string;
            quantity: string;
            unitPriceSen: number;
            totalSen: number;
        }[];
    };
}>();
const form = useForm({
    expected_branch_id: props.branch.id,
    allocation_lock_version: props.allocation.lockVersion,
    invoice_lock_version: props.allocation.invoiceLockVersion,
    idempotency_key: crypto.randomUUID(),
    submitted_date: props.branch.today,
    remarks: '',
    photos: [] as File[],
});
const page = ref(1);
const pages = computed(() =>
    Math.max(1, Math.ceil(props.allocation.lines.length / 10)),
);
const lines = computed(() =>
    props.allocation.lines.slice((page.value - 1) * 10, page.value * 10),
);
const photoError = ref('');
const selectPhotos = (files: FileList | null) => {
    if (!files) {
        return;
    }

    const selected = [...form.photos, ...Array.from(files)];

    if (
        selected.length > 10 ||
        selected.some(
            (file) =>
                !['image/jpeg', 'image/png'].includes(file.type) ||
                file.size > 5 * 1024 * 1024 ||
                file.size === 0,
        )
    ) {
        photoError.value =
            'Select up to 10 JPG or PNG photos, at most 5 MB each.';

        return;
    }

    photoError.value = '';
    form.photos = selected;
};
const createClaim = () =>
    form.post(
        `/panel-claims/allocations/${encodeURIComponent(props.allocation.publicId)}`,
        { forceFormData: true },
    );
const errors = computed(() => Object.entries(form.errors));
// UX-7: these fields announce their own error through InputError, so the summary repeats
// them on screen only; every other error is announced here.
const fieldAnnouncedErrors = new Set(['submitted_date', 'remarks', 'photos']);
</script>

<template>
    <Head title="Create panel claim" />
    <main
        class="mx-auto w-full max-w-[1400px] space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <form class="space-y-4" @submit.prevent="createClaim">
            <header class="flex flex-wrap items-center gap-3">
                <div class="min-w-0">
                    <h1
                        class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                    >
                        Create panel claim
                    </h1>
                    <p class="text-[13px] text-muted-foreground">
                        The claim starts as Submitted. Nothing is sent to the
                        Panel from KPOne.
                    </p>
                </div>
                <Link
                    href="/panel-claims"
                    aria-label="Back to Panel Claims"
                    class="ml-auto inline-flex size-11 items-center justify-center rounded-full bg-muted text-foreground hover:bg-accent"
                    >←</Link
                >
            </header>
            <div
                v-if="errors.length"
                class="rounded-[14px] border border-destructive p-4 text-sm text-destructive"
            >
                <p
                    v-for="[field, message] in errors"
                    :key="field"
                    :role="
                        fieldAnnouncedErrors.has(field) ? undefined : 'alert'
                    "
                >
                    {{ message }}
                </p>
            </div>
            <div
                class="grid items-start gap-4 lg:grid-cols-[17.5rem_minmax(0,1fr)] xl:grid-cols-[17.5rem_minmax(0,1fr)_20rem]"
            >
                <aside class="flex min-w-0 flex-col gap-3.5">
                    <section
                        aria-labelledby="h-inv"
                        class="flex flex-col gap-1 rounded-[14px] p-[18px] text-white"
                        style="
                            background: radial-gradient(
                                120% 160% at 0% 0%,
                                #5ac8fa 0%,
                                #007aff 40%,
                                #0062cc 100%
                            );
                        "
                    >
                        <span class="text-xs opacity-85">Invoice details</span>
                        <h2
                            id="h-inv"
                            class="text-xl font-semibold tracking-[-0.02em]"
                        >
                            {{ allocation.invoiceNumber }}
                        </h2>
                        <span class="text-[13px] opacity-90"
                            >{{ allocation.panelName }} · visit
                            {{ allocation.visitDateTime }}</span
                        >
                        <div class="mt-2 flex flex-wrap items-baseline gap-2">
                            <span
                                class="text-2xl font-bold tracking-[-0.02em] tabular-nums"
                                >{{ myr(allocation.amountSen) }}</span
                            >
                            <span class="text-[12.5px] opacity-85"
                                >Panel share to claim</span
                            >
                        </div>
                    </section>
                    <section
                        aria-labelledby="h-pt"
                        class="flex flex-col rounded-[14px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(0,0,0,0.05),0_0_0_1px_rgba(0,0,0,0.04)]"
                    >
                        <h2 id="h-pt" class="mb-1 text-[15px] font-semibold">
                            Patient details
                        </h2>
                        <div
                            class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60"
                        >
                            <span class="text-muted-foreground">Name</span>
                            <span class="text-right font-medium">{{
                                allocation.patientName
                            }}</span>
                        </div>
                        <p
                            class="flex min-h-10 items-center text-sm text-muted-foreground"
                        >
                            Chit no: N/A
                        </p>
                    </section>
                    <section
                        aria-labelledby="h-bill"
                        class="flex flex-col rounded-[14px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(0,0,0,0.05),0_0_0_1px_rgba(0,0,0,0.04)]"
                    >
                        <h2 id="h-bill" class="mb-1 text-[15px] font-semibold">
                            Billing details
                        </h2>
                        <div
                            class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60"
                        >
                            <span class="shrink-0 text-muted-foreground"
                                >Billed to</span
                            >
                            <span class="text-right font-medium">{{
                                allocation.patientName
                            }}</span>
                        </div>
                        <p
                            class="flex min-h-10 items-center border-b border-border/60 text-sm text-muted-foreground"
                        >
                            Staff ID: N/A
                        </p>
                        <p
                            class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >Invoice no.:</span
                            >
                            <span class="font-medium tabular-nums">{{
                                allocation.invoiceNumber
                            }}</span>
                        </p>
                        <p
                            class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >Visit date and time:</span
                            >
                            <span class="text-right font-medium">{{
                                allocation.visitDateTime
                            }}</span>
                        </p>
                        <dl
                            aria-label="Invoice amount breakdown"
                            class="contents"
                        >
                            <div
                                class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60"
                            >
                                <dt class="text-muted-foreground">
                                    Original subtotal
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        myr(
                                            allocation.invoiceBreakdown
                                                .subtotalSen,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div
                                class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60"
                            >
                                <dt class="text-muted-foreground">
                                    Invoice adjustment
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        allocation.invoiceBreakdown
                                            .adjustmentSen < 0
                                            ? '−'
                                            : '+'
                                    }}{{
                                        myr(
                                            Math.abs(
                                                allocation.invoiceBreakdown
                                                    .adjustmentSen,
                                            ),
                                        )
                                    }}
                                </dd>
                            </div>
                            <div
                                class="flex min-h-10 items-center justify-between gap-3 border-b border-border/60"
                            >
                                <dt class="text-muted-foreground">
                                    Adjusted total
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ myr(allocation.invoiceTotalSen) }}
                                </dd>
                            </div>
                            <div
                                class="flex min-h-10 items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">
                                    Panel share
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ myr(allocation.amountSen) }}
                                </dd>
                            </div>
                        </dl>
                    </section>
                </aside>

                <div class="flex min-w-0 flex-col gap-3.5">
                    <section
                        aria-labelledby="h-items"
                        class="rounded-[14px] bg-card px-4 pt-4 pb-3 shadow-[0_1px_2px_rgba(0,0,0,0.05),0_0_0_1px_rgba(0,0,0,0.04)]"
                    >
                        <div class="mx-1 mb-2.5 flex items-center gap-2.5">
                            <h2
                                id="h-items"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Treatment items
                            </h2>
                            <span class="text-[12.5px] text-muted-foreground"
                                >from the invoice · 10 a page</span
                            >
                        </div>
                        <div class="overflow-x-auto">
                            <table
                                class="w-full text-left text-[13px] tabular-nums"
                            >
                                <thead>
                                    <tr
                                        class="text-[11.5px] font-semibold text-muted-foreground"
                                    >
                                        <th class="border-b px-2 pb-2">
                                            Item name
                                        </th>
                                        <th
                                            class="border-b px-2 pb-2 text-right"
                                        >
                                            Qty
                                        </th>
                                        <th
                                            class="border-b px-2 pb-2 text-right"
                                        >
                                            Rate
                                        </th>
                                        <th
                                            class="border-b px-2 pb-2 text-right"
                                        >
                                            Total
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="line in lines"
                                        :key="line.id"
                                        class="border-b border-border/60"
                                    >
                                        <td class="h-[42px] px-2">
                                            {{ line.name }}
                                        </td>
                                        <td class="px-2 text-right">
                                            {{ Number(line.quantity) }}
                                        </td>
                                        <td
                                            class="px-2 text-right whitespace-nowrap"
                                        >
                                            {{ myr(line.unitPriceSen) }}
                                        </td>
                                        <td
                                            class="px-2 text-right font-medium whitespace-nowrap"
                                        >
                                            {{ myr(line.totalSen) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div
                            class="mx-1 mt-2.5 flex flex-wrap items-center justify-between gap-3 text-[12.5px] text-muted-foreground"
                        >
                            <div class="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    class="min-h-11 rounded-full px-4 lg:min-h-9"
                                    :disabled="page === 1"
                                    @click="page--"
                                    >Previous</Button
                                ><span>Page {{ page }} of {{ pages }}</span
                                ><Button
                                    type="button"
                                    variant="secondary"
                                    class="min-h-11 rounded-full px-4 lg:min-h-9"
                                    :disabled="page === pages"
                                    @click="page++"
                                    >Next</Button
                                >
                            </div>
                            <p class="font-semibold text-foreground">
                                Total: {{ myr(allocation.invoiceTotalSen) }} ({{
                                    allocation.lines.length
                                }}
                                items)
                            </p>
                        </div>
                    </section>

                    <section
                        aria-labelledby="h-claim"
                        class="flex min-w-0 flex-col gap-3.5 rounded-[14px] bg-card p-[18px] shadow-[0_1px_2px_rgba(0,0,0,0.05),0_0_0_1px_rgba(0,0,0,0.04)]"
                    >
                        <h2
                            id="h-claim"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Panel claim details
                        </h2>
                        <div class="flex flex-wrap gap-3.5">
                            <div
                                class="flex min-w-[220px] flex-1 flex-col gap-1.5"
                            >
                                <label
                                    for="submitted-date"
                                    class="text-[13px] font-medium"
                                    >Submitted date</label
                                ><DateField
                                    id="submitted-date"
                                    v-model="form.submitted_date"
                                    required
                                    :min="allocation.visitDate"
                                    :max="branch.today"
                                /><InputError
                                    :message="form.errors.submitted_date"
                                />
                                <span class="text-xs text-muted-foreground"
                                    >Between the visit date and today</span
                                >
                            </div>
                            <div
                                class="flex min-w-[220px] flex-1 flex-col gap-1.5"
                            >
                                <span class="text-[13px] font-medium"
                                    >Amount claimed</span
                                >
                                <span
                                    class="flex min-h-11 items-center justify-between gap-3 rounded-[14px] bg-muted/60 px-3.5 text-muted-foreground"
                                    ><span>{{ allocation.panelName }}</span
                                    ><span
                                        class="font-semibold whitespace-nowrap text-foreground tabular-nums"
                                        >{{ myr(allocation.amountSen) }}</span
                                    ></span
                                >
                                <span class="text-xs text-muted-foreground"
                                    >The approved Panel share</span
                                >
                            </div>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="remarks" class="text-[13px] font-medium"
                                >Remarks</label
                            ><textarea
                                id="remarks"
                                v-model="form.remarks"
                                maxlength="500"
                                rows="3"
                                class="min-h-[72px] w-full rounded-[14px] border-0 bg-muted/60 px-3.5 py-3"
                            /><InputError :message="form.errors.remarks" />
                            <p class="text-xs text-muted-foreground">
                                {{ form.remarks.length }}/500 · no diagnosis or
                                clinical notes
                            </p>
                        </div>
                        <div class="flex flex-col gap-2">
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <label
                                    for="photos"
                                    class="text-[13px] font-medium"
                                    >Upload photo
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >· JPG or PNG, up to 5 MB each</span
                                    ></label
                                >
                                <span
                                    class="text-[12.5px] font-semibold text-muted-foreground"
                                    >{{ form.photos.length }} of 10</span
                                >
                            </div>
                            <div
                                class="rounded-[14px] border-2 border-dashed p-4"
                                @dragover.prevent
                                @drop.prevent="
                                    selectPhotos(
                                        $event.dataTransfer?.files ?? null,
                                    )
                                "
                            >
                                <p class="mb-3 text-sm text-muted-foreground">
                                    <span class="max-lg:hidden"
                                        >Drop photos here or choose files.
                                    </span>
                                    JPG and PNG, max 5 MB each; up to 10 photos.
                                </p>
                                <FileChooseButton
                                    id="photos"
                                    accept="image/jpeg,image/png"
                                    multiple
                                    label="Choose photos"
                                    :status="
                                        form.photos.length === 0
                                            ? 'No photos chosen'
                                            : `${form.photos.length} photo${form.photos.length === 1 ? '' : 's'} chosen`
                                    "
                                    status-id="photos-status"
                                    @change="
                                        selectPhotos(
                                            ($event.target as HTMLInputElement)
                                                .files,
                                        )
                                    "
                                />
                            </div>
                            <InputError
                                :message="photoError || form.errors.photos"
                            />
                            <ul class="space-y-2">
                                <li
                                    v-for="(file, index) in form.photos"
                                    :key="index"
                                    class="flex items-center justify-between gap-2 rounded-[12px] bg-muted/60 px-3 text-sm"
                                >
                                    <span class="truncate">{{ file.name }}</span
                                    ><button
                                        type="button"
                                        class="min-h-11 shrink-0 px-2 underline"
                                        :aria-label="`Remove ${file.name}`"
                                        @click="form.photos.splice(index, 1)"
                                    >
                                        Remove
                                    </button>
                                </li>
                            </ul>
                            <span class="text-xs text-muted-foreground"
                                >Name photos plainly. Photo names print on the
                                claim pack.</span
                            >
                        </div>
                    </section>
                </div>

                <aside
                    class="flex min-w-0 flex-col gap-3.5 lg:col-span-2 xl:col-span-1"
                    aria-labelledby="h-sum"
                >
                    <section
                        class="flex flex-col gap-1 rounded-[14px] bg-card p-[18px] shadow-[0_1px_2px_rgba(0,0,0,0.05),0_0_0_1px_rgba(0,0,0,0.04)]"
                    >
                        <h2 id="h-sum" class="mb-1.5 text-[15px] font-semibold">
                            Before you create
                        </h2>
                        <ul class="flex flex-col gap-1 text-[13px]">
                            <li class="flex min-h-9 items-start gap-2.5">
                                <span aria-hidden="true">•</span>
                                <span
                                    >The submitted date is between the visit
                                    date and today.</span
                                >
                            </li>
                            <li class="flex min-h-9 items-start gap-2.5">
                                <span aria-hidden="true">•</span>
                                <span
                                    >The amount is the approved Panel share.
                                    Change it later on the claim page, with a
                                    reason.</span
                                >
                            </li>
                            <li class="flex min-h-9 items-start gap-2.5">
                                <span aria-hidden="true">•</span>
                                <span
                                    >Photos are optional. Submit the claim on
                                    the Panel's portal yourself.</span
                                >
                            </li>
                        </ul>
                    </section>
                </aside>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2.5 pt-1">
                <Button
                    variant="outline"
                    as-child
                    class="min-h-12 rounded-full px-[22px] max-sm:flex-1"
                >
                    <Link href="/panel-claims">Cancel</Link>
                </Button>
                <Button
                    type="submit"
                    class="min-h-12 rounded-full px-[22px] max-sm:flex-1"
                    :disabled="form.processing"
                    >{{
                        form.processing ? 'Creating…' : 'Create claim'
                    }}</Button
                >
            </div>
        </form>
    </main>
</template>
