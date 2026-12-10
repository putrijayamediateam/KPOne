<script setup lang="ts">
// HR-6 New claim (HR-PLAN 13.2 and 13.6): category, date spent, amount in RM, what it was for and receipts, for the
// active branch. "Send a new claim" after a Wrong amount rejection copies the purpose in, and the server copies that
// claim's receipts. Errors show under each field, all in one submit.
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { ErrorState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';
import { useClaimSheet } from '@/composables/hr/useClaimSheet';
import type { ClaimSheetProps } from '@/composables/hr/useClaimSheet';
import { myr } from '@/types/billing';

const props = defineProps<ClaimSheetProps>();
const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const {
    errors,
    form,
    category,
    copied,
    room,
    receiptError,
    onFiles,
    removeFile,
    send,
} = useClaimSheet(props, () => emit('update:open', false));

// Owner picked B (9 Dec): a blue band with the amount, categories as cards with their limit, and a big amount tile.
const fileInput = ref<HTMLInputElement | null>(null);
const limitLine = (c: (typeof props.categories)[number]) =>
    c.perClaimLimitSen
        ? `${myr(c.perClaimLimitSen)} a claim`
        : c.monthlyLimitSen
          ? `${myr(c.monthlyLimitSen)} a month`
          : 'No limit';
const amountShown = computed(() => {
    const n = Number(form.amount);

    return form.amount !== '' && Number.isFinite(n)
        ? `RM ${n.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
        : 'RM 0.00';
});
const bandLine = computed(() =>
    [
        category.value?.label ?? 'Choose a category',
        form.spentOn
            ? `paid on ${new Date(`${form.spentOn}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}`
            : '',
        props.branch,
    ]
        .filter(Boolean)
        .join(' · '),
);
const bandChips = computed(() => {
    const c = category.value;

    if (!c) {
        return ['Someone else approves'];
    }

    return [
        c.needsReceipt ? 'Needs a receipt' : 'A receipt is optional',
        ...(c.perClaimLimitSen
            ? [`Limit ${myr(c.perClaimLimitSen)} a claim`]
            : []),
        ...(c.monthlyLimitSen ? [`${myr(c.monthlyLimitSen)} a month`] : []),
        'Someone else approves',
    ];
});
</script>

<template>
    <Sheet :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <SheetContent
            class="w-full gap-0 overflow-y-auto sm:max-w-lg"
            data-test="claim-sheet"
        >
            <SheetHeader class="px-4 pt-5 pb-3">
                <SheetTitle>{{
                    from ? `Send a new claim for ${from.number}` : 'New claim'
                }}</SheetTitle>
                <SheetDescription class="sr-only">
                    Claim back what you paid for the clinic<template
                        v-if="branch"
                    >
                        at {{ branch }}</template
                    >. Someone else approves it. KPOne pays nothing; HR or
                    Finance pays it outside KPOne.
                </SheetDescription>
            </SheetHeader>
            <form
                id="claim-form"
                class="flex flex-1 flex-col gap-3 px-4 pb-4"
                @submit.prevent="send"
            >
                <ErrorState v-if="errors.claims" :message="errors.claims" />
                <!-- The claim as the approver will see it; it follows the form. -->
                <div
                    class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                    data-test="claim-band"
                >
                    <p class="text-2xl font-extrabold tabular-nums">
                        {{ amountShown }}
                    </p>
                    <p class="truncate text-[12.5px] text-white/85">
                        {{ bandLine }}
                    </p>
                    <p
                        class="mt-1 flex flex-wrap gap-1.5"
                        data-test="claim-category-rule"
                    >
                        <span
                            v-for="c in bandChips"
                            :key="c"
                            class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                            >{{ c }}</span
                        >
                    </p>
                </div>

                <section
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <Label for="claim-category"
                        ><span id="claim-category-label"
                            >Category *</span
                        ></Label
                    >
                    <div
                        id="claim-category"
                        class="grid grid-cols-2 gap-1.5 sm:grid-cols-3"
                        role="group"
                        aria-labelledby="claim-category-label"
                        :aria-invalid="!!errors.category_id"
                    >
                        <button
                            v-for="c in categories"
                            :key="c.value"
                            type="button"
                            class="flex min-h-14 flex-col items-start justify-center rounded-[14px] px-3 py-2 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                form.categoryId === c.value
                                    ? 'bg-primary/15 text-foreground'
                                    : 'bg-muted text-foreground/80 hover:bg-muted/70'
                            "
                            :aria-pressed="form.categoryId === c.value"
                            @click="form.categoryId = c.value"
                        >
                            <span
                                class="text-[13px] leading-tight"
                                :class="
                                    form.categoryId === c.value
                                        ? 'font-semibold'
                                        : 'font-medium'
                                "
                                >{{ c.label }}</span
                            >
                            <span class="text-[11.5px] text-muted-foreground">{{
                                limitLine(c)
                            }}</span>
                        </button>
                    </div>
                    <InputError :message="errors.category_id" />
                </section>

                <section
                    class="grid grid-cols-2 items-start gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid gap-1.5">
                        <Label for="claim-amount">Amount *</Label>
                        <div
                            class="flex items-baseline gap-1.5 rounded-[16px] bg-muted px-3 py-1.5 focus-within:ring-2 focus-within:ring-ring"
                            :class="
                                errors.amount ? 'ring-2 ring-destructive' : ''
                            "
                        >
                            <span
                                class="text-sm font-medium text-muted-foreground"
                                aria-hidden="true"
                                >RM</span
                            >
                            <Input
                                id="claim-amount"
                                v-model="form.amount"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="0.00"
                                class="h-10 border-0 bg-transparent px-0 text-2xl font-bold tabular-nums shadow-none focus-visible:ring-0 md:text-2xl dark:bg-transparent"
                                aria-describedby="claim-amount-help"
                                :aria-invalid="!!errors.amount"
                            />
                        </div>
                        <p
                            id="claim-amount-help"
                            class="text-xs text-muted-foreground"
                        >
                            In RM. For example 45.60
                        </p>
                        <InputError :message="errors.amount" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="claim-date">Date you paid *</Label>
                        <DateField
                            id="claim-date"
                            v-model="form.spentOn"
                            :max="today"
                            :aria-invalid="!!errors.spent_on"
                        />
                        <InputError :message="errors.spent_on" />
                    </div>
                </section>

                <section
                    class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid gap-1.5">
                        <Label for="claim-purpose">What it was for *</Label>
                        <Textarea
                            id="claim-purpose"
                            v-model="form.purpose"
                            maxlength="200"
                            rows="3"
                            aria-describedby="claim-purpose-help"
                            :aria-invalid="!!errors.purpose"
                        />
                        <!-- prettier-ignore -->
                        <p
                            id="claim-purpose-help"
                            class="text-xs text-muted-foreground"
                        >
                            Up to 200 characters.
                            Do not write medical details here.
                        </p>
                        <InputError :message="errors.purpose" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="claim-receipts"
                            >Receipts{{
                                category?.needsReceipt ? ' *' : ''
                            }}</Label
                        >
                        <p
                            v-if="from && copied"
                            class="text-sm"
                            data-test="claim-copied"
                        >
                            The
                            {{
                                copied === 1 ? 'receipt' : `${copied} receipts`
                            }}
                            of {{ from.number }}
                            {{ copied === 1 ? 'is' : 'are' }} copied in.
                        </p>
                        <input
                            id="claim-receipts"
                            ref="fileInput"
                            type="file"
                            multiple
                            accept="image/jpeg,image/png,application/pdf"
                            class="sr-only"
                            tabindex="-1"
                            aria-describedby="claim-receipts-help"
                            :aria-invalid="!!receiptError"
                            @change="onFiles"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 w-full sm:min-h-9 sm:w-fit"
                            aria-describedby="claim-receipts-help"
                            :disabled="form.files.length >= room"
                            data-test="claim-add-receipt"
                            @click="fileInput?.click()"
                            >Add a receipt</Button
                        >
                        <ul
                            v-if="form.files.length"
                            class="flex flex-col gap-1 text-sm"
                        >
                            <li
                                v-for="(f, i) in form.files"
                                :key="`${f.name}-${i}`"
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="min-w-0 truncate"
                                    >Receipt {{ copied + i + 1 }} ·
                                    {{ f.name }}</span
                                >
                                <Button
                                    type="button"
                                    variant="ghost"
                                    class="min-h-11 lg:min-h-8"
                                    :aria-label="`Remove receipt ${copied + i + 1}`"
                                    @click="removeFile(i)"
                                    >Remove</Button
                                >
                            </li>
                        </ul>
                        <!-- prettier-ignore -->
                        <p
                            id="claim-receipts-help"
                            class="text-xs text-muted-foreground"
                        >
                            Up to {{ maxReceipts }} receipts. JPG, PNG or PDF, 5 MB
                            each.
                        </p>
                        <InputError :message="receiptError" />
                    </div>
                </section>
            </form>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-test="claim-foot"
            >
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 flex-1"
                    @click="emit('update:open', false)"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="claim-form"
                    class="min-h-11 flex-[2]"
                    :disabled="form.processing"
                    data-test="claim-send"
                >
                    {{
                        form.processing
                            ? form.files.length
                                ? 'Uploading…'
                                : 'Sending…'
                            : 'Send claim'
                    }}
                </Button>
            </div>
        </SheetContent>
    </Sheet>
</template>
