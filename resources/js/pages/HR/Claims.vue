<script setup lang="ts">
// HR-6 /hr/claims: My claims (everyone), Approvals and Settings (Director, HR Manager), Pay (Finance Officer, Director)
// and Monthly (both). HR-PLAN 13.2 and 13.6, with Daniel's early look folded in. Staff claims are not Panel Claims,
// and KPJaya pays nothing.
import { Head } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref } from 'vue';
import ClaimSheet from '@/components/hr/claims/ClaimSheet.vue';
import ReceiptList from '@/components/hr/claims/ReceiptList.vue';
import { paidLine, statusTone } from '@/components/hr/claims/types';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import InfoDisclosure from '@/components/hr/InfoDisclosure.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyFacts from '@/components/hr/policies/PolicyFacts.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import type { VersionsView } from '@/components/hr/policies/PolicyVersionsDialog.vue';
import PolicyVersionsDialog from '@/components/hr/policies/PolicyVersionsDialog.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField, MonthField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';

import { useClaimsPage } from '@/composables/hr/useClaimsPage';
import type { ClaimsPageProps } from '@/composables/hr/useClaimsPage';
import { HR_NOTE, HR_ROW } from '@/lib/hr-ui';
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
// Page 86 C (owner, 9 Dec 2026): the blue hero shows the open section's headline from the list this page already
// loaded. Sums are of the rows on screen only; nothing new is asked of the server.
const claimWords = (n: number) => (n === 1 ? '1 claim' : `${n} claims`);
const sumSen = (rows: { amountSen: number }[]) =>
    rows.reduce((total, r) => total + r.amountSen, 0);
const hero = computed(() => {
    const c = props.claims;
    const tiles: { label: string; value: string }[] = [];

    if (c.tab === 'approvals' && c.approvals) {
        const rows = c.approvals.claims;

        tiles.push({
            label: 'Over a limit (warning)',
            value: String(rows.filter((r) => r.warnings.length > 0).length),
        });

        return {
            label: 'Waiting for your approval',
            value: myr(sumSen(rows)),
            sub: `${claimWords(rows.length)} · oldest first`,
            tiles,
        };
    }

    if (c.tab === 'pay' && c.pay) {
        const approved = c.pay.claims.filter((r) => r.status === 'approved');

        tiles.push({
            label: 'Recorded as paid',
            value: String(
                c.pay.claims.filter((r) => r.status === 'paid').length,
            ),
        });

        return {
            label: 'Approved, not paid',
            value: myr(sumSen(approved)),
            sub: claimWords(approved.length),
            tiles,
        };
    }

    if (c.tab === 'monthly' && c.monthly) {
        tiles.push({ label: 'Paid', value: myr(c.monthly.total.paidSen) });
        tiles.push({
            label: 'Not paid yet',
            value: myr(c.monthly.total.unpaidSen),
        });

        return {
            label: `Approved and paid · ${c.monthly.monthLabel}`,
            value: myr(c.monthly.total.totalSen),
            sub: claimWords(c.monthly.total.claims),
            tiles,
        };
    }

    if (c.tab === 'settings' && c.settings) {
        const active = c.settings.categories.filter((k) => k.isActive).length;

        tiles.push({
            label: 'Director level',
            value:
                c.settings.directorLevelSen === null
                    ? 'Not set'
                    : myr(c.settings.directorLevelSen),
        });

        return {
            label: 'Claim categories in use',
            value: String(active),
            sub: `${c.settings.categories.length - active} stopped`,
            tiles,
        };
    }

    const mine = c.my ?? [];
    const waiting = mine.filter((r) => r.status === 'waiting');

    tiles.push({
        label: 'Approved, not paid',
        value: String(mine.filter((r) => r.status === 'approved').length),
    });
    tiles.push({
        label: 'Paid',
        value: String(mine.filter((r) => r.status === 'paid').length),
    });

    return {
        label: 'My claims waiting for a decision',
        value: myr(sumSen(waiting)),
        sub: claimWords(waiting.length),
        tiles,
    };
});
// The right column shows only when it has something to show.
const hasDetail = computed(
    () =>
        (props.claims.tab === 'my' && selectedMy.value !== null) ||
        props.claims.tab === 'approvals' ||
        (props.claims.tab === 'pay' && selectedPay.value !== null),
);
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_TILE =
    'relative flex min-w-0 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:min-w-40';
// Classes of the demo's cards, list rows and detail lines.
const card =
    'rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]';
const headRow =
    'flex gap-3.5 px-2.5 pt-2 pb-1.5 text-xs font-medium text-muted-foreground';
const rowClass = (on: boolean) =>
    `flex min-h-14 w-full cursor-pointer items-center gap-3.5 rounded-[14px] px-2.5 py-1.5 text-left hover:bg-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'row-chosen' : ''}`;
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
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-[14px] leading-[1.45] [&>:not(header)]:mx-5"
        data-test="hr-claims"
    >
        <PageHeader
            v-if="claims.tab !== 'settings'"
            eyebrow="Human Capital"
            title="Staff claims"
            class="mx-5"
        >
            <template #title-extra>
                <HrHubTabs hub="pay" current="claims" />
            </template>
            <template v-if="tabs.length > 1" #actions>
                <nav
                    aria-label="Staff claim sections"
                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                >
                    <SlidingPill remember="hr-claims-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            claims.tab === t.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-current="
                            claims.tab === t.value ? 'page' : undefined
                        "
                        :data-test="`claims-tab-${t.value}`"
                        @click="selectTab(t.value)"
                    >
                        {{ t.label }}
                        <span
                            v-if="tabCount(t.value) !== null"
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ tabCount(t.value) }}</span
                        >
                    </button>
                </nav>
            </template>
        </PageHeader>
        <details
            v-if="claims.tab !== 'settings'"
            class="group rounded-[26px] bg-card text-sm shadow-card ring-1 ring-foreground/[0.04]"
            data-test="claims-about"
        >
            <summary
                class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-[26px] px-4 font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
            >
                About staff claims
                <ChevronDown
                    class="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                    aria-hidden="true"
                />
            </summary>
            <div class="flex flex-col gap-2 px-4 pb-4">
                <p class="text-[13px] text-muted-foreground">
                    Claim a refund of what you paid for the clinic. Someone else
                    approves it, and HR or Finance records that it was paid.
                    <span
                        class="ml-1 inline-flex rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-foreground/80"
                        >KPJaya pays nothing.</span
                    >
                </p>
                <p
                    class="text-[13px] text-muted-foreground"
                    data-test="claims-rules"
                >
                    The approver is never the claimant. The payer is never the
                    claimant or the approver. Staff claims are separate from
                    Panel claims and from every clinic-money record.
                </p>
                <SyntheticNote />
            </div>
        </details>

        <ErrorState
            v-if="errors.claims && !dialogOpen"
            :message="errors.claims"
        />

        <template v-if="claims.tab !== 'settings'">
            <section
                :class="HERO"
                aria-label="Claims at a glance"
                data-test="claims-hero"
            >
                <span
                    aria-hidden="true"
                    class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
                ></span>
                <div class="relative flex min-w-0 flex-1 flex-col gap-0.5">
                    <p class="text-[13px] text-white/85">{{ hero.label }}</p>
                    <p
                        class="text-[34px] leading-tight font-bold tracking-[-0.02em] tabular-nums"
                    >
                        {{ hero.value }}
                    </p>
                    <p class="text-[13px] text-white/85">{{ hero.sub }}</p>
                </div>
                <dl
                    v-if="hero.tiles.length"
                    class="relative grid grid-cols-2 gap-2.5 sm:flex"
                    data-test="claims-strip"
                >
                    <div
                        v-for="t in hero.tiles"
                        :key="t.label"
                        :class="HERO_TILE"
                    >
                        <dt class="text-xs text-white/85">{{ t.label }}</dt>
                        <dd
                            class="text-[17px] font-semibold whitespace-nowrap tabular-nums lg:text-[20px]"
                        >
                            {{ t.value }}
                        </dd>
                    </div>
                </dl>
                <Button
                    v-if="claims.setUp"
                    class="relative self-start bg-white px-5 font-semibold text-[#0062cc] hover:bg-white/90 max-lg:min-h-11 lg:self-center"
                    data-test="claim-new"
                    @click="newClaim"
                    >New claim</Button
                >
            </section>

            <div
                class="grid items-start gap-4"
                :class="hasDetail ? 'xl:grid-cols-[minmax(0,1fr)_340px]' : ''"
            >
                <!-- Left: the list of the open section -->
                <main class="flex min-w-0 flex-col gap-3.5">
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
                            <span class="text-xs text-muted-foreground"
                                >Newest first</span
                            >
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
                                    ><span
                                        class="block"
                                        :class="
                                            selectedMy?.id === row.id
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        >{{ row.category }}</span
                                    ><span class="text-xs text-muted-foreground"
                                        >{{ row.spentOn }} ·
                                        {{
                                            receiptWords(row.receipts.length)
                                        }}</span
                                    ><span class="mt-1 block lg:hidden"
                                        ><StatusBadge
                                            :status="row.status"
                                            :label="row.statusWords"
                                            :tone="
                                                statusTone(row.status)
                                            " /></span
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
                            <span class="text-xs text-muted-foreground"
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
                                <span class="flex-[1_1_200px]"
                                    >Who and what</span
                                >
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
                                            ><span
                                                class="block"
                                                :class="
                                                    selectedApproval?.id ===
                                                    row.id
                                                        ? 'font-semibold'
                                                        : 'font-medium'
                                                "
                                                >{{ row.person }}</span
                                            ><span
                                                class="text-xs text-muted-foreground"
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
                            <h2
                                id="pay-title"
                                class="text-[17px] font-semibold"
                            >
                                Approved claims
                            </h2>
                            <span class="text-xs text-muted-foreground"
                                >KPJaya pays nothing. Record a claim as paid
                                once it was paid outside KPJaya.</span
                            >
                            <span class="text-xs text-muted-foreground"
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
                                <span class="flex-[1_1_200px]"
                                    >Who and what</span
                                >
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
                                    ><span
                                        class="block"
                                        :class="
                                            selectedPay?.id === row.id
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        >{{ row.person }}</span
                                    ><span class="text-xs text-muted-foreground"
                                        >{{ row.category }} ·
                                        {{ row.branch }}</span
                                    ><span class="mt-1 block lg:hidden"
                                        ><StatusBadge
                                            :status="row.status"
                                            :label="row.statusWords"
                                            :tone="
                                                statusTone(row.status)
                                            " /></span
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
                        <div
                            class="mx-1.5 flex flex-wrap items-baseline gap-2.5"
                        >
                            <h2
                                id="monthly-title"
                                class="text-[17px] font-semibold"
                            >
                                Approved and paid claims ·
                                {{ claims.monthly.monthLabel }}
                            </h2>
                            <span class="text-xs text-muted-foreground"
                                >By the date paid by staff.</span
                            >
                            <span class="text-xs text-muted-foreground"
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
                                        class="text-left text-xs font-medium text-muted-foreground"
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
                                            {{
                                                myr(
                                                    claims.monthly.total
                                                        .totalSen,
                                                )
                                            }}
                                        </td>
                                        <td class="px-2.5 py-3 text-right">
                                            {{
                                                myr(
                                                    claims.monthly.total
                                                        .paidSen,
                                                )
                                            }}
                                        </td>
                                        <td class="px-2.5 py-3 text-right">
                                            {{
                                                myr(
                                                    claims.monthly.total
                                                        .unpaidSen,
                                                )
                                            }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </main>

                <!-- Right: the open claim, settings, who decides -->
                <aside v-if="hasDetail" class="flex min-w-0 flex-col gap-3.5">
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
                        <p
                            v-if="selectedMy.purpose"
                            class="text-sm break-words"
                        >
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
                            {{ selectedMy.reversed.reason }}. The claim is back
                            to Approved.
                        </p>
                        <p
                            v-if="selectedMy.paid"
                            class="text-sm text-muted-foreground tabular-nums"
                        >
                            {{ paidLine(selectedMy) }}
                        </p>
                        <ReceiptList :receipts="selectedMy.receipts" />
                        <div
                            v-if="
                                selectedMy.canWithdraw || selectedMy.canResend
                            "
                            class="flex flex-wrap gap-2"
                        >
                            <Button
                                v-if="selectedMy.canWithdraw"
                                variant="secondary"
                                class="max-lg:min-h-11"
                                @click="askWithdraw(selectedMy)"
                                >Cancel claim</Button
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
                                @click="
                                    askDecision(selectedApproval, 'approve')
                                "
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

                    <!-- Who decides -->
                    <InfoDisclosure
                        v-if="claims.tab === 'approvals' && claims.approvals"
                        title="Who decides"
                        class="!rounded-[26px] !border-0 shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="who-decides"
                    >
                        <ul class="list-disc space-y-1 pl-5">
                            <li>
                                The Director and the HR Manager approve or
                                reject a claim. Nobody decides their own.
                            </li>
                            <li>
                                Only a Director approves an HR Manager's claim.
                            </li>
                            <li v-if="claims.approvals.rules.directorLevel">
                                A claim over
                                {{ claims.approvals.rules.directorLevel }} waits
                                for the Director.
                            </li>
                            <li v-else>No Director level is set.</li>
                            <li>
                                The Finance Officer or the Director records
                                payment, never the claimant or the person who
                                approved it.
                            </li>
                        </ul>
                    </InfoDisclosure>
                </aside>
            </div>
        </template>

        <!-- Settings, a page of HR Policies -->
        <template v-else-if="claims.settings">
            <PolicyCard title="Claim categories in use" :sub="hero.sub">
                <p
                    class="rounded-[10px] bg-info-wash px-3.5 py-2 text-[26px] leading-tight font-bold text-primary tabular-nums"
                >
                    {{ hero.value }}
                </p>
                <PolicyFacts :facts="hero.tiles" />
            </PolicyCard>
            <PolicyCard title="Categories" data-test="claim-settings">
                <template #actions
                    ><Button
                        class="min-h-11 sm:min-h-9"
                        data-test="category-add"
                        @click="editCategory(null)"
                        >Add a category</Button
                    ></template
                >
                <EmptyState
                    v-if="!claims.settings.categories.length"
                    title="No categories yet."
                    description="KPJaya ships none. Add the categories staff may claim; each can need a receipt and have limits that warn."
                />
                <PolicyTable
                    v-else
                    caption="Claim categories"
                    :heads="['Category', 'Rules', '']"
                    :widths="['w-[28%]', '', 'w-[11.5rem] max-sm:w-28']"
                >
                    <tr
                        v-for="c in claims.settings.categories"
                        :key="c.id"
                        data-test="claim-category"
                    >
                        <th scope="row">
                            {{ c.name
                            }}<span
                                v-if="!c.isActive"
                                class="block text-[12px] font-normal text-muted-foreground"
                                >Not used</span
                            >
                        </th>
                        <td class="tabular-nums">
                            {{
                                c.needsReceipt
                                    ? 'Needs a receipt'
                                    : 'Receipt optional'
                            }}
                            · {{ limitWords(c) }}
                        </td>
                        <td>
                            <button
                                type="button"
                                :class="HR_ROW.blue"
                                :aria-label="`Versions of ${c.name}`"
                                @click="showVersions(c)"
                            >
                                Versions ({{ c.versions.length }})
                            </button>
                            <button
                                type="button"
                                :class="HR_ROW.blue"
                                :aria-label="`Change ${c.name}`"
                                @click="editCategory(c)"
                            >
                                Change
                            </button>
                        </td>
                    </tr>
                </PolicyTable>
                <div
                    v-if="unusedSuggestions.length"
                    class="flex flex-wrap items-center gap-2"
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
            </PolicyCard>
            <PolicyCard
                title="Approval and dates"
                sub="KPJaya ships no number. Nothing counts until you save. Each save is a new version."
            >
                <template #actions
                    ><Button
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                        aria-label="Change approval and dates"
                        @click="settingsOpen = true"
                        >Change</Button
                    ></template
                >
                <PolicyFacts
                    :facts="[
                        {
                            label: 'Director approves claims above',
                            value: hero.tiles[0]?.value ?? 'Not set',
                        },
                        {
                            label: 'How far back a claim may go (days)',
                            value: claims.settings.daysBack ?? 'No limit',
                        },
                    ]"
                />
                <p :class="HR_NOTE">
                    {{
                        claims.settings.version
                            ? `Version ${claims.settings.version} saved.`
                            : 'Not saved yet.'
                    }}
                </p>
            </PolicyCard>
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
