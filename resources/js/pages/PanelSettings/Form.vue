<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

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
const page = usePage();
// Under the title: the Panel being edited, or (adding) the active branch, as every page shows it.
const subline = computed(() =>
    props.panel
        ? `${props.panel.name} · ${props.panel.code}`
        : (page.props.branchContext?.active?.name ?? ''),
);
// Two-option choice pills built on native radios (keyboard and screen readers keep the radio behaviour).
const choiceTrack =
    'inline-grid w-fit max-w-full auto-cols-fr grid-flow-col gap-0.5 rounded-full bg-muted p-0.75';
const choice =
    'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3.5 text-center text-[13px] leading-tight font-medium text-muted-foreground transition-colors hover:text-foreground has-checked:bg-card has-checked:font-semibold has-checked:text-foreground has-checked:shadow-sm has-focus-visible:ring-2 has-focus-visible:ring-ring lg:min-h-8';
const selectClass =
    'h-9 w-full rounded-full border border-input bg-card px-3 text-sm font-normal shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none';
const visitLimitHelp =
    'Optional. Used for warnings only: it never blocks a visit, a bill or a claim. Leave it empty for no limit.';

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
        class="flex w-full flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
        @submit.prevent="submit"
    >
        <!-- Page review 116, layout B (owner, 9 Dec 2026): the standard back button, who the Panel is on the left,
             how its claims work on the right, and one Cancel · Save bar that stays in view. -->
        <header class="flex items-start gap-3">
            <BackLink href="/checkout-settings" label="Panel setup" />
            <div class="min-w-0">
                <h1
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    {{ editing ? 'Edit panel' : 'Add panel' }}
                </h1>
                <p
                    v-if="subline"
                    class="mt-0.5 truncate text-[13px] text-muted-foreground"
                >
                    {{ subline }}
                </p>
            </div>
        </header>
        <InputError :message="(form.errors as Record<string, string>).panel" />

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <div class="grid min-w-0 gap-4">
                <section
                    class="grid content-start gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <h2 class="text-base font-semibold">Panel information</h2>
                    <fieldset class="grid gap-1">
                        <legend class="mb-1 text-[13px] font-medium">
                            Panel type
                        </legend>
                        <div :class="choiceTrack">
                            <label :class="choice">
                                <input
                                    v-model="form.panel_type"
                                    type="radio"
                                    name="panel_type"
                                    value="tpa"
                                    class="sr-only"
                                />
                                Third Party Administrator
                            </label>
                            <label :class="choice">
                                <input
                                    v-model="form.panel_type"
                                    type="radio"
                                    name="panel_type"
                                    value="direct_company"
                                    class="sr-only"
                                />
                                Direct company
                            </label>
                        </div>
                        <InputError :message="form.errors.panel_type" />
                    </fieldset>
                    <div class="grid items-start gap-3 sm:grid-cols-2">
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>Panel name</span>
                            <Input
                                v-model="form.name"
                                maxlength="255"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>Panel code</span>
                            <Input
                                v-model="form.code"
                                maxlength="80"
                                :disabled="editing"
                                required
                            />
                            <span
                                v-if="editing"
                                class="text-xs font-normal text-muted-foreground"
                            >
                                The code identifies the Panel on records and
                                cannot be changed.
                            </span>
                            <InputError :message="form.errors.code" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>Company name</span>
                            <Input
                                v-model="form.company_name"
                                maxlength="255"
                            />
                            <InputError :message="form.errors.company_name" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>SSM number</span>
                            <Input
                                v-model="form.company_registration_number"
                                inputmode="numeric"
                                maxlength="12"
                                placeholder="202201234567"
                            />
                            <span
                                class="text-xs font-normal text-muted-foreground"
                            >
                                Company registration number, 12 digits.
                            </span>
                            <InputError
                                :message="
                                    form.errors.company_registration_number
                                "
                            />
                        </label>
                    </div>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Person in charge</span>
                        <Input
                            v-model="form.person_in_charge"
                            maxlength="255"
                        />
                        <InputError :message="form.errors.person_in_charge" />
                    </label>
                </section>

                <section
                    class="grid content-start gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <div>
                        <h2 class="text-base font-semibold">
                            Contact and address
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            How to reach the Panel.
                        </p>
                    </div>
                    <div class="grid items-start gap-3 sm:grid-cols-2">
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>Phone number</span>
                            <Input v-model="form.phone" maxlength="32" />
                            <InputError :message="form.errors.phone" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>Email</span>
                            <Input
                                v-model="form.email"
                                type="email"
                                maxlength="255"
                            />
                            <InputError :message="form.errors.email" />
                        </label>
                    </div>
                    <fieldset class="grid items-start gap-3 sm:grid-cols-2">
                        <legend class="mb-1 text-[13px] font-semibold">
                            Address
                        </legend>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium sm:col-span-2"
                        >
                            <span>Address line 1</span>
                            <Input
                                v-model="form.address_line_1"
                                maxlength="255"
                                aria-label="Address line 1"
                            />
                            <InputError :message="form.errors.address_line_1" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium sm:col-span-2"
                        >
                            <span>Address line 2</span>
                            <Input
                                v-model="form.address_line_2"
                                maxlength="255"
                                aria-label="Address line 2"
                            />
                            <InputError :message="form.errors.address_line_2" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>Postcode</span>
                            <Input
                                v-model="form.postcode"
                                maxlength="16"
                                aria-label="Postcode"
                            />
                            <InputError :message="form.errors.postcode" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>City</span>
                            <Input
                                v-model="form.city"
                                maxlength="100"
                                aria-label="City"
                            />
                            <InputError :message="form.errors.city" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>State</span>
                            <Input
                                v-model="form.state"
                                maxlength="100"
                                aria-label="State"
                            />
                            <InputError :message="form.errors.state" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>Country</span>
                            <Input
                                v-model="form.country"
                                maxlength="100"
                                aria-label="Country"
                            />
                            <InputError :message="form.errors.country" />
                        </label>
                    </fieldset>
                </section>
            </div>

            <div class="grid min-w-0 gap-4">
                <section
                    class="grid content-start gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <div>
                        <h2 class="text-base font-semibold">
                            Panel verification
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Provide a link for users to review panel
                            information.
                        </p>
                    </div>
                    <fieldset>
                        <legend class="sr-only">How to verify</legend>
                        <div :class="choiceTrack">
                            <label :class="choice">
                                <input
                                    v-model="form.verification_mode"
                                    type="radio"
                                    name="verification_mode"
                                    value="url"
                                    class="sr-only"
                                />
                                URL to panel platform
                            </label>
                            <label :class="choice">
                                <input
                                    v-model="form.verification_mode"
                                    type="radio"
                                    name="verification_mode"
                                    value="remark"
                                    class="sr-only"
                                />
                                Manual remark
                            </label>
                        </div>
                    </fieldset>
                    <label
                        v-if="form.verification_mode === 'url'"
                        class="grid min-w-0 gap-1 text-[13px] font-medium"
                    >
                        <span>Verification link</span>
                        <Input
                            v-model="form.verification_url"
                            type="url"
                            maxlength="500"
                            placeholder="https://"
                        />
                        <InputError :message="form.errors.verification_url" />
                    </label>
                    <label
                        v-else
                        class="grid min-w-0 gap-1 text-[13px] font-medium"
                    >
                        <span>Manual remark</span>
                        <Input
                            v-model="form.verification_remark"
                            maxlength="500"
                            placeholder="Call the hotline to verify"
                        />
                        <span
                            class="text-xs font-normal text-muted-foreground tabular-nums"
                        >
                            {{ form.verification_remark.length }} / 500
                        </span>
                        <InputError
                            :message="form.errors.verification_remark"
                        />
                    </label>
                </section>

                <section
                    class="grid content-start gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <div>
                        <h2 class="text-base font-semibold">Claim rules</h2>
                        <p class="text-sm text-muted-foreground">
                            Set the operational terms for this panel.
                        </p>
                    </div>
                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-[13px] font-medium">
                            Claim submission due date
                        </legend>
                        <div :class="choiceTrack">
                            <label :class="choice">
                                <input
                                    type="radio"
                                    name="claim_due_mode"
                                    class="sr-only"
                                    :checked="!scheduled"
                                    @change="setScheduled(false)"
                                />
                                Days after the visit
                            </label>
                            <label :class="choice">
                                <input
                                    type="radio"
                                    name="claim_due_mode"
                                    class="sr-only"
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
                        <div
                            v-if="scheduled"
                            class="grid items-start gap-3 sm:grid-cols-3"
                        >
                            <label
                                class="grid min-w-0 content-start gap-1 text-[13px] font-medium"
                            >
                                <span>Frequency</span>
                                <select
                                    v-model="form.claim_due_rule"
                                    :class="selectClass"
                                    aria-label="Frequency"
                                    @change="form.claim_due_offset = ''"
                                >
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                    <option value="monthly">Monthly</option>
                                </select>
                            </label>
                            <label
                                class="grid min-w-0 content-start gap-1 text-[13px] font-medium"
                            >
                                <span>Time</span>
                                <Input
                                    v-model="form.claim_due_time"
                                    type="time"
                                    aria-label="Time"
                                />
                                <span
                                    class="text-xs font-normal text-muted-foreground"
                                    >Submit by this time.</span
                                >
                            </label>
                            <label
                                class="grid min-w-0 content-start gap-1 text-[13px] font-medium"
                            >
                                <span>Day</span>
                                <select
                                    v-model="form.claim_due_offset"
                                    :class="selectClass"
                                    aria-label="Day"
                                >
                                    <option value="" disabled>
                                        Select day
                                    </option>
                                    <template
                                        v-if="form.claim_due_rule === 'daily'"
                                    >
                                        <option :value="0">Same day</option>
                                        <option :value="1">Next day</option>
                                        <option :value="2">2 days after</option>
                                        <option :value="3">3 days after</option>
                                    </template>
                                    <template
                                        v-else-if="
                                            form.claim_due_rule === 'weekly'
                                        "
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
                    <label class="grid min-w-0 gap-1">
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
                        <span class="text-xs text-muted-foreground">
                            A claim of this Panel appears on the Follow-up list
                            once this many days pass without a query, decision,
                            payment, note or photo.
                        </span>
                        <InputError
                            :message="form.errors.claim_follow_up_days"
                        />
                    </label>
                    <div class="grid items-start gap-3 sm:grid-cols-2">
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>Limit per visit (RM)</span>
                            <Input
                                v-model="form.visit_limit"
                                inputmode="decimal"
                                maxlength="20"
                                placeholder="No limit"
                            />
                            <span
                                class="text-xs font-normal text-muted-foreground"
                            >
                                {{ visitLimitHelp }}
                            </span>
                            <InputError :message="form.errors.visit_limit" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[13px] font-medium"
                        >
                            <span>TIN (tax number) for e-invoice</span>
                            <Input
                                v-model="form.income_tax_number"
                                maxlength="20"
                                placeholder="C1234567"
                            />
                            <InputError
                                :message="form.errors.income_tax_number"
                            />
                        </label>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Prices: a Panel uses the default Panel price book unless
                        it has its own. Manage them in Price changes.
                    </p>
                </section>
            </div>
        </div>

        <div
            class="sticky bottom-3 z-10 flex justify-end gap-2 rounded-full bg-card/95 p-2 shadow-card backdrop-blur dark:ring-1 dark:ring-white/5"
        >
            <Button variant="outline" as-child class="rounded-full px-[22px]">
                <Link href="/checkout-settings">Cancel</Link>
            </Button>
            <Button
                type="submit"
                class="rounded-full px-[22px] font-semibold"
                :disabled="form.processing"
                >Save</Button
            >
        </div>
    </form>
</template>
