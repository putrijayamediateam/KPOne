<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, ChevronDown, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import type { FamilyBillPage } from '@/types/billing';
import { myr, toSen } from '@/types/billing';

// BIL-39: the family bill. Read only here: each member keeps their own invoice, coverage and receipts, and every
// money action other than the family payment stays on the member's own Billing page.
const props = defineProps<{ family: FamilyBillPage }>();

const base = computed(
    () =>
        `/visits/${encodeURIComponent(props.family.anchorVisitNumber)}/billing/family`,
);
const payable = computed(() =>
    props.family.members.filter((member) => !member.invoice.correctionHold),
);
const form = reactive({ amount: '', method: '', reference: '' });
const busy = ref(false);
// Dialog behaviour: Escape closes back to the billing page (unless a confirmation is open).
const closeOnEscape = (event: KeyboardEvent) => {
    if (
        event.key === 'Escape' &&
        !event.defaultPrevented &&
        !removeOpen.value
    ) {
        router.visit(anchorBillingUrl.value);
    }
};
onMounted(() => window.addEventListener('keydown', closeOnEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', closeOnEscape));
const error = ref('');
// One retry key per attempt: a repeat of the same press returns the same receipts.
const attemptKey = ref(crypto.randomUUID());
const method = computed(() =>
    props.family.methods.find((m) => m.code === form.method),
);
const amountSen = computed(() => toSen(form.amount));
const amountNumber = computed(() =>
    amountSen.value === null ? null : Number(amountSen.value),
);
const canSubmit = computed(
    () =>
        props.family.can.pay &&
        props.family.totalDueNowSen > 0 &&
        amountNumber.value !== null &&
        amountNumber.value > 0 &&
        amountNumber.value <= props.family.totalDueNowSen &&
        form.method !== '' &&
        (!method.value?.requiresReference || form.reference.trim() !== ''),
);
const fillTotal = () => {
    form.amount = (props.family.totalDueNowSen / 100).toFixed(2);
};
const send = (
    url: string,
    data: Record<string, unknown>,
    after?: () => void,
) => {
    if (busy.value) {
        return;
    }

    busy.value = true;
    error.value = '';
    router.post(
        url,
        { expected_branch_id: props.family.expectedBranchId, ...data },
        {
            preserveScroll: true,
            onError: (errors) => {
                error.value =
                    Object.values(errors)[0] ??
                    'The request could not be completed.';
            },
            onSuccess: () => after?.(),
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};
const pay = () => {
    if (!canSubmit.value || amountSen.value === null) {
        return;
    }

    send(
        `${base.value}/payments`,
        {
            idempotency_key: attemptKey.value,
            amount_sen: amountSen.value,
            method: form.method,
            reference: form.reference.trim() || null,
            expected_total_sen: props.family.totalDueNowSen,
            members: payable.value.map((member) => ({
                invoice_public_id: member.invoice.publicId,
                lock_version: member.invoice.lockVersion,
            })),
        },
        () => {
            form.amount = '';
            form.reference = '';
            attemptKey.value = crypto.randomUUID();
        },
    );
};
// Owner's ship-it condition (28 Nov): a short confirmation, so one mis-tap cannot remove a member.
const removing = ref<{ invoicePublicId: string; name: string } | null>(null);
const removeOpen = computed({
    get: () => removing.value !== null,
    set: (open: boolean) => {
        if (!open && !busy.value) {
            removing.value = null;
        }
    },
});
const askRemove = (invoicePublicId: string, name: string) => {
    error.value = '';
    removing.value = { invoicePublicId, name };
};
const confirmRemove = () => {
    if (!removing.value) {
        return;
    }

    send(
        `${base.value}/remove`,
        { invoice_public_id: removing.value.invoicePublicId },
        () => {
            removing.value = null;
        },
    );
};
const restore = (invoicePublicId: string) =>
    send(`${base.value}/restore`, { invoice_public_id: invoicePublicId });
// CL3: initials for the avatar beside each person, from the name already on the page.
// Name linking words (as in the TV short name) give no initial.
const NAME_LINKS = [
    'bin',
    'binti',
    'bt',
    'bte',
    'a/l',
    'a/p',
    's/o',
    'd/o',
    '@',
];
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(
            (part) =>
                part !== '' &&
                !NAME_LINKS.includes(part.toLowerCase().replace(/\.$/, '')),
        )
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
// CL3 (demo FamilyBill): "Family pays for <given name>", the name before bin, binti and the like.
const givenName = (name: string) => {
    const parts = name.split(/\s+/).filter(Boolean);
    const link = parts.findIndex((part) =>
        NAME_LINKS.includes(part.toLowerCase().replace(/\.$/, '')),
    );

    return (link > 0 ? parts.slice(0, link) : parts).join(' ');
};
const roleLabel: Record<string, string> = {
    parent: 'Parent',
    child: 'Child',
    grandparent: 'Grandparent',
    other_relative: 'Other relative',
};
const fieldClass =
    'mt-1 h-10 w-full rounded-full border border-input bg-field-fill px-4 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring';

// Layout C (owner, 8 Dec 2026): each person's line opens to show their items and Remove.
const opened = ref(new Set<string>());
const isOpen = (visitNumber: string) => opened.value.has(visitNumber);
const toggle = (visitNumber: string) => {
    const next = new Set(opened.value);

    if (!next.delete(visitNumber)) {
        next.add(visitNumber);
    }

    opened.value = next;
};
const showFinish = computed(
    () =>
        props.family.members.length > 0 &&
        props.family.can.pay &&
        props.family.totalDueNowSen > 0,
);
const finishSummary = computed(() => {
    const count = payable.value.length;
    const invoices = `${count} ${count === 1 ? 'invoice' : 'invoices'}`;

    return amountNumber.value !== null && amountNumber.value > 0
        ? `${method.value?.name ?? 'Choose a method'} · ${myr(amountNumber.value)} for ${invoices}`
        : `Enter the amount received for ${invoices}`;
});

const anchorBillingUrl = computed(
    () =>
        props.family.members.find(
            (member) => member.visitNumber === props.family.anchorVisitNumber,
        )?.billingUrl ??
        `/visits/${encodeURIComponent(props.family.anchorVisitNumber)}/billing`,
);
</script>

<template>
    <Head title="Family bill" />
    <!-- Clean Look port (demo FamilyBill): a dialog-style card over a dimmed page; the X goes back to the billing page. -->
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        role="dialog"
        aria-modal="true"
        aria-labelledby="family-bill-title"
        class="relative z-30 mx-auto my-8 max-h-[calc(100vh-64px)] w-[min(1080px,calc(100%-32px))] space-y-4 overflow-y-auto rounded-[20px] bg-card/95 px-6 pt-[22px] shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none max-sm:px-4 max-lg:[&_[data-slot=button]]:min-h-11 max-lg:[&_input]:min-h-11"
        :class="showFinish ? 'pb-0' : 'pb-6'"
        data-testid="family-bill"
    >
        <header class="flex items-start gap-3">
            <div class="flex min-w-0 flex-col gap-1">
                <h1
                    id="family-bill-title"
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Family bill
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    {{ family.branch }}
                </p>
            </div>
            <Link
                :href="anchorBillingUrl"
                aria-label="Close"
                class="ml-auto flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                data-testid="family-bill-back"
                ><X class="size-4"
            /></Link>
        </header>

        <EmptyState
            v-if="family.members.length === 0"
            title="No open family invoices"
            :description="`No family member has a finalised invoice waiting at ${family.branch}.`"
        />

        <template v-else>
            <!-- Layout C (owner, 8 Dec 2026): the family total and what each person owes in one blue card. -->
            <section
                class="space-y-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                aria-label="Family total"
                data-testid="family-bill-total"
            >
                <div class="flex flex-wrap items-end gap-x-4 gap-y-1">
                    <div>
                        <p class="text-[13px] text-muted-foreground">
                            Family due now
                        </p>
                        <p
                            class="text-[34px] leading-tight font-bold tracking-[-0.035em] whitespace-nowrap tabular-nums"
                        >
                            {{ myr(family.totalDueNowSen) }}
                        </p>
                    </div>
                    <p class="ms-auto pb-1.5 text-sm text-muted-foreground">
                        {{ family.members.length }}
                        {{ family.members.length === 1 ? 'person' : 'people' }}
                        · oldest invoice paid first
                    </p>
                </div>
                <dl
                    class="grid gap-2 sm:grid-cols-[repeat(auto-fit,minmax(11rem,1fr))]"
                >
                    <div
                        v-for="member in family.members"
                        :key="member.visitNumber"
                        class="flex items-center gap-2 rounded-xl bg-card/70 px-3 py-2"
                    >
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-info-wash text-[12px] font-semibold text-info"
                            aria-hidden="true"
                            >{{ initials(member.patientName) }}</span
                        >
                        <div class="min-w-0">
                            <dd
                                class="text-base font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{
                                    member.invoice.correctionHold
                                        ? '–'
                                        : myr(member.invoice.state.due_now)
                                }}
                            </dd>
                            <dt class="truncate text-xs text-muted-foreground">
                                {{ givenName(member.patientName) }}
                            </dt>
                        </div>
                    </div>
                </dl>
            </section>

            <div
                class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,20rem)]"
            >
                <!-- One line per person; ▾ shows their items, the Panel warning and Remove. -->
                <ul
                    class="min-w-0 rounded-2xl bg-card px-2 py-1 shadow-card dark:ring-1 dark:ring-white/5"
                    aria-label="Family members"
                    data-testid="family-bill-members"
                >
                    <li
                        v-for="member in family.members"
                        :key="member.visitNumber"
                        class="border-t first:border-t-0"
                        :aria-label="`${member.patientName}, ${member.invoice.number ?? 'invoice'}`"
                        data-testid="family-bill-member"
                    >
                        <div
                            class="grid grid-cols-[2rem_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 px-2 py-2.5 md:grid-cols-[2rem_minmax(0,1fr)_auto_auto_2rem]"
                        >
                            <span
                                class="flex size-8 items-center justify-center rounded-full bg-info-wash text-[12px] font-semibold text-info"
                                aria-hidden="true"
                                >{{ initials(member.patientName) }}</span
                            >
                            <div class="min-w-0">
                                <h2
                                    class="text-[14px] font-semibold break-words"
                                >
                                    {{ member.patientName }}
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    <template v-if="member.familyRole"
                                        >{{ roleLabel[member.familyRole] }} ·
                                    </template>
                                    {{ member.patientNumber }} ·
                                    {{ member.invoice.number }} ·
                                    {{ member.coverage ?? 'Self-pay' }}
                                </p>
                            </div>
                            <p
                                class="text-right font-semibold whitespace-nowrap tabular-nums max-md:col-start-3 max-md:row-start-1"
                            >
                                <StatusBadge
                                    v-if="member.invoice.correctionHold"
                                    status="review_required"
                                    label="Review required"
                                    tone="neutral"
                                />
                                <template v-else>{{
                                    myr(member.invoice.state.due_now)
                                }}</template>
                            </p>
                            <ActionLink
                                :href="member.billingUrl"
                                variant="outline"
                                class="rounded-full max-md:col-start-2 max-md:w-fit"
                                >Open billing</ActionLink
                            >
                            <button
                                type="button"
                                class="inline-flex size-11 items-center justify-center rounded-full text-muted-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-md:col-start-3 max-md:row-start-2 max-md:justify-self-end md:size-8"
                                :aria-expanded="isOpen(member.visitNumber)"
                                :aria-label="`Details, ${member.patientName}`"
                                :data-testid="`family-bill-toggle-${member.visitNumber}`"
                                @click="toggle(member.visitNumber)"
                            >
                                <ChevronDown
                                    class="size-4 transition-transform motion-reduce:transition-none"
                                    :class="
                                        isOpen(member.visitNumber)
                                            ? 'rotate-180'
                                            : ''
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <div
                            v-if="isOpen(member.visitNumber)"
                            class="mb-2 ml-12 space-y-2 rounded-xl bg-muted/50 px-4 py-3 text-sm max-sm:ml-2"
                            data-testid="family-bill-member-details"
                        >
                            <p
                                v-if="member.invoice.correctionHold"
                                class="text-xs text-muted-foreground"
                            >
                                Not in the family total until the bill is
                                corrected.
                            </p>
                            <ul
                                v-if="
                                    family.linesShown &&
                                    member.invoice.lines.length
                                "
                                class="divide-y divide-background"
                                :aria-label="`Items for ${member.patientName}`"
                            >
                                <li
                                    v-for="(line, index) in member.invoice
                                        .lines"
                                    :key="index"
                                    class="flex min-h-9 items-center justify-between gap-3 py-1.5"
                                >
                                    <span class="min-w-0 break-words">{{
                                        line.name
                                    }}</span>
                                    <span
                                        class="whitespace-nowrap tabular-nums"
                                        >{{ myr(line.totalSen) }}</span
                                    >
                                </li>
                            </ul>
                            <div
                                v-if="member.panelLimit"
                                role="note"
                                class="rounded-xl bg-warning-wash p-2 text-xs text-warning-strong"
                                data-testid="family-bill-panel-limit"
                            >
                                <p class="font-semibold">
                                    Above the Panel's limit per visit
                                </p>
                                <p>
                                    This visit's total is
                                    {{ myr(member.panelLimit.totalSen) }}; the
                                    Panel's limit is
                                    {{ myr(member.panelLimit.limitSen) }}. This
                                    is a warning only. You can continue.
                                </p>
                            </div>
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <p class="text-muted-foreground">
                                    Invoice total
                                    <span
                                        class="font-medium text-foreground tabular-nums"
                                        >{{
                                            myr(member.invoice.state.total)
                                        }}</span
                                    >
                                </p>
                                <Button
                                    v-if="family.can.remove"
                                    type="button"
                                    variant="ghost"
                                    class="rounded-full text-muted-foreground"
                                    :disabled="busy"
                                    :data-testid="`family-bill-remove-${member.visitNumber}`"
                                    @click="
                                        askRemove(
                                            member.invoice.publicId,
                                            member.patientName,
                                        )
                                    "
                                    >Remove from family bill</Button
                                >
                            </div>
                        </div>
                    </li>
                </ul>

                <aside class="grid min-w-0 gap-4" aria-label="Family payment">
                    <form
                        v-if="family.can.pay && family.totalDueNowSen > 0"
                        id="family-pay-form"
                        class="grid gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        data-testid="family-bill-pay"
                        @submit.prevent="pay"
                    >
                        <h2 class="text-[15px] font-semibold">Take payment</h2>
                        <label
                            class="text-[13px] font-medium"
                            for="family-amount"
                            ><span>Amount received (RM)</span>
                            <input
                                id="family-amount"
                                v-model="form.amount"
                                inputmode="decimal"
                                autocomplete="off"
                                :class="fieldClass"
                                placeholder="0.00"
                            />
                        </label>
                        <button
                            type="button"
                            class="w-fit text-[13px] font-medium text-link underline-offset-2 hover:underline"
                            @click="fillTotal"
                        >
                            Use the family total
                        </button>
                        <p
                            id="family-method-heading"
                            class="text-[13px] font-medium"
                        >
                            Payment method
                        </p>
                        <div
                            role="radiogroup"
                            aria-labelledby="family-method-heading"
                            class="flex flex-wrap gap-1.5"
                            data-testid="family-bill-methods"
                        >
                            <button
                                v-for="m in family.methods"
                                :key="m.code"
                                type="button"
                                role="radio"
                                :aria-checked="form.method === m.code"
                                class="flex min-h-11 items-center justify-center gap-1.5 rounded-full border px-4 py-1.5 text-[13px] leading-tight font-medium break-words focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none lg:min-h-9"
                                :class="
                                    form.method === m.code
                                        ? 'border-2 border-primary bg-primary/10 text-link'
                                        : 'border-input bg-card text-foreground hover:bg-muted'
                                "
                                :disabled="busy"
                                @click="form.method = m.code"
                            >
                                <Check
                                    v-if="form.method === m.code"
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />{{ m.name }}
                            </button>
                        </div>
                        <label
                            v-if="method?.requiresReference"
                            class="text-[13px] font-medium"
                            for="family-reference"
                            ><span>Reference</span>
                            <input
                                id="family-reference"
                                v-model="form.reference"
                                maxlength="100"
                                autocomplete="off"
                                :class="fieldClass"
                            />
                        </label>
                        <p class="text-xs text-muted-foreground">
                            One receipt is recorded for each person's invoice.
                        </p>
                    </form>
                    <p
                        v-if="family.paused"
                        class="rounded-2xl bg-warning-wash p-3 text-xs text-warning-strong"
                        role="status"
                    >
                        Today's cash closing is waiting for approval, so
                        payments are paused.
                    </p>
                    <details
                        class="rounded-2xl bg-muted/50 p-4 text-sm"
                        data-testid="family-bill-info"
                    >
                        <summary class="cursor-pointer font-semibold">
                            Helpful info
                        </summary>
                        <div
                            class="mt-2 grid gap-2 text-xs text-muted-foreground"
                        >
                            <p>
                                One payment at the counter for the whole family.
                                Each person keeps their own invoice and receipt.
                            </p>
                            <p>
                                Panel shares, pay later, adjustments and
                                printing stay on each person's billing page.
                            </p>
                            <p>
                                Oldest invoice first: a family payment pays each
                                invoice in this order until the money runs out.
                            </p>
                            <p>
                                To remove someone, open their line and use
                                Remove from family bill; they then pay on their
                                own billing page.
                            </p>
                        </div>
                    </details>
                </aside>
            </div>
        </template>

        <section
            v-if="family.removed.length"
            class="rounded-2xl bg-muted/50 p-4"
            aria-labelledby="family-removed-heading"
            data-testid="family-bill-removed"
        >
            <h2 id="family-removed-heading" class="text-[15px] font-semibold">
                Removed from the family bill
            </h2>
            <p class="text-[13px] text-muted-foreground">
                These people pay on their own billing page.
            </p>
            <ul class="mt-2 divide-y divide-background">
                <li
                    v-for="person in family.removed"
                    :key="person.visitNumber"
                    class="flex min-h-12 flex-wrap items-center justify-between gap-2 py-2"
                >
                    <span class="min-w-0 text-sm"
                        ><span class="font-medium">{{
                            person.patientName
                        }}</span>
                        <span class="text-muted-foreground">
                            · {{ person.patientNumber }} ·
                            {{ person.invoiceNumber }}</span
                        ></span
                    >
                    <Button
                        v-if="family.can.remove"
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        :disabled="busy"
                        @click="restore(person.invoicePublicId)"
                        >Put back</Button
                    >
                </li>
            </ul>
        </section>

        <p
            v-if="error"
            role="alert"
            class="rounded-2xl bg-destructive/10 p-3 text-sm text-destructive"
        >
            {{ error }}
        </p>

        <!-- One finish bar: the big button never scrolls away. -->
        <footer
            v-if="showFinish"
            class="sticky bottom-0 -mx-6 flex flex-wrap items-center gap-3 border-t bg-card/95 px-6 py-3 backdrop-blur-xl max-sm:-mx-4 max-sm:px-4"
            data-testid="family-bill-finish"
        >
            <p class="text-sm text-muted-foreground">{{ finishSummary }}</p>
            <Button
                type="submit"
                form="family-pay-form"
                class="ms-auto rounded-full px-6"
                :disabled="busy || !canSubmit"
                >Take family payment</Button
            >
        </footer>
        <OperationalConfirmDialog
            v-model:open="removeOpen"
            title="Remove from family bill?"
            description="This person will pay on their own billing page. No money or invoice changes, and you can put them back."
            :hero="{
                label: 'Family member',
                value: removing?.name ?? 'This person',
                detail: 'Family bill',
            }"
            destructive
            confirm-label="Remove from family bill"
            cancel-label="Keep in family bill"
            :processing="busy"
            :error="removing ? error : ''"
            @confirm="confirmRemove"
        />
    </main>
</template>
