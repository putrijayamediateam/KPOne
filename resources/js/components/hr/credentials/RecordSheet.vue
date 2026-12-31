<script setup lang="ts">
// HR-5a add or renew (HR-PLAN 12.2): the dates, the issuing body, the reference and an evidence file, which goes to the
// HR-4b vault as a Certificate. A health item asks only Done or Not done and the date. It is checked before it counts.
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import { useCredentialRecordSheet } from '@/composables/hr/useCredentialRecordSheet';
import type { RecordSheetProps } from '@/composables/hr/useCredentialRecordSheet';
import { dots, hrDate } from '@/lib/hr-ui';

const props = defineProps<RecordSheetProps>();
const emit = defineEmits<{ 'update:open': [value: boolean] }>();

const { errors, form, healthOptions, title, onFile, send } =
    useCredentialRecordSheet(props, () => emit('update:open', false));

// The blue card shows the record as the checker will see it (design E, 28 Dec 2026) and follows the form.
const fileInput = ref<HTMLInputElement | null>(null);
const heroDates = computed(() =>
    props.type?.healthItem
        ? form.health === 'done'
            ? dots('Done', form.issuedOn && hrDate(form.issuedOn))
            : form.health === 'not_done'
              ? 'Not done'
              : ''
        : dots(
              form.issuedOn && `Issued ${hrDate(form.issuedOn)}`,
              form.expiresOn &&
                  props.type?.expires &&
                  `expires ${hrDate(form.expiresOn)}`,
          ),
);
</script>

<template>
    <HrFormDialog
        :open="open"
        :title="title"
        :description="
            renewing
                ? 'The current record stays valid until this one is reviewed.'
                : undefined
        "
        :hero="{
            label: person || 'My credentials',
            value: type?.name ?? 'New credential',
            detail: heroDates || 'Reviewed before it takes effect',
        }"
        data-test="credential-sheet"
        @update:open="(v: boolean) => emit('update:open', v)"
    >
        <form
            id="credential-form"
            class="flex flex-col gap-4"
            @submit.prevent="send"
        >
            <ErrorState
                v-if="errors.credentials || errors.type_id"
                :message="errors.credentials ?? errors.type_id ?? ''"
            />
            <!-- From "Add a record": whose it is and which credential. -->
            <slot name="pick" />
            <template v-if="type?.healthItem">
                <div class="grid items-start gap-3 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="credential-health"
                            ><span id="credential-health-label"
                                >Done or not done *</span
                            ></Label
                        >
                        <OperationalSelect
                            id="credential-health"
                            labelledby="credential-health-label"
                            v-model="form.health"
                            trigger-class="max-lg:!h-11"
                            label="Done or not done"
                            placeholder="Choose"
                            :options="healthOptions"
                            :invalid="!!errors.health"
                        />
                        <InputError :message="errors.health" />
                    </div>
                    <div v-if="form.health === 'done'" class="grid gap-1.5">
                        <Label for="credential-issued">Date done *</Label>
                        <DateField
                            id="credential-issued"
                            v-model="form.issuedOn"
                            :aria-invalid="!!errors.issued_on"
                        />
                        <InputError :message="errors.issued_on" />
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">
                    Do not add test results or notes.
                </p>
            </template>
            <template v-else-if="type">
                <div class="grid items-start gap-3 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="credential-issued">Issue date *</Label>
                        <DateField
                            id="credential-issued"
                            v-model="form.issuedOn"
                            :aria-invalid="!!errors.issued_on"
                        />
                        <InputError :message="errors.issued_on" />
                    </div>
                    <div v-if="type.expires" class="grid gap-1.5">
                        <Label for="credential-expires">Expiry date *</Label>
                        <DateField
                            id="credential-expires"
                            v-model="form.expiresOn"
                            :aria-invalid="!!errors.expires_on"
                        />
                        <InputError :message="errors.expires_on" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="credential-body"
                            >Issuing body (optional)</Label
                        >
                        <Input
                            id="credential-body"
                            v-model="form.issuingBody"
                            maxlength="120"
                            class="max-lg:h-11"
                            autocomplete="off"
                        />
                        <InputError :message="errors.issuing_body" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="credential-reference"
                            >Reference number (optional)</Label
                        >
                        <Input
                            id="credential-reference"
                            v-model="form.reference"
                            maxlength="40"
                            class="max-lg:h-11"
                            autocomplete="off"
                        />
                        <InputError :message="errors.reference" />
                    </div>
                </div>
                <div class="grid gap-1.5">
                    <Label for="credential-file"
                        >Certificate file (optional)</Label
                    >
                    <input
                        id="credential-file"
                        ref="fileInput"
                        type="file"
                        accept="application/pdf,image/jpeg,image/png"
                        class="sr-only"
                        tabindex="-1"
                        aria-describedby="credential-file-help"
                        :aria-invalid="!!errors.file"
                        @change="onFile"
                    />
                    <div class="flex min-w-0 flex-wrap items-center gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 sm:min-h-9"
                            aria-describedby="credential-file-help"
                            data-test="credential-choose-file"
                            @click="fileInput?.click()"
                            >{{
                                form.file ? 'Change file' : 'Choose a file'
                            }}</Button
                        >
                        <span
                            v-if="form.file"
                            class="min-w-0 truncate text-[13.5px]"
                            >{{ form.file.name }}</span
                        >
                    </div>
                    <p
                        id="credential-file-help"
                        class="text-xs text-muted-foreground"
                    >
                        PDF, JPG or PNG, up to 10 MB. Kept in the staff file.
                    </p>
                    <InputError :message="errors.file" />
                </div>
            </template>
        </form>
        <template #foot>
            <Button
                type="button"
                variant="outline"
                @click="emit('update:open', false)"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="credential-form"
                :disabled="form.processing || !type || !url"
                data-test="credential-save"
                >{{
                    form.processing ? 'Submitting…' : 'Submit for review'
                }}</Button
            >
        </template>
    </HrFormDialog>
</template>
