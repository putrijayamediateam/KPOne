<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, defineAsyncComponent } from 'vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type PanelsListPage from '@/pages/PanelSettings/Index.vue';

// Lazy: a page imported statically by another page loses its own Vite manifest entry (see BoardDialogFrame).
const PanelsList = defineAsyncComponent(
    () => import('@/pages/PanelSettings/Index.vue'),
);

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

const props = defineProps<{
    panel: PanelDetail | null;
    /** The Panels list this pop-up opens over (deferred). */
    list?: InstanceType<typeof PanelsListPage>['$props'] | null;
}>();
const editing = props.panel !== null;
// The prototype's 10px boxes; the leading 0 border escapes the global pill field style.
const box =
    'h-11 w-full rounded-[10px] border-0 !border-[1px] border-[#d2d2d7] bg-card px-3 text-[15px] font-normal outline-none focus-visible:border-primary disabled:bg-muted disabled:text-muted-foreground disabled:opacity-100 dark:border-white/15';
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
    <!-- Billing and Panel page 9 (owner, 28 Dec 2026): the prototype's Add and Edit panel pop-up over the Panels list. -->
    <BoardDialogFrame close-href="/checkout-settings" width="820px">
        <template v-if="list" #backdrop>
            <PanelsList v-bind="list" backdrop />
        </template>
    </BoardDialogFrame>
    <main class="p-0!" data-testid="panel-form">
        <form @submit.prevent="submit">
            <header
                class="sticky top-0 z-10 flex items-start gap-3 bg-card px-6 pt-5 pb-3"
            >
                <div class="min-w-0 flex-1">
                    <h1 class="text-[20px] font-bold tracking-[-0.01em]">
                        {{ editing ? 'Edit panel' : 'Add panel' }}
                    </h1>
                    <p v-if="panel" class="text-[13.5px] font-medium">
                        {{ panel.name }} · {{ panel.code }}
                    </p>
                    <p class="text-[13.5px] text-muted-foreground">
                        Panel information · Contact and address · Panel
                        verification · Claim rules
                    </p>
                </div>
                <Link
                    href="/checkout-settings"
                    class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-lg hover:bg-muted/70"
                    aria-label="Close"
                    >×</Link
                >
            </header>
            <div class="space-y-3 px-6 pt-1 pb-5">
                <InputError
                    :message="(form.errors as Record<string, string>).panel"
                />
                <InputError :message="form.errors.lock_version" />
                <div
                    class="grid items-start gap-x-3 gap-y-3.5 sm:grid-cols-2 lg:grid-cols-3"
                >
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Panel type</span>
                        <select
                            v-model="form.panel_type"
                            :class="box"
                            aria-label="Panel type"
                        >
                            <option value="">Not set</option>
                            <option value="tpa">
                                Third Party Administrator
                            </option>
                            <option value="direct_company">
                                Direct company
                            </option></select
                        ><InputError :message="form.errors.panel_type"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Panel name *</span>
                        <Input
                            v-model="form.name"
                            maxlength="255"
                            required
                            :class="box" /><InputError
                            :message="form.errors.name"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>{{
                            editing ? 'Panel code' : 'Panel code *'
                        }}</span>
                        <Input
                            v-model="form.code"
                            maxlength="80"
                            :disabled="editing"
                            required
                            :class="box" /><span
                            class="text-xs font-normal text-muted-foreground"
                            >The code identifies the Panel on records and cannot
                            be changed.</span
                        >
                        <InputError :message="form.errors.code"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Company name</span>
                        <Input
                            v-model="form.company_name"
                            maxlength="255"
                            :class="box" /><InputError
                            :message="form.errors.company_name"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>SSM number</span>
                        <Input
                            v-model="form.company_registration_number"
                            inputmode="numeric"
                            maxlength="12"
                            placeholder="202201234567"
                            :class="box" /><span
                            class="text-xs font-normal text-muted-foreground"
                            >Company registration number, 12 digits.</span
                        >
                        <InputError
                            :message="form.errors.company_registration_number"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Person in charge</span>
                        <Input
                            v-model="form.person_in_charge"
                            maxlength="255"
                            :class="box" /><InputError
                            :message="form.errors.person_in_charge"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Phone number</span>
                        <Input
                            v-model="form.phone"
                            maxlength="32"
                            :class="box" /><span
                            class="text-xs font-normal text-muted-foreground"
                            >How to reach the Panel.</span
                        >
                        <InputError :message="form.errors.phone"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Email</span>
                        <Input
                            v-model="form.email"
                            type="email"
                            maxlength="255"
                            :class="box" /><InputError
                            :message="form.errors.email"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Address line 1</span>
                        <Input
                            v-model="form.address_line_1"
                            maxlength="255"
                            aria-label="Address line 1"
                            :class="box" /><InputError
                            :message="form.errors.address_line_1"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Address line 2</span>
                        <Input
                            v-model="form.address_line_2"
                            maxlength="255"
                            aria-label="Address line 2"
                            :class="box" /><InputError
                            :message="form.errors.address_line_2"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Postcode</span>
                        <Input
                            v-model="form.postcode"
                            maxlength="16"
                            aria-label="Postcode"
                            :class="box" /><InputError
                            :message="form.errors.postcode"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>City</span>
                        <Input
                            v-model="form.city"
                            maxlength="100"
                            aria-label="City"
                            :class="box" /><InputError
                            :message="form.errors.city"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>State</span>
                        <Input
                            v-model="form.state"
                            maxlength="100"
                            aria-label="State"
                            :class="box" /><InputError
                            :message="form.errors.state"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Country</span>
                        <Input
                            v-model="form.country"
                            maxlength="100"
                            aria-label="Country"
                            :class="box" /><InputError
                            :message="form.errors.country"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>How to verify</span>
                        <select
                            v-model="form.verification_mode"
                            :class="box"
                            aria-label="How to verify"
                        >
                            <option value="url">URL to panel platform</option>
                            <option value="remark">
                                Manual remark
                            </option></select
                        ><span class="text-xs font-normal text-muted-foreground"
                            >Provide a link for users to review panel
                            information.</span
                        >
                        <InputError :message="form.errors.verification_mode"
                    /></label>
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
                            :class="box" /><InputError
                            :message="form.errors.verification_url"
                    /></label>
                    <label
                        v-else
                        class="grid min-w-0 gap-1 text-[13px] font-medium"
                    >
                        <span>Manual remark</span>
                        <Input
                            v-model="form.verification_remark"
                            maxlength="500"
                            placeholder="Call the hotline to verify"
                            :class="box" /><span
                            class="text-xs font-normal text-muted-foreground"
                            >{{ form.verification_remark.length }} / 500</span
                        >
                        <InputError :message="form.errors.verification_remark"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Claim submission due date *</span>
                        <select
                            :value="scheduled ? 'scheduled' : 'days'"
                            :class="box"
                            aria-label="Claim submission due date"
                            @change="
                                setScheduled(
                                    ($event.target as HTMLSelectElement)
                                        .value === 'scheduled',
                                )
                            "
                        >
                            <option value="days">Days after the visit</option>
                            <option value="scheduled">
                                Daily, weekly or monthly
                            </option></select
                        ><span class="text-xs font-normal text-muted-foreground"
                            >Set the operational terms for this panel.</span
                        >
                        <InputError :message="form.errors.claim_due_rule"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Submit … days after the visit</span>
                        <Input
                            v-model.number="form.claim_due_days"
                            aria-label="Claim due days after the visit"
                            type="number"
                            min="0"
                            max="365"
                            :disabled="scheduled"
                            :class="box" /><InputError
                            :message="form.errors.claim_due_days"
                    /></label>
                    <label
                        class="grid min-w-0 content-start gap-1 text-[13px] font-medium"
                    >
                        <span>Frequency</span>
                        <select
                            v-model="form.claim_due_rule"
                            :class="box"
                            aria-label="Frequency"
                            :disabled="!scheduled"
                            @change="form.claim_due_offset = ''"
                        >
                            <option v-if="!scheduled" value="days_after_visit">
                                Not used
                            </option>
                            <option value="daily">Daily</option>
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option></select
                        ><span class="text-xs font-normal text-muted-foreground"
                            >Used with Daily, weekly or monthly.</span
                        >
                    </label>
                    <label
                        class="grid min-w-0 content-start gap-1 text-[13px] font-medium"
                    >
                        <span>Day</span>
                        <select
                            v-model="form.claim_due_offset"
                            :class="box"
                            aria-label="Day"
                            :disabled="!scheduled"
                        >
                            <option value="" disabled>Select day</option>
                            <template v-if="form.claim_due_rule === 'daily'"
                                ><option :value="0">Same day</option>
                                <option :value="1">Next day</option>
                                <option :value="2">2 days after</option>
                                <option :value="3">
                                    3 days after
                                </option></template
                            ><template
                                v-else-if="form.claim_due_rule === 'weekly'"
                                ><option
                                    v-for="(name, index) in weekdays"
                                    :key="name"
                                    :value="index + 1"
                                >
                                    Next {{ name }}
                                </option></template
                            ><template
                                v-else-if="form.claim_due_rule === 'monthly'"
                                ><option
                                    v-for="day in monthDays"
                                    :key="day.value"
                                    :value="day.value"
                                >
                                    {{ day.label }}
                                </option></template
                            ></select
                        ><InputError :message="form.errors.claim_due_offset"
                    /></label>
                    <label
                        class="grid min-w-0 content-start gap-1 text-[13px] font-medium"
                    >
                        <span>Time</span>
                        <Input
                            v-model="form.claim_due_time"
                            type="time"
                            aria-label="Time"
                            :disabled="!scheduled"
                            :class="box" /><span
                            class="text-xs font-normal text-muted-foreground"
                            >Submit by this time.</span
                        >
                        <InputError :message="form.errors.claim_due_time"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium"
                        ><span
                            >Follow up a claim after … days with no new
                            action</span
                        >
                        <Input
                            v-model.number="form.claim_follow_up_days"
                            type="number"
                            min="1"
                            max="365"
                            aria-label="Follow-up days"
                            :class="box" /><span
                            class="text-xs font-normal text-muted-foreground"
                            >A claim of this Panel appears on the Follow-up list
                            once this many days pass without a query, decision,
                            payment, note or photo.</span
                        >
                        <InputError :message="form.errors.claim_follow_up_days"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>Limit per visit (RM)</span>
                        <Input
                            v-model="form.visit_limit"
                            inputmode="decimal"
                            maxlength="20"
                            placeholder="No limit"
                            :class="box" /><span
                            class="text-xs font-normal text-muted-foreground"
                            >{{ visitLimitHelp }}</span
                        >
                        <InputError :message="form.errors.visit_limit"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>TIN (tax number) for e-invoice</span>
                        <Input
                            v-model="form.income_tax_number"
                            maxlength="20"
                            placeholder="C1234567"
                            :class="box" /><InputError
                            :message="form.errors.income_tax_number"
                    /></label>
                </div>
                <p
                    class="rounded-[12px] bg-[#f5f6f8] px-3.5 py-2.5 text-[13px] text-muted-foreground dark:bg-white/5"
                >
                    Prices: a Panel uses the default Panel price book unless it
                    has its own. Manage them in Price changes.
                </p>
            </div>
            <footer
                class="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-card px-6 py-4"
            >
                <Button
                    variant="outline"
                    as-child
                    class="h-11 rounded-full px-5 font-semibold"
                    ><Link href="/checkout-settings">Cancel</Link></Button
                >
                <Button
                    type="submit"
                    class="h-11 rounded-full px-6 font-semibold"
                    :disabled="form.processing"
                    >Save</Button
                >
            </footer>
        </form>
    </main>
</template>
