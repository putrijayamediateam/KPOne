<script setup lang="ts">
import { getCountries, getCountryCallingCode } from 'libphonenumber-js/max';
import { computed, ref } from 'vue';
import ChangedMark from '@/components/patient/ChangedMark.vue';
import { OperationalSelect } from '@/components/ui/select';
import { phoneInputError } from '@/lib/patient-registration';

const props = withDefaults(
    defineProps<{
        id: string;
        modelValue: string;
        country?: string;
        error?: string;
        required?: boolean;
        unchangedValue?: string;
        /** CL3: Patient Edit shows a quiet Changed marker beside an edited field. */
        changed?: boolean;
        /** Patient Edit: the number as loaded, shown beside the Changed marker. */
        changedWas?: string;
        /** The visible label; the country list is named after it ("Emergency contact phone country"). */
        label?: string;
        /** Rebuild page 2 (owner, 21 Dec 2026): the prototype's small bold label and 40 px boxes, a short "MY +60" country. */
        box?: boolean;
    }>(),
    { country: 'MY', required: false, label: 'Phone' },
);
const emit = defineEmits<{
    'update:modelValue': [value: string];
    'update:country': [value: string];
}>();
const touched = ref(false);
const message = computed(
    () =>
        props.error ||
        (touched.value
            ? phoneInputError(
                  props.modelValue,
                  props.country,
                  props.required,
                  props.unchangedValue,
              )
            : ''),
);
const names = new Intl.DisplayNames(['en'], { type: 'region' });
const countries = getCountries()
    .map((code) => ({
        code,
        name: names.of(code) ?? code,
        prefix: getCountryCallingCode(code),
    }))
    .sort((a, b) => a.name.localeCompare(b.name));
const countryOptions = computed(() =>
    countries.map((option) => ({
        value: option.code,
        label: props.box
            ? `${option.code} +${option.prefix}`
            : `${option.name} (+${option.prefix})`,
    })),
);
</script>

<template>
    <div :class="box ? 'grid min-w-0' : 'grid gap-2'">
        <label
            :for="id"
            :class="
                box
                    ? 'mb-1 block text-[12px] font-semibold text-[#3a3a3c] dark:text-foreground/80'
                    : 'text-sm font-medium'
            "
            >{{ label }} <span v-if="required">*</span
            ><ChangedMark v-if="changed" :was="changedWas"
        /></label>
        <div
            class="flex flex-col gap-2 sm:flex-row"
            :class="{ 'min-w-0 !flex-row !gap-1.5': box }"
        >
            <OperationalSelect
                :id="id + '-country'"
                :model-value="country"
                :label="label + ' country'"
                :options="countryOptions"
                :trigger-class="
                    box
                        ? 'w-[108px] shrink-0 border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] bg-card px-2.5 dark:!border-white/20'
                        : 'h-10 w-full min-w-0 sm:w-36 sm:min-w-48 md:w-48'
                "
                @update:model-value="emit('update:country', String($event))"
            />
            <input
                :id="id"
                :value="modelValue"
                type="tel"
                inputmode="tel"
                autocomplete="tel"
                :required="required"
                :aria-invalid="!!message"
                :aria-describedby="message ? id + '-error' : undefined"
                :class="
                    box
                        ? 'h-10 w-full min-w-0 rounded-[10px] border-[1px] border-solid border-[#c7c7cc] bg-card px-3 aria-invalid:border-destructive sm:flex-1 dark:border-white/20'
                        : 'h-10 w-full min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-sm sm:flex-1'
                "
                @input="
                    emit(
                        'update:modelValue',
                        ($event.target as HTMLInputElement).value,
                    )
                "
                @blur="touched = true"
            />
            <!-- Page review (owner, 4 Dec 2026): room for the WhatsApp button beside the number. -->
            <slot name="after" />
        </div>
        <p
            v-if="message"
            :id="id + '-error'"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ message }}
        </p>
    </div>
</template>
