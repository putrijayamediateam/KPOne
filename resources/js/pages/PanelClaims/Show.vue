<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import PanelAdjustmentPanel from '@/components/billing/PanelAdjustmentPanel.vue';
import PanelClaimVersions from '@/components/billing/PanelClaimVersions.vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import ClaimJourney from '@/components/panel/ClaimJourney.vue';
import IssuedPacksList from '@/components/panel/IssuedPacksList.vue';
import type { IssuedPackRow } from '@/components/panel/IssuedPacksList.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { StatusBadge } from '@/components/ui/status';
import { Textarea } from '@/components/ui/textarea';
import { openRow } from '@/composables/useRowLink';
import type ClaimsListPage from '@/pages/PanelClaims/Index.vue';
import type { PanelAdjustment, PanelAdjustmentClaim } from '@/types/billing';
import { myr, toSen } from '@/types/billing';

// Lazy: a page imported statically by another page loses its own Vite manifest entry (see BoardDialogFrame).
const ClaimsList = defineAsyncComponent(
    () => import('@/pages/PanelClaims/Index.vue'),
);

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
    /** Billing and Panel page 7: the Claims list drawn behind this pop-up (deferred). */
    list?: InstanceType<typeof ClaimsListPage>['$props'] | null;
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

    post(
        'patch',
        `/panel-claims/${props.claim.publicId}/amount`,
        {
            ...context(),
            amount_sen: value,
            reason: amountReason.value,
            confirm_over_invoice: confirmAboveInvoice.value,
        },
        closeForm,
    );
};
// The server's branch-local date: the submitted date is the moment Submit is pressed.
const todayLabel = computed(() => {
    const [year, month, day] = props.branch.today.split('-');

    return `${day}/${month}/${year}`;
});
const submit = () =>
    post(
        'post',
        `/panel-claims/${props.claim.publicId}/submit`,
        {
            ...context(),
            external_reference: submissionReference.value || null,
        },
        closeForm,
    );
const recordQuery = () =>
    post(
        'post',
        `/panel-claims/${props.claim.publicId}/query`,
        {
            ...context(),
            external_reference: queryReference.value || null,
            note: queryNote.value,
        },
        closeForm,
    );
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
        () => {
            confirmingDecision.value = false;
            closeForm();
        },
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
            closeForm();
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
// Billing and Panel page 7 (owner, 24 Dec 2026): each step opens its form in a centred pop-up, as in the prototype.
type FormKey =
    'submit' | 'query' | 'decision' | 'remit' | 'amount' | 'remarks' | 'note';
const openForm = ref<FormKey | null>(null);
const formTitles: Record<FormKey, string> = {
    submit: 'Record portal submission',
    query: 'Record a Panel query',
    decision: 'Record Panel decision',
    remit: 'Record Panel remittance',
    amount: 'Edit claim amount',
    remarks: 'Remarks',
    note: 'Add note',
};
const formHero = computed(() => ({
    label:
        openForm.value === 'remit'
            ? 'Still to receive'
            : openForm.value === 'submit'
              ? 'Claim to submit'
              : 'Claimed',
    value: myr(
        openForm.value === 'remit'
            ? props.claim.outstandingSen
            : props.claim.claimAmountSen,
    ),
    detail: `${props.claim.panelName} · ${props.claim.invoiceNumber} · ${props.claim.patientName}`,
}));
const initials = computed(() =>
    props.claim.patientName
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join(''),
);
const steps = computed(() =>
    (
        [
            [
                props.claim.canSubmit,
                'submit',
                queried.value ? 'Submit again' : 'Submit claim',
            ],
            [props.claim.canRecordQuery, 'query', 'Record a Panel query'],
            [
                props.claim.canRecordDecision,
                'decision',
                'Record Panel decision',
            ],
            [props.claim.canRecordPayment, 'remit', 'Record remittance'],
            [props.claim.canEditAmount, 'amount', 'Edit claim amount'],
        ] as [boolean, FormKey, string][]
    )
        .filter(([shown]) => shown)
        .map(([, key, label]) => ({ key, label }))
        .sort(
            (a, b) =>
                Number(b.key === primaryStep.value) -
                Number(a.key === primaryStep.value),
        ),
);
const closeForm = () => (openForm.value = null);
// After a Panel query the decision comes first; sending the claim again is the second choice (design C).
const queried = computed(() => props.claim.statusKey === 'queried');
const primaryStep = computed<FormKey | null>(() =>
    queried.value && props.claim.canRecordDecision
        ? 'decision'
        : props.claim.canSubmit
          ? 'submit'
          : props.claim.canRecordDecision
            ? 'decision'
            : props.claim.canRecordPayment
              ? 'remit'
              : null,
);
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
            closeForm();
        },
    );
const saveRemarks = () =>
    post(
        'patch',
        `/panel-claims/${props.claim.publicId}/remarks`,
        {
            ...context(),
            remarks: remarksText.value || null,
        },
        closeForm,
    );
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
    <!-- Billing and Panel rebuild page 7 (owner, 24 Dec 2026): the claim is a pop-up over the Claims list, laid out like
         the prototype: stages, next step, summary and invoice items on the left; documents, payments, remarks, logs
         and issued packs on the right; the page buttons at the foot. It prints plain. -->
    <BoardDialogFrame close-href="/panel-claims" width="1180px">
        <template v-if="list" #backdrop>
            <ClaimsList v-bind="list" backdrop />
        </template>
    </BoardDialogFrame>
    <main
        class="w-full bg-[#f5f5f7]! p-0! text-[13.5px] dark:bg-background! print:bg-white!"
        data-testid="claim-dialog"
    >
        <header
            class="sticky top-0 z-10 flex items-start gap-3 bg-card px-6 pt-5 pb-4 print:static"
        >
            <div class="min-w-0 flex-1">
                <h1 class="text-[22px] font-bold tracking-[-0.01em]">
                    Panel claim {{ claim.claimNo }}
                </h1>
                <p class="text-[13.5px] text-muted-foreground">
                    <template v-if="claim.adjustmentClaim?.cancelledNote">
                        {{ claim.adjustmentClaim.cancelledNote }}<br />
                    </template>
                    {{ claim.panelName }} ·
                    <span class="whitespace-nowrap tabular-nums">{{
                        claim.invoiceNumber
                    }}</span>
                    · Panel claims
                    <template v-if="claim.submittedOn">
                        · Submitted on {{ claim.submittedOn }}
                    </template>
                </p>
            </div>
            <Link
                href="/panel-claims"
                class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-lg hover:bg-muted/70 print:hidden"
                aria-label="Close"
                >×</Link
            >
        </header>

        <div class="space-y-3 px-6 pb-4">
            <p
                v-if="packError"
                role="alert"
                class="rounded-2xl bg-destructive/10 px-4 py-3 text-sm text-destructive print:hidden"
                data-testid="claim-pack-error"
            >
                {{ packError }}
            </p>
            <p
                v-if="error || uploadRecoveryError"
                role="alert"
                class="rounded-2xl bg-destructive/10 px-4 py-3 text-sm text-destructive print:hidden"
            >
                {{ error || uploadRecoveryError }}
            </p>

            <!-- Design C (owner, 28 Dec 2026), the Patient Billing Gaya 2 look: the patient, the claim details and the
                 invoice items on the left; the blue Amount due card, the next steps and the logs on the right. -->
            <div
                class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_380px]"
            >
                <div class="min-w-0 space-y-4">
                    <section
                        class="space-y-4 rounded-[20px] bg-card p-5 print:p-0"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                aria-hidden="true"
                                class="grid size-11 shrink-0 place-items-center rounded-full bg-[#e8f1ff] font-bold text-[#0a66e4] dark:bg-primary/15"
                                >{{ initials }}</span
                            >
                            <div class="min-w-0 flex-1">
                                <h2
                                    class="text-[16px] font-semibold wrap-anywhere"
                                >
                                    {{ claim.patientName }}
                                </h2>
                                <p
                                    class="text-[12.5px] wrap-anywhere text-muted-foreground"
                                >
                                    <template v-if="claim.patientIdentifier"
                                        >{{ claim.patientIdentifier }} ·
                                    </template>
                                    <template v-if="claim.patientPhone"
                                        >{{ claim.patientPhone }} ·
                                    </template>
                                    Member reference
                                    <span class="wrap-anywhere">{{
                                        claim.memberReference || 'N/A'
                                    }}</span>
                                </p>
                            </div>
                            <WhatsAppLink
                                v-if="claim.patientPhone"
                                :can-whatsapp="claim.canWhatsapp"
                                :route-key="claim.publicId"
                                context="claim"
                                labelled
                                class="print:hidden"
                            />
                        </div>
                        <dl class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                            <div
                                v-for="[label, value] in [
                                    [
                                        'Visit',
                                        `${claim.visitNumber} · ${claim.visitDate}`,
                                    ],
                                    ['Created date', claim.createdAt || 'N/A'],
                                    [
                                        'Panel claim submission due date',
                                        claim.dueRule,
                                    ],
                                    [
                                        'Received date',
                                        claim.receivedOn || 'N/A',
                                    ],
                                    ['Panel', claim.panelName],
                                ]"
                                :key="label"
                                class="min-w-0 rounded-[14px] bg-[#f5f6f8] px-3.5 py-3 dark:bg-white/5"
                            >
                                <dt class="text-[12px] text-muted-foreground">
                                    {{ label }}
                                </dt>
                                <dd
                                    class="mt-0.5 text-[14px] font-semibold wrap-anywhere"
                                >
                                    {{ value }}
                                </dd>
                            </div>
                            <div
                                class="min-w-0 rounded-[14px] bg-[#f5f6f8] px-3.5 py-3 dark:bg-white/5"
                            >
                                <dt class="text-[12px] text-muted-foreground">
                                    Verification link
                                </dt>
                                <dd class="mt-0.5 text-[14px] font-semibold">
                                    <a
                                        v-if="claim.verificationUrl"
                                        :href="claim.verificationUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="block truncate text-primary"
                                        :title="claim.verificationUrl"
                                    >
                                        {{ claim.verificationUrl }}
                                    </a>
                                    <span v-else>N/A</span>
                                </dd>
                            </div>
                        </dl>
                        <p
                            v-if="claim.identityVisible"
                            class="text-[12.5px] text-muted-foreground print:hidden"
                        >
                            Each view of the phone and identity number is
                            recorded (values are not stored in the record).
                        </p>

                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-[16px] font-semibold">
                                Invoice items
                                <span
                                    class="ml-1 text-[13px] font-normal text-muted-foreground tabular-nums"
                                    >{{ claim.invoiceNumber }}</span
                                >
                            </h2>
                            <Link
                                :href="claim.invoiceUrl"
                                class="inline-flex h-9 items-center rounded-full border bg-card px-4 font-semibold whitespace-nowrap hover:bg-muted print:hidden"
                                >View invoice</Link
                            >
                        </div>
                        <p
                            v-if="
                                claim.adjustmentClaim?.kind === 'supplementary'
                            "
                            class="text-muted-foreground"
                        >
                            This supplementary claim covers only the Panel
                            adjustment. The invoice items are on the original
                            claim.
                        </p>
                        <ul
                            class="divide-y rounded-[14px] bg-[#f8f9fc] px-3.5 dark:bg-white/5"
                            aria-label="Panel claim invoice items"
                        >
                            <li
                                v-for="line in claim.lines"
                                :key="line.number"
                                class="flex items-center justify-between gap-3 py-3"
                            >
                                <div class="min-w-0">
                                    <p class="font-semibold">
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
                                    </p>
                                    <p
                                        class="text-[12.5px] text-muted-foreground tabular-nums"
                                    >
                                        {{ Number(line.quantity) }} ×
                                        {{ myr(line.unitPriceSen) }}
                                    </p>
                                </div>
                                <span
                                    class="font-semibold whitespace-nowrap tabular-nums"
                                    >{{ myr(line.totalSen) }}</span
                                >
                            </li>
                        </ul>
                        <dl class="divide-y divide-border/70 border-t">
                            <template
                                v-if="
                                    claim.adjustmentClaim?.kind !==
                                    'supplementary'
                                "
                            >
                                <div class="flex justify-between gap-4 py-2.5">
                                    <dt>Original subtotal (snapshot)</dt>
                                    <dd class="tabular-nums">
                                        {{ myr(claim.invoiceSubtotalSen) }}
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-4 py-2.5">
                                    <dt>Invoice adjustment (snapshot)</dt>
                                    <dd class="tabular-nums">
                                        {{
                                            claim.invoiceAdjustmentSen < 0
                                                ? '−'
                                                : ''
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
                                    class="flex justify-between gap-4 py-2.5"
                                >
                                    <dt>Panel adjustment (confirmed)</dt>
                                    <dd class="tabular-nums">
                                        {{
                                            (claim.panelAdjustmentSen < 0
                                                ? '−'
                                                : '') +
                                            myr(
                                                Math.abs(
                                                    claim.panelAdjustmentSen,
                                                ),
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div class="flex justify-between gap-4 py-2.5">
                                    <dt>Adjusted invoice total (snapshot)</dt>
                                    <dd class="tabular-nums">
                                        {{ myr(claim.invoiceTotalSen) }}
                                    </dd>
                                </div>
                                <div
                                    v-if="claim.claimOnlyAdjustmentSen !== 0"
                                    class="flex justify-between gap-4 py-2.5"
                                >
                                    <dt>
                                        Claim-only adjustment (above invoice)
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            claim.claimOnlyAdjustmentSen < 0
                                                ? '−'
                                                : ''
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
                            <div
                                class="flex justify-between gap-4 py-2.5 font-semibold"
                            >
                                <dt>Claimed amount</dt>
                                <dd class="tabular-nums">
                                    {{ myr(claim.claimAmountSen) }}
                                </dd>
                            </div>
                        </dl>

                        <div class="grid gap-2.5 sm:grid-cols-3">
                            <div
                                class="rounded-[14px] bg-[#f8f9fc] px-3.5 py-3 dark:bg-white/5 print:hidden"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <h2 class="font-semibold">Documents</h2>
                                    <button
                                        type="button"
                                        class="font-semibold text-primary hover:text-primary/80"
                                        :disabled="busy"
                                        @click="fileInput?.click()"
                                    >
                                        + Add
                                    </button>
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
                                    class="mt-1 text-[12.5px] text-muted-foreground"
                                >
                                    No document added. JPG or PNG, up to 5 MB
                                    each.
                                </p>
                                <ul v-else class="divide-y divide-border/60">
                                    <li
                                        v-for="document in claim.documents"
                                        :key="document.publicId"
                                        class="flex cursor-pointer flex-col gap-0.5 py-2 hover:bg-muted/40"
                                        @click="
                                            openRow($event, document.url, true)
                                        "
                                    >
                                        <a
                                            :href="document.url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="min-w-0 font-medium wrap-anywhere text-primary"
                                        >
                                            {{ document.name }}
                                        </a>
                                        <span
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ sizeLabel(document.sizeBytes) }}
                                            ·
                                            {{ document.uploadedAt }}
                                        </span>
                                    </li>
                                </ul>
                            </div>
                            <div
                                class="rounded-[14px] bg-[#f8f9fc] px-3.5 py-3 dark:bg-white/5"
                            >
                                <h2 class="font-semibold">Payments</h2>
                                <p
                                    v-if="claim.payments.length === 0"
                                    class="mt-1 text-[12.5px] text-muted-foreground"
                                >
                                    No payment added. Payments are recorded
                                    after the Panel accepts the claim.
                                </p>
                                <ul v-else class="divide-y divide-border/60">
                                    <li
                                        v-for="(
                                            payment, index
                                        ) in claim.payments"
                                        :key="`${payment.receivedAt}-${index}`"
                                        class="flex flex-wrap justify-between gap-x-2 gap-y-0.5 py-2"
                                    >
                                        <span class="text-muted-foreground">{{
                                            payment.receivedAt
                                        }}</span>
                                        <strong
                                            class="font-semibold tabular-nums"
                                            :class="{
                                                'text-muted-foreground line-through':
                                                    payment.reversed,
                                            }"
                                            >{{
                                                myr(payment.amountSen)
                                            }}</strong
                                        >
                                        <p
                                            class="w-full text-xs text-muted-foreground"
                                        >
                                            <span
                                                class="min-w-0 wrap-anywhere"
                                                >{{
                                                    payment.reference ||
                                                    'No reference'
                                                }}</span
                                            >
                                            <template v-if="payment.reversed">
                                                <br />Reversed on
                                                {{ payment.reversedOn }}:
                                                {{ reversedNote }}
                                            </template>
                                        </p>
                                    </li>
                                </ul>
                            </div>
                            <div
                                class="rounded-[14px] bg-[#f8f9fc] px-3.5 py-3 dark:bg-white/5"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <h2 class="font-semibold">Remarks</h2>
                                    <button
                                        v-if="claim.canEditRemarks"
                                        type="button"
                                        class="font-semibold text-primary hover:text-primary/80 print:hidden"
                                        @click="openForm = 'remarks'"
                                    >
                                        Edit
                                    </button>
                                </div>
                                <p
                                    class="mt-1 text-[12.5px] wrap-anywhere"
                                    :class="
                                        claim.remarks
                                            ? ''
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ claim.remarks || 'No remarks.' }}
                                </p>
                            </div>
                        </div>
                    </section>
                    <PanelClaimVersions
                        v-if="claim.adjustmentClaim"
                        :claim="claim.adjustmentClaim"
                        :public-id="claim.publicId"
                        class="print:hidden"
                    />
                    <PanelAdjustmentPanel
                        v-if="panelAdjustment"
                        :adjustment="panelAdjustment"
                        :claim="claim.adjustmentClaim"
                        :can-claim-only="claim.canEditAmount"
                        class="print:hidden"
                        @claim-only="openForm = 'amount'"
                    />
                </div>

                <div class="min-w-0 space-y-4">
                    <section
                        aria-labelledby="h-claim-due"
                        data-testid="claim-hero"
                        class="space-y-3 rounded-[20px] bg-[linear-gradient(150deg,#0a66e4,#4b94ff)] p-5 text-white print:bg-none print:p-0 print:text-inherit"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <h2
                                id="h-claim-due"
                                class="text-[13px] text-white/85 print:text-inherit"
                            >
                                Amount due from Panel
                            </h2>
                            <StatusBadge :status="claim.status" />
                        </div>
                        <p
                            class="text-[30px] leading-none font-bold tabular-nums"
                        >
                            {{ myr(claim.amountDueSen) }}
                        </p>
                        <dl
                            aria-label="Claim amounts"
                            class="grid grid-cols-3 gap-1.5"
                        >
                            <div
                                v-for="[label, value] in [
                                    ['Claimed', myr(claim.claimAmountSen)],
                                    [
                                        'Accepted',
                                        claim.acceptedAmountSen === null
                                            ? '—'
                                            : myr(claim.acceptedAmountSen),
                                    ],
                                    ['Paid', myr(claim.paidAmountSen)],
                                ]"
                                :key="label"
                                class="min-w-0 rounded-[12px] bg-white/15 px-2.5 py-2"
                            >
                                <dt class="text-[12px] text-white/85">
                                    {{ label }}
                                </dt>
                                <dd
                                    class="text-[14px] font-semibold whitespace-nowrap tabular-nums"
                                >
                                    {{ value }}
                                </dd>
                            </div>
                        </dl>
                        <ClaimJourney
                            :status="claim.status"
                            inverse
                            class="print:hidden"
                        />
                    </section>

                    <section
                        v-if="steps.length > 0"
                        aria-label="Next step"
                        data-testid="claim-next-step"
                        class="grid gap-2 rounded-[20px] bg-card p-5 print:hidden"
                    >
                        <button
                            v-for="step in steps"
                            :key="step.key"
                            type="button"
                            class="inline-flex h-11 w-full items-center justify-center rounded-full font-semibold whitespace-nowrap"
                            :class="
                                step.key === primaryStep
                                    ? 'bg-[#0a66e4] text-white hover:bg-[#0a66e4]/90'
                                    : 'border bg-card hover:bg-muted'
                            "
                            :disabled="busy"
                            @click="openForm = step.key"
                        >
                            {{ step.label }}
                        </button>
                        <p class="pt-1 text-[12px] text-muted-foreground">
                            Submit this claim through the Panel’s portal; KPJaya
                            does not connect to Panel systems. Clinical notes
                            and diagnoses are not part of the claim.
                        </p>
                    </section>

                    <section
                        class="space-y-2 rounded-[20px] bg-card p-5 print:p-0"
                    >
                        <div class="flex items-center justify-between">
                            <h2 class="text-[16px] font-semibold">Logs</h2>
                            <button
                                type="button"
                                class="font-semibold text-primary hover:text-primary/80 print:hidden"
                                @click="openForm = 'note'"
                            >
                                + Add note
                            </button>
                        </div>
                        <ol data-testid="claim-logs">
                            <li
                                v-for="(event, index) in [
                                    ...claim.events,
                                ].reverse()"
                                :key="`${event.type}-${index}`"
                                class="relative ml-1.5 border-l-2 border-[#e8e8ec] pb-3 pl-4 before:absolute before:top-1 before:-left-[7px] before:size-3 before:rounded-full before:border-2 before:border-[#0a66e4] before:bg-card last:pb-0 dark:border-white/10"
                            >
                                <p class="font-medium">
                                    {{
                                        event.auto
                                            ? `Claim prepared automatically when the Panel bill was approved by ${event.approvedBy ?? 'Staff member'}`
                                            : eventTitle(event.type)
                                    }}<span
                                        v-if="event.note"
                                        class="wrap-anywhere"
                                        >: {{ event.note }}</span
                                    >
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ event.occurredAt }} · {{ event.actor }}
                                </p>
                                <p
                                    v-if="event.externalReference"
                                    class="text-xs wrap-anywhere text-muted-foreground"
                                >
                                    Portal reference:
                                    {{ event.externalReference }}
                                </p>
                                <p
                                    v-if="event.amountSen !== null"
                                    class="text-xs font-medium tabular-nums"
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

                    <section
                        v-if="issuedPacks"
                        class="rounded-[20px] bg-card p-5 print:hidden"
                    >
                        <IssuedPacksList
                            v-if="issuedPacks.length > 0"
                            :packs="issuedPacks"
                            :from-claim="claim.publicId"
                        />
                        <template v-else>
                            <h2 class="text-[16px] font-semibold">
                                Issued packs
                            </h2>
                            <p class="mt-1 text-muted-foreground">
                                No packs issued yet.
                            </p>
                        </template>
                    </section>
                </div>
            </div>
        </div>

        <footer
            class="sticky bottom-0 z-10 flex flex-wrap justify-end gap-2 border-t bg-card px-6 py-4 print:hidden"
        >
            <button
                v-if="claim.message"
                type="button"
                class="inline-flex h-10 items-center rounded-full border bg-card px-4 font-semibold hover:bg-muted"
                @click="copyMessage"
            >
                {{ messageCopied ? 'Message copied' : 'Copy message' }}
            </button>
            <button
                type="button"
                class="inline-flex h-10 items-center rounded-full border bg-card px-4 font-semibold hover:bg-muted"
                @click="copyLink"
            >
                {{ copied ? 'Link copied' : 'Copy link' }}
            </button>
            <button
                type="button"
                class="inline-flex h-10 items-center rounded-full border bg-card px-4 font-semibold hover:bg-muted"
                @click="printPack"
            >
                Download PDF
            </button>
            <Button
                as-child
                class="h-10 rounded-full px-4 font-semibold"
                data-testid="print-claim-pack"
            >
                <Link :href="packUrl">Print claim pack</Link>
            </Button>
        </footer>
    </main>

    <Dialog
        :open="openForm !== null"
        @update:open="!busy && !$event && closeForm()"
    >
        <DialogContent class="confirm-card form-card sm:max-w-[480px]">
            <DialogTitle>{{ openForm ? formTitles[openForm] : '' }}</DialogTitle
            ><ConfirmHero v-bind="formHero" />
            <form v-if="openForm === 'submit'" @submit.prevent="submit">
                <div class="form-panel">
                    <DialogDescription>
                        Submit the claim pack manually in the Panel portal, then
                        record the submission here.
                    </DialogDescription>
                    <label class="block space-y-1 text-sm">
                        <span class="font-medium"
                            >Panel portal reference (optional)</span
                        >
                        <Input v-model="submissionReference" maxlength="100" />
                    </label>
                    <p class="text-sm text-muted-foreground">
                        Submitted date will be today, {{ todayLabel }} (branch
                        time).
                    </p>
                    <p
                        v-if="error"
                        role="alert"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy"
                        @click="closeForm()"
                        >Cancel</Button
                    ><Button type="submit" :disabled="busy"
                        >Submit claim</Button
                    >
                </div>
            </form>

            <form
                v-else-if="openForm === 'query'"
                @submit.prevent="recordQuery"
            >
                <div class="form-panel">
                    <DialogDescription
                        >Claim {{ claim.claimNo }}</DialogDescription
                    >
                    <label class="block space-y-1 text-sm">
                        <span class="font-medium">Query details</span>
                        <Textarea
                            v-model="queryNote"
                            maxlength="500"
                            required
                            rows="3"
                        />
                    </label>
                    <label class="block space-y-1 text-sm">
                        <span class="font-medium"
                            >Panel portal reference (optional)</span
                        >
                        <Input v-model="queryReference" maxlength="100" />
                    </label>
                    <p
                        v-if="error"
                        role="alert"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy"
                        @click="closeForm()"
                        >Cancel</Button
                    ><Button type="submit" :disabled="busy">Save query</Button>
                </div>
            </form>

            <form
                v-else-if="openForm === 'decision'"
                @submit.prevent="recordDecision"
            >
                <div class="form-panel">
                    <DialogDescription
                        >Claim {{ claim.claimNo }} · claimed
                        {{ myr(claim.claimAmountSen) }}</DialogDescription
                    >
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
                            >Accepted amount (MYR; enter 0 if rejected)</span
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
                        <Input v-model="decisionReference" maxlength="100" />
                    </label>
                    <p
                        v-if="error"
                        role="alert"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy"
                        @click="closeForm()"
                        >Cancel</Button
                    ><Button type="submit" :disabled="busy"
                        >Save Panel decision</Button
                    >
                </div>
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
                v-else-if="openForm === 'remit'"
                @submit.prevent="recordPayment"
            >
                <div class="form-panel">
                    <DialogDescription>
                        Up to {{ myr(claim.outstandingSen) }} remains on the
                        accepted amount. Remittances do not create patient
                        receipts or change the Invoice.
                    </DialogDescription>
                    <label class="block space-y-1 text-sm">
                        <span class="font-medium">Amount received (MYR)</span>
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
                        <Input v-model="remittanceReference" maxlength="100" />
                    </label>
                    <p
                        v-if="error"
                        role="alert"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy"
                        @click="closeForm()"
                        >Cancel</Button
                    ><Button type="submit" :disabled="busy"
                        >Record remittance</Button
                    >
                </div>
            </form>

            <form v-else-if="openForm === 'amount'" @submit.prevent="adjust">
                <div class="form-panel">
                    <DialogDescription>
                        Starts from the approved Panel share. A change needs a
                        reason.
                    </DialogDescription>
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
                            Confirm {{ myr(Number(amountSen ?? '0')) }} exceeds
                            the invoice total. The excess will be shown as a
                            separate Panel claim adjustment and will not change
                            the invoice or approved allocation.
                        </span>
                    </label>
                    <p
                        v-if="error"
                        role="alert"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy"
                        @click="closeForm()"
                        >Cancel</Button
                    ><Button type="submit" :disabled="busy"
                        >Save claim amount</Button
                    >
                </div>
            </form>

            <form
                v-else-if="openForm === 'remarks'"
                @submit.prevent="saveRemarks"
            >
                <div class="form-panel">
                    <DialogDescription
                        >Claim {{ claim.claimNo }}</DialogDescription
                    >
                    <Textarea
                        v-model="remarksText"
                        maxlength="500"
                        rows="3"
                        aria-label="Remarks"
                    />
                    <p
                        v-if="error"
                        role="alert"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy"
                        @click="closeForm()"
                        >Cancel</Button
                    ><Button type="submit" :disabled="busy"
                        >Save remarks</Button
                    >
                </div>
            </form>

            <form v-else-if="openForm === 'note'" @submit.prevent="addNote">
                <div class="form-panel">
                    <DialogDescription
                        >Claim {{ claim.claimNo }}</DialogDescription
                    >
                    <Textarea
                        v-model="noteText"
                        maxlength="500"
                        required
                        rows="3"
                        aria-label="Note"
                    />
                    <p
                        v-if="error"
                        role="alert"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy"
                        @click="closeForm()"
                        >Cancel</Button
                    ><Button type="submit" :disabled="busy">Save note</Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
