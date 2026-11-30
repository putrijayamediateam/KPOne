<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';

type PanelDetail = {
    id: number;
    code: string;
    name: string;
    isActive: boolean;
    lockVersion: number;
    panelType: string | null;
    companyRegistrationNumber: string | null;
    companyName: string | null;
    personInCharge: string | null;
    phone: string | null;
    email: string | null;
    addressLine1: string | null;
    addressLine2: string | null;
    postcode: string | null;
    city: string | null;
    state: string | null;
    country: string | null;
    verificationMode: 'url' | 'remark';
    verificationUrl: string | null;
    verificationRemark: string | null;
    claimDueDays: number;
    claimDueRule: 'days_after_visit' | 'daily' | 'weekly' | 'monthly';
    claimDueTime: string | null;
    claimDueOffset: number | null;
    claimFollowUpDays?: number;
    visitLimitSen?: number | null;
    incomeTaxNumber: string | null;
};

const props = defineProps<{ panel: PanelDetail | null }>();
const editing = props.panel !== null;

const form = useForm({
    code: props.panel?.code ?? '',
    name: props.panel?.name ?? '',
    panel_type: props.panel?.panelType ?? '',
    company_registration_number: props.panel?.companyRegistrationNumber ?? '',
    company_name: props.panel?.companyName ?? '',
    person_in_charge: props.panel?.personInCharge ?? '',
    phone: props.panel?.phone ?? '',
    email: props.panel?.email ?? '',
    address_line_1: props.panel?.addressLine1 ?? '',
    address_line_2: props.panel?.addressLine2 ?? '',
    postcode: props.panel?.postcode ?? '',
    city: props.panel?.city ?? '',
    state: props.panel?.state ?? '',
    country: props.panel?.country ?? 'Malaysia',
    verification_mode: props.panel?.verificationMode ?? 'url',
    verification_url: props.panel?.verificationUrl ?? '',
    verification_remark: props.panel?.verificationRemark ?? '',
    claim_due_rule: props.panel?.claimDueRule ?? 'days_after_visit',
    claim_due_days: props.panel?.claimDueDays ?? 30,
    claim_due_time: props.panel?.claimDueTime ?? '',
    claim_due_offset: props.panel?.claimDueOffset ?? ('' as number | ''),
    claim_follow_up_days: props.panel?.claimFollowUpDays ?? 30,
    income_tax_number: props.panel?.incomeTaxNumber ?? '',
    // PNL-26: the limit per visit, typed in ringgit; empty means no limit.
    visit_limit:
        props.panel?.visitLimitSen == null
            ? ''
            : (props.panel.visitLimitSen / 100).toFixed(2),
    lock_version: props.panel?.lockVersion ?? 1,
});

const scheduled = computed(() => form.claim_due_rule !== 'days_after_visit');
const setScheduled = (on: boolean) => {
    form.claim_due_rule = on ? 'daily' : 'days_after_visit';
    form.claim_due_offset = '';
};
const weekdays = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
];
const monthDays = [
    ...Array.from({ length: 28 }, (_, i) => ({
        value: i + 1,
        label: `Day ${i + 1} of next month`,
    })),
    { value: 0, label: 'Last day of the visit month' },
];

const submit = () => {
    const blankToNull = (value: string) => value.trim() || null;
    form.transform((data) => ({
        ...data,
        panel_type: blankToNull(data.panel_type),
        company_registration_number: blankToNull(
            data.company_registration_number,
        ),
        company_name: blankToNull(data.company_name),
        person_in_charge: blankToNull(data.person_in_charge),
        phone: blankToNull(data.phone),
        email: blankToNull(data.email),
        address_line_1: blankToNull(data.address_line_1),
        address_line_2: blankToNull(data.address_line_2),
        postcode: blankToNull(data.postcode),
        city: blankToNull(data.city),
        state: blankToNull(data.state),
        country: blankToNull(data.country),
        verification_url: blankToNull(data.verification_url),
        verification_remark: blankToNull(data.verification_remark),
        claim_due_days:
            data.claim_due_rule === 'days_after_visit'
                ? data.claim_due_days
                : null,
        claim_due_time:
            data.claim_due_rule === 'days_after_visit'
                ? null
                : blankToNull(data.claim_due_time),
        claim_due_offset:
            data.claim_due_rule === 'days_after_visit' ||
            data.claim_due_offset === ''
                ? null
                : data.claim_due_offset,
        income_tax_number: blankToNull(data.income_tax_number),
        visit_limit: blankToNull(data.visit_limit),
    }));

    if (editing) {
        form.patch(`/checkout-settings/panels/${props.panel?.id}`);
    } else {
        form.post('/checkout-settings/panels');
    }
};
</script>

<template>
    <Head :title="editing ? 'Edit panel' : 'Add panel'" />
    <form
        class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
        @submit.prevent="submit"
    >
        <PageHeader :title="editing ? 'Edit panel' : 'Add panel'">
            <template #actions>
                <Button
                    variant="secondary"
                    as-child
                    class="min-h-11 min-w-11 rounded-full"
                >
                    <Link href="/checkout-settings" aria-label="Back">←</Link>
                </Button>
                <Button
                    variant="outline"
                    as-child
                    class="min-h-11 rounded-full"
                >
                    <Link href="/checkout-settings">Cancel</Link>
                </Button>
                <Button
                    type="submit"
                    class="min-h-11 rounded-full max-sm:hidden"
                    :disabled="form.processing"
                    >Save</Button
                >
            </template>
        </PageHeader>
        <InputError :message="(form.errors as Record<string, string>).panel" />

        <div class="grid gap-6 lg:grid-cols-[1fr_1fr_1fr]">
            <section
                class="grid content-start gap-4 rounded-[26px] bg-card p-5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] lg:col-span-1"
            >
                <div>
                    <h2 class="text-sm font-semibold">Panel information</h2>
                    <p class="text-xs text-muted-foreground">
                        Fill in panel information below.
                    </p>
                </div>
                <fieldset class="grid gap-2 text-sm">
                    <legend class="mb-1 text-xs font-medium">Panel type</legend>
                    <label class="flex items-center gap-2">
                        <input
                            v-model="form.panel_type"
                            type="radio"
                            value="tpa"
                        />
                        Third Party Administrator
                    </label>
                    <label class="flex items-center gap-2">
                        <input
                            v-model="form.panel_type"
                            type="radio"
                            value="direct_company"
                        />
                        Direct company
                    </label>
                    <InputError :message="form.errors.panel_type" />
                </fieldset>
                <label class="grid gap-1 text-xs">
                    SSM number (company registration number, 12 digits)
                    <Input
                        v-model="form.company_registration_number"
                        inputmode="numeric"
                        maxlength="12"
                        placeholder="e.g. 202201234567"
                    />
                    <InputError
                        :message="form.errors.company_registration_number"
                    />
                </label>
                <label class="grid gap-1 text-xs">
                    Company name
                    <Input v-model="form.company_name" maxlength="255" />
                    <InputError :message="form.errors.company_name" />
                </label>
                <label class="grid gap-1 text-xs">
                    Panel name
                    <Input v-model="form.name" maxlength="255" required />
                    <InputError :message="form.errors.name" />
                </label>
                <label class="grid gap-1 text-xs">
                    Panel code
                    <Input
                        v-model="form.code"
                        maxlength="80"
                        :disabled="editing"
                        required
                    />
                    <span v-if="editing" class="text-muted-foreground">
                        The code identifies the Panel on records and cannot be
                        changed.
                    </span>
                    <InputError :message="form.errors.code" />
                </label>
                <label class="grid gap-1 text-xs">
                    Person in charge
                    <Input v-model="form.person_in_charge" maxlength="255" />
                    <InputError :message="form.errors.person_in_charge" />
                </label>
            </section>

            <section
                class="grid content-start gap-4 rounded-[26px] bg-card p-5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            >
                <div>
                    <h2 class="text-sm font-semibold">Contact and address</h2>
                    <p class="text-xs text-muted-foreground">
                        How to reach the Panel.
                    </p>
                </div>
                <label class="grid gap-1 text-xs">
                    Phone number
                    <Input v-model="form.phone" maxlength="32" />
                    <InputError :message="form.errors.phone" />
                </label>
                <label class="grid gap-1 text-xs">
                    Email
                    <Input v-model="form.email" type="email" maxlength="255" />
                    <InputError :message="form.errors.email" />
                </label>
                <fieldset class="grid gap-2 text-xs">
                    <legend class="mb-1 font-medium">Address</legend>
                    <label class="grid gap-1 text-xs">
                        Address line 1
                        <Input
                            v-model="form.address_line_1"
                            maxlength="255"
                            aria-label="Address line 1"
                        />
                        <InputError :message="form.errors.address_line_1" />
                    </label>
                    <label class="grid gap-1 text-xs">
                        Address line 2
                        <Input
                            v-model="form.address_line_2"
                            maxlength="255"
                            aria-label="Address line 2"
                        />
                        <InputError :message="form.errors.address_line_2" />
                    </label>
                    <label class="grid gap-1 text-xs">
                        Postcode
                        <Input
                            v-model="form.postcode"
                            maxlength="16"
                            aria-label="Postcode"
                        />
                        <InputError :message="form.errors.postcode" />
                    </label>
                    <label class="grid gap-1 text-xs">
                        City
                        <Input
                            v-model="form.city"
                            maxlength="100"
                            aria-label="City"
                        />
                        <InputError :message="form.errors.city" />
                    </label>
                    <label class="grid gap-1 text-xs">
                        State
                        <Input
                            v-model="form.state"
                            maxlength="100"
                            aria-label="State"
                        />
                        <InputError :message="form.errors.state" />
                    </label>
                    <label class="grid gap-1 text-xs">
                        Country
                        <Input
                            v-model="form.country"
                            maxlength="100"
                            aria-label="Country"
                        />
                        <InputError :message="form.errors.country" />
                    </label>
                </fieldset>
            </section>

            <section
                class="grid content-start gap-4 rounded-[26px] bg-card p-5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            >
                <div>
                    <h2 class="text-sm font-semibold">Panel verification</h2>
                    <p class="text-xs text-muted-foreground">
                        Provide a link for users to review panel information.
                    </p>
                </div>
                <fieldset class="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input
                            v-model="form.verification_mode"
                            type="radio"
                            value="url"
                        />
                        URL to panel platform
                    </label>
                    <label class="flex items-center gap-2">
                        <input
                            v-model="form.verification_mode"
                            type="radio"
                            value="remark"
                        />
                        Manual remark
                    </label>
                </fieldset>
                <label
                    v-if="form.verification_mode === 'url'"
                    class="grid gap-1 text-xs"
                >
                    Verification link
                    <Input
                        v-model="form.verification_url"
                        type="url"
                        maxlength="500"
                        placeholder="https://"
                    />
                    <InputError :message="form.errors.verification_url" />
                </label>
                <label v-else class="grid gap-1 text-xs">
                    Manual remark
                    <Input
                        v-model="form.verification_remark"
                        maxlength="500"
                        placeholder="e.g. Call the hotline to verify"
                    />
                    <span class="text-muted-foreground">
                        {{ form.verification_remark.length }} / 500
                    </span>
                    <InputError :message="form.errors.verification_remark" />
                </label>

                <div>
                    <h2 class="text-sm font-semibold">Panel rule</h2>
                    <p class="text-xs text-muted-foreground">
                        Set the operational terms for this panel.
                    </p>
                </div>
                <fieldset class="grid gap-2 text-xs">
                    <legend class="mb-1 font-medium">
                        Claim submission due date
                    </legend>
                    <div class="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                        <label class="flex items-center gap-2">
                            <input
                                type="radio"
                                :checked="!scheduled"
                                @change="setScheduled(false)"
                            />
                            Days after the visit
                        </label>
                        <label
                            class="flex items-center gap-2 whitespace-nowrap"
                        >
                            <input
                                type="radio"
                                :checked="scheduled"
                                @change="setScheduled(true)"
                            />
                            Daily, weekly or monthly
                        </label>
                    </div>
                    <span
                        v-if="!scheduled"
                        class="flex items-center gap-2 text-sm"
                    >
                        Submit
                        <Input
                            v-model.number="form.claim_due_days"
                            aria-label="Claim due days after the visit"
                            type="number"
                            min="0"
                            max="365"
                            class="w-24"
                        />
                        days after the visit
                    </span>
                    <InputError :message="form.errors.claim_due_days" />
                    <div v-if="scheduled" class="grid gap-3 text-xs">
                        <label class="grid content-start gap-1">
                            Frequency
                            <select
                                v-model="form.claim_due_rule"
                                class="h-9 rounded-md border bg-background px-2 text-sm"
                                aria-label="Frequency"
                                @change="form.claim_due_offset = ''"
                            >
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                            </select>
                        </label>
                        <label class="grid content-start gap-1">
                            Time
                            <Input
                                v-model="form.claim_due_time"
                                type="time"
                                aria-label="Time"
                            />
                            <span class="text-muted-foreground"
                                >Submit by this time.</span
                            >
                        </label>
                        <label class="grid content-start gap-1">
                            Day
                            <select
                                v-model="form.claim_due_offset"
                                class="h-9 rounded-md border bg-background px-2 text-sm"
                                aria-label="Day"
                            >
                                <option value="" disabled>Select day</option>
                                <template
                                    v-if="form.claim_due_rule === 'daily'"
                                >
                                    <option :value="0">Same day</option>
                                    <option :value="1">Next day</option>
                                    <option :value="2">2 days after</option>
                                    <option :value="3">3 days after</option>
                                </template>
                                <template
                                    v-else-if="form.claim_due_rule === 'weekly'"
                                >
                                    <option
                                        v-for="(name, index) in weekdays"
                                        :key="name"
                                        :value="index + 1"
                                    >
                                        Next {{ name }}
                                    </option>
                                </template>
                                <template v-else>
                                    <option
                                        v-for="day in monthDays"
                                        :key="day.value"
                                        :value="day.value"
                                    >
                                        {{ day.label }}
                                    </option>
                                </template>
                            </select>
                        </label>
                    </div>
                    <InputError :message="form.errors.claim_due_time" />
                    <InputError :message="form.errors.claim_due_offset" />
                </fieldset>
                <label class="grid gap-1 text-xs">
                    <span class="text-sm leading-snug">
                        Follow up a claim after
                        <Input
                            v-model.number="form.claim_follow_up_days"
                            type="number"
                            min="1"
                            max="365"
                            class="mx-1 my-0.5 inline-block w-24 align-middle"
                            aria-label="Follow-up days"
                        />
                        <span class="whitespace-nowrap"
                            >days with no new action</span
                        >
                    </span>
                    <span class="text-muted-foreground">
                        A claim of this Panel appears on the Follow-up list once
                        this many days pass without a query, decision, payment,
                        note or photo.
                    </span>
                    <InputError :message="form.errors.claim_follow_up_days" />
                </label>
                <label class="grid gap-1 text-xs">
                    Limit per visit (RM)
                    <Input
                        v-model="form.visit_limit"
                        inputmode="decimal"
                        maxlength="20"
                        class="w-40"
                        placeholder="No limit"
                    />
                    <span class="text-muted-foreground">
                        Optional. Used for warnings only: it never blocks a
                        visit, a bill or a claim. Leave it empty for no limit.
                    </span>
                    <InputError :message="form.errors.visit_limit" />
                </label>
                <p class="text-xs text-muted-foreground">
                    Prices: a Panel uses the default Panel price book unless it
                    has its own. Manage them in Pricing.
                </p>
                <label class="grid gap-1 text-xs">
                    TIN (tax number) for e-invoice
                    <Input
                        v-model="form.income_tax_number"
                        maxlength="20"
                        placeholder="Example: C1234567"
                    />
                    <InputError :message="form.errors.income_tax_number" />
                </label>
            </section>
        </div>
        <div class="sm:hidden">
            <Button type="submit" class="w-full" :disabled="form.processing"
                >Save</Button
            >
        </div>
    </form>
</template>
