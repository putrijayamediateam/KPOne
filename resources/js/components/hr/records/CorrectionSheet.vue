<script setup lang="ts">
// HR-4a "Ask for a correction" (HR-PLAN 11.3 rule 6), following the HR-3a sheet: "Recorded: … · New: …", a reason, the
// note warning and each error under its field.
// A blue-card pop-up since the HR rebuild (owner, 28 Dec 2026): the new value on the card, the recorded one under it.
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    <HrFormDialog
        v-model:open="open"
        title="Ask for a correction"
        :hero="{
            label: kindLabel,
            value: newValue || 'New value',
            detail: `Recorded: ${recorded}. Someone in HR checks it and applies it.`,
        }"
        data-test="correction-sheet"
    >
        <form
            id="record-correction-form"
            class="grid gap-4"
            @submit.prevent="send"
        >
            <ErrorState v-if="errors.records" :message="errors.records" />
            <section class="grid gap-3">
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
                <div v-else-if="kind === 'date_of_birth'" class="grid gap-1.5">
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
                                :aria-pressed="form.identityKind === k.value"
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
                            <InputError :message="errors.passport_country" />
                        </div>
                    </div>
                </template>
                <template v-else-if="kind === 'bank'">
                    <div class="grid gap-1.5">
                        <Label for="correction-bank-name">Bank name *</Label>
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

            <section class="grid gap-1.5">
                <!-- prettier-ignore -->
                <Label for="correction-reason">Reason *</Label>
                <div
                    id="correction-reason"
                    role="group"
                    aria-label="Reason"
                    class="relative grid grid-cols-1 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap"
                >
                    <SlidingPill />
                    <Button
                        v-for="r in reasons"
                        :key="r.value"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="min-h-11 rounded-full sm:min-h-8"
                        :class="pill(form.reason === String(r.value))"
                        :aria-pressed="form.reason === String(r.value)"
                        @click="form.reason = String(r.value)"
                        >{{ r.label }}</Button
                    >
                </div>
                <InputError :message="errors.reason" />
            </section>

            <section class="grid gap-1.5">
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
        <template #foot>
            <Button type="button" variant="secondary" @click="open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="record-correction-form"
                :disabled="form.processing"
                data-test="correction-send"
                >{{ form.processing ? 'Sending…' : 'Send to HR' }}</Button
            >
        </template>
    </HrFormDialog>
</template>
