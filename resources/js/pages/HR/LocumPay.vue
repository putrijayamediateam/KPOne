<script setup lang="ts">
// HR-15g /hr/locum-pay (owner, 18 Nov 2026; look of the HR prototype, 28 Dec 2026): a locum's month statement from
// approved shifts and confirmed rates. HR enters rates, marks shifts not worked and adds corrections; the HR Manager,
// Finance or the Director confirms a rate; Finance or the Director records that the clinic paid. KPJaya pays nothing.
import { Head, Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, reactive } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import StatementView from '@/components/hr/locum-pay/StatementView.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { useLocumPayPage } from '@/composables/hr/useLocumPayPage';
import type {
    LocumPayPageProps,
    LocumRates,
} from '@/composables/hr/useLocumPayPage';
import {
    dots,
    HR_CARD,
    HR_H2,
    HR_LINK,
    HR_ROW,
    HR_TABLE,
    toneChip,
} from '@/lib/hr-ui';

const props = defineProps<LocumPayPageProps>();

const {
    errors,
    failure,
    showMonth,
    openLocum,
    closeLocum,
    statusTone,
    rateTone,
    busy,
    rateForm,
    startRate,
    saveRate,
    decideRate,
    confirmForm,
    startConfirm,
    confirmRate,
    rejectForm,
    startReject,
    reject,
    notWorked,
    startNotWorked,
    saveNotWorked,
    countAgain,
    removeMark,
    correction,
    startCorrection,
    saveCorrection,
    removing,
    startRemoveCorrection,
    removeCorrection,
    paid,
    startPaid,
    savePaid,
} = useLocumPayPage(props);

const own = computed(() => props.locumPay.tab === 'mine');
const shiftWords = (count: number) =>
    `${count} ${count === 1 ? 'shift' : 'shifts'}`;
const locumWords = (count: number) =>
    `${count} ${count === 1 ? 'locum' : 'locums'}`;
const paidCount = computed(
    () => props.locumPay.locums.filter((l) => l.status === 'paid').length,
);
const statementStatus = computed(() =>
    props.locumPay.statement?.paid
        ? 'Paid'
        : (props.locumPay.locums.find(
              (l) => l.id === props.locumPay.statement?.workerId,
          )?.statusLabel ?? 'Not paid yet'),
);
// Every earlier rate of one locum.
const earlier = reactive({ open: false, row: null as LocumRates | null });
const startEarlier = (row: LocumRates) =>
    Object.assign(earlier, { open: true, row });

const refuseRate = () => {
    if (confirmForm.rate) {
        confirmForm.open = false;
        startReject(confirmForm.rate);
    }
};

// One pop-up at a time: the statement steps aside for the question it asks.
const anyOpen = computed(
    () =>
        rateForm.open ||
        confirmForm.open ||
        rejectForm.open ||
        notWorked.open ||
        correction.open ||
        removing.open ||
        paid.open,
);

const CARD = 'flex min-w-0 flex-col gap-3 p-[18px]';
const ARROW =
    'inline-flex min-h-11 cursor-pointer items-center px-3 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-35 lg:min-h-9';
const HERO =
    'flex flex-wrap items-center gap-x-6 gap-y-4 rounded-[24px] bg-[linear-gradient(135deg,#072a66,#0b4fb8_60%,#1b72ec)] px-5 py-5 text-white sm:px-6';
const HERO_TILE =
    'min-w-36 flex-1 rounded-[16px] sm:min-w-48 bg-white/12 px-4 py-2.5';
const HERO_BIG =
    'my-0.5 text-[29px] leading-tight font-bold tracking-tight tabular-nums sm:text-[33px]';
</script>

<template>
    <Head :title="own ? 'My pay statement' : 'Locum pay'" />
    <header class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
        <h1 class="text-[26px] leading-tight font-bold tracking-[-0.02em]">
            {{ own ? 'My pay statement' : 'Locum pay' }}
        </h1>
        <p class="text-[13px] text-muted-foreground">
            {{
                own
                    ? 'Your approved shifts this month. The clinic pays you outside KPJaya.'
                    : 'Monthly statements from approved shifts. Payment is made outside KPJaya and recorded here.'
            }}
        </p>
        <HrHubTabs
            hub="pay"
            current="locum-pay"
            :own="own"
            :section="locumPay.tab"
            :waiting="locumPay.waitingRates || undefined"
        />
    </header>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-locum-pay"
    >
        <ErrorState
            v-if="failure && !anyOpen && !locumPay.statement"
            :message="failure"
        />

        <nav
            v-if="locumPay.tab !== 'rates'"
            aria-label="Month"
            class="flex w-fit overflow-hidden rounded-full border border-border bg-card"
            data-test="locum-month"
        >
            <button
                type="button"
                :class="ARROW"
                aria-label="Previous month"
                @click="showMonth(locumPay.previousMonth)"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
            </button>
            <span
                class="inline-flex min-w-32 items-center justify-center px-1 text-[13.5px] font-semibold"
                aria-live="polite"
                >{{ locumPay.monthLabel }}</span
            >
            <button
                type="button"
                :class="ARROW"
                :disabled="!locumPay.nextMonth"
                aria-label="Next month"
                @click="showMonth(locumPay.nextMonth)"
            >
                <ChevronRight class="size-4" aria-hidden="true" />
            </button>
        </nav>

        <!-- A locum: their own statement -->
        <template v-if="own">
            <EmptyState
                v-if="!locumPay.mine"
                title="Your sign-in is not linked to a locum file yet."
                description="Contact the HR Manager."
            />
            <template v-else>
                <section :class="HERO" aria-label="This month at a glance">
                    <div class="min-w-0 flex-1 basis-64">
                        <p class="text-[13px] text-white/80">
                            {{
                                locumPay.mine.statement.paid
                                    ? 'Paid'
                                    : 'Total so far'
                            }}
                        </p>
                        <p :class="HERO_BIG">
                            {{ locumPay.mine.statement.totalLabel }}
                        </p>
                        <p
                            class="text-[13px] text-white/80"
                            data-test="locum-my-rate"
                        >
                            {{
                                locumPay.mine.rate
                                    ? `Your rate: ${locumPay.mine.rate.amountLabel}`
                                    : 'HR has not confirmed a rate for you yet.'
                            }}
                        </p>
                    </div>
                </section>
                <section
                    :class="[HR_CARD, CARD]"
                    aria-labelledby="locum-my-shifts"
                >
                    <h2 id="locum-my-shifts" :class="HR_H2">
                        Shifts this month
                    </h2>
                    <StatementView :statement="locumPay.mine.statement" own />
                </section>
            </template>
        </template>

        <!-- Statements: every locum for the month -->
        <template v-else-if="locumPay.tab === 'statements'">
            <section
                v-if="locumPay.summary && locumPay.locums.length"
                :class="HERO"
                aria-label="This month at a glance"
                data-test="locum-hero"
            >
                <div class="min-w-0 flex-1 basis-64">
                    <p class="text-[13px] text-white/80">
                        {{
                            locumPay.summary.toPayIsSoFar
                                ? 'Still to pay (so far)'
                                : 'Still to pay'
                        }}
                    </p>
                    <p :class="HERO_BIG">{{ locumPay.summary.toPayLabel }}</p>
                    <p class="text-[13px] text-white/80">
                        {{ paidCount }} of
                        {{ locumWords(locumPay.locums.length) }} paid
                    </p>
                </div>
                <dl
                    class="flex flex-wrap gap-2.5 max-sm:w-full"
                    data-test="locum-summary"
                >
                    <div :class="HERO_TILE">
                        <dt class="text-[12.5px] text-white/80">Paid</dt>
                        <dd class="text-[17px] font-bold tabular-nums">
                            {{ locumPay.summary.paidLabel }}
                        </dd>
                    </div>
                    <div :class="HERO_TILE">
                        <dt class="text-[12.5px] text-white/80">
                            Rate missing
                        </dt>
                        <dd
                            class="text-[17px] font-bold tabular-nums sm:whitespace-nowrap"
                        >
                            {{ locumWords(locumPay.summary.needRate) }}
                            <Link
                                v-if="locumPay.summary.needRate > 0"
                                href="/hr/locum-pay?tab=rates"
                                class="block text-[13px] font-semibold whitespace-nowrap underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none sm:ml-1.5 sm:inline"
                                >View rates</Link
                            >
                        </dd>
                    </div>
                </dl>
            </section>
            <EmptyState
                v-if="locumPay.locums.length === 0"
                title="No locums with a sign-in or a rate."
                description="Locums appear here once HR links their sign-in or enters a rate."
            />
            <section
                v-else
                :class="[HR_CARD, CARD]"
                aria-labelledby="locum-statements"
                data-test="locum-list"
            >
                <div>
                    <h2 id="locum-statements" :class="HR_H2">Statements</h2>
                    <p class="text-[13px] text-muted-foreground">
                        Select a row to view the shifts and corrections.
                    </p>
                </div>
                <OperationalTable
                    label="Statements"
                    :columns="5"
                    fit
                    min-width="640px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Locum</th>
                            <th scope="col">Shifts</th>
                            <th scope="col" class="text-right">Total</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="row in locumPay.locums"
                            :key="row.id"
                            class="cursor-pointer"
                            :class="
                                locumPay.statement?.workerId === row.id &&
                                'row-chosen'
                            "
                            data-test="locum-row"
                            @click="openLocum(row.id)"
                        >
                            <td class="font-semibold">{{ row.name }}</td>
                            <td class="whitespace-nowrap tabular-nums">
                                {{ shiftWords(row.shifts) }}
                            </td>
                            <td
                                class="text-right font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ row.totalLabel }}
                            </td>
                            <td>
                                <span
                                    :class="toneChip(statusTone(row.status))"
                                    >{{ row.statusLabel }}</span
                                >
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    :class="HR_ROW"
                                    data-test="locum-open"
                                    @click.stop="openLocum(row.id)"
                                    >View<span class="sr-only">
                                        the statement for {{ row.name }}</span
                                    ></Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>
        </template>

        <!-- Rates -->
        <template v-else>
            <EmptyState
                v-if="locumPay.rates.length === 0"
                title="No locum files yet."
                description="Add a locum from Staff files first."
            />
            <section
                v-else
                :class="[HR_CARD, CARD]"
                aria-labelledby="locum-rates-heading"
                data-test="locum-rates"
            >
                <div>
                    <h2 id="locum-rates-heading" :class="HR_H2">Rates</h2>
                    <p class="text-[13px] text-muted-foreground">
                        A new rate counts once it is confirmed.
                    </p>
                </div>
                <OperationalTable
                    label="Rates"
                    :columns="4"
                    fit
                    min-width="700px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Locum</th>
                            <th scope="col">Current rate</th>
                            <th scope="col">New rate</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="row in locumPay.rates"
                            :key="row.workerId"
                            data-test="locum-rate-row"
                        >
                            <td>
                                <span class="font-semibold">{{
                                    row.name
                                }}</span>
                                <button
                                    v-if="row.history.length > 0"
                                    type="button"
                                    :class="HR_LINK.blue"
                                    class="!flex"
                                    data-test="locum-rate-history"
                                    @click="startEarlier(row)"
                                >
                                    Rate history<span class="sr-only">
                                        of {{ row.name }}</span
                                    >
                                </button>
                            </td>
                            <td>
                                <template v-if="row.current">
                                    <span class="font-semibold tabular-nums">{{
                                        row.current.amountLabel
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >From {{ row.current.fromLabel }}</span
                                    >
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >No confirmed rate</span
                                >
                            </td>
                            <td>
                                <template v-if="row.waiting">
                                    <span
                                        class="flex flex-wrap items-center gap-x-2 gap-y-1"
                                        data-test="locum-rate-waiting"
                                    >
                                        <span
                                            class="font-semibold tabular-nums"
                                            >{{ row.waiting.amountLabel }}</span
                                        >
                                        <span
                                            :class="
                                                toneChip(
                                                    rateTone(
                                                        row.waiting.status,
                                                    ),
                                                )
                                            "
                                            >{{ row.waiting.statusLabel }}</span
                                        >
                                    </span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{
                                            dots(
                                                `From ${row.waiting.fromLabel}`,
                                                `entered by ${row.waiting.enteredBy}`,
                                            )
                                        }}</span
                                    >
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >–</span
                                >
                            </td>
                            <td class="text-right">
                                <Button
                                    v-if="row.waiting?.canDecide"
                                    :class="HR_ROW"
                                    data-test="locum-rate-review"
                                    @click="startConfirm(row.waiting, row.name)"
                                    >Review<span class="sr-only">
                                        the rate for {{ row.name }}</span
                                    ></Button
                                >
                                <Button
                                    v-else-if="row.waiting?.canWithdraw"
                                    variant="outline"
                                    :class="HR_ROW"
                                    :disabled="busy.id === row.waiting.id"
                                    :aria-label="`Withdraw the rate for ${row.name}`"
                                    @click="decideRate(row.waiting, 'withdraw')"
                                    >Withdraw</Button
                                >
                                <Button
                                    v-else-if="
                                        locumPay.canManage && !row.waiting
                                    "
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`Enter a rate for ${row.name}`"
                                    data-test="locum-rate-new"
                                    @click="startRate(row)"
                                    >Enter a rate</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>
        </template>

        <!-- One locum's statement -->
        <HrFormDialog
            v-if="locumPay.statement"
            :open="!anyOpen"
            title="Pay statement"
            :hero="{
                label: locumPay.statement.name,
                value: locumPay.statement.totalLabel,
                detail: dots(locumPay.monthLabel, statementStatus),
            }"
            width="sm:max-w-[760px]"
            data-test="locum-statement-sheet"
            @update:open="(v: boolean) => !v && closeLocum()"
        >
            <ErrorState v-if="failure" :message="failure" />
            <ul
                v-if="locumPay.statement.problems.length > 0"
                class="flex flex-col gap-1 rounded-[14px] bg-warning-wash px-3.5 py-2.5 text-[13px] text-warning"
                data-test="locum-statement-problems"
            >
                <li
                    v-for="problem in locumPay.statement.problems"
                    :key="problem"
                >
                    {{ problem }}
                </li>
            </ul>
            <ul
                v-if="locumPay.statement.staleMarks.length > 0"
                class="flex flex-col divide-y divide-border/60"
                data-test="locum-stale-marks"
            >
                <li
                    v-for="mark in locumPay.statement.staleMarks"
                    :key="mark.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-1.5 text-[13.5px]"
                >
                    <span
                        >Old mark: {{ mark.dateLabel }} ·
                        {{ mark.reason }}</span
                    >
                    <button
                        v-if="locumPay.statement.canEdit"
                        type="button"
                        :class="HR_LINK.blue"
                        :disabled="busy.id === mark.id"
                        :aria-label="`Remove the old not-worked mark of ${mark.dateLabel}`"
                        @click="removeMark(mark)"
                    >
                        Remove old mark
                    </button>
                </li>
            </ul>
            <StatementView
                :statement="locumPay.statement"
                :can-edit="locumPay.statement.canEdit"
                :busy-id="busy.id"
                @not-worked="startNotWorked"
                @count-again="countAgain"
                @remove-correction="startRemoveCorrection"
            />
            <p
                v-if="
                    locumPay.canFinance &&
                    !locumPay.statement.paid &&
                    !locumPay.monthEnded
                "
                class="px-3 text-[12.5px] text-muted-foreground"
            >
                A month can be recorded as paid once it has ended.
            </p>
            <template #foot>
                <Button variant="outline" @click="closeLocum">Close</Button>
                <Button
                    v-if="locumPay.statement.canEdit"
                    :variant="
                        locumPay.canFinance && !locumPay.statement.paid
                            ? 'outline'
                            : 'default'
                    "
                    data-test="locum-correction-new"
                    @click="startCorrection"
                    >Add a correction</Button
                >
                <Button
                    v-if="locumPay.canFinance && !locumPay.statement.paid"
                    :disabled="!locumPay.statement.canMarkPaid"
                    data-test="locum-mark-paid"
                    @click="startPaid"
                    >Record payment</Button
                >
            </template>
        </HrFormDialog>

        <!-- Rate history -->
        <HrFormDialog
            v-if="earlier.row"
            v-model:open="earlier.open"
            title="Rate history"
            :hero="{
                label: earlier.row.name,
                value: earlier.row.current?.amountLabel ?? 'No confirmed rate',
                detail: earlier.row.current
                    ? `Current rate, from ${earlier.row.current.fromLabel}`
                    : null,
            }"
            width="sm:max-w-[520px]"
            data-test="locum-rate-history-list"
        >
            <ul class="divide-y divide-border/60">
                <li
                    v-for="h in earlier.row.history"
                    :key="h.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2.5"
                >
                    <div class="min-w-0 flex-1 basis-48">
                        <p class="text-[14px] font-semibold tabular-nums">
                            {{ h.amountLabel }}
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{
                                dots(
                                    `From ${h.fromLabel}`,
                                    h.rejectReason,
                                    h.decidedBy && `reviewed by ${h.decidedBy}`,
                                )
                            }}
                        </p>
                    </div>
                    <span :class="toneChip(rateTone(h.status))">{{
                        h.statusLabel
                    }}</span>
                </li>
            </ul>
            <template #foot>
                <Button variant="outline" @click="earlier.open = false"
                    >Close</Button
                >
            </template>
        </HrFormDialog>

        <!-- Enter a rate -->
        <OperationalConfirmDialog
            :open="rateForm.open"
            title="Enter a rate"
            description="It counts once it is confirmed, for shifts from its start date."
            :hero="{ label: 'Locum', value: rateForm.name, detail: 'New rate' }"
            confirm-label="Enter rate"
            processing-label="Entering…"
            :processing="busy.id === 'rate'"
            :error="failure"
            @update:open="(v: boolean) => (rateForm.open = v)"
            @confirm="saveRate"
        >
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <p class="text-[13px] font-semibold">Rate type *</p>
                    <PolicyTabs
                        v-model="rateForm.kind"
                        :options="locumPay.kinds"
                        label="Rate type"
                        remember="hr-locum-rate-kind"
                    />
                    <InputError :message="errors.kind" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="locum-rate-amount">{{
                        rateForm.kind === 'hour'
                            ? 'Amount an hour (RM) *'
                            : 'Amount a session (RM) *'
                    }}</Label>
                    <Input
                        id="locum-rate-amount"
                        v-model="rateForm.amount"
                        inputmode="decimal"
                        class="max-lg:min-h-11"
                        :aria-invalid="errors.amount ? 'true' : undefined"
                    />
                    <InputError :message="errors.amount" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="locum-rate-from">Start date *</Label>
                    <DateField
                        id="locum-rate-from"
                        v-model="rateForm.effective_from"
                        :aria-invalid="
                            errors.effective_from ? 'true' : undefined
                        "
                    />
                    <InputError :message="errors.effective_from" />
                </div>
            </div>
        </OperationalConfirmDialog>

        <!-- Confirm a rate -->
        <OperationalConfirmDialog
            :open="confirmForm.open"
            title="Confirm this rate?"
            description="It then applies to shifts from its start date, in months not paid yet."
            :hero="{
                label: 'Locum rate',
                value: confirmForm.rate?.amountLabel,
                detail: `${confirmForm.name} · from ${confirmForm.rate?.fromLabel ?? ''} · entered by ${confirmForm.rate?.enteredBy ?? ''}`,
            }"
            secondary-label="Do not confirm"
            confirm-label="Confirm rate"
            processing-label="Confirming…"
            :processing="busy.id === confirmForm.rate?.id"
            :error="failure"
            @update:open="(v: boolean) => (confirmForm.open = v)"
            @confirm="confirmRate"
            @secondary="refuseRate"
        >
            <button
                v-if="confirmForm.rate?.canWithdraw"
                type="button"
                :class="HR_LINK.red"
                :disabled="busy.id === confirmForm.rate.id"
                data-test="locum-rate-withdraw"
                @click="
                    decideRate(
                        confirmForm.rate,
                        'withdraw',
                        () => (confirmForm.open = false),
                    )
                "
            >
                Withdraw this rate
            </button>
        </OperationalConfirmDialog>

        <!-- Remove a correction -->
        <OperationalConfirmDialog
            :open="removing.open"
            title="Remove this correction?"
            description="It no longer counts in this month. The record of it is kept."
            :hero="{
                label: 'Correction',
                value: removing.item?.amountLabel,
                detail: removing.item?.reason,
            }"
            confirm-label="Remove correction"
            processing-label="Removing…"
            destructive
            :processing="busy.id === removing.item?.id"
            :error="failure"
            @update:open="(v: boolean) => (removing.open = v)"
            @confirm="removeCorrection"
        />

        <!-- Do not confirm a rate -->
        <OperationalConfirmDialog
            :open="rejectForm.open"
            title="Do not confirm this rate?"
            description="HR sees the reason and can enter the rate again."
            :hero="{
                label: 'Locum rate',
                value: rejectForm.rate?.amountLabel,
                detail: `From ${rejectForm.rate?.fromLabel ?? ''} · entered by ${rejectForm.rate?.enteredBy ?? ''}`,
            }"
            destructive
            confirm-label="Do not confirm"
            processing-label="Saving…"
            :processing="busy.id === rejectForm.rate?.id"
            :error="errors.reason ?? failure"
            @update:open="(v: boolean) => (rejectForm.open = v)"
            :confirm-disabled="!rejectForm.reason"
            confirm-disabled-reason="Pick a reason to continue."
            @confirm="reject"
        >
            <div class="flex flex-col gap-2">
                <Label id="locum-reject-reason-label">Reason *</Label>
                <OperationalSelect
                    :model-value="rejectForm.reason"
                    :options="locumPay.rejectReasons"
                    label="Reason"
                    labelledby="locum-reject-reason-label"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (rejectForm.reason = String(v))"
                />
            </div>
        </OperationalConfirmDialog>

        <!-- Not worked -->
        <OperationalConfirmDialog
            :open="notWorked.open"
            title="Mark this shift not worked?"
            description="The shift pays nothing this month. You can count it again until the month is paid."
            :hero="{
                label: 'Shift',
                value: notWorked.line?.dateLabel,
                detail: locumPay.statement?.name,
            }"
            confirm-label="Mark not worked"
            processing-label="Saving…"
            :processing="busy.id === notWorked.line?.shiftId"
            :error="errors.reason ?? failure"
            @update:open="(v: boolean) => (notWorked.open = v)"
            :confirm-disabled="!notWorked.reason"
            confirm-disabled-reason="Pick a reason to continue."
            @confirm="saveNotWorked"
        >
            <div class="flex flex-col gap-2">
                <Label id="locum-not-worked-label">Reason *</Label>
                <OperationalSelect
                    :model-value="notWorked.reason"
                    :options="locumPay.reasons"
                    label="Reason"
                    labelledby="locum-not-worked-label"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:min-h-11"
                    @update:model-value="(v) => (notWorked.reason = String(v))"
                />
            </div>
        </OperationalConfirmDialog>

        <!-- Add a correction -->
        <OperationalConfirmDialog
            :open="correction.open"
            title="Add a correction"
            description="A paid month cannot change, so a correction for it goes into this month."
            :hero="{
                label: 'Pay month',
                value: locumPay.monthLabel,
                detail: locumPay.statement?.name,
            }"
            confirm-label="Add correction"
            processing-label="Adding…"
            :processing="busy.id === 'correction'"
            :error="failure"
            @update:open="(v: boolean) => (correction.open = v)"
            :confirm-disabled="!correction.reason || !correction.amount"
            confirm-disabled-reason="Enter an amount and pick a reason to continue."
            @confirm="saveCorrection"
        >
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <p class="text-[13px] font-semibold">Adjustment *</p>
                    <PolicyTabs
                        v-model="correction.direction"
                        :options="[
                            { value: 'add', label: 'Add to pay' },
                            { value: 'deduct', label: 'Deduct from pay' },
                        ]"
                        label="Adjustment"
                        remember="hr-locum-correction"
                    />
                    <InputError :message="errors.direction" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="locum-correction-amount">Amount (RM) *</Label>
                    <Input
                        id="locum-correction-amount"
                        v-model="correction.amount"
                        inputmode="decimal"
                        class="max-lg:min-h-11"
                        :aria-invalid="errors.amount ? 'true' : undefined"
                    />
                    <InputError :message="errors.amount" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label id="locum-correction-reason-label">Reason *</Label>
                    <OperationalSelect
                        :model-value="correction.reason"
                        :options="locumPay.correctionReasons"
                        label="Reason"
                        labelledby="locum-correction-reason-label"
                        placeholder="Choose a reason"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="
                            (v) => (correction.reason = String(v))
                        "
                    />
                    <InputError :message="errors.reason" />
                </div>
                <div
                    v-if="correction.reason === 'earlier_month'"
                    class="flex flex-col gap-2"
                >
                    <Label for="locum-correction-for">Month corrected *</Label>
                    <Input
                        id="locum-correction-for"
                        v-model="correction.for_month"
                        type="month"
                        :max="locumPay.previousMonth"
                        class="max-lg:min-h-11"
                        :aria-invalid="errors.for_month ? 'true' : undefined"
                    />
                    <InputError :message="errors.for_month" />
                </div>
            </div>
        </OperationalConfirmDialog>

        <!-- Record payment -->
        <OperationalConfirmDialog
            :open="paid.open"
            title="Record this as paid?"
            description="Record this only after the clinic has paid the locum outside KPJaya. The month is then locked and cannot be undone."
            :hero="{
                label: 'Locum pay',
                value: locumPay.statement?.totalLabel,
                detail: `${locumPay.statement?.name ?? ''} · ${locumPay.monthLabel}`,
            }"
            confirm-label="Record as paid"
            processing-label="Recording…"
            :processing="busy.id === 'paid'"
            :error="failure"
            @update:open="(v: boolean) => (paid.open = v)"
            :confirm-disabled="!paid.paid_on"
            confirm-disabled-reason="Pick the date paid to continue."
            @confirm="savePaid"
        >
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <Label for="locum-paid-on">Payment date *</Label>
                    <DateField
                        id="locum-paid-on"
                        v-model="paid.paid_on"
                        :max="locumPay.today"
                        :aria-invalid="errors.paid_on ? 'true' : undefined"
                    />
                    <InputError :message="errors.paid_on" />
                </div>
                <div class="flex flex-col gap-2">
                    <Label for="locum-paid-reference"
                        >Payment reference (optional)</Label
                    >
                    <Input
                        id="locum-paid-reference"
                        v-model="paid.reference"
                        maxlength="40"
                        class="max-lg:min-h-11"
                        aria-describedby="locum-paid-reference-help"
                        :aria-invalid="errors.reference ? 'true' : undefined"
                    />
                    <p
                        id="locum-paid-reference-help"
                        class="text-xs text-muted-foreground"
                    >
                        Shown afterwards with only its last 4 characters.
                    </p>
                    <InputError :message="errors.reference" />
                </div>
            </div>
        </OperationalConfirmDialog>
    </div>
</template>
