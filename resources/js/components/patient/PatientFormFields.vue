<script setup lang="ts">
import { reactive } from 'vue';
import InputError from '@/components/InputError.vue';
import AdultConfirmation from '@/components/patient/AdultConfirmation.vue';
import ChangedMark from '@/components/patient/ChangedMark.vue';
import GuardianFields from '@/components/patient/GuardianFields.vue';
import PhoneInput from '@/components/patient/PhoneInput.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { DateField } from '@/components/ui/date-field';
import { OperationalSelect } from '@/components/ui/select';
import { knownMinor } from '@/lib/guardian-contact';
import type { PatientFormValues } from '@/types';
import type { RegistrationRequirements } from '@/types/registration-settings';

const props = defineProps<{
    model: PatientFormValues;
    newPatient?: boolean;
    requirements?: RegistrationRequirements;
    originalPhone?: string;
    originalDob?: string;
    guardianToday?: string;
    canWhatsapp?: boolean;
    patientNumber?: string;
    errors: Partial<Record<keyof PatientFormValues, string>>;
    /** CL3: names of the fields the person has edited (Patient Edit only); each shows a quiet "Changed" marker. */
    changedKeys?: string[];
}>();
const fields = reactive(props.model);
const genderOptions = [
    { value: 'female', label: 'Female' },
    { value: 'male', label: 'Male' },
    { value: 'indeterminate', label: 'Indeterminate' },
    { value: 'unknown', label: 'Unknown' },
];
</script>

<template>
    <div class="@container">
        <div class="grid items-start gap-5 @5xl:grid-cols-2">
            <section class="rounded-[14px] border bg-card shadow-card">
                <div class="border-b bg-card-quiet px-5 py-4">
                    <h2 class="text-[15px] font-semibold">Identity</h2>
                    <p class="text-sm text-muted-foreground">
                        Record the stated identity. NRIC-derived values are
                        never authoritative.
                    </p>
                </div>
                <div class="grid items-start gap-4 p-5 md:grid-cols-2">
                    <label class="grid gap-2 md:col-span-2">
                        <span class="text-sm font-medium"
                            >Full name *<ChangedMark
                                v-if="changedKeys?.includes('full_name')"
                        /></span>
                        <input
                            v-model="fields.full_name"
                            :aria-invalid="!!errors.full_name"
                            aria-describedby="patient-name-error"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            autocomplete="off"
                        />
                        <InputError
                            id="patient-name-error"
                            :message="errors.full_name"
                        />
                    </label>
                    <label class="grid gap-2">
                        <span class="text-sm font-medium"
                            >Date of birth{{
                                newPatient && requirements?.requireDateOfBirth
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="changedKeys?.includes('date_of_birth')"
                        /></span>
                        <DateField
                            v-model="fields.date_of_birth"
                            :required="
                                newPatient && requirements?.requireDateOfBirth
                            "
                            :aria-invalid="!!errors.date_of_birth"
                        />
                        <InputError :message="errors.date_of_birth" />
                    </label>
                    <AdultConfirmation
                        v-if="
                            !fields.date_of_birth &&
                            (newPatient || !!originalDob) &&
                            !requirements?.requireDateOfBirth
                        "
                        v-model="fields.adult_confirmed"
                        :error="
                            errors.adult_confirmed ||
                            errors.adult_confirmation_key
                        "
                    />
                    <div class="grid gap-2">
                        <span
                            id="patient-gender-label"
                            class="text-sm font-medium"
                            >Gender<ChangedMark
                                v-if="changedKeys?.includes('sex')"
                        /></span>
                        <OperationalSelect
                            id="patient-gender"
                            v-model="fields.sex"
                            label="Gender"
                            labelledby="patient-gender-label"
                            :options="genderOptions"
                            :invalid="!!errors.sex"
                            trigger-class="h-10"
                        />
                        <InputError :message="errors.sex" />
                    </div>
                    <label class="grid gap-2">
                        <span class="text-sm font-medium"
                            >Nationality country code{{
                                newPatient && requirements?.requireNationality
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="
                                    changedKeys?.includes('nationality_code')
                                "
                        /></span>
                        <input
                            v-model="fields.nationality_code"
                            :required="
                                newPatient && requirements?.requireNationality
                            "
                            :aria-invalid="!!errors.nationality_code"
                            maxlength="2"
                            placeholder="MY"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground uppercase focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        />
                        <InputError :message="errors.nationality_code" />
                    </label>
                </div>
            </section>

            <GuardianFields
                v-model="fields.guardian"
                :dob="fields.date_of_birth"
                :today="guardianToday"
                :original-dob="originalDob"
                :new-patient="newPatient"
                :errors="errors"
            />
            <section class="rounded-[14px] border bg-card shadow-card">
                <div class="border-b bg-card-quiet px-5 py-4">
                    <h2 class="text-[15px] font-semibold">Contact</h2>
                </div>
                <div class="grid gap-4 p-5">
                    <div class="grid content-start gap-2">
                        <PhoneInput
                            id="patient-phone"
                            v-model="fields.mobile_phone"
                            v-model:country="fields.phone_country"
                            :required="
                                newPatient &&
                                !knownMinor(fields.date_of_birth, guardianToday)
                            "
                            :unchanged-value="originalPhone"
                            :changed="changedKeys?.includes('mobile_phone')"
                            :error="errors.mobile_phone || errors.phone_country"
                        />
                        <WhatsAppLink
                            v-if="
                                !newPatient &&
                                originalPhone !== undefined &&
                                fields.mobile_phone === originalPhone
                            "
                            :can-whatsapp="!!canWhatsapp"
                            :route-key="patientNumber ?? ''"
                            class="justify-self-start"
                        />
                    </div>
                    <label class="grid gap-2">
                        <span class="text-sm font-medium"
                            >Email{{
                                newPatient && requirements?.requireEmail
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="changedKeys?.includes('email')"
                        /></span>
                        <input
                            v-model="fields.email"
                            :required="newPatient && requirements?.requireEmail"
                            :aria-invalid="!!errors.email"
                            type="email"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            autocomplete="off"
                        />
                        <InputError :message="errors.email" />
                    </label>
                </div>
            </section>

            <section
                class="rounded-[14px] border bg-card shadow-card @5xl:col-span-2"
            >
                <div class="border-b bg-card-quiet px-5 py-4">
                    <h2 class="text-[15px] font-semibold">Address</h2>
                </div>
                <div class="grid gap-4 p-5 md:grid-cols-2">
                    <label class="grid gap-2 md:col-span-2">
                        <span class="text-sm font-medium"
                            >Address line 1{{
                                newPatient && requirements?.requireAddress
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="changedKeys?.includes('address_line_1')"
                        /></span>
                        <input
                            v-model="fields.address_line_1"
                            :required="
                                newPatient && requirements?.requireAddress
                            "
                            :aria-invalid="!!errors.address_line_1"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            autocomplete="off"
                        />
                        <InputError :message="errors.address_line_1" />
                    </label>
                    <label class="grid gap-2 md:col-span-2">
                        <span class="text-sm font-medium"
                            >Address line 2<ChangedMark
                                v-if="changedKeys?.includes('address_line_2')"
                        /></span>
                        <input
                            v-model="fields.address_line_2"
                            :aria-invalid="!!errors.address_line_2"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            autocomplete="off"
                        />
                        <InputError :message="errors.address_line_2" />
                    </label>
                    <label class="grid gap-2"
                        ><span class="text-sm font-medium"
                            >Postcode{{
                                newPatient && requirements?.requireAddress
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="
                                    changedKeys?.includes('postcode')
                                " /></span
                        ><input
                            v-model="fields.postcode"
                            :required="
                                newPatient && requirements?.requireAddress
                            "
                            :aria-invalid="!!errors.postcode"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" /><InputError
                            :message="errors.postcode"
                    /></label>
                    <label class="grid gap-2"
                        ><span class="text-sm font-medium"
                            >City{{
                                newPatient && requirements?.requireAddress
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="changedKeys?.includes('city')" /></span
                        ><input
                            v-model="fields.city"
                            :required="
                                newPatient && requirements?.requireAddress
                            "
                            :aria-invalid="!!errors.city"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" /><InputError
                            :message="errors.city"
                    /></label>
                    <label class="grid gap-2"
                        ><span class="text-sm font-medium"
                            >State{{
                                newPatient && requirements?.requireAddress
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="changedKeys?.includes('state')" /></span
                        ><input
                            v-model="fields.state"
                            :required="
                                newPatient && requirements?.requireAddress
                            "
                            :aria-invalid="!!errors.state"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" /><InputError
                            :message="errors.state"
                    /></label>
                    <label class="grid gap-2"
                        ><span class="text-sm font-medium"
                            >Country code{{
                                newPatient && requirements?.requireAddress
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="
                                    changedKeys?.includes('country_code')
                                " /></span
                        ><input
                            v-model="fields.country_code"
                            :required="
                                newPatient && requirements?.requireAddress
                            "
                            :aria-invalid="!!errors.country_code"
                            maxlength="2"
                            placeholder="MY"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground uppercase focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" /><InputError
                            :message="errors.country_code"
                    /></label>
                </div>
            </section>
        </div>
    </div>
</template>
