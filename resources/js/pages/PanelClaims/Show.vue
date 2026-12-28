<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import PanelAdjustmentPanel from '@/components/billing/PanelAdjustmentPanel.vue';
import PanelClaimVersions from '@/components/billing/PanelClaimVersions.vue';
import ClaimJourney from '@/components/panel/ClaimJourney.vue';
import IssuedPacksList from '@/components/panel/IssuedPacksList.vue';
import type { IssuedPackRow } from '@/components/panel/IssuedPacksList.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { openRow } from '@/composables/useRowLink';
import type { PanelAdjustment, PanelAdjustmentClaim } from '@/types/billing';
import { myr, toSen } from '@/types/billing';

type ClaimData = {
    publicId: string;
    lockVersion: number;
    status: string;
    patientName: string;
    memberReference: string | null;
    panelName: string;
    branchName: string;
    visitNumber: string;
    visitDate: string;
    invoiceNumber: string;
    invoiceTotalSen: number;
    invoiceSubtotalSen: number;
    panelAdjustmentSen: number;
    invoiceAdjustmentSen: number;
    claimOnlyAdjustmentSen: number;
    claimAmountSen: number;
    adjustmentSen: number;
    acceptedAmountSen: number | null;
    paidAmountSen: number;
    outstandingSen: number;
    lines: {
        number: number;
        type: string;
        name: string;
        code: string;
        /** PNL-MED-4: the Panel's own code for a medicine line, or null. */
        panelCode: string | null;
        unit: string;
        quantity: string;
        unitPriceSen: number;
        totalSen: number;
        adjustment: boolean;
    }[];
    events: {
        auto?: boolean;
        approvedBy?: string | null;
        type: string;
        previousAmountSen: number | null;
        amountSen: number | null;
        externalReference: string | null;
        note: string | null;
        occurredAt: string;
        actor: string;
    }[];
    payments: {
        amountSen: number;
        reference: string | null;
        receivedAt: string;
        reversed?: boolean;
        reversedOn?: string | null;
    }[];
    createdAt: string | null;
    claimNo: string;
    statusKey: string;
    remarks: string | null;
    submittedOn: string | null;
    updatedBy: string | null;
    shareUrl: string;
    message: string | null;
    invoiceUrl: string;
    dueRule: string;
    verificationUrl: string | null;
    receivedOn: string | null;
    amountDueSen: number;
    identityVisible: boolean;
    patientPhone: string | null;
    canWhatsapp: boolean;
    patientIdentifierType: string | null;
    patientIdentifier: string | null;
    documents: {
        publicId: string;
        name: string;
        mimeType: string;
        sizeBytes: number;
        uploadedAt: string | null;
        url: string;
    }[];
    canEditRemarks: boolean;
    canEditAmount: boolean;
    canSubmit: boolean;
    canRecordQuery: boolean;
    canRecordDecision: boolean;
    canRecordPayment: boolean;
    adjustmentClaim?: PanelAdjustmentClaim;
};

const props = defineProps<{
    branch: { id: number; name: string; today: string };
    claim: ClaimData;
    panelAdjustment?: PanelAdjustment | null;
    /** PNL-25: frozen claim packs that include this claim; null without the claims permission here. */
    issuedPacks?: IssuedPackRow[] | null;
}>();
const page = usePage();
const busy = ref(false);
const error = ref('');
const uploadRecoveryError = computed(() => page.props.errors?.file);
const amount = ref((props.claim.claimAmountSen / 100).toFixed(2));
const amountReason = ref('');
const confirmAboveInvoice = ref(false);
const submissionReference = ref('');
const queryReference = ref('');
const queryNote = ref('');
const decision = ref<'accepted' | 'partially_accepted' | 'rejected'>(
    'accepted',
);
const acceptedAmount = ref((props.claim.claimAmountSen / 100).toFixed(2));
const decisionNote = ref('');
const decisionReference = ref('');
const remittanceAmount = ref('');
const remittanceDate = ref(props.branch.today);
const remittanceReference = ref('');
let paymentKey = crypto.randomUUID();
watch(decision, (value) => {
    if (value === 'rejected') {
        acceptedAmount.value = '0.00';
    } else if (value === 'accepted') {
        acceptedAmount.value = (props.claim.claimAmountSen / 100).toFixed(2);
    }
});

const amountSen = computed(() => toSen(amount.value));
const aboveInvoice = computed(
    () =>
        amountSen.value !== null &&
        BigInt(amountSen.value) > BigInt(props.claim.invoiceTotalSen),
);
const post = (
    method: 'post' | 'patch',
    path: string,
    payload: Record<string, string | number | boolean | null>,
    onSuccess?: () => void,
) => {
    busy.value = true;
    error.value = '';
    const options = {
        preserveScroll: true,
        onError: (errors: Record<string, string>) => {
            error.value =
                Object.values(errors)[0] ??
                'The request could not be completed.';
        },
        onSuccess,
        onFinish: () => {
            busy.value = false;
        },
    };

    if (method === 'patch') {
        router.patch(path, payload, options);
    } else {
        router.post(path, payload, options);
    }
};
const context = () => ({
    expected_branch_id: page.props.branchContext?.active?.id ?? props.branch.id,
    lock_version: props.claim.lockVersion,
});
const adjust = () => {
    const value = toSen(amount.value);

    if (value === null || BigInt(value) < 1n) {
        error.value =
            'Enter a positive MYR claim amount with at most two decimals.';

        return;
    }

    post('patch', `/panel-claims/${props.claim.publicId}/amount`, {
        ...context(),
        amount_sen: value,
        reason: amountReason.value,
        confirm_over_invoice: confirmAboveInvoice.value,
    });
};
// The server's branch-local date: the submitted date is the moment Submit is pressed.
const todayLabel = computed(() => {
    const [year, month, day] = props.branch.today.split('-');

    return `${day}/${month}/${year}`;
});
const submit = () =>
    post('post', `/panel-claims/${props.claim.publicId}/submit`, {
        ...context(),
        external_reference: submissionReference.value || null,
    });
const recordQuery = () =>
    post('post', `/panel-claims/${props.claim.publicId}/query`, {
        ...context(),
        external_reference: queryReference.value || null,
        note: queryNote.value,
    });
// UI-P0-1: the Panel's decision is recorded once, so the form opens a confirm that repeats it before saving.
const decisionLabels = {
    accepted: 'Accepted',
    partially_accepted: 'Partially accepted',
    rejected: 'Rejected',
} as const;
const confirmingDecision = ref(false);
const recordDecision = () => {
    if (toSen(acceptedAmount.value) === null) {
        error.value =
            'Enter the Panel-accepted amount in MYR with at most two decimals.';

        return;
    }

    error.value = '';
    confirmingDecision.value = true;
};
const saveDecision = () => {
    const acceptedSen = toSen(acceptedAmount.value);

    if (acceptedSen === null) {
        return;
    }

    post(
        'post',
        `/panel-claims/${props.claim.publicId}/decision`,
        {
            ...context(),
            decision: decision.value,
            accepted_amount_sen: acceptedSen,
            external_reference: decisionReference.value || null,
            note: decisionNote.value,
        },
        () => (confirmingDecision.value = false),
    );
};
const recordPayment = () => {
    const value = toSen(remittanceAmount.value);

    if (value === null || BigInt(value) < 1n) {
        error.value =
            'Enter a positive MYR remittance with at most two decimals.';

        return;
    }

    post(
        'post',
        `/panel-claims/${props.claim.publicId}/payments`,
        {
            expected_branch_id:
                page.props.branchContext?.active?.id ?? props.branch.id,
            idempotency_key: paymentKey,
            amount_sen: value,
            received_date: remittanceDate.value,
            reference: remittanceReference.value || null,
        },
        () => {
            paymentKey = crypto.randomUUID();
            remittanceAmount.value = '';
            remittanceReference.value = '';
        },
    );
};
const printPack = () => window.print();
// PNL-6: why a reversed payment stays listed.
const reversedNote = 'recorded by mistake, not counted as received.';
// PNL-8: the printable pack for this one claim (letterhead, IC or passport, photo names; no clinical content).
const packError = computed(
    () => (page.props.errors as Record<string, string> | undefined)?.claims,
);
const packUrl = computed(
    () =>
        `/panel-claims/pack?claims[]=${encodeURIComponent(props.claim.publicId)}&from=${encodeURIComponent(props.claim.publicId)}`,
);
const editing = ref(false);
// PNL-MED-4 (design C, picked 16 Dec 2026): the Panel's own code beside each medicine line, copied with one click
// for typing into the Panel portal.
const copiedCode = ref<number | null>(null);
const copyPanelCode = async (line: {
    number: number;
    panelCode: string | null;
}) => {
    if (line.panelCode === null) {
        return;
    }

    try {
        await navigator.clipboard.writeText(line.panelCode);
        copiedCode.value = line.number;
        setTimeout(() => (copiedCode.value = null), 1500);
    } catch {
        error.value = 'The code could not be copied.';
    }
};
const copied = ref(false);
const noteOpen = ref(false);
const noteText = ref('');
const remarksText = ref(props.claim.remarks ?? '');
const fileInput = ref<HTMLInputElement | null>(null);
const messageCopied = ref(false);
const copyMessage = async () => {
    try {
        await navigator.clipboard.writeText(props.claim.message ?? '');
        messageCopied.value = true;
        setTimeout(() => (messageCopied.value = false), 2000);
    } catch {
        error.value = 'The message could not be copied.';
    }
};
const copyLink = async () => {
    try {
        await navigator.clipboard.writeText(props.claim.shareUrl);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        error.value = 'The link could not be copied.';
    }
};
const branchId = () => page.props.branchContext?.active?.id ?? props.branch.id;
const addNote = () =>
    post(
        'post',
        `/panel-claims/${props.claim.publicId}/notes`,
        { expected_branch_id: branchId(), note: noteText.value },
        () => {
            noteText.value = '';
            noteOpen.value = false;
        },
    );
const saveRemarks = () =>
    post('patch', `/panel-claims/${props.claim.publicId}/remarks`, {
        ...context(),
        remarks: remarksText.value || null,
    });
const uploadDocument = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    busy.value = true;
    error.value = '';
    router.post(
        `/panel-claims/${props.claim.publicId}/documents`,
        { expected_branch_id: branchId(), file },
        {
            forceFormData: true,
            preserveScroll: true,
            onError: (errors) => {
                error.value =
                    Object.values(errors)[0] ??
                    'The photo could not be uploaded.';
            },
            onFinish: () => {
                busy.value = false;
                input.value = '';
            },
        },
    );
};
const sizeLabel = (bytes: number) =>
    bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
const eventTitle = (type: string) =>
    ({
        prepared: 'Panel claim was created',
        amount_adjusted: 'Claim amount adjusted',
        submitted: 'Submitted to Panel',
        queried: 'Panel query recorded',
        decision_accepted: 'Panel accepted claim',
        decision_partially_accepted: 'Panel partially accepted claim',
        decision_rejected: 'Panel rejected claim',
        note: 'Note added',
        // PCA-2: Panel claim adjustments.
        panel_adjusted: 'Panel amount changed',
        supplementary_created: 'Supplementary claim created',
        cancelled: 'Cancelled',
    })[type] ?? type;
</script>

<template>
    <Head :title="`Panel claim · ${claim.claimNo}`" />
    <main
        class="mx-auto w-full max-w-[1400px] space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6 print:max-w-none print:px-0"
    >
        <header class="flex flex-wrap items-start gap-3">
            <BackLink
                href="/panel-claims"
                label="Panel claims"
                class="print:hidden"
            />
            <div class="min-w-0 flex-1">
                <h1
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Panel claim {{ claim.claimNo }}
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    <template v-if="claim.adjustmentClaim?.cancelledNote">
                        {{ claim.adjustmentClaim.cancelledNote }}<br />
                    </template>
                    <template v-if="claim.submittedOn">
                        Submitted on {{ claim.submittedOn }}
                    </template>
                    <template v-else>
                        Created on {{ claim.createdAt }}
                    </template>
                    <template v-if="claim.updatedBy">
                        · Updated by {{ claim.updatedBy }}
                    </template>
                    · {{ claim.branchName }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 print:hidden">
                <Button type="button" variant="outline" @click="copyLink">
                    {{ copied ? 'Link copied' : 'Copy link' }}
                </Button>
                <Button
                    v-if="claim.message"
                    type="button"
                    variant="outline"
                    @click="copyMessage"
                >
                    {{ messageCopied ? 'Message copied' : 'Copy message' }}
                </Button>
                <Button type="button" variant="outline" @click="printPack">
                    Download PDF
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    @click="editing = !editing"
                >
                    {{ editing ? 'Done editing' : 'Edit panel claim' }}
                </Button>
                <Button as-child data-testid="print-claim-pack">
                    <Link :href="packUrl">Print claim pack</Link>
                </Button>
            </div>
        </header>
        <p
            v-if="packError"
            role="alert"
            class="rounded-2xl bg-destructive/10 px-4 py-3 text-sm text-destructive print:hidden"
            data-testid="claim-pack-error"
        >
            {{ packError }}
        </p>

        <!-- Page review 109, layout C (owner, 8 Dec 2026): one blue card holds the patient, the claim's stages and its
             four amounts; the details sit below, with the next step above the logs. It prints plain. -->
        <section
            aria-labelledby="h-claim-patient"
            data-testid="claim-hero"
            class="grid items-center gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 xl:grid-cols-[minmax(0,22rem)_minmax(0,1fr)] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] print:bg-none print:p-0"
        >
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2
                        id="h-claim-patient"
                        class="text-[19px] font-semibold tracking-[-0.01em] wrap-anywhere"
                    >
                        {{ claim.patientName }}
                    </h2>
                    <StatusBadge :status="claim.status" />
                </div>
                <p class="text-[13px] text-muted-foreground">
                    {{ claim.panelName }} ·
                    <span class="whitespace-nowrap tabular-nums">{{
                        claim.invoiceNumber
                    }}</span>
                </p>
                <p class="text-[13px] text-muted-foreground">
                    {{ claim.dueRule }}
                </p>
                <ClaimJourney
                    :status="claim.status"
                    class="pt-2 print:hidden"
                />
            </div>
            <dl
                aria-label="Claim amounts"
                class="grid grid-cols-2 gap-2 sm:grid-cols-4"
            >
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">Claimed</dt>
                    <dd
                        class="text-base font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ myr(claim.claimAmountSen) }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">
                        Panel accepted
                    </dt>
                    <dd
                        class="text-base font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{
                            claim.acceptedAmountSen === null
                                ? 'Not decided'
                                : myr(claim.acceptedAmountSen)
                        }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">Paid</dt>
                    <dd
                        class="text-base font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ myr(claim.paidAmountSen) }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">Amount due</dt>
                    <dd
                        class="text-base font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ myr(claim.amountDueSen) }}
                    </dd>
                </div>
            </dl>
        </section>

        <PanelClaimVersions
            v-if="claim.adjustmentClaim"
            :claim="claim.adjustmentClaim"
            :public-id="claim.publicId"
            class="print:hidden"
        />
        <IssuedPacksList
            v-if="issuedPacks && issuedPacks.length > 0"
            :packs="issuedPacks"
            :from-claim="claim.publicId"
            class="print:hidden"
        />
        <PanelAdjustmentPanel
            v-if="panelAdjustment"
            :adjustment="panelAdjustment"
            :claim="claim.adjustmentClaim"
            :can-claim-only="claim.canEditAmount"
            class="print:hidden"
            @claim-only="editing = true"
        />

        <p
            v-if="error || uploadRecoveryError"
            role="alert"
            class="rounded-2xl bg-destructive/10 px-4 py-3 text-sm text-destructive print:hidden"
        >
            {{ error || uploadRecoveryError }}
        </p>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <div class="min-w-0 space-y-6">
                <section
                    class="space-y-4 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5 print:p-0 print:shadow-none"
                >
                    <h2 class="text-[15px] font-semibold">Summary</h2>
                    <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="font-medium">Patient</dt>
                            <dd
                                v-if="claim.patientIdentifier"
                                class="mt-1 text-muted-foreground"
                            >
                                {{ claim.patientIdentifier }}
                            </dd>
                            <dd
                                v-if="claim.patientPhone"
                                class="flex flex-wrap items-center gap-2 text-muted-foreground"
                            >
                                <span>{{ claim.patientPhone }}</span>
                                <WhatsAppLink
                                    :can-whatsapp="claim.canWhatsapp"
                                    :route-key="claim.publicId"
                                    context="claim"
                                />
                            </dd>
                            <dd class="wrap-anywhere text-muted-foreground">
                                Member reference:
                                {{ claim.memberReference || 'N/A' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium">Panel claim number</dt>
                            <dd class="mt-1">{{ claim.claimNo }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium">Invoice number</dt>
                            <dd class="mt-1 tabular-nums">
                                {{ claim.invoiceNumber }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium">Panel</dt>
                            <dd class="mt-1">{{ claim.panelName }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium">Visit</dt>
                            <dd class="mt-1">
                                {{ claim.visitNumber }} · {{ claim.visitDate }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium">Created date</dt>
                            <dd class="mt-1">{{ claim.createdAt }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium">
                                Panel claim submission due date
                            </dt>
                            <dd class="mt-1">{{ claim.dueRule }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium">Received date</dt>
                            <dd class="mt-1 text-muted-foreground">
                                {{ claim.receivedOn || 'N/A' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium">Verification link</dt>
                            <dd class="mt-1">
                                <a
                                    v-if="claim.verificationUrl"
                                    :href="claim.verificationUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="break-all text-primary underline"
                                >
                                    {{ claim.verificationUrl }}
                                </a>
                                <span v-else class="text-muted-foreground"
                                    >N/A</span
                                >
                            </dd>
                        </div>
                    </dl>

                    <div class="flex items-center justify-between pt-2">
                        <h3 class="text-[15px] font-semibold">Invoice items</h3>
                        <ActionLink
                            :href="claim.invoiceUrl"
                            variant="secondary"
                            size="sm"
                            class="print:hidden"
                        >
                            View invoice
                        </ActionLink>
                    </div>
                    <OperationalTable
                        label="Panel claim invoice items"
                        :columns="4"
                        min-width="0px"
                        class="max-sm:text-[12.5px] max-sm:[&_td]:px-1! max-sm:[&_th]:px-1!"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Item name</th>
                                <th scope="col" class="text-right">Rate</th>
                                <th scope="col" class="text-right">Qty</th>
                                <th scope="col" class="text-right">Total</th>
                            </tr>
                        </template>
                        <template #body>
                            <tr v-for="line in claim.lines" :key="line.number">
                                <td class="font-medium">
                                    {{ line.name }}
                                    <button
                                        v-if="line.panelCode"
                                        type="button"
                                        class="ml-2 inline-flex items-center gap-1.5 rounded-full bg-[#1c1c1e] px-2.5 py-0.5 align-middle font-mono text-xs font-semibold text-white hover:bg-[#2c2c2e] dark:bg-white/10 print:bg-transparent print:text-inherit"
                                        :title="`Copy ${line.panelCode}`"
                                        data-testid="panel-code-chip"
                                        @click="copyPanelCode(line)"
                                    >
                                        {{ line.panelCode }}
                                        <span
                                            class="font-sans font-normal text-[#64b5ff] print:hidden"
                                            >{{
                                                copiedCode === line.number
                                                    ? 'Copied'
                                                    : 'Copy'
                                            }}</span
                                        >
                                    </button>
                                </td>
                                <td
                                    class="text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(line.unitPriceSen) }}
                                </td>
                                <td
                                    class="text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ line.quantity }}
                                </td>
                                <td
                                    class="text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(line.totalSen) }}
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                    <p class="text-xs text-muted-foreground">
                        Total: {{ claim.lines.length }}
                        {{ claim.lines.length === 1 ? 'item' : 'items' }}
                    </p>
                    <p
                        v-if="claim.adjustmentClaim?.kind === 'supplementary'"
                        class="text-sm text-muted-foreground"
                    >
                        This supplementary claim covers only the Panel
                        adjustment. The invoice items are on the original claim.
                    </p>
                    <dl class="ml-auto grid max-w-sm gap-2 text-sm">
                        <template
                            v-if="
                                claim.adjustmentClaim?.kind !== 'supplementary'
                            "
                        >
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted-foreground">
                                    Original subtotal (snapshot)
                                </dt>
                                <dd
                                    class="shrink-0 whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(claim.invoiceSubtotalSen) }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted-foreground">
                                    Invoice adjustment (snapshot)
                                </dt>
                                <dd
                                    class="shrink-0 whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        claim.invoiceAdjustmentSen < 0
                                            ? '−'
                                            : '+'
                                    }}{{
                                        myr(
                                            Math.abs(
                                                claim.invoiceAdjustmentSen,
                                            ),
                                        )
                                    }}
                                </dd>
                            </div>
                            <div
                                v-if="claim.panelAdjustmentSen !== 0"
                                class="flex justify-between gap-4"
                            >
                                <dt class="text-muted-foreground">
                                    Panel adjustment (confirmed)
                                </dt>
                                <dd
                                    class="shrink-0 whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        (claim.panelAdjustmentSen < 0
                                            ? '−'
                                            : '+') +
                                        myr(Math.abs(claim.panelAdjustmentSen))
                                    }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted-foreground">
                                    Adjusted invoice total (snapshot)
                                </dt>
                                <dd
                                    class="shrink-0 whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(claim.invoiceTotalSen) }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-muted-foreground">
                                    Claim-only adjustment (above invoice)
                                </dt>
                                <dd
                                    class="shrink-0 whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        claim.claimOnlyAdjustmentSen < 0
                                            ? '−'
                                            : '+'
                                    }}{{
                                        myr(
                                            Math.abs(
                                                claim.claimOnlyAdjustmentSen,
                                            ),
                                        )
                                    }}
                                </dd>
                            </div>
                        </template>
                        <div class="flex justify-between gap-4">
                            <dt class="text-muted-foreground">
                                Claimed amount
                            </dt>
                            <dd class="shrink-0 whitespace-nowrap tabular-nums">
                                {{ myr(claim.claimAmountSen) }}
                            </dd>
                        </div>
                        <div
                            v-if="claim.acceptedAmountSen !== null"
                            class="flex justify-between gap-4"
                        >
                            <dt class="text-muted-foreground">
                                Panel accepted
                            </dt>
                            <dd class="shrink-0 whitespace-nowrap tabular-nums">
                                {{ myr(claim.acceptedAmountSen) }}
                            </dd>
                        </div>
                        <div
                            class="flex justify-between gap-4 border-t border-border/60 pt-2 text-base"
                        >
                            <dt class="font-semibold">Amount due</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ myr(claim.amountDueSen) }}
                            </dd>
                        </div>
                    </dl>
                    <p class="text-xs text-muted-foreground print:hidden">
                        Submit this claim through the Panel’s portal; KPJaya
                        does not connect to Panel systems. Clinical notes and
                        diagnoses are not part of the claim.
                    </p>
                </section>

                <div class="grid items-start gap-4 xl:grid-cols-3">
                    <section
                        class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5 print:hidden"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-[15px] font-semibold">Documents</h2>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="busy"
                                @click="fileInput?.click()"
                            >
                                Add
                            </Button>
                            <input
                                ref="fileInput"
                                type="file"
                                accept="image/jpeg,image/png"
                                class="sr-only"
                                aria-label="Upload a JPG or PNG photo"
                                @change="uploadDocument"
                            />
                        </div>
                        <p
                            v-if="claim.documents.length === 0"
                            class="rounded-xl bg-muted/60 p-4 text-sm text-muted-foreground"
                        >
                            No document added. JPG or PNG, up to 5 MB each.
                        </p>
                        <ul v-else class="divide-y divide-border/60">
                            <li
                                v-for="document in claim.documents"
                                :key="document.publicId"
                                class="flex cursor-pointer flex-col gap-0.5 py-2 text-sm hover:bg-muted/40"
                                @click="openRow($event, document.url, true)"
                            >
                                <a
                                    :href="document.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="min-w-0 font-medium wrap-anywhere text-primary underline"
                                >
                                    {{ document.name }}
                                </a>
                                <span class="text-xs text-muted-foreground">
                                    {{ sizeLabel(document.sizeBytes) }} ·
                                    {{ document.uploadedAt }}
                                </span>
                            </li>
                        </ul>
                    </section>

                    <section
                        class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5 print:p-0 print:shadow-none"
                    >
                        <h2 class="text-[15px] font-semibold">Payments</h2>
                        <p
                            v-if="claim.payments.length === 0"
                            class="rounded-xl bg-muted/60 p-4 text-sm text-muted-foreground"
                        >
                            No payment added. Payments are recorded after the
                            Panel accepts the claim.
                        </p>
                        <ul v-else class="divide-y divide-border/60">
                            <li
                                v-for="(payment, index) in claim.payments"
                                :key="`${payment.receivedAt}-${index}`"
                                class="flex flex-wrap justify-between gap-x-2 gap-y-0.5 py-2 text-sm"
                            >
                                <strong
                                    class="font-semibold tabular-nums"
                                    :class="{
                                        'text-muted-foreground line-through':
                                            payment.reversed,
                                    }"
                                    >{{ myr(payment.amountSen) }}</strong
                                >
                                <span class="text-muted-foreground">{{
                                    payment.receivedAt
                                }}</span>
                                <p class="w-full text-xs text-muted-foreground">
                                    <span class="min-w-0 wrap-anywhere">{{
                                        payment.reference || 'No reference'
                                    }}</span>
                                    <template v-if="payment.reversed">
                                        <br />Reversed on
                                        {{ payment.reversedOn }}:
                                        {{ reversedNote }}
                                    </template>
                                </p>
                            </li>
                        </ul>
                    </section>

                    <section
                        class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5 print:p-0 print:shadow-none"
                    >
                        <h2 class="text-[15px] font-semibold">Remarks</h2>
                        <p
                            v-if="!editing || !claim.canEditRemarks"
                            class="text-sm wrap-anywhere"
                            :class="
                                claim.remarks ? '' : 'text-muted-foreground'
                            "
                        >
                            {{ claim.remarks || 'N/A' }}
                        </p>
                        <form
                            v-else
                            class="space-y-2 print:hidden"
                            @submit.prevent="saveRemarks"
                        >
                            <Textarea
                                v-model="remarksText"
                                maxlength="500"
                                rows="3"
                                aria-label="Remarks"
                            />
                            <Button type="submit" size="sm" :disabled="busy">
                                Save remarks
                            </Button>
                        </form>
                    </section>
                </div>
            </div>

            <div class="min-w-0 space-y-6">
                <section
                    v-if="
                        (editing && claim.canEditAmount) ||
                        claim.canSubmit ||
                        claim.canRecordQuery ||
                        claim.canRecordDecision ||
                        claim.canRecordPayment
                    "
                    aria-label="Next step"
                    data-testid="claim-next-step"
                    class="grid gap-4 print:hidden"
                >
                    <form
                        v-if="editing && claim.canEditAmount"
                        class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        @submit.prevent="adjust"
                    >
                        <h2 class="text-[15px] font-semibold">
                            Edit claim amount
                        </h2>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium">Claim amount (MYR)</span>
                            <Input v-model="amount" inputmode="decimal" />
                        </label>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium"
                                >Reason for changing the approved amount</span
                            >
                            <Textarea
                                v-model="amountReason"
                                maxlength="500"
                                required
                                rows="2"
                            />
                        </label>
                        <label
                            v-if="aboveInvoice"
                            class="flex items-start gap-2 text-sm"
                        >
                            <input
                                v-model="confirmAboveInvoice"
                                type="checkbox"
                                required
                                class="mt-1"
                            />
                            <span>
                                Confirm
                                {{ myr(Number(amountSen ?? '0')) }} exceeds the
                                invoice total. The excess will be shown as a
                                separate Panel claim adjustment and will not
                                change the invoice or approved allocation.
                            </span>
                        </label>
                        <Button type="submit" :disabled="busy">
                            Save claim amount
                        </Button>
                    </form>

                    <form
                        v-if="claim.canSubmit"
                        class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        @submit.prevent="submit"
                    >
                        <h2 class="text-[15px] font-semibold">
                            Record portal submission
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Submit the claim pack manually in the Panel portal,
                            then record the submission here.
                        </p>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium"
                                >Panel portal reference (optional)</span
                            >
                            <Input
                                v-model="submissionReference"
                                maxlength="100"
                            />
                        </label>
                        <p class="text-sm text-muted-foreground">
                            Submitted date will be today,
                            {{ todayLabel }} (branch time).
                        </p>
                        <Button type="submit" :disabled="busy">
                            Submit claim
                        </Button>
                    </form>

                    <form
                        v-if="claim.canRecordQuery"
                        class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        @submit.prevent="recordQuery"
                    >
                        <h2 class="text-[15px] font-semibold">
                            Record a Panel query
                        </h2>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium">Query details</span>
                            <Textarea
                                v-model="queryNote"
                                maxlength="500"
                                required
                                rows="2"
                            />
                        </label>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium"
                                >Panel portal reference (optional)</span
                            >
                            <Input v-model="queryReference" maxlength="100" />
                        </label>
                        <Button type="submit" :disabled="busy">
                            Save query
                        </Button>
                    </form>

                    <form
                        v-if="claim.canRecordDecision"
                        class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        @submit.prevent="recordDecision"
                    >
                        <h2 class="text-[15px] font-semibold">
                            Record Panel decision
                        </h2>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium">Decision</span>
                            <select
                                v-model="decision"
                                class="h-9 w-full rounded-full border border-input bg-field-fill px-3 text-sm outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 max-lg:h-11 dark:bg-field-fill/30"
                            >
                                <option value="accepted">Accepted</option>
                                <option value="partially_accepted">
                                    Partially accepted
                                </option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </label>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium"
                                >Accepted amount (MYR; enter 0 if
                                rejected)</span
                            >
                            <Input
                                v-model="acceptedAmount"
                                inputmode="decimal"
                                required
                            />
                        </label>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium">Decision details</span>
                            <Textarea
                                v-model="decisionNote"
                                maxlength="500"
                                required
                                rows="2"
                            />
                        </label>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium"
                                >Panel portal reference (optional)</span
                            >
                            <Input
                                v-model="decisionReference"
                                maxlength="100"
                            />
                        </label>
                        <Button type="submit" :disabled="busy">
                            Save Panel decision
                        </Button>
                        <OperationalConfirmDialog
                            v-model:open="confirmingDecision"
                            :title="`Record this claim as ${decisionLabels[decision].toLowerCase()}?`"
                            :description="
                                decision === 'rejected'
                                    ? 'The Panel pays nothing and the claim is closed as rejected.'
                                    : 'The accepted amount then waits for the Panel to pay.'
                            "
                            :hero="{
                                label: 'Panel claim',
                                value:
                                    decision === 'rejected'
                                        ? myr(claim.claimAmountSen)
                                        : `${myr(Number(toSen(acceptedAmount) ?? 0))} of ${myr(claim.claimAmountSen)}`,
                                detail: `${claim.panelName} · ${claim.invoiceNumber} · ${claim.patientName}`,
                            }"
                            :confirm-label="`Record ${decisionLabels[decision].toLowerCase()}`"
                            processing-label="Saving…"
                            :processing="busy"
                            :error="error"
                            :destructive="decision === 'rejected'"
                            @confirm="saveDecision"
                        />
                    </form>

                    <form
                        v-if="claim.canRecordPayment"
                        class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        @submit.prevent="recordPayment"
                    >
                        <h2 class="text-[15px] font-semibold">
                            Record Panel remittance
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Up to {{ myr(claim.outstandingSen) }} remains on the
                            accepted amount. Remittances do not create patient
                            receipts or change the Invoice.
                        </p>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium"
                                >Amount received (MYR)</span
                            >
                            <Input
                                v-model="remittanceAmount"
                                inputmode="decimal"
                                required
                            />
                        </label>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium">Date received</span>
                            <DateField v-model="remittanceDate" required />
                        </label>
                        <label class="block space-y-1 text-sm">
                            <span class="font-medium"
                                >Panel payment reference (optional)</span
                            >
                            <Input
                                v-model="remittanceReference"
                                maxlength="100"
                            />
                        </label>
                        <Button type="submit" :disabled="busy">
                            Record remittance
                        </Button>
                    </form>
                </section>

                <section
                    class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5 print:p-0 print:shadow-none"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="text-[15px] font-semibold">Logs</h2>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="print:hidden"
                            @click="noteOpen = !noteOpen"
                        >
                            Add note
                        </Button>
                    </div>
                    <form
                        v-if="noteOpen"
                        class="space-y-2 print:hidden"
                        @submit.prevent="addNote"
                    >
                        <Textarea
                            v-model="noteText"
                            maxlength="500"
                            required
                            rows="2"
                            aria-label="Note"
                        />
                        <Button type="submit" size="sm" :disabled="busy">
                            Save note
                        </Button>
                    </form>
                    <ol data-testid="claim-logs">
                        <li
                            v-for="(event, index) in [
                                ...claim.events,
                            ].reverse()"
                            :key="`${event.type}-${index}`"
                            class="ml-1 border-l-2 border-border pb-3 pl-3 text-sm last:pb-0"
                        >
                            <strong class="font-semibold">{{
                                event.auto
                                    ? `Claim prepared automatically when the Panel bill was approved by ${event.approvedBy ?? 'Staff member'}`
                                    : eventTitle(event.type)
                            }}</strong>
                            <p class="text-xs text-muted-foreground">
                                {{ event.occurredAt }} · {{ event.actor }}
                            </p>
                            <p v-if="event.note" class="mt-1 wrap-anywhere">
                                {{ event.note }}
                            </p>
                            <p
                                v-if="event.externalReference"
                                class="mt-1 text-xs wrap-anywhere text-muted-foreground"
                            >
                                Portal reference: {{ event.externalReference }}
                            </p>
                            <p
                                v-if="event.amountSen !== null"
                                class="mt-1 font-medium tabular-nums"
                            >
                                <template
                                    v-if="event.previousAmountSen !== null"
                                >
                                    {{ myr(event.previousAmountSen) }} →
                                </template>
                                {{ myr(event.amountSen) }}
                            </p>
                        </li>
                    </ol>
                </section>
            </div>
        </div>
    </main>
</template>
