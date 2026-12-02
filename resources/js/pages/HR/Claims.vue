<script setup lang="ts">
// HR-6 /hr/claims: My claims (everyone), Approvals and Settings (Director, HR Manager), Pay (Finance Officer, Director)
// and Monthly (both). HR-PLAN 13.2 and 13.6, with Daniel's early look folded in. Staff claims are not Panel Claims,
// and KPOne pays nothing.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ClaimSheet from '@/components/hr/claims/ClaimSheet.vue';
import ReceiptList from '@/components/hr/claims/ReceiptList.vue';
import { paidLine, statusTone } from '@/components/hr/claims/types';
import InfoDisclosure from '@/components/hr/InfoDisclosure.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField, MonthField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { Textarea } from '@/components/ui/textarea';

import { useClaimsPage } from '@/composables/hr/useClaimsPage';
import type { ClaimsPageProps } from '@/composables/hr/useClaimsPage';
import { myr } from '@/types/billing';

const props = defineProps<ClaimsPageProps>();

// Clean Look: Approvals is a list with one claim open beside it. Selection is browser-only; Approve and Reject open the
// same dialogs and routes. After a decision the first claim opens.
const selectedApprovalId = ref<string | number | null>(null);
const selectedApproval = computed(() => {
    const rows = props.claims.approvals?.claims ?? [];

    return (
        rows.find((r) => r.id === selectedApprovalId.value) ?? rows[0] ?? null
    );
});
// Selection is browser-only for My claims and Pay (Approvals keeps its own above); nothing is sent when a row is picked.
const selectedId = ref<string | number | null>(null);
const selectedMy = computed(() => {
    const rows = props.claims.my ?? [];

    return rows.find((r) => r.id === selectedId.value) ?? rows[0] ?? null;
});
const selectedPay = computed(() => {
    const rows = props.claims.pay?.claims ?? [];

    return rows.find((r) => r.id === selectedId.value) ?? rows[0] ?? null;
});
const receiptWords = (n: number) =>
    n === 1 ? '1 receipt' : n === 0 ? 'no receipt' : `${n} receipts`;
// Counts beside the section names come from the lists this page already loaded; a section that is not open shows none.
const tabCount = (value: string): number | null =>
    value === props.claims.tab
        ? value === 'my'
            ? (props.claims.my?.length ?? null)
            : value === 'approvals'
              ? (props.claims.approvals?.claims.length ?? null)
              : value === 'pay'
                ? (props.claims.pay?.claims.length ?? null)
                : null
        : null;
// Number tiles above the list: counts of what is on screen only (no new query, no money sum).
const strip = computed(() => {
    const tiles: { label: string; value: string }[] = [];

    if (props.claims.approvals) {
        const rows = props.claims.approvals.claims;

        tiles.push({
            label: 'waiting for approval',
            value: String(rows.length),
        });
        tiles.push({
            label: 'over a limit (warning)',
            value: String(rows.filter((r) => r.warnings.length > 0).length),
        });
    }

    if (props.claims.pay) {
        tiles.push({
            label: 'approved, not paid',
            value: String(
                props.claims.pay.claims.filter((r) => r.status === 'approved')
                    .length,
            ),
        });
    }

    return tiles;
});
// Classes of the demo's cards, list rows and detail lines.
const card =
    'rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]';
const headRow =
    'flex gap-3.5 px-2.5 pt-2 pb-1.5 text-[11.5px] font-semibold tracking-[0.04em] text-[#8a8a93] uppercase';
const rowClass = (on: boolean) =>
    `flex min-h-14 w-full cursor-pointer items-center gap-3.5 rounded-[14px] px-2.5 py-1.5 text-left hover:bg-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'bg-background' : ''}`;
const numCell =
    'w-[82px] flex-none text-[13px] text-muted-foreground tabular-nums max-sm:w-16';
const amtCell =
    'w-24 flex-none text-right font-semibold tabular-nums max-sm:w-20';
const statusCell = 'flex w-[150px] flex-none justify-center max-lg:hidden';
const fact =
    'flex min-h-[30px] items-center justify-between gap-2.5 border-b border-foreground/5 py-1';

const {
    errors,
    tabs,
    selectTab,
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
    limitLine,
    payment,
    askPay,
    pay,
    payMissing,
    reversal,
    askReverse,
    reverse,
    month,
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
</script>

<template>
    <Head title="Staff claims" />
    <div
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-claims"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <div class="text-[13px] font-semibold">Staff claims</div>
            <span
                class="rounded-full bg-warning-wash px-2.5 py-1 text-xs font-semibold text-warning"
                >KPOne pays nothing.</span
            >
            <Button
                v-if="claims.setUp"
                class="ml-auto min-h-[38px] bg-foreground px-5 text-[14px] font-semibold text-background hover:bg-foreground/85 max-lg:min-h-11 dark:bg-primary dark:text-primary-foreground dark:hover:bg-primary/90"
                data-test="claim-new"
                @click="newClaim"
                >New claim</Button
            >
        </header>

        <div class="flex flex-col gap-1 px-5 pt-3">
            <h1 class="sr-only">Staff claims</h1>
            <p class="text-[12.5px] text-muted-foreground">
                Claim a refund of what you paid for the clinic. Someone else
                approves it, and HR or Finance records that it was paid. KPOne
                pays nothing.
            </p>
            <SyntheticNote />
            <p v-if="claims.branch" class="text-[12.5px] text-muted-foreground">
                {{ claims.branch }}
            </p>
        </div>

        <ErrorState
            v-if="errors.claims && !dialogOpen"
            class="mx-5 mt-3"
            :message="errors.claims"
        />

        <div
            class="grid items-start gap-4 px-5 pt-3 pb-5 xl:grid-cols-[250px_minmax(0,1fr)_310px]"
        >
            <!-- Left: sections -->
            <aside :class="[card, 'flex flex-col gap-0.5 !p-3']">
                <h2
                    class="px-2 pb-2.5 text-[17px] font-semibold tracking-[-0.01em]"
                >
                    Staff claims
                </h2>
                <nav
                    v-if="tabs.length"
                    aria-label="Staff claim sections"
                    class="flex flex-col gap-0.5"
                >
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-[14px] px-3 text-left text-[14px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            claims.tab === t.value
                                ? 'bg-background font-semibold'
                                : 'text-muted-foreground hover:bg-background'
                        "
                        :aria-current="
                            claims.tab === t.value ? 'page' : undefined
                        "
                        :data-test="`claims-tab-${t.value}`"
                        @click="selectTab(t.value)"
                    >
                        <span class="flex-1">{{ t.label }}</span>
                        <span
                            v-if="tabCount(t.value) !== null"
                            class="rounded-full px-2 py-0.5 text-[11.5px] font-semibold tabular-nums"
                            :class="
                                claims.tab === t.value
                                    ? 'bg-[#fde7ef] text-brand dark:bg-brand/20'
                                    : 'bg-background text-muted-foreground'
                            "
                            >{{ tabCount(t.value) }}</span
                        >
                    </button>
                </nav>
                <p class="px-2 pt-3 text-xs text-[#8a8a93]">
                    The approver is never the claimant. The payer is never the
                    claimant or the approver.
                </p>
            </aside>

            <!-- Middle: counts and the list -->
            <main class="flex min-w-0 flex-col gap-3.5">
                <div
                    v-if="strip.length"
                    class="flex flex-wrap gap-2.5"
                    data-test="claims-strip"
                >
                    <div
                        v-for="s in strip"
                        :key="s.label"
                        class="flex flex-[1_1_140px] items-baseline gap-2 rounded-[18px] bg-card px-4 py-2.5 shadow-card ring-1 ring-foreground/[0.04]"
                    >
                        <span
                            class="text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                            >{{ s.value }}</span
                        >
                        <span class="text-[12.5px] text-muted-foreground">{{
                            s.label
                        }}</span>
                    </div>
                </div>

                <!-- My claims -->
                <section
                    v-if="claims.tab === 'my' && claims.my"
                    aria-labelledby="my-claims-title"
                    :class="[card, 'flex flex-col gap-0.5 !px-3.5 !pb-2.5']"
                    data-test="my-claims"
                >
                    <div
                        class="mx-1.5 mb-1 flex flex-wrap items-baseline gap-2.5"
                    >
                        <h2
                            id="my-claims-title"
                            class="text-[17px] font-semibold"
                        >
                            My claims
                        </h2>
                        <span class="text-xs text-[#8a8a93]">Newest first</span>
                    </div>
                    <EmptyState
                        v-if="!claims.setUp"
                        title="Staff claims are not set up yet."
                        description="HR adds the claim categories first. Ask HR if you need to claim something."
                    />
                    <EmptyState
                        v-else-if="!claims.my.length"
                        title="No claims yet."
                        description="Press New claim to claim back what you paid for the clinic."
                    />
                    <template v-else>
                        <div :class="headRow">
                            <span class="w-[82px] flex-none">Claim</span>
                            <span class="flex-[1_1_200px]">What</span>
                            <span class="w-24 flex-none text-right"
                                >Amount</span
                            >
                            <span
                                class="w-[150px] flex-none text-center max-lg:hidden"
                                >Status</span
                            >
                        </div>
                        <button
                            v-for="row in claims.my"
                            :key="row.id"
                            type="button"
                            :class="rowClass(selectedMy?.id === row.id)"
                            :aria-pressed="selectedMy?.id === row.id"
                            data-test="my-claim"
                            @click="selectedId = row.id"
                        >
                            <span :class="numCell">{{ row.number }}</span>
                            <span class="min-w-0 flex-[1_1_200px]"
                                ><span class="block font-medium">{{
                                    row.category
                                }}</span
                                ><span class="text-xs text-[#8a8a93]"
                                    >{{ row.spentOn }} ·
                                    {{
                                        receiptWords(row.receipts.length)
                                    }}</span
                                ><span class="mt-1 block lg:hidden"
                                    ><StatusBadge
                                        :status="row.status"
                                        :label="row.statusWords"
                                        :tone="statusTone(row.status)" /></span
                            ></span>
                            <span :class="amtCell">{{ row.amount }}</span>
                            <span :class="statusCell"
                                ><StatusBadge
                                    :status="row.status"
                                    :label="row.statusWords"
                                    :tone="statusTone(row.status)"
                            /></span>
                        </button>
                    </template>
                </section>

                <!-- Approvals -->
                <section
                    v-if="claims.tab === 'approvals' && claims.approvals"
                    aria-labelledby="approvals-title"
                    :class="[card, 'flex flex-col gap-0.5 !px-3.5 !pb-2.5']"
                    data-test="claim-approvals"
                >
                    <div
                        class="mx-1.5 mb-1 flex flex-wrap items-baseline gap-2.5"
                    >
                        <h2
                            id="approvals-title"
                            class="text-[17px] font-semibold"
                        >
                            Waiting for approval
                        </h2>
                        <span class="text-xs text-[#8a8a93]"
                            >Oldest first · no partial approval</span
                        >
                    </div>
                    <EmptyState
                        v-if="!claims.approvals.claims.length"
                        title="Nothing waiting for approval."
                        description="Claims staff send appear here. Limits only warn; you decide."
                    />
                    <template v-else>
                        <div :class="headRow">
                            <span class="w-[82px] flex-none">Claim</span>
                            <span class="flex-[1_1_200px]">Who and what</span>
                            <span class="w-24 flex-none text-right"
                                >Amount</span
                            >
                        </div>
                        <ul
                            class="flex flex-col gap-0.5"
                            data-test="approval-list"
                            aria-label="Claims waiting for approval"
                        >
                            <li
                                v-for="row in claims.approvals.claims"
                                :key="row.id"
                            >
                                <button
                                    type="button"
                                    :class="
                                        rowClass(
                                            selectedApproval?.id === row.id,
                                        )
                                    "
                                    :aria-pressed="
                                        selectedApproval?.id === row.id
                                    "
                                    @click="selectedApprovalId = row.id"
                                >
                                    <span :class="numCell">{{
                                        row.number
                                    }}</span>
                                    <span class="min-w-0 flex-[1_1_200px]"
                                        ><span class="block font-medium">{{
                                            row.person
                                        }}</span
                                        ><span class="text-xs text-[#8a8a93]"
                                            >{{ row.category }} ·
                                            {{ row.spentOn }} ·
                                            {{
                                                receiptWords(
                                                    row.receipts.length,
                                                )
                                            }}</span
                                        ><span
                                            v-if="row.refusal"
                                            class="block text-xs text-warning"
                                            data-test="approval-row-hint"
                                            >{{ row.refusal }}</span
                                        ></span
                                    >
                                    <span :class="amtCell">{{
                                        row.amount
                                    }}</span>
                                </button>
                            </li>
                        </ul>
                    </template>
                </section>

                <!-- Pay -->
                <section
                    v-if="claims.tab === 'pay' && claims.pay"
                    aria-labelledby="pay-title"
                    :class="[card, 'flex flex-col gap-0.5 !px-3.5 !pb-2.5']"
                    data-test="claim-pay"
                >
                    <div
                        class="mx-1.5 mb-1 flex flex-wrap items-baseline gap-2.5"
                    >
                        <h2 id="pay-title" class="text-[17px] font-semibold">
                            Approved claims
                        </h2>
                        <span class="text-xs text-[#8a8a93]"
                            >KPOne pays nothing. Record a claim as paid once it
                            was paid outside KPOne.</span
                        >
                        <span class="text-xs text-[#8a8a93]"
                            >Not linked to daily cash closing.</span
                        >
                    </div>
                    <EmptyState
                        v-if="!claims.pay.claims.length"
                        title="No approved claims to pay."
                        description="Approved claims appear here until they are recorded as paid."
                    />
                    <template v-else>
                        <div :class="headRow" class="max-lg:hidden">
                            <span class="w-[82px] flex-none">Claim</span>
                            <span class="flex-[1_1_200px]">Who and what</span>
                            <span class="w-24 flex-none text-right"
                                >Amount</span
                            >
                            <span
                                class="w-[150px] flex-none text-center max-lg:hidden"
                                >Status</span
                            >
                        </div>
                        <button
                            v-for="row in claims.pay.claims"
                            :key="row.id"
                            type="button"
                            :class="rowClass(selectedPay?.id === row.id)"
                            :aria-pressed="selectedPay?.id === row.id"
                            data-test="pay-card"
                            @click="selectedId = row.id"
                        >
                            <span :class="numCell">{{ row.number }}</span>
                            <span class="min-w-0 flex-[1_1_200px]"
                                ><span class="block font-medium">{{
                                    row.person
                                }}</span
                                ><span class="text-xs text-[#8a8a93]"
                                    >{{ row.category }} · {{ row.branch }}</span
                                ><span class="mt-1 block lg:hidden"
                                    ><StatusBadge
                                        :status="row.status"
                                        :label="row.statusWords"
                                        :tone="statusTone(row.status)" /></span
                            ></span>
                            <span :class="amtCell">{{ row.amount }}</span>
                            <span :class="statusCell"
                                ><StatusBadge
                                    :status="row.status"
                                    :label="row.statusWords"
                                    :tone="statusTone(row.status)"
                            /></span>
                        </button>
                    </template>
                </section>

                <!-- Monthly -->
                <section
                    v-if="claims.tab === 'monthly' && claims.monthly"
                    aria-labelledby="monthly-title"
                    :class="[card, 'flex flex-col gap-3 !px-3.5 !pb-3']"
                    data-test="claim-monthly"
                >
                    <form
                        class="flex flex-wrap items-end gap-2"
                        @submit.prevent="showMonth"
                    >
                        <div class="grid gap-1.5">
                            <Label for="claim-month">Month</Label>
                            <MonthField id="claim-month" v-model="month" />
                        </div>
                        <Button
                            type="submit"
                            variant="secondary"
                            class="max-lg:min-h-11"
                            >Show</Button
                        >
                    </form>
                    <div class="mx-1.5 flex flex-wrap items-baseline gap-2.5">
                        <h2
                            id="monthly-title"
                            class="text-[17px] font-semibold"
                        >
                            Approved and paid claims ·
                            {{ claims.monthly.monthLabel }}
                        </h2>
                        <span class="text-xs text-[#8a8a93]"
                            >By the date paid by staff.</span
                        >
                        <span class="text-xs text-[#8a8a93]"
                            >On screen only: there is no download.</span
                        >
                    </div>
                    <EmptyState
                        v-if="!claims.monthly.rows.length"
                        :title="`No approved claims in ${claims.monthly.monthLabel}.`"
                        description="Choose another month."
                    />
                    <div v-else class="overflow-x-auto">
                        <table
                            class="w-full min-w-[36rem] text-[13px] lg:min-w-0"
                        >
                            <thead>
                                <tr
                                    class="text-left text-[11.5px] tracking-[0.04em] text-[#8a8a93] uppercase"
                                >
                                    <th
                                        scope="col"
                                        class="px-2.5 py-1.5 font-semibold"
                                    >
                                        Branch
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-2.5 py-1.5 font-semibold"
                                    >
                                        Category
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-2.5 py-1.5 text-right font-semibold"
                                    >
                                        Claims
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-2.5 py-1.5 text-right font-semibold"
                                    >
                                        Total
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-2.5 py-1.5 text-right font-semibold"
                                    >
                                        Paid
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-2.5 py-1.5 text-right font-semibold"
                                    >
                                        Not paid yet
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="tabular-nums">
                                <tr
                                    v-for="r in claims.monthly.rows"
                                    :key="r.branch + r.category"
                                    class="border-b border-foreground/5"
                                >
                                    <td class="min-h-11 px-2.5 py-3">
                                        {{ r.branch }}
                                    </td>
                                    <td class="px-2.5 py-3">
                                        {{ r.category }}
                                    </td>
                                    <td class="px-2.5 py-3 text-right">
                                        {{ r.claims }}
                                    </td>
                                    <td
                                        class="px-2.5 py-3 text-right font-semibold"
                                    >
                                        {{ myr(r.totalSen) }}
                                    </td>
                                    <td class="px-2.5 py-3 text-right">
                                        {{ myr(r.paidSen) }}
                                    </td>
                                    <td class="px-2.5 py-3 text-right">
                                        {{ myr(r.unpaidSen) }}
                                    </td>
                                </tr>
                                <tr
                                    class="border-t-2 border-foreground font-semibold"
                                    data-test="claim-monthly-total"
                                >
                                    <th
                                        scope="row"
                                        colspan="2"
                                        class="px-2.5 py-3 text-left"
                                    >
                                        Total
                                    </th>
                                    <td class="px-2.5 py-3 text-right">
                                        {{ claims.monthly.total.claims }}
                                    </td>
                                    <td class="px-2.5 py-3 text-right">
                                        {{ myr(claims.monthly.total.totalSen) }}
                                    </td>
                                    <td class="px-2.5 py-3 text-right">
                                        {{ myr(claims.monthly.total.paidSen) }}
                                    </td>
                                    <td class="px-2.5 py-3 text-right">
                                        {{
                                            myr(claims.monthly.total.unpaidSen)
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Settings: categories -->
                <section
                    v-if="claims.tab === 'settings' && claims.settings"
                    aria-labelledby="claim-settings-title"
                    :class="[card, 'flex flex-col gap-0.5 !px-3.5 !pb-2.5']"
                    data-test="claim-settings"
                >
                    <div
                        class="mx-1.5 mb-1 flex flex-wrap items-center gap-2.5"
                    >
                        <h2
                            id="claim-settings-title"
                            class="text-[17px] font-semibold"
                        >
                            Categories
                        </h2>
                        <Button
                            variant="secondary"
                            class="ml-auto max-lg:min-h-11"
                            data-test="category-add"
                            @click="editCategory(null)"
                            >Add a category</Button
                        >
                    </div>
                    <EmptyState
                        v-if="!claims.settings.categories.length"
                        title="No categories yet."
                        description="KPOne ships none. Add the categories staff may claim; each can need a receipt and have limits that warn."
                    />
                    <div
                        v-if="unusedSuggestions.length"
                        class="flex flex-wrap items-center gap-2 px-1.5 pb-2 text-sm"
                    >
                        <span class="text-muted-foreground">Suggested:</span>
                        <Button
                            v-for="s in unusedSuggestions"
                            :key="s"
                            variant="secondary"
                            size="sm"
                            class="max-lg:min-h-11"
                            @click="editCategory(null, s)"
                            >{{ s }}</Button
                        >
                    </div>
                    <article
                        v-for="c in claims.settings.categories"
                        :key="c.id"
                        class="flex flex-col gap-1 border-b border-foreground/5 px-2.5 py-2 last:border-0"
                        data-test="claim-category"
                    >
                        <div class="flex min-h-11 flex-wrap items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">
                                    {{ c.name }}
                                    <StatusBadge
                                        v-if="!c.isActive"
                                        status="inactive"
                                        label="Not used"
                                        tone="neutral"
                                    />
                                </p>
                                <p class="text-xs text-[#8a8a93] tabular-nums">
                                    {{
                                        c.needsReceipt
                                            ? 'Needs a receipt'
                                            : 'Receipt optional'
                                    }}
                                    · {{ limitWords(c) }}
                                </p>
                            </div>
                            <Button
                                variant="ghost"
                                class="max-lg:min-h-11"
                                :aria-label="`Change ${c.name}`"
                                @click="editCategory(c)"
                                >Change</Button
                            >
                        </div>
                        <details class="text-sm">
                            <summary
                                class="min-h-11 cursor-pointer py-2 text-muted-foreground lg:min-h-0"
                            >
                                Versions ({{ c.versions.length }})
                            </summary>
                            <ul class="flex flex-col divide-y">
                                <li
                                    v-for="v in c.versions"
                                    :key="v.version"
                                    class="py-1.5 tabular-nums"
                                >
                                    Version {{ v.version }} · {{ v.name }} ·
                                    {{
                                        v.needsReceipt
                                            ? 'needs a receipt'
                                            : 'receipt optional'
                                    }}
                                    · {{ limitWords(v)
                                    }}{{ v.isActive ? '' : ' · not used' }} ·
                                    {{ v.on }} by {{ v.by }}
                                </li>
                            </ul>
                        </details>
                    </article>
                </section>
            </main>

            <!-- Right: the open claim, settings, who decides -->
            <aside class="flex min-w-0 flex-col gap-3.5">
                <!-- My claim detail -->
                <article
                    v-if="claims.tab === 'my' && selectedMy"
                    :class="[card, 'flex flex-col gap-2.5']"
                    :aria-labelledby="`claim-${selectedMy.id}`"
                >
                    <div class="flex items-center gap-2">
                        <h3
                            :id="`claim-${selectedMy.id}`"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            {{ selectedMy.number }}
                        </h3>
                        <StatusBadge
                            :status="selectedMy.status"
                            :label="selectedMy.statusWords"
                            :tone="statusTone(selectedMy.status)"
                        />
                    </div>
                    <div
                        class="text-[26px] font-semibold tracking-[-0.02em] tabular-nums"
                    >
                        {{ selectedMy.amount }}
                    </div>
                    <dl class="flex flex-col text-[13px]">
                        <div :class="fact">
                            <dt class="text-muted-foreground">Category</dt>
                            <dd class="text-right font-medium">
                                {{ selectedMy.category }}
                            </dd>
                        </div>
                        <div :class="fact">
                            <dt class="text-muted-foreground">
                                Paid by you on
                            </dt>
                            <dd class="text-right font-medium">
                                {{ selectedMy.spentOn }}
                            </dd>
                        </div>
                        <div :class="fact">
                            <dt class="text-muted-foreground">Branch</dt>
                            <dd class="text-right font-medium">
                                {{ selectedMy.branch }}
                            </dd>
                        </div>
                    </dl>
                    <p v-if="selectedMy.purpose" class="text-sm break-words">
                        {{ selectedMy.purpose }}
                    </p>
                    <p
                        v-if="selectedMy.waitingFor"
                        class="text-sm text-muted-foreground"
                    >
                        {{ selectedMy.waitingFor }}.
                    </p>
                    <p
                        v-if="selectedMy.rejectReason"
                        class="text-sm"
                        data-test="claim-reject-reason"
                    >
                        Rejected: {{ selectedMy.rejectReason
                        }}<template v-if="selectedMy.rejectNote">
                            · {{ selectedMy.rejectNote }}</template
                        ><template v-if="selectedMy.decidedBy">
                            · by {{ selectedMy.decidedBy }}</template
                        >
                    </p>
                    <p
                        v-if="selectedMy.reversed"
                        class="text-sm text-muted-foreground"
                    >
                        Payment reversed on {{ selectedMy.reversed.on }}:
                        {{ selectedMy.reversed.reason }}. The claim is back to
                        Approved.
                    </p>
                    <p
                        v-if="selectedMy.paid"
                        class="text-sm text-muted-foreground tabular-nums"
                    >
                        {{ paidLine(selectedMy) }}
                    </p>
                    <ReceiptList :receipts="selectedMy.receipts" />
                    <div
                        v-if="selectedMy.canWithdraw || selectedMy.canResend"
                        class="flex flex-wrap gap-2"
                    >
                        <Button
                            v-if="selectedMy.canWithdraw"
                            variant="secondary"
                            class="max-lg:min-h-11"
                            @click="askWithdraw(selectedMy)"
                            >Withdraw</Button
                        >
                        <Button
                            v-if="selectedMy.canResend"
                            variant="secondary"
                            class="max-lg:min-h-11"
                            data-test="claim-resend"
                            @click="resend(selectedMy)"
                            >Send a new claim</Button
                        >
                    </div>
                </article>

                <!-- Approval detail -->
                <article
                    v-if="claims.tab === 'approvals' && selectedApproval"
                    :key="selectedApproval.id"
                    :class="[card, 'flex flex-col gap-2.5']"
                    :aria-labelledby="`approve-${selectedApproval.id}`"
                    data-test="approval-card"
                >
                    <div class="flex items-center gap-2">
                        <h3
                            :id="`approve-${selectedApproval.id}`"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            {{ selectedApproval.number }}
                        </h3>
                        <StatusBadge
                            :status="selectedApproval.status"
                            :label="selectedApproval.statusWords"
                            :tone="statusTone(selectedApproval.status)"
                        />
                    </div>
                    <div
                        class="text-[26px] font-semibold tracking-[-0.02em] tabular-nums"
                    >
                        {{ selectedApproval.amount }}
                    </div>
                    <dl class="flex flex-col text-[13px]">
                        <div :class="fact">
                            <dt class="text-muted-foreground">Claimant</dt>
                            <dd class="text-right font-medium">
                                {{ selectedApproval.person }}
                            </dd>
                        </div>
                        <div :class="fact">
                            <dt class="text-muted-foreground">Category</dt>
                            <dd class="text-right font-medium">
                                {{ selectedApproval.category }}
                            </dd>
                        </div>
                        <div :class="fact">
                            <dt class="text-muted-foreground">Paid on</dt>
                            <dd class="text-right font-medium">
                                {{ selectedApproval.spentOn }}
                            </dd>
                        </div>
                        <div :class="fact">
                            <dt class="text-muted-foreground">Branch</dt>
                            <dd class="text-right font-medium">
                                {{ selectedApproval.branch }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="selectedApproval.purpose"
                        class="text-sm break-words"
                    >
                        {{ selectedApproval.purpose }}
                    </p>
                    <p class="text-sm text-muted-foreground tabular-nums">
                        {{ limitLine(selectedApproval) }}
                    </p>
                    <ul
                        v-if="selectedApproval.warnings.length"
                        class="flex flex-wrap gap-2"
                        data-test="claim-warnings"
                    >
                        <li v-for="w in selectedApproval.warnings" :key="w">
                            <StatusBadge
                                status="warning"
                                :label="w"
                                tone="warning"
                            />
                        </li>
                    </ul>
                    <ReceiptList
                        :receipts="selectedApproval.receipts"
                        thumbnails
                    />
                    <p
                        v-if="selectedApproval.refusal"
                        class="text-sm text-muted-foreground"
                        data-test="claim-refusal"
                    >
                        {{ selectedApproval.refusal }}
                    </p>
                    <div v-else class="flex flex-wrap gap-2">
                        <Button
                            class="max-lg:min-h-11"
                            data-test="claim-approve"
                            variant="secondary"
                            @click="askDecision(selectedApproval, 'approve')"
                            >Approve</Button
                        >
                        <Button
                            variant="ghost"
                            class="max-lg:min-h-11"
                            data-test="claim-reject"
                            @click="askDecision(selectedApproval, 'reject')"
                            >Reject</Button
                        >
                    </div>
                </article>

                <!-- Pay detail -->
                <article
                    v-if="claims.tab === 'pay' && selectedPay"
                    :class="[card, 'flex flex-col gap-2.5']"
                    :aria-labelledby="`pay-${selectedPay.id}`"
                >
                    <div class="flex items-center gap-2">
                        <h3
                            :id="`pay-${selectedPay.id}`"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            {{ selectedPay.number }}
                        </h3>
                        <StatusBadge
                            :status="selectedPay.status"
                            :label="selectedPay.statusWords"
                            :tone="statusTone(selectedPay.status)"
                        />
                    </div>
                    <div
                        class="text-[26px] font-semibold tracking-[-0.02em] tabular-nums"
                    >
                        {{ selectedPay.amount }}
                    </div>
                    <dl class="flex flex-col text-[13px]">
                        <div :class="fact">
                            <dt class="text-muted-foreground">Person</dt>
                            <dd class="text-right font-medium">
                                {{ selectedPay.person }}
                            </dd>
                        </div>
                        <div :class="fact">
                            <dt class="text-muted-foreground">Category</dt>
                            <dd class="text-right font-medium">
                                {{ selectedPay.category }}
                            </dd>
                        </div>
                        <div :class="fact">
                            <dt class="text-muted-foreground">Branch</dt>
                            <dd class="text-right font-medium">
                                {{ selectedPay.branch }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="selectedPay.paid"
                        class="text-sm text-muted-foreground tabular-nums"
                    >
                        {{ paidLine(selectedPay) }}
                    </p>
                    <div v-if="selectedPay.reversed">
                        <StatusBadge
                            status="reversed"
                            :label="`Payment reversed: ${selectedPay.reversed.reason}`"
                            tone="neutral"
                        />
                    </div>
                    <ReceiptList :receipts="selectedPay.receipts" />
                    <p
                        v-if="selectedPay.refusal"
                        class="text-sm text-muted-foreground"
                    >
                        {{ selectedPay.refusal }}
                    </p>
                    <Button
                        v-else-if="selectedPay.status === 'approved'"
                        variant="secondary"
                        class="self-start max-lg:min-h-11"
                        data-test="claim-record-payment"
                        @click="askPay(selectedPay)"
                        >Record payment</Button
                    >
                    <Button
                        v-else-if="selectedPay.status === 'paid'"
                        variant="ghost"
                        class="self-start max-lg:min-h-11"
                        @click="askReverse(selectedPay)"
                        >Reverse payment</Button
                    >
                </article>

                <!-- Settings form -->
                <form
                    v-if="claims.tab === 'settings' && claims.settings"
                    :class="[card, 'flex flex-col gap-3']"
                    @submit.prevent="saveSettings"
                >
                    <h3 class="text-[15px] font-semibold">
                        Approval and dates
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        KPOne ships no number. Nothing counts until you save.
                        Each save is a new version.
                    </p>
                    <div class="grid gap-1.5">
                        <Label for="claim-director-level"
                            >Director approves claims above</Label
                        >
                        <div
                            class="flex w-44 items-stretch overflow-hidden rounded-[10px] border border-input bg-transparent focus-within:ring-2 focus-within:ring-ring dark:bg-field-fill/30"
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
                    <div class="grid gap-1.5">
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
                            class="w-32 max-lg:h-11"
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
                    <p class="text-sm text-muted-foreground">
                        {{
                            claims.settings.version
                                ? `Version ${claims.settings.version} saved.`
                                : 'Not saved yet.'
                        }}
                    </p>
                    <Button
                        type="submit"
                        variant="secondary"
                        class="self-start max-lg:min-h-11"
                        :disabled="settingsForm.processing"
                    >
                        {{
                            settingsForm.processing
                                ? 'Saving…'
                                : 'Save settings'
                        }}
                    </Button>
                </form>

                <!-- Who decides -->
                <InfoDisclosure
                    v-if="claims.tab === 'approvals' && claims.approvals"
                    title="Who decides"
                    class="!rounded-[26px] !border-0 shadow-card ring-1 ring-foreground/[0.04]"
                    data-test="who-decides"
                >
                    <ul class="list-disc space-y-1 pl-5">
                        <li>
                            The Director and the HR Manager approve or reject a
                            claim. Nobody decides their own.
                        </li>
                        <li>Only a Director approves an HR Manager's claim.</li>
                        <li v-if="claims.approvals.rules.directorLevel">
                            A claim over
                            {{ claims.approvals.rules.directorLevel }} waits for
                            the Director.
                        </li>
                        <li v-else>No Director level is set.</li>
                        <li>
                            The Finance Officer or the Director records payment,
                            never the claimant or the person who approved it.
                        </li>
                    </ul>
                </InfoDisclosure>
                <p v-else class="px-2 text-xs text-[#8a8a93]">
                    Staff claims are separate from Panel claims and from every
                    clinic-money record.
                </p>
            </aside>
        </div>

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
            title="Withdraw this claim?"
            :description="
                withdrawing
                    ? `${withdrawing.number} · ${withdrawing.amount}. It is kept as withdrawn and nobody approves it.`
                    : ''
            "
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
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
                decision.row
                    ? decision.kind === 'approve'
                        ? `${decision.row.person} · ${decision.row.number} · ${decision.row.amount}. It is decided as sent; it then waits for payment.`
                        : `${decision.row.person} · ${decision.row.number} · ${decision.row.amount}. The rejection is kept with its reason.`
                    : ''
            "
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
            title="Record payment"
            :description="
                payment.row
                    ? `${payment.row.person} · ${payment.row.number} · ${payment.row.amount}. KPOne pays nothing; this records that it was paid outside KPOne.`
                    : ''
            "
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
            :description="
                reversal.row
                    ? `${reversal.row.number} · ${reversal.row.amount}. The claim goes back to Approved, and both the payment and its reversal are kept.`
                    : ''
            "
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

        <Sheet v-model:open="categoryForm.open">
            <SheetContent
                class="w-full overflow-y-auto sm:max-w-md"
                data-test="category-sheet"
            >
                <SheetHeader>
                    <SheetTitle>{{
                        categoryForm.category
                            ? `Change ${categoryForm.category.name}`
                            : 'Add a category'
                    }}</SheetTitle>
                    <SheetDescription
                        >Saves a new version; earlier versions stay listed.
                        Limits only warn the approver.</SheetDescription
                    >
                </SheetHeader>
                <form
                    class="flex flex-col gap-4 px-4 pb-6"
                    @submit.prevent="saveCategory"
                >
                    <ErrorState v-if="errors.claims" :message="errors.claims" />
                    <div class="grid gap-1.5">
                        <Label for="category-name">Name *</Label>
                        <Input
                            id="category-name"
                            v-model="categoryForm.name"
                            maxlength="60"
                            class="max-lg:h-11"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <label
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-0"
                    >
                        <input
                            v-model="categoryForm.needsReceipt"
                            type="checkbox"
                            class="size-4"
                        />
                        Needs a receipt
                    </label>
                    <div class="grid gap-1.5">
                        <Label for="category-per-claim"
                            >Limit a claim (optional)</Label
                        >
                        <div
                            class="flex w-44 items-stretch overflow-hidden rounded-[10px] border border-input bg-transparent focus-within:ring-2 focus-within:ring-ring dark:bg-field-fill/30"
                        >
                            <span
                                class="flex items-center self-stretch rounded-l-md border-r bg-muted px-3 text-sm font-medium text-foreground"
                                aria-hidden="true"
                                >RM</span
                            >
                            <Input
                                id="category-per-claim"
                                v-model="categoryForm.perClaim"
                                inputmode="decimal"
                                class="border-0 bg-transparent text-right tabular-nums shadow-none focus-visible:ring-0 max-lg:h-11 dark:bg-transparent"
                            />
                        </div>
                        <InputError :message="errors.per_claim_limit" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="category-monthly"
                            >Limit a month for each person (optional)</Label
                        >
                        <div
                            class="flex w-44 items-stretch overflow-hidden rounded-[10px] border border-input bg-transparent focus-within:ring-2 focus-within:ring-ring dark:bg-field-fill/30"
                        >
                            <span
                                class="flex items-center self-stretch rounded-l-md border-r bg-muted px-3 text-sm font-medium text-foreground"
                                aria-hidden="true"
                                >RM</span
                            >
                            <Input
                                id="category-monthly"
                                v-model="categoryForm.monthly"
                                inputmode="decimal"
                                class="border-0 bg-transparent text-right tabular-nums shadow-none focus-visible:ring-0 max-lg:h-11 dark:bg-transparent"
                            />
                        </div>
                        <InputError :message="errors.monthly_limit" />
                    </div>
                    <label
                        v-if="categoryForm.category"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-0"
                    >
                        <input
                            v-model="categoryForm.isActive"
                            type="checkbox"
                            class="size-4"
                        />
                        In use (staff can choose it)
                    </label>
                    <Button
                        type="submit"
                        class="max-lg:min-h-11"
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
                </form>
            </SheetContent>
        </Sheet>
    </div>
</template>
