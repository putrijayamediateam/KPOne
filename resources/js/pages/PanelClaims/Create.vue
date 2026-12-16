<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Textarea } from '@/components/ui/textarea';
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
            <header class="flex items-start gap-3">
                <BackLink href="/panel-claims" label="Panel claims" />
                <div class="min-w-0">
                    <h1
                        class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                    >
                        Create panel claim
                    </h1>
                    <p class="text-[13px] text-muted-foreground">
                        The claim starts as Submitted. Nothing is sent to the
                        Panel from KPJaya.
                    </p>
                </div>
            </header>
            <div
                v-if="errors.length"
                class="rounded-2xl bg-destructive/10 px-4 py-3 text-sm text-destructive"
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

            <!-- Page review 108, layout C (owner, 8 Dec 2026): one blue card holds the patient, the invoice figures and the
                 Panel share with Create claim; the items and the claim form sit below it. -->
            <section
                aria-label="Invoice details"
                data-testid="create-hero"
                class="grid items-center gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 xl:grid-cols-[minmax(0,16rem)_minmax(0,1fr)_auto] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))]"
            >
                <div class="min-w-0">
                    <h2
                        class="text-[19px] font-semibold tracking-[-0.01em] wrap-anywhere"
                    >
                        {{ allocation.patientName }}
                    </h2>
                    <p class="text-[13px] text-muted-foreground tabular-nums">
                        {{ allocation.invoiceNumber }} ·
                        {{ allocation.panelName }}
                    </p>
                    <p class="text-[13px] text-muted-foreground">
                        Visit {{ allocation.visitDateTime }} · Chit no: N/A ·
                        Staff ID: N/A
                    </p>
                </div>
                <dl
                    aria-label="Invoice amount breakdown"
                    class="grid gap-2 sm:grid-cols-3"
                >
                    <div
                        class="flex min-w-0 items-center justify-between gap-3 rounded-xl bg-card/70 px-3 py-2 sm:flex-col-reverse sm:items-start sm:justify-end sm:gap-0"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Original subtotal
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(allocation.invoiceBreakdown.subtotalSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex min-w-0 items-center justify-between gap-3 rounded-xl bg-card/70 px-3 py-2 sm:flex-col-reverse sm:items-start sm:justify-end sm:gap-0"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Invoice adjustment
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{
                                allocation.invoiceBreakdown.adjustmentSen < 0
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
                        class="flex min-w-0 items-center justify-between gap-3 rounded-xl bg-card/70 px-3 py-2 sm:flex-col-reverse sm:items-start sm:justify-end sm:gap-0"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Adjusted total
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(allocation.invoiceTotalSen) }}
                        </dd>
                    </div>
                </dl>
                <div class="flex flex-col gap-1 xl:items-end xl:text-right">
                    <span class="text-[13px] font-medium text-primary"
                        >Panel share to claim</span
                    >
                    <span
                        class="text-[26px] leading-tight font-semibold tracking-[-0.02em] tabular-nums"
                        >{{ myr(allocation.amountSen) }}</span
                    >
                    <div class="mt-1 flex gap-2 max-lg:hidden">
                        <Button
                            variant="outline"
                            as-child
                            class="min-h-9 rounded-full px-4"
                        >
                            <Link href="/panel-claims">Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            class="min-h-9 rounded-full px-[22px]"
                            :disabled="form.processing"
                            >{{
                                form.processing ? 'Creating…' : 'Create claim'
                            }}</Button
                        >
                    </div>
                </div>
            </section>

            <div
                class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]"
            >
                <section
                    aria-labelledby="h-items"
                    class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <h2
                        id="h-items"
                        class="mb-2 text-[15px] font-semibold tracking-[-0.01em]"
                    >
                        Treatment items
                    </h2>
                    <div class="overflow-x-auto">
                        <table
                            class="w-full text-left text-[13px] tabular-nums"
                        >
                            <thead>
                                <tr class="text-xs text-muted-foreground">
                                    <th
                                        class="border-b border-border/60 px-2 pb-2 font-medium"
                                    >
                                        Item name
                                    </th>
                                    <th
                                        class="border-b border-border/60 px-2 pb-2 text-right font-medium"
                                    >
                                        Qty
                                    </th>
                                    <th
                                        class="border-b border-border/60 px-2 pb-2 text-right font-medium max-sm:hidden"
                                    >
                                        Rate
                                    </th>
                                    <th
                                        class="border-b border-border/60 px-2 pb-2 text-right font-medium"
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
                                    <td class="h-10 px-2">
                                        {{ line.name }}
                                    </td>
                                    <td class="px-2 text-right">
                                        {{ Number(line.quantity) }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap max-sm:hidden"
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
                        class="mt-2.5 flex flex-wrap items-center justify-between gap-3 px-1 text-[12.5px] text-muted-foreground"
                    >
                        <div v-if="pages > 1" class="flex items-center gap-2">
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
                        <p class="ml-auto font-semibold text-foreground">
                            Total: {{ myr(allocation.invoiceTotalSen) }} ·
                            {{ allocation.lines.length }}
                            {{
                                allocation.lines.length === 1 ? 'item' : 'items'
                            }}
                        </p>
                    </div>
                </section>

                <section
                    aria-labelledby="h-claim"
                    class="flex min-w-0 flex-col gap-3.5 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <h2
                        id="h-claim"
                        class="text-[15px] font-semibold tracking-[-0.01em]"
                    >
                        Panel claim details
                    </h2>
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <div class="flex min-w-0 flex-col gap-1.5">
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
                        <div class="flex min-w-0 flex-col gap-1.5">
                            <span class="text-[13px] font-medium"
                                >Amount claimed</span
                            >
                            <span
                                class="flex min-h-11 items-center rounded-full bg-muted/70 px-4 font-semibold tabular-nums"
                                >{{ myr(allocation.amountSen) }}</span
                            >
                            <span class="text-xs text-muted-foreground"
                                >The approved Panel share</span
                            >
                        </div>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="remarks" class="text-[13px] font-medium"
                            >Remarks</label
                        ><Textarea
                            id="remarks"
                            v-model="form.remarks"
                            maxlength="500"
                            rows="3"
                            class="min-h-[72px] px-3.5 py-3"
                        /><InputError :message="form.errors.remarks" />
                        <p class="text-xs text-muted-foreground">
                            {{ form.remarks.length }}/500 · no diagnosis or
                            clinical notes
                        </p>
                    </div>
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center justify-between gap-3">
                            <label for="photos" class="text-[13px] font-medium"
                                >Upload photo</label
                            >
                            <span
                                class="text-[12.5px] text-muted-foreground tabular-nums"
                                >{{ form.photos.length }} of 10</span
                            >
                        </div>
                        <div
                            class="flex flex-wrap items-center gap-3 rounded-2xl bg-muted/60 p-4"
                            @dragover.prevent
                            @drop.prevent="
                                selectPhotos($event.dataTransfer?.files ?? null)
                            "
                        >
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
                            <p class="text-sm text-muted-foreground">
                                <span class="max-lg:hidden"
                                    >Drop photos here or choose files.
                                </span>
                                JPG or PNG, up to 5 MB each.
                            </p>
                        </div>
                        <InputError
                            :message="photoError || form.errors.photos"
                        />
                        <ul v-if="form.photos.length" class="space-y-2">
                            <li
                                v-for="(file, index) in form.photos"
                                :key="index"
                                class="flex items-center justify-between gap-2 rounded-xl bg-muted/60 px-3 text-sm"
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
                            >Name photos plainly. Photo names print on the claim
                            pack.</span
                        >
                    </div>
                    <p
                        class="border-t border-border/60 pt-3 text-[13px] text-muted-foreground"
                        data-testid="create-summary"
                    >
                        The amount is the approved Panel share; change it later
                        on the claim, with a reason. Submit the claim on the
                        Panel's portal yourself.
                    </p>
                    <div class="flex flex-wrap items-center gap-2.5 lg:hidden">
                        <Button
                            variant="outline"
                            as-child
                            class="min-h-12 flex-1 rounded-full px-[22px]"
                        >
                            <Link href="/panel-claims">Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            class="min-h-12 flex-1 rounded-full px-[22px]"
                            :disabled="form.processing"
                            >{{
                                form.processing ? 'Creating…' : 'Create claim'
                            }}</Button
                        >
                    </div>
                </section>
            </div>
        </form>
    </main>
</template>
