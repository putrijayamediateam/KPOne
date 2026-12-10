<script setup lang="ts">
// HR-4a "Ask for a correction" (HR-PLAN 11.3 rule 6), following the HR-3a sheet: "Recorded: … · New: …", a reason, the
// note warning and each error under its field.
// Owner picked A (9 Dec 2026): like the attendance "Correct my times" panel, Recorded → New tiles in the band, reasons
// as a tick list, the buttons in a bar at the bottom.
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';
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
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { ErrorState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';
import { useCorrectionSheet } from '@/composables/hr/useCorrectionSheet';
import type { CorrectionSheetProps } from '@/composables/hr/useCorrectionSheet';

const props = defineProps<CorrectionSheetProps>();
const open = defineModel<boolean>('open', { required: true });
const { errors, form, kindLabel, send } = useCorrectionSheet(props, open);

const identityKinds = [
    { value: 'ic', label: 'IC (MyKad)' },
    { value: 'passport', label: 'Passport' },
];
// Only the last four digits of a number show in the band, so the tile never shows a whole identity or account number.
const lastFour = (v: string) => {
    const clean = v.replace(/\s+/g, '');

    return clean.length > 4 ? `••••${clean.slice(-4)}` : clean;
};
const newValue = computed(() => {
    if (props.kind === 'date_of_birth') {
        return form.value
            ? new Date(`${form.value}T00:00:00`).toLocaleDateString('en-GB', {
                  day: 'numeric',
                  month: 'short',
                  year: 'numeric',
              })
            : '';
    }

    if (props.kind === 'identity') {
        return form.identityNumber.trim()
            ? `${form.identityKind === 'ic' ? 'IC' : 'Passport'} ${lastFour(form.identityNumber)}`
            : '';
    }

    if (props.kind === 'bank') {
        return [form.bankName.trim(), lastFour(form.account)]
            .filter(Boolean)
            .join(' · ');
    }

    return form.value.trim();
});
const pill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
</script>

<template>
    <Sheet v-model:open="open">
        <SheetContent
            class="w-full gap-0 overflow-y-auto sm:max-w-md"
            data-test="correction-sheet"
        >
            <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                <SheetTitle>Ask for a correction</SheetTitle>
                <SheetDescription class="sr-only">
                    {{ kindLabel }}. Someone in HR checks it and applies it.
                </SheetDescription>
            </SheetHeader>
            <form
                id="record-correction-form"
                class="flex flex-1 flex-col gap-3 px-4 pb-4"
                @submit.prevent="send"
            >
                <ErrorState v-if="errors.records" :message="errors.records" />
                <div
                    class="flex flex-col gap-2 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                    data-test="record-correction-band"
                >
                    <p class="truncate text-[12.5px] text-white/85">
                        {{ kindLabel }}
                    </p>
                    <div
                        class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2"
                        aria-hidden="true"
                    >
                        <div class="rounded-[16px] bg-white/[0.18] px-3 py-2">
                            <p class="text-[11px] text-white/80">Recorded</p>
                            <p class="truncate text-base font-bold">
                                {{ recorded }}
                            </p>
                        </div>
                        <ArrowRight class="size-4 text-white/80" />
                        <div class="rounded-[16px] bg-white px-3 py-2">
                            <p class="text-[11px] text-[#0062cc]">New</p>
                            <p
                                class="truncate text-base font-bold text-[#0062cc]"
                            >
                                {{ newValue || '—' }}
                            </p>
                        </div>
                    </div>
                    <p class="sr-only" data-test="correction-compare">
                        Recorded: {{ recorded }}
                    </p>
                    <p class="flex flex-wrap gap-1.5">
                        <span
                            class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                            >Someone in HR checks it and applies it</span
                        >
                    </p>
                </div>

                <section
                    class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div
                        v-if="['legal_name', 'nationality'].includes(kind)"
                        class="grid gap-1.5"
                    >
                        <Label for="correction-value"
                            >New {{ kindLabel.toLowerCase() }} *</Label
                        >
                        <Input
                            id="correction-value"
                            v-model="form.value"
                            class="max-lg:h-11"
                            :aria-invalid="!!errors.value"
                            autocomplete="off"
                        />
                        <InputError :message="errors.value" />
                    </div>
                    <div
                        v-else-if="kind === 'date_of_birth'"
                        class="grid gap-1.5"
                    >
                        <Label for="correction-dob">New date of birth *</Label>
                        <DateField
                            id="correction-dob"
                            v-model="form.value"
                            :aria-invalid="!!errors.date_of_birth"
                        />
                        <InputError :message="errors.date_of_birth" />
                    </div>
                    <template v-else-if="kind === 'identity'">
                        <div class="grid gap-1.5">
                            <Label for="correction-identity-kind"
                                ><span id="correction-identity-kind-label"
                                    >Identity document</span
                                ></Label
                            >
                            <div
                                id="correction-identity-kind"
                                class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:rounded-full"
                                role="group"
                                aria-labelledby="correction-identity-kind-label"
                            >
                                <SlidingPill />
                                <Button
                                    v-for="k in identityKinds"
                                    :key="k.value"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="min-h-11 rounded-full sm:min-h-8"
                                    :class="pill(form.identityKind === k.value)"
                                    :aria-pressed="
                                        form.identityKind === k.value
                                    "
                                    @click="form.identityKind = k.value"
                                    >{{ k.label }}</Button
                                >
                            </div>
                            <InputError :message="errors.identity_kind" />
                        </div>
                        <div
                            class="grid gap-3"
                            :class="
                                form.identityKind === 'passport' &&
                                'grid-cols-[minmax(0,1fr)_7rem] items-end'
                            "
                        >
                            <div class="grid min-w-0 content-start gap-1.5">
                                <Label for="correction-identity-number">{{
                                    form.identityKind === 'ic'
                                        ? 'New IC number *'
                                        : 'New passport number *'
                                }}</Label>
                                <Input
                                    id="correction-identity-number"
                                    v-model="form.identityNumber"
                                    class="max-lg:h-11"
                                    autocomplete="off"
                                    :aria-invalid="!!errors.identity_number"
                                />
                                <InputError :message="errors.identity_number" />
                            </div>
                            <div
                                v-if="form.identityKind === 'passport'"
                                class="grid min-w-0 content-start gap-1.5"
                            >
                                <Label for="correction-passport-country"
                                    >Issuing country (2-letter code)</Label
                                >
                                <Input
                                    id="correction-passport-country"
                                    v-model="form.passportCountry"
                                    maxlength="2"
                                    class="uppercase max-lg:h-11"
                                    :aria-invalid="!!errors.passport_country"
                                />
                                <InputError
                                    :message="errors.passport_country"
                                />
                            </div>
                        </div>
                    </template>
                    <template v-else-if="kind === 'bank'">
                        <div class="grid gap-1.5">
                            <Label for="correction-bank-name"
                                >Bank name *</Label
                            >
                            <Input
                                id="correction-bank-name"
                                v-model="form.bankName"
                                class="max-lg:h-11"
                                :aria-invalid="!!errors.bank_name"
                            />
                            <InputError :message="errors.bank_name" />
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid min-w-0 content-start gap-1.5">
                                <Label for="correction-holder"
                                    >Account holder *</Label
                                >
                                <Input
                                    id="correction-holder"
                                    v-model="form.holder"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.holder"
                                />
                                <InputError :message="errors.holder" />
                            </div>
                            <div class="grid min-w-0 content-start gap-1.5">
                                <Label for="correction-account"
                                    >Account number *</Label
                                >
                                <Input
                                    id="correction-account"
                                    v-model="form.account"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.account"
                                />
                                <InputError :message="errors.account" />
                            </div>
                        </div>
                    </template>
                </section>

                <section
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <!-- prettier-ignore -->
                    <Label for="correction-reason">Reason *</Label>
                    <div
                        id="correction-reason"
                        role="radiogroup"
                        aria-label="Reason"
                        class="flex flex-col"
                    >
                        <button
                            v-for="r in reasons"
                            :key="r.value"
                            type="button"
                            role="radio"
                            :aria-checked="form.reason === String(r.value)"
                            class="flex min-h-11 items-center justify-between gap-3 border-b border-border/60 text-left text-sm last:border-b-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="form.reason = String(r.value)"
                        >
                            {{ r.label }}
                            <span
                                class="size-[18px] shrink-0 rounded-full border-2"
                                :class="
                                    form.reason === String(r.value)
                                        ? 'border-[5px] border-primary'
                                        : 'border-muted-foreground/40'
                                "
                                aria-hidden="true"
                            ></span>
                        </button>
                    </div>
                    <InputError :message="errors.reason" />
                </section>

                <section
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <Label for="correction-note">Note (optional)</Label>
                    <Textarea
                        id="correction-note"
                        v-model="form.note"
                        maxlength="200"
                        aria-describedby="correction-note-help"
                        :aria-invalid="!!errors.note"
                    />
                    <p
                        id="correction-note-help"
                        class="text-xs text-muted-foreground"
                    >
                        Do not write medical details here.
                    </p>
                    <InputError :message="errors.note" />
                </section>
                <InputError :message="errors.kind" />
            </form>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-test="correction-foot"
            >
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 flex-1"
                    @click="open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="record-correction-form"
                    class="min-h-11 flex-[2]"
                    :disabled="form.processing"
                    data-test="correction-send"
                >
                    {{ form.processing ? 'Sending…' : 'Send to HR' }}
                </Button>
            </div>
        </SheetContent>
    </Sheet>
</template>
