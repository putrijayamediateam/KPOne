<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import AdultConfirmation from '@/components/patient/AdultConfirmation.vue';
import ChangedMark from '@/components/patient/ChangedMark.vue';
import GuardianFields from '@/components/patient/GuardianFields.vue';
import PhoneInput from '@/components/patient/PhoneInput.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { DateField } from '@/components/ui/date-field';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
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
    /** Patient Edit: the saved emergency contact name, so a saved contact stays required. */
    originalEmergencyName?: string;
    /** 'register': inside the Register visit dialog (demo New patient), flat sections and the demo's fields. */
    look?: 'register';
    /** Patient Edit: the values the page loaded, so a changed field can say what it was. */
    originalValues?: Record<string, string>;
    /** Patient Edit design A: show only this section (every section when unset). */
    section?: 'identity' | 'contact' | 'emergency' | 'address';
}>();
const shows = (name: NonNullable<typeof props.section>) =>
    !props.section || props.section === name;
const fields = reactive(props.model);
// Page review (owner, 4 Dec 2026): required for a new patient; once saved it can change but not be removed.
const emergencyRelationOptions = [
    { value: 'spouse', label: 'Spouse' },
    { value: 'parent', label: 'Parent' },
    { value: 'child', label: 'Child' },
    { value: 'sibling', label: 'Sibling' },
    { value: 'other_family_member', label: 'Other family member' },
    { value: 'friend', label: 'Friend' },
    { value: 'other', label: 'Other' },
];
// EC-1 (14 Dec 2026): a new patient needs one only while Registration settings require it; a saved one stays required.
const emergencyRequired =
    (props.newPatient &&
        props.requirements?.requireEmergencyContact !== false) ||
    !!props.originalEmergencyName;
// Register look (owner, 4 Dec 2026): email and address fold under "More details" unless Registration settings require
// them, something is typed there, or the server sent an error for one of them.
const moreOpen = ref(false);
const showMore = computed(
    () =>
        props.look !== 'register' ||
        moreOpen.value ||
        !!props.requirements?.requireEmail ||
        !!props.requirements?.requireAddress ||
        [
            fields.email,
            fields.address_line_1,
            fields.address_line_2,
            fields.postcode,
            fields.city,
            fields.state,
        ].some((value) => !!value) ||
        Object.keys(props.errors).some((key) =>
            /^(email|address_line_|postcode|city|state|country_code)/.test(key),
        ),
);
const genderOptions = [
    { value: 'female', label: 'Female' },
    { value: 'male', label: 'Male' },
    { value: 'indeterminate', label: 'Indeterminate' },
    { value: 'unknown', label: 'Unknown' },
];
</script>

<template>
    <div
        class="@container"
        :class="{
            'register-look': look === 'register',
            'two-col': look === 'register' && newPatient && !section,
        }"
    >
        <div
            class="grid items-start gap-5"
            :class="{ '@5xl:grid-cols-2': !section }"
        >
            <section
                v-if="shows('identity')"
                class="rounded-[14px] border bg-card shadow-card"
            >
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
                                :was="originalValues?.['full_name']"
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
                    <!-- Page review (4 Dec 2026): a new patient starts with name, IC or passport, then phone. -->
                    <template v-if="newPatient">
                        <div class="md:col-span-2">
                            <slot name="identifier" />
                        </div>
                        <div class="grid content-start gap-2 md:col-span-2">
                            <PhoneInput
                                id="patient-phone"
                                v-model="fields.mobile_phone"
                                v-model:country="fields.phone_country"
                                :required="
                                    !knownMinor(
                                        fields.date_of_birth,
                                        guardianToday,
                                    )
                                "
                                :error="
                                    errors.mobile_phone || errors.phone_country
                                "
                            />
                        </div>
                    </template>
                    <label class="grid gap-2">
                        <span class="text-sm font-medium"
                            >Date of birth{{
                                newPatient && requirements?.requireDateOfBirth
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="changedKeys?.includes('date_of_birth')"
                                :was="originalValues?.['date_of_birth']"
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
                            class="text-[13px] font-semibold"
                            >Gender<ChangedMark
                                v-if="changedKeys?.includes('sex')"
                                :was="originalValues?.['sex']"
                        /></span>
                        <div
                            v-if="look === 'register'"
                            id="patient-gender"
                            role="radiogroup"
                            aria-labelledby="patient-gender-label"
                            class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 justify-self-start rounded-full bg-muted p-1"
                        >
                            <SlidingPill />
                            <button
                                v-for="option in genderOptions"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="fields.sex === option.value"
                                :class="
                                    fields.sex === option.value
                                        ? 'text-foreground'
                                        : ''
                                "
                                class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                                @click="
                                    fields.sex =
                                        option.value as typeof fields.sex
                                "
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <OperationalSelect
                            v-else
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
                                v-if="changedKeys?.includes('nationality_code')"
                                :was="originalValues?.['nationality_code']"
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
                v-if="shows('identity')"
                v-model="fields.guardian"
                :dob="fields.date_of_birth"
                :today="guardianToday"
                :original-dob="originalDob"
                :new-patient="newPatient"
                :errors="errors"
            />
            <section
                v-if="showMore && shows('contact')"
                class="rounded-[14px] border bg-card shadow-card"
            >
                <div class="border-b bg-card-quiet px-5 py-4">
                    <h2 class="text-[15px] font-semibold">Contact</h2>
                </div>
                <div class="grid gap-4 p-5">
                    <div v-if="!newPatient" class="grid content-start gap-2">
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
                            :changed-was="originalValues?.mobile_phone"
                            :error="errors.mobile_phone || errors.phone_country"
                        >
                            <template #after>
                                <WhatsAppLink
                                    v-if="
                                        !newPatient &&
                                        originalPhone !== undefined &&
                                        fields.mobile_phone === originalPhone
                                    "
                                    :can-whatsapp="!!canWhatsapp"
                                    :route-key="patientNumber ?? ''"
                                    class="self-start sm:self-center"
                                />
                            </template>
                        </PhoneInput>
                    </div>
                    <label class="grid gap-2">
                        <span class="text-sm font-medium"
                            >Email{{
                                newPatient && requirements?.requireEmail
                                    ? ' *'
                                    : ''
                            }}<ChangedMark
                                v-if="changedKeys?.includes('email')"
                                :was="originalValues?.['email']"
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
                v-if="shows('emergency')"
                class="rounded-[14px] border bg-card shadow-card"
            >
                <div class="border-b bg-card-quiet px-5 py-4">
                    <h2 class="text-[15px] font-semibold">
                        Emergency contact<span
                            v-if="!emergencyRequired"
                            class="ml-2 rounded-full bg-muted px-2 py-0.5 align-middle text-xs font-medium text-muted-foreground"
                            >Optional</span
                        >
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Who to call if something happens to the patient.
                    </p>
                </div>
                <div class="grid items-start gap-4 p-5 md:grid-cols-2">
                    <label class="grid gap-2">
                        <span class="text-sm font-medium"
                            >Name{{ emergencyRequired ? ' *' : ''
                            }}<ChangedMark
                                v-if="
                                    changedKeys?.includes(
                                        'emergency_contact_name',
                                    )
                                "
                                :was="
                                    originalValues?.['emergency_contact_name']
                                "
                        /></span>
                        <input
                            id="patient-emergency-name"
                            v-model="fields.emergency_contact_name"
                            :required="emergencyRequired"
                            :aria-invalid="!!errors.emergency_contact_name"
                            aria-describedby="patient-emergency-name-error"
                            maxlength="255"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            autocomplete="off"
                        />
                        <InputError
                            id="patient-emergency-name-error"
                            :message="errors.emergency_contact_name"
                        />
                    </label>
                    <div class="grid gap-2">
                        <span
                            id="patient-emergency-relation-label"
                            class="text-sm font-medium"
                            >Relation to patient{{
                                emergencyRequired ? ' *' : ''
                            }}<ChangedMark
                                v-if="
                                    changedKeys?.includes(
                                        'emergency_contact_relationship',
                                    )
                                "
                                :was="
                                    originalValues?.[
                                        'emergency_contact_relationship'
                                    ]
                                "
                        /></span>
                        <OperationalSelect
                            id="patient-emergency-relation"
                            v-model="fields.emergency_contact_relationship"
                            label="Relation to patient"
                            labelledby="patient-emergency-relation-label"
                            placeholder="Choose"
                            :options="emergencyRelationOptions"
                            :invalid="!!errors.emergency_contact_relationship"
                            trigger-class="h-10"
                        />
                        <InputError
                            :message="errors.emergency_contact_relationship"
                        />
                    </div>
                    <div class="md:col-span-2">
                        <PhoneInput
                            id="patient-emergency-phone"
                            v-model="fields.emergency_contact_phone"
                            v-model:country="
                                fields.emergency_contact_phone_country
                            "
                            label="Emergency contact phone"
                            :required="emergencyRequired"
                            :changed="
                                changedKeys?.includes('emergency_contact_phone')
                            "
                            :changed-was="
                                originalValues?.emergency_contact_phone
                            "
                            :error="errors.emergency_contact_phone"
                        />
                    </div>
                </div>
            </section>

            <button
                v-if="!showMore && !section"
                type="button"
                class="flex min-h-12 w-full items-center gap-2 rounded-[14px] border border-dashed border-border px-4 text-left text-[14px] font-medium text-foreground transition-colors hover:border-foreground/30 hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                @click="moreOpen = true"
            >
                <span class="text-primary">+</span> More details
                <span class="text-[12.5px] font-normal text-muted-foreground"
                    >Email and address · optional</span
                >
            </button>
            <section
                v-if="showMore && shows('address')"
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
                                :was="originalValues?.['address_line_1']"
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
                                :was="originalValues?.['address_line_2']"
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
                                v-if="changedKeys?.includes('postcode')"
                                :was="originalValues?.['postcode']" /></span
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
                                v-if="changedKeys?.includes('city')"
                                :was="originalValues?.['city']" /></span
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
                                v-if="changedKeys?.includes('state')"
                                :was="originalValues?.['state']" /></span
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
                                v-if="changedKeys?.includes('country_code')"
                                :was="originalValues?.['country_code']" /></span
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

<style scoped>
/* Register visit (demo New patient): the cards become flat sections split by a line, and every field is the demo's
   grey 44 px box. One override here instead of a look prop on each nested field component. */
.register-look > .grid {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
}
.register-look :deep(section) {
    border: 0;
    border-top: 1px solid var(--border);
    border-radius: 0;
    box-shadow: none;
    background: transparent;
    padding: 12px 0 0;
}
.register-look :deep(section > .border-b) {
    border: 0;
    background: transparent;
    padding: 0 0 12px;
}
.register-look :deep(section > .p-5) {
    padding: 0;
}
.register-look :deep(section:first-child > .border-b p) {
    display: none;
}
/* The four gender chips need the full row. */
.register-look :deep(div:has(> #patient-gender)) {
    grid-column: 1 / -1;
}
.register-look :deep(section h2) {
    font-size: 14px;
    font-weight: 600;
}
.register-look :deep(section p.text-sm) {
    font-size: 12.5px;
}
.register-look
    :deep(input:not([type='checkbox'], [type='radio'], [type='hidden'])),
.register-look :deep([role='combobox']) {
    min-height: 44px;
    border-color: transparent;
    /* Owner, 7 Dec 2026: fields are pills, never square. */
    border-radius: 9999px;
    background: var(--background);
    box-shadow: none;
    font-size: 14px;
    transition:
        background-color 0.15s,
        box-shadow 0.15s;
}
.register-look
    :deep(
        input:not(
                [type='checkbox'],
                [type='radio'],
                [type='hidden']
            ):focus-visible
    ),
.register-look :deep([role='combobox']:focus-visible) {
    background: var(--card);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--ring) 30%, transparent);
    border-color: var(--ring);
}
.register-look :deep(.adult-confirmation) {
    border: 0;
    border-radius: 14px;
    background: var(--warning-wash);
    padding: 4px 14px 10px 4px;
}
/* Redesign round 2 (owner, 9 Dec 2026, layout B): a new patient in two columns, the patient on the left and the
   emergency contact (and More details) on the right, so the popup fits 1366 x 768 without scrolling. */
@container (min-width: 50rem) {
    .register-look.two-col > .grid {
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        column-gap: 28px;
    }
    .register-look.two-col > .grid > * {
        grid-column: 2;
    }
    .register-look.two-col > .grid > section:first-child,
    .register-look.two-col > .grid > [data-guardian-fields] {
        grid-column: 1;
    }
    .register-look.two-col > .grid > section:first-child {
        grid-row: span 8;
    }
    /* Date of birth and Nationality share a row; the 'date unknown' confirmation and Gender follow. */
    .register-look.two-col :deep(.adult-confirmation) {
        order: 1;
        padding: 2px 12px 8px 0;
    }
    .register-look.two-col :deep(.adult-confirmation label) {
        font-size: 13px;
    }
    .register-look.two-col :deep(.adult-confirmation label > span:last-child) {
        padding-block: 6px;
    }
    .register-look.two-col :deep(.adult-confirmation > p) {
        margin-top: 0;
        padding-left: 56px;
        font-size: 12px;
    }
    /* The two column tops line up without the dividing line above them. */
    .register-look.two-col > .grid > section:first-child,
    .register-look.two-col
        > .grid
        > section:first-child
        ~ section:not(:has(~ section)) {
        border-top: 0;
    }
    .register-look.two-col :deep(section > .grid) {
        row-gap: 10px;
    }
    /* The left column is plainly the patient: its Identity heading is visually hidden (kept for screen readers). */
    .register-look.two-col > .grid > section:first-child > .border-b {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
        padding: 0;
    }
    .register-look.two-col > .grid > section:first-child {
        padding-top: 0;
    }
    /* Gender: the label beside its pills. */
    .register-look.two-col :deep(div:has(> #patient-gender)) {
        grid-template-columns: auto minmax(0, 1fr);
        align-items: center;
        column-gap: 12px;
    }
    .register-look.two-col
        :deep(div:has(> #patient-gender) > .text-destructive) {
        grid-column: 1 / -1;
    }
    .register-look.two-col :deep(.adult-confirmation label > span:first-child) {
        width: 2rem;
        height: 2rem;
    }
    .register-look.two-col :deep(.adult-confirmation label) {
        min-height: 2rem;
    }
    .register-look.two-col :deep(div:has(> #patient-gender)) {
        order: 2;
    }
}
.register-look :deep(.adult-confirmation label) {
    font-weight: 600;
    color: var(--warning-strong);
}
</style>
