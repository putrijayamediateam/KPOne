<script setup lang="ts">
// HR-6 /hr/claims: a person's own claims (My Employment), the clinic's claims in one list for whoever decides or pays, and
// the claims part of HR Policies. Staff claims are not Panel Claims, and KPJaya pays nothing.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ClaimDialog from '@/components/hr/claims/ClaimDialog.vue';
import ClaimSheet from '@/components/hr/claims/ClaimSheet.vue';
import { STATUS } from '@/components/hr/claims/types';
import type {
    AnyClaimRow,
    ApprovalRow,
    PayRow,
} from '@/components/hr/claims/types';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyLine from '@/components/hr/policies/PolicyLine.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import PolicyTile from '@/components/hr/policies/PolicyTile.vue';
import type { VersionsView } from '@/components/hr/policies/PolicyVersionsDialog.vue';
import PolicyVersionsDialog from '@/components/hr/policies/PolicyVersionsDialog.vue';
import PeriodSwitch from '@/components/hr/roster/PeriodSwitch.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { OperationalTable } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';

import { useClaimsPage } from '@/composables/hr/useClaimsPage';
import type { ClaimsPageProps } from '@/composables/hr/useClaimsPage';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_LINK,
    HR_ROW,
    HR_TABLE,
} from '@/lib/hr-ui';
import { myr } from '@/types/billing';

const props = defineProps<ClaimsPageProps>();

// The clinic's claims are one list with pills (owner, 28 Dec 2026, prototype Idea 8); a row opens the claim's pop-up.
const own = computed(() => props.claims.tab === 'my');
const canApprove = computed(() => props.claims.approvals !== null);
const list = computed<AnyClaimRow[]>(() =>
    own.value
        ? (props.claims.my ?? [])
        : [
              ...[...(props.claims.approvals?.claims ?? [])].reverse(),
              ...(props.claims.pay?.claims ?? []),
              ...(props.claims.rejected ?? []),
          ],
);
const by = (status: string) => list.value.filter((r) => r.status === status);
const pill = ref<string>(props.claims.show);
const pills = computed(() => [
    { value: 'all', label: 'All', count: list.value.length },
    ...(canApprove.value || own.value
        ? [
              {
                  value: 'waiting',
                  label: 'Waiting',
                  count: by('waiting').length,
                  due: canApprove.value && by('waiting').length > 0,
              },
          ]
        : []),
    {
        value: 'approved',
        label: 'To pay',
        count: by('approved').length,
        due: props.claims.canPay && !own.value && by('approved').length > 0,
    },
    { value: 'paid', label: 'Paid', count: by('paid').length },
    ...(canApprove.value || own.value
        ? [
              {
                  value: 'rejected',
                  label: 'Rejected',
                  count: by('rejected').length,
              },
          ]
        : []),
]);
const shown = computed(() =>
    pill.value === 'all' ? list.value : by(pill.value),
);
const tiles = computed(() =>
    pills.value
        .filter((p) => ['waiting', 'approved', 'paid'].includes(p.value))
        .map((p) => ({
            label: p.label,
            value: myr(by(p.value).reduce((sum, r) => sum + r.amountSen, 0)),
        })),
);
// A claim that waits for the Director says so first; the other warnings are in the pop-up.
const chip = (r: AnyClaimRow) => {
    const warnings = r.warnings ?? [];

    return (
        warnings.find((w) => w.startsWith('Needs the Director')) ??
        warnings[0] ??
        STATUS[r.status].label
    );
};
const rowNote = (r: AnyClaimRow) =>
    r.status === 'paid'
        ? dots(r.paid?.paidOn, r.paid?.method)
        : r.status === 'rejected'
          ? r.rejectReason
          : r.reversed
            ? 'Payment reversed'
            : r.status === 'waiting'
              ? (r.waitingFor ?? r.refusal)
              : '';
const rowAction = (r: AnyClaimRow) =>
    own.value || r.refusal
        ? null
        : r.status === 'waiting'
          ? 'Approve'
          : r.status === 'approved' && props.claims.canPay
            ? 'Record payment'
            : null;
const opened = ref(false);
const claim = ref<AnyClaimRow | null>(null);
const show = (r: AnyClaimRow) => {
    claim.value = r;
    opened.value = true;
};
// One pop-up at a time: the claim closes before the next question opens.
const next = (ask: () => void) => {
    opened.value = false;
    ask();
};
const act = (r: AnyClaimRow) =>
    r.status === 'waiting'
        ? askDecision(r as ApprovalRow, 'approve')
        : askPay(r as PayRow);

const monthOpen = ref(props.claims.tab === 'monthly');
const moveMonth = (by: number) => {
    const [y, m] = (props.claims.monthly?.month ?? props.claims.today)
        .split('-')
        .map(Number);

    showMonth(new Date(Date.UTC(y, m - 1 + by, 1)).toISOString().slice(0, 7));
};
// Staff claims on HR Policies: one line for the rules, one card for each category (owner pick 3B, 28 Dec 2026).
const rulesLine = computed(() => {
    const s = props.claims.settings;

    return s
        ? dots(
              s.directorLevelSen === null
                  ? 'HR Manager or Director approves any amount'
                  : `Director approves above ${myr(s.directorLevelSen)}`,
              s.daysBack
                  ? `claims up to ${s.daysBack} days back`
                  : 'no limit on how far back',
          )
        : '';
});
type Category = NonNullable<typeof props.claims.settings>['categories'][number];
const categoryTile = (c: Category) => ({
    value: c.perClaimLimitSen
        ? myr(c.perClaimLimitSen)
        : c.monthlyLimitSen
          ? myr(c.monthlyLimitSen)
          : 'No limit',
    unit: c.perClaimLimitSen
        ? 'a claim'
        : c.monthlyLimitSen
          ? 'a month'
          : undefined,
    detail: dots(
        c.needsReceipt ? 'Receipt needed' : 'Receipt optional',
        !!c.perClaimLimitSen &&
            !!c.monthlyLimitSen &&
            `${myr(c.monthlyLimitSen)} a month`,
    ),
});
const {
    errors,
    sheet,
    newClaim,
    resend,
    withdrawing,
    busy,
    askWithdraw,
    withdraw,
    decision,
    askDecision,
    decide,
    payment,
    askPay,
    pay,
    payMissing,
    reversal,
    askReverse,
    reverse,
    showMonth,
    settingsForm,
    saveSettings,
    categoryForm,
    editCategory,
    saveCategory,
    unusedSuggestions,
    limitWords,
    dialogOpen,
} = useClaimsPage(props);

const settingsOpen = ref(false);
const versions = ref<VersionsView | null>(null);
const showVersions = (
    c: NonNullable<typeof props.claims.settings>['categories'][number],
) => {
    versions.value = {
        label: 'Claim category',
        name: c.name,
        rows: c.versions.map((v) => ({
            id: v.version,
            text: `Version ${v.version} · ${v.name} · ${v.needsReceipt ? 'needs a receipt' : 'receipt optional'} · ${limitWords(v)}${v.isActive ? '' : ' · not used'} · ${v.on} by ${v.by}`,
        })),
    };
};

// Category panel band: the card staff see in New claim, from the RM amounts typed.
const rmText = (v: string) => {
    const n = Number(v);

    return v.trim() !== '' && Number.isFinite(n) && n > 0
        ? `RM ${n.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
        : null;
};
const categoryLimitLine = computed(() => {
    const claim = rmText(categoryForm.perClaim);
    const month = rmText(categoryForm.monthly);

    return claim ? `${claim} a claim` : month ? `${month} a month` : 'No limit';
});
const categoryChips = computed(() => {
    const claim = rmText(categoryForm.perClaim);
    const month = rmText(categoryForm.monthly);

    return [
        categoryForm.needsReceipt ? 'Needs a receipt' : 'A receipt is optional',
        ...(claim && month ? [`${month} a month`] : []),
        ...(categoryForm.category && !categoryForm.isActive
            ? ['Not in use']
            : []),
    ];
});
</script>

<template>
    <Head :title="claims.tab === 'settings' ? 'HR Policies' : 'Staff claims'" />
    <HrPolicies v-if="claims.tab === 'settings'" section="claims" />
    <header
        v-else
        class="flex flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7"
        data-test="hr-claims"
    >
        <h1 class="text-[26px] font-semibold tracking-[-0.02em]">
            {{ own ? 'Claims' : 'Staff claims' }}
        </h1>
        <p class="-mt-2 text-[13px] text-muted-foreground">
            <template v-if="own"
                >Claim back what you paid for the clinic. Someone else approves
                it.</template
            ><template v-else
                >Approve, pay and check the month in one table. KPJaya pays
                nothing; it records that a claim was paid.</template
            >
        </p>
        <HrHubTabs hub="pay" current="claims" :own="own" />
    </header>
    <div
        class="flex w-full flex-col gap-4 px-4 py-4 md:px-5"
        :class="claims.tab !== 'settings' && 'lg:px-7'"
    >
        <ErrorState
            v-if="errors.claims && !dialogOpen"
            :message="errors.claims"
        />

        <template v-if="claims.tab !== 'settings'">
            <section
                :class="HR_CARD"
                class="flex flex-col gap-3 p-[18px]"
                aria-labelledby="claims-title"
                data-test="claims-card"
            >
                <div class="flex flex-wrap items-start gap-x-3 gap-y-2">
                    <div class="mr-auto min-w-0">
                        <h2 id="claims-title" :class="HR_H2">
                            {{ own ? 'My claims' : 'Claims' }}
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            Click a row for the receipts and the details.
                        </p>
                    </div>
                    <Button
                        v-if="claims.monthly"
                        variant="outline"
                        class="min-h-11 lg:min-h-9"
                        :aria-expanded="monthOpen"
                        data-test="claims-month-toggle"
                        @click="monthOpen = !monthOpen"
                        >{{
                            monthOpen ? 'Hide month totals' : 'Month totals'
                        }}</Button
                    >
                    <Button
                        v-if="claims.setUp && claims.tabs.includes('my')"
                        class="min-h-11 lg:min-h-9"
                        data-test="claim-new"
                        @click="newClaim"
                        >New claim</Button
                    >
                </div>
                <EmptyState
                    v-if="!claims.setUp && list.length === 0"
                    title="Staff claims are not set up yet."
                    description="HR adds the claim categories first, in HR Policies."
                />
                <template v-else>
                    <PolicyTabs
                        v-model="pill"
                        :options="pills"
                        label="Claims by status"
                        remember="hr-claims"
                    />
                    <dl
                        class="grid gap-2"
                        :class="
                            tiles.length === 3 ? 'grid-cols-3' : 'grid-cols-2'
                        "
                        data-test="claims-tiles"
                    >
                        <div
                            v-for="t in tiles"
                            :key="t.label"
                            class="min-w-0 rounded-[12px] bg-muted/60 px-3 py-2.5"
                        >
                            <dt class="text-xs text-muted-foreground">
                                {{ t.label }}
                            </dt>
                            <dd
                                class="text-[14px] font-semibold [overflow-wrap:anywhere] tabular-nums"
                            >
                                {{ t.value }}
                            </dd>
                        </div>
                    </dl>
                    <EmptyState
                        v-if="shown.length === 0"
                        title="No claims here."
                        :description="
                            own && pill === 'all'
                                ? 'Press New claim to claim back what you paid for the clinic.'
                                : ''
                        "
                    />
                    <OperationalTable
                        v-else
                        label="Claims"
                        :columns="6"
                        fit
                        min-width="820px"
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Claim</th>
                                <th scope="col">
                                    {{ own ? 'What' : 'Who and what' }}
                                </th>
                                <th scope="col">Date</th>
                                <th scope="col">Amount</th>
                                <th scope="col">Status</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="r in shown"
                                :key="r.id"
                                class="cursor-pointer"
                                data-test="claim-row"
                                @click="show(r)"
                            >
                                <td>
                                    <button
                                        type="button"
                                        class="cursor-pointer text-left font-semibold whitespace-nowrap tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        @click.stop="show(r)"
                                    >
                                        {{ r.number }}
                                    </button>
                                </td>
                                <td>
                                    <span class="font-semibold">{{
                                        own ? r.category : r.person
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{
                                            own
                                                ? r.branch
                                                : dots(r.category, r.branch)
                                        }}</span
                                    >
                                </td>
                                <td class="whitespace-nowrap tabular-nums">
                                    {{ r.spentOn }}
                                </td>
                                <td class="whitespace-nowrap tabular-nums">
                                    {{ r.amount }}
                                </td>
                                <td>
                                    <span
                                        :class="HR_CHIP[STATUS[r.status].tone]"
                                        class="!whitespace-normal"
                                        >{{ chip(r) }}</span
                                    >
                                    <span
                                        v-if="rowNote(r)"
                                        class="mt-0.5 block text-[12.5px] text-muted-foreground"
                                        data-test="claim-row-note"
                                        >{{ rowNote(r) }}</span
                                    >
                                </td>
                                <td class="text-right">
                                    <Button
                                        v-if="rowAction(r)"
                                        :class="HR_ROW"
                                        @click.stop="act(r)"
                                        >{{ rowAction(r)
                                        }}<span class="sr-only">
                                            {{ r.number }} for
                                            {{ r.person }}</span
                                        ></Button
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                    <p
                        v-if="!own"
                        class="px-1 text-[12.5px] text-muted-foreground"
                    >
                        Paid and rejected claims stay here for 60 days.
                    </p>
                </template>
            </section>

            <section
                v-if="claims.monthly && monthOpen"
                :class="HR_CARD"
                class="flex flex-col gap-3 p-[18px]"
                aria-labelledby="claims-month-title"
                data-test="claim-monthly"
            >
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <div class="mr-auto min-w-0">
                        <h2 id="claims-month-title" :class="HR_H2">
                            Month totals
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            Approved and paid claims, by the date staff paid.
                        </p>
                    </div>
                    <PeriodSwitch
                        period="month"
                        :label="claims.monthly.monthLabel"
                        :at-current="
                            claims.monthly.month === claims.today.slice(0, 7)
                        "
                        @previous="moveMonth(-1)"
                        @next="moveMonth(1)"
                        @current="showMonth(claims.today.slice(0, 7))"
                    />
                </div>
                <EmptyState
                    v-if="!claims.monthly.rows.length"
                    :title="`No approved claims in ${claims.monthly.monthLabel}.`"
                    description=""
                />
                <OperationalTable
                    v-else
                    label="Month totals"
                    :columns="6"
                    fit
                    min-width="640px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Branch</th>
                            <th scope="col">Category</th>
                            <th scope="col" class="text-right">Claims</th>
                            <th scope="col" class="text-right">Total</th>
                            <th scope="col" class="text-right">Paid</th>
                            <th scope="col" class="text-right">Not paid yet</th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="r in claims.monthly.rows"
                            :key="r.branch + r.category"
                            class="tabular-nums"
                        >
                            <td>{{ r.branch }}</td>
                            <td>{{ r.category }}</td>
                            <td class="text-right">{{ r.claims }}</td>
                            <td class="text-right">{{ myr(r.totalSen) }}</td>
                            <td class="text-right">{{ myr(r.paidSen) }}</td>
                            <td class="text-right">{{ myr(r.unpaidSen) }}</td>
                        </tr>
                        <tr
                            class="font-semibold tabular-nums"
                            data-test="claim-monthly-total"
                        >
                            <td>Total</td>
                            <td></td>
                            <td class="text-right">
                                {{ claims.monthly.total.claims }}
                            </td>
                            <td class="text-right">
                                {{ myr(claims.monthly.total.totalSen) }}
                            </td>
                            <td class="text-right">
                                {{ myr(claims.monthly.total.paidSen) }}
                            </td>
                            <td class="text-right">
                                {{ myr(claims.monthly.total.unpaidSen) }}
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>

            <ClaimDialog
                v-if="claim"
                v-model:open="opened"
                :row="claim"
                :own="own"
                :can-approve="canApprove"
                :can-pay="claims.canPay && !own"
                @approve="
                    next(() => askDecision(claim as ApprovalRow, 'approve'))
                "
                @reject="
                    next(() => askDecision(claim as ApprovalRow, 'reject'))
                "
                @pay="next(() => askPay(claim as PayRow))"
                @reverse="next(() => askReverse(claim as PayRow))"
                @withdraw="next(() => askWithdraw(claim!))"
                @resend="next(() => resend(claim!))"
            />
        </template>

        <!-- Settings, a page of HR Policies -->
        <template v-else-if="claims.settings">
            <section :class="HR_CARD" class="px-4 py-1">
                <PolicyLine title="Approval and dates" :value="rulesLine">
                    <Button
                        variant="outline"
                        :class="HR_ROW"
                        aria-label="Change approval and dates"
                        @click="settingsOpen = true"
                        >Change</Button
                    >
                </PolicyLine>
            </section>
            <section class="flex flex-col gap-3" data-test="claim-settings">
                <div class="flex flex-wrap items-center gap-2 px-1">
                    <h2 :class="HR_H2" class="flex-1">Claim categories</h2>
                    <Button
                        class="min-h-11 sm:min-h-9"
                        data-test="category-add"
                        @click="editCategory(null)"
                        >Add a category</Button
                    >
                </div>
                <EmptyState
                    v-if="!claims.settings.categories.length"
                    title="No categories yet."
                    description="Add what staff may claim, such as parking or mileage."
                />
                <div v-else class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <PolicyTile
                        v-for="c in claims.settings.categories"
                        :key="c.id"
                        :title="c.name"
                        v-bind="categoryTile(c)"
                        :quiet="!c.isActive"
                        data-test="claim-category"
                    >
                        <template v-if="!c.isActive" #chip
                            ><span :class="HR_CHIP.grey"
                                >Not used</span
                            ></template
                        >
                        <Button
                            type="button"
                            variant="outline"
                            :class="HR_ROW"
                            :aria-label="`Change ${c.name}`"
                            @click="editCategory(c)"
                        >
                            Change
                        </Button>
                    </PolicyTile>
                </div>
                <div
                    v-if="unusedSuggestions.length"
                    class="flex flex-wrap items-center gap-2 px-1"
                >
                    <span class="text-[13px] text-muted-foreground"
                        >Suggested:</span
                    >
                    <Button
                        v-for="s in unusedSuggestions"
                        :key="s"
                        variant="outline"
                        size="sm"
                        class="max-lg:min-h-11"
                        @click="editCategory(null, s)"
                        >{{ s }}</Button
                    >
                </div>
            </section>
            <HrFormDialog
                v-model:open="settingsOpen"
                title="Change approval and dates"
                :hero="{
                    label: 'Staff claims',
                    value: 'Approval and dates',
                    detail: 'Each save is a new version',
                }"
                width="sm:max-w-[480px]"
            >
                <form
                    id="claim-settings-form"
                    class="grid gap-4"
                    @submit.prevent="saveSettings(() => (settingsOpen = false))"
                >
                    <ErrorState v-if="errors.claims" :message="errors.claims" />
                    <div class="grid content-start gap-1.5">
                        <Label for="claim-director-level"
                            >Director approves claims above</Label
                        >
                        <div
                            class="flex items-stretch overflow-hidden rounded-[10px] border border-input bg-transparent focus-within:ring-2 focus-within:ring-ring dark:bg-field-fill/30"
                        >
                            <span
                                class="flex items-center self-stretch rounded-l-md border-r bg-muted px-3 text-sm font-medium text-foreground"
                                aria-hidden="true"
                                >RM</span
                            >
                            <Input
                                id="claim-director-level"
                                v-model="settingsForm.level"
                                inputmode="decimal"
                                class="border-0 bg-transparent text-right tabular-nums shadow-none focus-visible:ring-0 max-lg:h-11 dark:bg-transparent"
                                aria-describedby="claim-director-level-help"
                            />
                        </div>
                        <p
                            id="claim-director-level-help"
                            class="text-xs text-muted-foreground"
                        >
                            Leave empty: a Director or HR Manager approves any
                            amount.
                        </p>
                        <InputError :message="errors.director_level" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="claim-days-back"
                            >How far back a claim may go (days)</Label
                        >
                        <Input
                            id="claim-days-back"
                            v-model="settingsForm.days"
                            type="number"
                            min="1"
                            max="366"
                            inputmode="numeric"
                            :placeholder="
                                String(claims.options.suggestedDaysBack)
                            "
                            class="max-lg:h-11"
                            aria-describedby="claim-days-back-help"
                        />
                        <p
                            id="claim-days-back-help"
                            class="text-xs text-muted-foreground"
                        >
                            The form suggests
                            {{ claims.options.suggestedDaysBack }}. Leave empty
                            for no limit.
                        </p>
                        <InputError :message="errors.days_back" />
                    </div>
                </form>
                <template #foot
                    ><Button
                        type="button"
                        variant="outline"
                        @click="settingsOpen = false"
                        >Cancel</Button
                    ><Button
                        type="submit"
                        form="claim-settings-form"
                        :disabled="settingsForm.processing"
                        >{{
                            settingsForm.processing
                                ? 'Saving…'
                                : 'Save settings'
                        }}</Button
                    ></template
                >
            </HrFormDialog>
            <PolicyVersionsDialog v-model="versions" />
        </template>

        <ClaimSheet
            v-model:open="sheet.open"
            :categories="claims.options.categories"
            :branch="claims.branch"
            :today="claims.today"
            :max-receipts="claims.options.maxReceipts"
            :from="sheet.from"
        />

        <OperationalConfirmDialog
            :open="withdrawing !== null"
            title="Cancel this claim?"
            description="It is kept as cancelled and nobody approves it."
            :hero="{
                label: 'Claim',
                value: withdrawing?.amount,
                detail: withdrawing?.number,
            }"
            destructive
            confirm-label="Cancel claim"
            cancel-label="Keep claim"
            processing-label="Cancelling…"
            :processing="busy"
            :error="errors.claims"
            @update:open="(v: boolean) => !v && (withdrawing = null)"
            @confirm="withdraw"
        />

        <OperationalConfirmDialog
            :open="decision.row !== null"
            :title="
                decision.kind === 'approve'
                    ? 'Approve this claim?'
                    : 'Reject this claim?'
            "
            :description="
                decision.kind === 'approve'
                    ? 'It is decided as sent; it then waits for payment.'
                    : 'The rejection is kept with its reason.'
            "
            :hero="{
                label: 'Claim',
                value: decision.row?.amount,
                detail: decision.row
                    ? `${decision.row.person} · ${decision.row.number}`
                    : '',
            }"
            :destructive="decision.kind === 'reject'"
            :confirm-label="decision.kind === 'approve' ? 'Approve' : 'Reject'"
            processing-label="Saving…"
            :processing="busy"
            :error="errors.claims"
            @update:open="(v: boolean) => !v && (decision.row = null)"
            @confirm="decide"
        >
            <template v-if="decision.kind === 'reject'">
                <div class="grid gap-1.5">
                    <Label for="claim-reject-reason"
                        ><span id="claim-reject-reason-label"
                            >Why it is rejected *</span
                        ></Label
                    >
                    <OperationalSelect
                        id="claim-reject-reason"
                        v-model="decision.reason"
                        labelledby="claim-reject-reason-label"
                        label="Why it is rejected"
                        placeholder="Choose a reason"
                        trigger-class="max-lg:h-11"
                        :options="claims.options.rejectReasons"
                        :invalid="!!errors.reason"
                    />
                    <InputError :message="errors.reason" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="claim-reject-note"
                        >Note{{
                            decision.reason === 'other' ? ' *' : ''
                        }}</Label
                    >
                    <Textarea
                        id="claim-reject-note"
                        v-model="decision.note"
                        maxlength="200"
                        rows="2"
                    />
                    <p
                        v-if="decision.reason === 'wrong_amount'"
                        class="text-xs text-muted-foreground"
                    >
                        The person can send a new claim with the receipts copied
                        in.
                    </p>
                    <InputError :message="errors.note" />
                </div>
            </template>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="payment.row !== null"
            title="Record this payment?"
            description="KPJaya pays nothing; this records that it was paid outside KPJaya."
            :hero="{
                label: 'Claim to pay',
                value: payment.row?.amount,
                detail: payment.row
                    ? `${payment.row.person} · ${payment.row.number}`
                    : '',
            }"
            confirm-label="Record payment"
            processing-label="Saving…"
            :processing="busy"
            :confirm-disabled="payMissing !== ''"
            :confirm-disabled-reason="payMissing"
            :error="errors.claims"
            @update:open="(v: boolean) => !v && (payment.row = null)"
            @confirm="pay"
        >
            <div class="grid gap-1.5">
                <Label for="claim-pay-method"
                    ><span id="claim-pay-method-label"
                        >How it was paid *</span
                    ></Label
                >
                <OperationalSelect
                    id="claim-pay-method"
                    v-model="payment.method"
                    labelledby="claim-pay-method-label"
                    label="How it was paid"
                    placeholder="Choose how it was paid"
                    trigger-class="max-lg:h-11"
                    :options="claims.options.methods"
                    :invalid="!!errors.method"
                />
                <InputError :message="errors.method" />
            </div>
            <div class="grid gap-1.5">
                <Label for="claim-pay-date">Paid on *</Label>
                <DateField
                    id="claim-pay-date"
                    v-model="payment.paidOn"
                    :max="claims.today"
                />
                <InputError :message="errors.paid_on" />
            </div>
            <div class="grid gap-1.5">
                <Label for="claim-pay-reference"
                    >Reference{{ payment.method === 'cash' ? '' : ' *' }}</Label
                >
                <Input
                    id="claim-pay-reference"
                    v-model="payment.reference"
                    maxlength="60"
                    autocomplete="off"
                    class="max-lg:h-11"
                    aria-describedby="claim-pay-reference-help"
                />
                <p
                    id="claim-pay-reference-help"
                    class="text-xs text-muted-foreground"
                >
                    Kept encrypted and shown as its last four.
                </p>
                <InputError :message="errors.reference" />
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="reversal.row !== null"
            title="Reverse this payment?"
            description="The claim goes back to Approved, and both the payment and its reversal are kept."
            :hero="{
                label: 'Payment',
                value: reversal.row?.amount,
                detail: reversal.row
                    ? `${reversal.row.person} · ${reversal.row.number}`
                    : '',
            }"
            destructive
            confirm-label="Reverse payment"
            processing-label="Saving…"
            :processing="busy"
            :error="errors.claims"
            @update:open="(v: boolean) => !v && (reversal.row = null)"
            @confirm="reverse"
        >
            <div class="grid gap-1.5">
                <Label for="claim-reverse-reason"
                    ><span id="claim-reverse-reason-label">Why *</span></Label
                >
                <OperationalSelect
                    id="claim-reverse-reason"
                    v-model="reversal.reason"
                    labelledby="claim-reverse-reason-label"
                    label="Why the payment is reversed"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:h-11"
                    :options="claims.options.reversalReasons"
                    :invalid="!!errors.reason"
                />
                <InputError :message="errors.reason" />
            </div>
        </OperationalConfirmDialog>

        <HrFormDialog
            v-model:open="categoryForm.open"
            :title="
                categoryForm.category
                    ? `Change ${categoryForm.category.name}`
                    : 'Add a category'
            "
            :hero="{
                label: categoryForm.category
                    ? 'Claim category'
                    : 'Staff see it like this in New claim',
                value: categoryForm.name || 'New category',
                detail: [categoryLimitLine, ...categoryChips].join(' · '),
            }"
            data-test="category-sheet"
        >
            <form
                id="category-form"
                class="flex flex-col gap-3"
                @submit.prevent="saveCategory"
            >
                <ErrorState v-if="errors.claims" :message="errors.claims" />

                <section
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <Label for="category-name">Name *</Label>
                    <Input
                        id="category-name"
                        v-model="categoryForm.name"
                        maxlength="60"
                        class="max-lg:h-11"
                    />
                    <InputError :message="errors.name" />
                </section>

                <section
                    class="flex flex-col rounded-[18px] bg-muted/50 px-4 py-1.5"
                >
                    <div
                        class="flex min-h-11 items-center justify-between gap-3 py-1"
                    >
                        <Label for="category-needs-receipt"
                            >Needs a receipt</Label
                        >
                        <Switch
                            id="category-needs-receipt"
                            :model-value="categoryForm.needsReceipt"
                            hide-word
                            @update:model-value="
                                (v) => (categoryForm.needsReceipt = v)
                            "
                        />
                    </div>
                    <div
                        v-if="categoryForm.category"
                        class="flex min-h-11 items-center justify-between gap-3 py-1"
                    >
                        <span class="flex flex-col">
                            <Label for="category-in-use">In use</Label>
                            <span class="text-xs text-muted-foreground"
                                >Staff can choose it.</span
                            >
                        </span>
                        <Switch
                            id="category-in-use"
                            :model-value="categoryForm.isActive"
                            hide-word
                            @update:model-value="
                                (v) => (categoryForm.isActive = v)
                            "
                        />
                    </div>
                </section>

                <section
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid grid-cols-2 items-end gap-3">
                        <div class="grid gap-1.5">
                            <Label for="category-per-claim"
                                >Limit a claim</Label
                            >
                            <div
                                class="flex items-baseline gap-1.5 rounded-[16px] bg-muted px-3 py-1 focus-within:ring-2 focus-within:ring-ring"
                            >
                                <span
                                    class="text-sm font-medium text-muted-foreground"
                                    aria-hidden="true"
                                    >RM</span
                                >
                                <Input
                                    id="category-per-claim"
                                    v-model="categoryForm.perClaim"
                                    inputmode="decimal"
                                    placeholder="No limit"
                                    class="h-10 border-0 bg-transparent px-0 text-xl font-bold tabular-nums shadow-none placeholder:text-sm placeholder:font-normal focus-visible:ring-0 md:text-xl dark:bg-transparent"
                                />
                            </div>
                            <InputError :message="errors.per_claim_limit" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="category-monthly"
                                >Limit a month for each person</Label
                            >
                            <div
                                class="flex items-baseline gap-1.5 rounded-[16px] bg-muted px-3 py-1 focus-within:ring-2 focus-within:ring-ring"
                            >
                                <span
                                    class="text-sm font-medium text-muted-foreground"
                                    aria-hidden="true"
                                    >RM</span
                                >
                                <Input
                                    id="category-monthly"
                                    v-model="categoryForm.monthly"
                                    inputmode="decimal"
                                    placeholder="No limit"
                                    class="h-10 border-0 bg-transparent px-0 text-xl font-bold tabular-nums shadow-none placeholder:text-sm placeholder:font-normal focus-visible:ring-0 md:text-xl dark:bg-transparent"
                                />
                            </div>
                            <InputError :message="errors.monthly_limit" />
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Optional. Limits only warn the approver. Saves a new
                        version; earlier versions stay listed.
                    </p>
                </section>
            </form>
            <template v-if="categoryForm.category" #more>
                <button
                    type="button"
                    :class="HR_LINK.blue"
                    @click="
                        showVersions(categoryForm.category);
                        categoryForm.open = false;
                    "
                >
                    Saved versions ({{ categoryForm.category.versions.length }})
                </button>
            </template>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="categoryForm.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="category-form"
                    :disabled="categoryForm.processing"
                >
                    {{
                        categoryForm.processing
                            ? 'Saving…'
                            : categoryForm.category
                              ? 'Save new version'
                              : 'Save category'
                    }}
                </Button>
            </template></HrFormDialog
        >
    </div>
</template>
