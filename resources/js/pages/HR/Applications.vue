<script setup lang="ts">
// HR-13 /hr/applications (Director, HR Manager): applications from the public form, the open positions and the
// retention. HR-PLAN 15.2, with HR-17a's position types, form answers, phone screening and call checklist (HR-PLAN 19). Every CV open is recorded by the server before any byte is sent.
import { Head, Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import HiringSteps from '@/components/hr/applications/HiringSteps.vue';
import { nextStep } from '@/components/hr/applications/offer';
import OfferCard from '@/components/hr/applications/OfferCard.vue';
import OfferForm from '@/components/hr/applications/OfferForm.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyLine from '@/components/hr/policies/PolicyLine.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import MaskedValue, { ON_BLUE } from '@/components/hr/records/MaskedValue.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { OperationalTable } from '@/components/ui/table';

import { useApplicationsPage } from '@/composables/hr/useApplicationsPage';
import type { ApplicationsPageProps } from '@/composables/hr/useApplicationsPage';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_LINK,
    HR_NOTE,
    HR_ROW,
    HR_TABLE,
} from '@/lib/hr-ui';

const props = defineProps<ApplicationsPageProps>();

const {
    errors,
    failure,
    list,
    statusFilter,
    positionFilter,
    filter,
    pages,
    tone,
    interviewAction,
    interviewPost,
    extending,
    extendError,
    extendDeadline,
    showAll,
    viewing,
    offering,
    refreshViewing,
    offerBusy,
    recordOffer,
    moving,
    openApplication,
    screening,
    rejecting,
    recordPass,
    askReject,
    confirmReject,
    arrangedOutside,
    moveSteps,
    confirming,
    meeting,
    askConfirm,
    confirmInterview,
    askMove,
    move,
    label,
    positionForm,
    branchOptions,
    startAdd,
    startEdit,
    savePosition,
    checklist,
    editChecklist,
    saveChecklist,
    checklistDirty,
    retentionDirty,
    retention,
    editRetention,
    saveRetention,
    poolDays,
    editPoolDays,
    poolDaysDirty,
    savePoolDays,
    invitePick,
    inviting,
    inviteProcessing,
    askInvite,
    sendInvite,
    invitationLink,
    linkCopied,
    copyInvitationLink,
    accountAction,
    accountPost,
    locumConfirm,
    locumAnnounce,
    locumError,
    askLocumFile,
    makeLocumFile,
    DOCS_MAX,
    documentForm,
    documentPicker,
    documentFull,
    chooseDocument,
    uploadDocument,
    removingDocument,
    removeDocumentProcessing,
    removeDocument,
} = useApplicationsPage(props);

const SETTINGS = '/hr/applications?tab=settings';
const CARD = 'flex min-w-0 flex-col gap-3 p-[18px]';
const appPill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
const closingSteps = ['not_taken_forward', 'withdrawn', 'passed', 'failed'];
// The step's own buttons at the bottom; anything else is a quiet link above them (owner, 28 Dec 2026).
const footSteps = computed(() => {
    const steps = moveSteps.value;
    const screeningNow = viewing.value?.status === 'phone_screening';
    const result = steps.filter((s) => ['failed', 'passed'].includes(s.value));
    const main =
        screeningNow || result.length
            ? undefined
            : steps.find(
                  (s) =>
                      !closingSteps.includes(s.value) &&
                      !arrangedOutside(s.value),
              );

    return {
        main,
        result: result.sort((a) => (a.value === 'failed' ? -1 : 1)),
        close: result.length
            ? undefined
            : steps.find((s) => s.value === 'not_taken_forward'),
        rest: steps.filter(
            (s) =>
                s !== main &&
                !result.includes(s) &&
                (screeningNow || s.value !== 'not_taken_forward'),
        ),
    };
});
// ---- One application: the current step, the application and what happened before (owner pick A, 29 Dec 2026) ----
const PART_TITLE = 'text-[15px] font-semibold';
const parts = computed(() => [
    ...(!viewing.value?.purged &&
    ['phone_screening', 'scheduling', 'interview', 'passed'].includes(
        viewing.value?.status ?? '',
    )
        ? [{ value: 'current', label: 'Current step' }]
        : []),
    { value: 'application', label: 'Application' },
    { value: 'history', label: 'History' },
]);
const part = ref('application');
const picked = ref('');
watch(
    () => viewing.value?.id,
    () => {
        part.value = parts.value[0].value;
        picked.value = '';
    },
    { immediate: true },
);
// A refused form shows its message, so its tab comes back.
watch(errors, (now) => {
    if (Object.keys(now).length) {
        part.value = parts.value[0].value;
    }
});
const openPicks = computed(
    () =>
        !viewing.value?.interview?.confirmed &&
        Boolean(
            viewing.value?.interview?.picks.some((p) => !p.taken && !p.past),
        ),
);
const chosenPick = computed(() =>
    viewing.value?.interview?.picks.find((p) => p.start === picked.value),
);
// The account of a candidate who passed: a locum file for a Locum position, else a staff account.
const accountStep = computed(() => {
    const a = viewing.value;

    return !a ||
        a.purged ||
        a.status !== 'passed' ||
        a.locumHire ||
        ['open', 'done'].includes(a.accountRequest?.status ?? '')
        ? ''
        : a.type === 'locum'
          ? 'Make the locum file and ask for a sign-in'
          : 'Ask for a staff account';
});
const askAccount = () => {
    if (viewing.value?.type === 'locum') {
        askLocumFile();
    } else if (viewing.value) {
        accountPost(
            `/hr/applications/${viewing.value.id}/account-request`,
            viewing.value.lockVersion,
        );
    }
};
const offerMain = computed(() => {
    const a = viewing.value;

    if (!a || a.purged || !accountStep.value) {
        return '';
    }

    return !a.offer
        ? 'issue'
        : a.offer.reply === 'accepted'
          ? 'account'
          : a.offer.reply
            ? ''
            : 'reply';
});
const accountMain = computed(() => offerMain.value === 'account');
const checklistCount = computed(
    () => checklist.text.split('\n').filter((line) => line.trim()).length,
);
// One line under Open applications on HR Policies; the daily page says the same in its blue card.
const formLine = computed(() => {
    const { form, email } = props.applications;

    return dots(
        form.state === 'on'
            ? form.url
            : form.state === 'needs_retention'
              ? 'Set how long applications are kept first'
              : 'Waiting for the privacy notice to be approved',
        form.state === 'on' && `privacy notice ${form.privacyNoticeVersion}`,
        email.enabled ? 'hiring email on' : 'hiring email off',
        email.enabled && !email.mailbox && 'no hiring mailbox set',
    );
});
// One line each on HR Policies; a first or shorter period waits a few days (owner, 28 Dec 2026: fewer words).
const period = (
    days: number | null | undefined,
    pending: { from: string; days: number | null } | null | undefined,
    none: string,
) => {
    const text = (n: number | null | undefined) =>
        n == null ? none : `${n} days after it closes`;

    return dots(
        text(days),
        pending && `from ${pending.from}: ${text(pending.days)}`,
    );
};
const keptLine = computed(() =>
    period(
        props.applications.settings?.retentionDays,
        props.applications.settings?.pending,
        'Not set, all are kept',
    ),
);
const poolLine = computed(() =>
    period(
        props.applications.pool.days,
        props.applications.pool.pending,
        'Not set, no pool',
    ),
);
const checklistLine = computed(() => {
    const n = props.applications.checklist.items.length;

    return n === 0
        ? 'No questions yet'
        : n === 1
          ? '1 question'
          : `${n} questions`;
});
const positionChips = computed(() =>
    [
        props.applications.options.types.find(
            (t) => t.value === positionForm.type,
        )?.label ?? '',
        branchOptions.value.find(
            (b) => String(b.value) === positionForm.branchId,
        )?.label ?? '',
        positionForm.isOpen ? 'Shows on the public form' : 'Closed',
    ].filter(Boolean),
);

// ---- The list: the steps as pills, the finished ones and the position under Filters ----
const PILLS = [
    ['open', 'Open'],
    ['action', 'Action required'],
    ['new', 'New'],
    ['phone_screening', 'Phone screening'],
    ['scheduling', 'Scheduling'],
    ['interview', 'Interview'],
    ['passed', 'Passed'],
    ['closed', 'Closed'],
];
const pills = computed(() =>
    PILLS.map(([value, name]) => ({
        value,
        label: name,
        count: list.value?.counts[value] || undefined,
        due: value === 'action',
    })),
);
const inPills = computed(() =>
    PILLS.some(([value]) => value === list.value?.filters.status),
);
const pillShown = computed(() =>
    list.value?.filters.focus
        ? ''
        : inPills.value
          ? (list.value?.filters.status ?? '')
          : 'closed',
);
const filterCount = computed(
    () =>
        Number(!inPills.value) + Number(Boolean(list.value?.filters.position)),
);
const filters = reactive({ open: false, status: '', position: '' });
const openFilters = () =>
    Object.assign(filters, {
        open: true,
        status: list.value?.filters.status ?? 'open',
        position: list.value?.filters.position || 'all',
    });
</script>

<template>
    <Head
        :title="
            applications.tab === 'settings' ? 'HR Policies' : 'Job applications'
        "
    />
    <!-- Hiring settings, a page of HR Policies -->
    <template v-if="applications.tab === 'settings'">
        <HrPolicies section="applications" />
        <div
            class="flex min-w-0 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
            data-test="applications-settings"
        >
            <ErrorState
                v-if="failure && !positionForm.open"
                :message="failure"
            />
            <section :class="HR_CARD" class="px-4 py-1">
                <PolicyLine
                    title="Public application form"
                    :value="formLine"
                    data-test="hiring-state"
                >
                    <span
                        :class="
                            applications.form.state === 'on'
                                ? HR_CHIP.green
                                : HR_CHIP.grey
                        "
                        >{{
                            applications.form.state === 'on' ? 'On' : 'Off'
                        }}</span
                    >
                </PolicyLine>
                <PolicyLine
                    title="How long applications are kept"
                    :value="keptLine"
                    data-test="retention-settings"
                >
                    <Button
                        variant="outline"
                        :class="HR_ROW"
                        aria-label="Change: How long applications are kept"
                        @click="editRetention"
                        >Change</Button
                    >
                </PolicyLine>
                <PolicyLine
                    title="Talent pool"
                    :value="poolLine"
                    data-test="pool-settings"
                >
                    <Button
                        variant="outline"
                        :class="HR_ROW"
                        aria-label="Change: How long the talent pool keeps a candidate"
                        @click="editPoolDays"
                        >Change</Button
                    >
                </PolicyLine>
                <PolicyLine
                    title="Phone screening checklist"
                    :value="checklistLine"
                    data-test="screening-checklist"
                >
                    <Button
                        variant="outline"
                        :class="HR_ROW"
                        aria-label="Change the phone screening checklist"
                        @click="editChecklist"
                        >Change</Button
                    >
                </PolicyLine>
            </section>
            <PolicyCard
                title="Interview documents"
                sub="PDFs a candidate can download once their interview is confirmed."
                data-test="interview-documents"
            >
                <template #actions
                    ><Button
                        class="min-h-11 sm:min-h-9"
                        @click="documentForm.open = true"
                        >Add a document</Button
                    ></template
                >
                <PolicyTable
                    caption="Interview documents"
                    :heads="['Position type', 'Document', '']"
                    :widths="['w-[26%] max-sm:w-[34%]', '', 'w-24']"
                >
                    <template
                        v-for="group in applications.interviewDocuments"
                        :key="group.type"
                    >
                        <tr v-if="!group.documents.length">
                            <th scope="row">
                                {{ group.label }} · 0 of {{ DOCS_MAX }}
                            </th>
                            <td>None yet.</td>
                            <td></td>
                        </tr>
                        <tr v-for="(doc, i) in group.documents" :key="doc.id">
                            <th scope="row">
                                <span :class="i > 0 ? 'sr-only' : ''"
                                    >{{ group.label }} ·
                                    {{ group.documents.length }} of
                                    {{ DOCS_MAX }}</span
                                >
                            </th>
                            <td>
                                <a
                                    :href="`/hr/applications/interview-documents/${doc.id}`"
                                    class="font-medium underline-offset-4 hover:underline"
                                    >{{ doc.title }}</a
                                ><span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >PDF · {{ doc.size }} · added
                                    {{ doc.uploadedOn }} by
                                    {{ doc.uploadedBy }} · downloaded by
                                    {{ doc.candidates }}
                                    {{
                                        doc.candidates === 1
                                            ? 'candidate'
                                            : 'candidates'
                                    }}</span
                                >
                            </td>
                            <td>
                                <Button
                                    type="button"
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`Remove ${doc.title}`"
                                    data-test="interview-document-remove"
                                    @click="
                                        removingDocument = {
                                            id: doc.id,
                                            title: doc.title,
                                            lockVersion: doc.lockVersion,
                                        }
                                    "
                                >
                                    Remove
                                </Button>
                            </td>
                        </tr>
                    </template>
                </PolicyTable>
            </PolicyCard>
        </div>
        <HrFormDialog
            v-model:open="retention.open"
            title="How long applications are kept"
            :description="`Days before the applicant's details and CV are deleted, counted from when the application closed, or from when it was sent if nobody closed it. Leave it empty to keep applications. A first or shorter period waits ${applications.options.graceDays} days, so a mistake can be undone.`"
            :hero="{
                label: 'Days after closing',
                value: retention.days.trim()
                    ? `${retention.days.trim()} days`
                    : 'Not set',
                detail: `Now: ${applications.settings.retentionDays === null ? 'not set' : `${applications.settings.retentionDays} days`}`,
            }"
            width="sm:max-w-[480px]"
            data-test="retention-sheet"
        >
            <form
                id="retention-form"
                class="grid gap-1.5"
                @submit.prevent="saveRetention"
            >
                <Label for="retention-days">Days after closing</Label>
                <Input
                    id="retention-days"
                    v-model="retention.days"
                    inputmode="numeric"
                    class="max-lg:min-h-11"
                    :aria-invalid="errors.retention_days ? 'true' : undefined"
                    aria-describedby="retention-days-error"
                />
                <InputError
                    id="retention-days-error"
                    :message="errors.retention_days"
                />
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="retention.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="retention-form"
                    :disabled="!retentionDirty || retention.processing"
                    data-test="retention-save"
                    >{{ retention.processing ? 'Saving…' : 'Save' }}</Button
                >
            </template>
        </HrFormDialog>
        <HrFormDialog
            v-model:open="poolDays.open"
            title="How long the talent pool keeps a candidate"
            :description="`A Passed or Failed candidate who ticked the talent-pool box is kept this many days and can be invited again. Leave it empty for no pool. A first or shorter period waits ${applications.options.graceDays} days, so a mistake can be undone.`"
            :hero="{
                label: 'Days after closing',
                value: poolDays.days.trim()
                    ? `${poolDays.days.trim()} days`
                    : 'Not set',
                detail: `Now: ${applications.pool.days === null ? 'not set' : `${applications.pool.days} days`}`,
            }"
            width="sm:max-w-[480px]"
            data-test="pool-days-sheet"
        >
            <form
                id="pool-days-form"
                class="grid gap-1.5"
                @submit.prevent="savePoolDays"
            >
                <Label for="pool-days">Days after closing</Label>
                <Input
                    id="pool-days"
                    v-model="poolDays.days"
                    inputmode="numeric"
                    class="max-lg:min-h-11"
                    :aria-invalid="errors.pool_days ? 'true' : undefined"
                    aria-describedby="pool-days-error"
                />
                <InputError id="pool-days-error" :message="errors.pool_days" />
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="poolDays.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="pool-days-form"
                    :disabled="!poolDaysDirty || poolDays.processing"
                    data-test="pool-days-save"
                    >{{ poolDays.processing ? 'Saving…' : 'Save' }}</Button
                >
            </template>
        </HrFormDialog>
        <HrFormDialog
            v-model:open="checklist.open"
            title="Phone screening checklist"
            description="One question per line, up to 15. Each save is a new version."
            :hero="{
                label: 'Checklist',
                value: `${checklistCount} ${checklistCount === 1 ? 'question' : 'questions'}`,
            }"
            data-test="checklist-sheet"
        >
            <form
                id="checklist-form"
                class="grid gap-1.5"
                @submit.prevent="saveChecklist"
            >
                <Label for="checklist-items">Questions</Label>
                <textarea
                    id="checklist-items"
                    v-model="checklist.text"
                    rows="8"
                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none aria-[invalid=true]:border-destructive"
                    placeholder="For example: Speaks clearly and politely"
                    :aria-invalid="errors.items ? 'true' : undefined"
                    aria-describedby="checklist-items-error"
                ></textarea>
                <InputError
                    id="checklist-items-error"
                    :message="errors.items"
                />
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="checklist.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="checklist-form"
                    :disabled="!checklistDirty || checklist.processing"
                    data-test="checklist-save"
                    >{{ checklist.processing ? 'Saving…' : 'Save' }}</Button
                >
            </template>
        </HrFormDialog>
        <HrFormDialog
            v-model:open="documentForm.open"
            title="Add a document"
            :description="`Up to ${DOCS_MAX} PDFs for each position type, 10 MB each. Do not upload anything with a person's private details.`"
            :hero="{
                label: 'Interview document',
                value: documentForm.title.trim() || 'New document',
                detail: applications.options.types.find(
                    (t) => t.value === documentForm.type,
                )?.label,
            }"
            width="sm:max-w-[520px]"
            data-test="document-sheet"
        >
            <form
                id="document-form"
                class="grid gap-4"
                data-test="interview-document-add"
                @submit.prevent="uploadDocument"
            >
                <div class="flex flex-col gap-1.5">
                    <Label id="interview-doc-type-label">Position type</Label>
                    <OperationalSelect
                        v-model="documentForm.type"
                        :options="applications.options.types"
                        label="Position type"
                        labelledby="interview-doc-type-label"
                        trigger-class="max-lg:min-h-11"
                    />
                    <InputError :message="errors.position_type" />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label for="interview-doc-title">Title</Label>
                    <Input
                        id="interview-doc-title"
                        v-model="documentForm.title"
                        maxlength="80"
                        class="max-lg:min-h-11"
                        placeholder="For example: Clinic induction booklet"
                        :aria-invalid="errors.title ? 'true' : undefined"
                        aria-describedby="interview-doc-title-error"
                    />
                    <InputError
                        id="interview-doc-title-error"
                        :message="errors.title"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label for="interview-doc-file">PDF</Label>
                    <FileChooseButton
                        id="interview-doc-file"
                        ref="documentPicker"
                        accept="application/pdf,.pdf"
                        :label="
                            documentForm.file
                                ? 'Choose another PDF'
                                : 'Choose PDF'
                        "
                        :status="
                            documentForm.file
                                ? documentForm.file.name
                                : 'No PDF chosen'
                        "
                        status-id="interview-doc-file-status"
                        :disabled="documentForm.processing"
                        aria-describedby="interview-doc-file-error"
                        @change="chooseDocument"
                    />
                    <InputError
                        id="interview-doc-file-error"
                        :message="errors.file"
                    />
                </div>
                <p
                    v-if="documentFull"
                    class="text-sm text-muted-foreground"
                    data-test="interview-document-full"
                >
                    This position type has {{ DOCS_MAX }} documents. Remove one
                    to add another.
                </p>
            </form>
            <p
                v-if="
                    !documentFull &&
                    (!documentForm.file || documentForm.title.trim().length < 3)
                "
                class="text-xs text-muted-foreground"
                data-test="interview-document-why"
            >
                Choose a PDF and give it a title first.
            </p>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="documentForm.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="document-form"
                    :disabled="
                        documentForm.processing ||
                        documentFull ||
                        !documentForm.file ||
                        documentForm.title.trim().length < 3
                    "
                    data-test="interview-document-upload"
                    >{{
                        documentForm.processing ? 'Adding…' : 'Add document'
                    }}</Button
                >
            </template>
        </HrFormDialog>
        <OperationalConfirmDialog
            :open="removingDocument !== null"
            title="Remove this document?"
            description="Candidates can no longer download it, and its file is deleted. The record that it existed and who downloaded it is kept."
            :hero="{
                label: 'Document',
                value: removingDocument?.title,
                detail: 'Interview document',
            }"
            confirm-label="Remove document"
            cancel-label="Keep document"
            destructive
            :processing="removeDocumentProcessing"
            :error="errors.document"
            @update:open="(open) => !open && (removingDocument = null)"
            @confirm="removeDocument"
        />
    </template>
    <div
        v-else
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-applications"
    >
        <header class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1
                        class="text-[26px] leading-tight font-bold tracking-[-0.02em]"
                    >
                        Job applications
                    </h1>
                    <p class="text-[13px] text-muted-foreground">
                        Applications from the public form, interviews and
                        offers.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        v-if="applications.form.state === 'on'"
                        :href="SETTINGS"
                        class="inline-flex min-h-11 items-center gap-2 text-[13px] text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-9"
                        aria-label="Job application settings"
                    >
                        <span :class="HR_CHIP.green">Public form on</span>
                        <span data-test="hiring-email-state">{{
                            applications.email.enabled
                                ? 'Hiring email on'
                                : 'Hiring email off'
                        }}</span>
                    </Link>
                    <Button
                        v-if="applications.tabs.includes('positions')"
                        class="min-h-11 sm:min-h-9"
                        data-test="position-add"
                        @click="startAdd"
                        >Add position</Button
                    >
                </div>
            </div>
            <HrHubTabs
                hub="people"
                current="applications"
                :section="applications.tab"
            />
        </header>
        <div
            class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 md:px-5 lg:px-7"
        >
            <ErrorState
                v-if="failure && !viewing && !positionForm.open && !inviting"
                :message="failure"
            />
            <p
                v-if="applications.form.state !== 'on'"
                :class="HR_NOTE"
                data-test="applications-form-state"
            >
                <!-- prettier-ignore -->
                <template v-if="applications.form.state === 'needs_retention'">
                    The public form is <strong>off</strong> until you set how long
                    applications are kept.
                </template>
                <template v-else>
                    The public form is <strong>off</strong> until the privacy
                    notice is approved.
                </template>
                <Link :href="SETTINGS" :class="HR_LINK.blue" class="ml-1"
                    >Open settings</Link
                >
            </p>

            <!-- Applications -->
            <template v-if="applications.tab === 'applications' && list">
                <p
                    v-if="applications.needsYou.noWorkingDays"
                    class="flex flex-wrap items-center gap-x-3 rounded-[14px] bg-warning-wash px-4 py-2 text-[13.5px]"
                    data-test="needs-you-no-working-days"
                >
                    A branch has no working days set, so its applications are
                    never closed automatically.
                    <Link
                        href="/hr/leave?tab=settings"
                        :class="HR_LINK.blue"
                        class="ml-auto"
                        >Set working days</Link
                    >
                </p>
                <section
                    :class="[HR_CARD, CARD]"
                    aria-label="Applications"
                    data-test="applications-list"
                >
                    <div class="flex items-center gap-3 max-lg:flex-wrap">
                        <PolicyTabs
                            :model-value="pillShown"
                            :options="pills"
                            class="lg:[&>button]:px-2.5"
                            label="Applications by step"
                            remember="hr-applications-step"
                            @update:model-value="(v) => filter({ status: v })"
                        />
                        <Button
                            :variant="filterCount ? 'default' : 'outline'"
                            class="ml-auto min-h-11 sm:min-h-9"
                            data-test="applications-filter"
                            @click="openFilters"
                            >{{
                                filterCount
                                    ? `Filters · ${filterCount}`
                                    : 'Filters'
                            }}</Button
                        >
                    </div>
                    <p
                        v-if="list.filters.focus"
                        class="flex flex-wrap items-center gap-2 text-[13px]"
                        data-test="applications-focus"
                    >
                        Showing one application.
                        <button
                            type="button"
                            :class="HR_LINK.blue"
                            @click="showAll"
                        >
                            Show all open applications
                        </button>
                    </p>
                    <EmptyState
                        v-if="!list.rows.length"
                        title="No applications here."
                        :description="
                            applications.form.state === 'on'
                                ? 'Applications sent from the public form appear here.'
                                : 'The public form is off, so no applications arrive yet.'
                        "
                    />
                    <OperationalTable
                        v-else
                        label="Applications"
                        :columns="5"
                        fit
                        min-width="820px"
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Applicant</th>
                                <th scope="col">Received</th>
                                <th scope="col">Step</th>
                                <th scope="col">Next action</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="row in list.rows"
                                :key="row.id"
                                class="cursor-pointer"
                                data-test="application-row"
                                @click="openApplication(row)"
                            >
                                <td>
                                    <span class="font-semibold break-words">{{
                                        row.purged
                                            ? 'Details deleted'
                                            : row.name
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ row.position }}</span
                                    >
                                </td>
                                <td class="tabular-nums xl:whitespace-nowrap">
                                    {{ row.submittedAt }}
                                </td>
                                <td>
                                    <span :class="HR_CHIP[tone(row.status)]">{{
                                        row.statusLabel
                                    }}</span>
                                </td>
                                <td
                                    :class="
                                        nextStep(row).due
                                            ? 'font-semibold text-warning'
                                            : 'text-muted-foreground'
                                    "
                                    data-test="application-next"
                                >
                                    {{ nextStep(row).text }}
                                </td>
                                <td class="text-right">
                                    <Button
                                        variant="outline"
                                        :class="HR_ROW"
                                        :aria-label="`Open the application from ${row.purged ? 'a deleted applicant' : row.name}`"
                                        data-test="application-open"
                                        @click.stop="openApplication(row)"
                                        >Open</Button
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                    <nav
                        v-if="pages > 1"
                        class="flex items-center justify-between gap-2 text-[13px]"
                        aria-label="Application pages"
                    >
                        <Button
                            variant="outline"
                            :class="HR_ROW"
                            :disabled="list.page <= 1"
                            @click="filter({ page: list.page - 1 })"
                            >Previous</Button
                        >
                        <span class="tabular-nums"
                            >Page {{ list.page }} of {{ pages }} ·
                            {{ list.total }} applications</span
                        >
                        <Button
                            variant="outline"
                            :class="HR_ROW"
                            :disabled="list.page >= pages"
                            @click="filter({ page: list.page + 1 })"
                            >Next</Button
                        >
                    </nav>
                </section>
            </template>

            <!-- Positions -->
            <section
                v-if="applications.tab === 'positions'"
                :class="[HR_CARD, CARD]"
                aria-label="Positions"
                data-test="positions"
            >
                <EmptyState
                    v-if="!applications.positions.length"
                    title="No positions yet."
                    description="Add the positions you are hiring for. Only open positions show on the public form."
                />
                <OperationalTable
                    v-else
                    label="Positions"
                    :columns="6"
                    fit
                    min-width="760px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Position</th>
                            <th scope="col">Branch</th>
                            <th scope="col" class="text-right">
                                Open applications
                            </th>
                            <th scope="col" class="text-right">
                                All applications
                            </th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="position in applications.positions"
                            :key="position.id"
                            class="cursor-pointer"
                            data-test="position-row"
                            @click="startEdit(position)"
                        >
                            <td>
                                <span class="font-semibold break-words">{{
                                    position.title
                                }}</span>
                                <!-- A position is often named after its kind. -->
                                <span
                                    v-if="position.typeLabel !== position.title"
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ position.typeLabel }}</span
                                >
                            </td>
                            <td>{{ position.branch ?? 'Any branch' }}</td>
                            <td class="text-right tabular-nums">
                                {{ position.openApplications || '–' }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ position.applications || '–' }}
                            </td>
                            <td>
                                <span
                                    :class="
                                        HR_CHIP[
                                            position.isOpen ? 'green' : 'grey'
                                        ]
                                    "
                                    >{{
                                        position.isOpen ? 'Open' : 'Closed'
                                    }}</span
                                >
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`Edit ${position.title}`"
                                    data-test="position-edit"
                                    @click.stop="startEdit(position)"
                                    >Edit</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>

            <!-- Talent pool (HR-17e) -->
            <template v-if="applications.tab === 'pool'">
                <section
                    v-if="invitationLink"
                    :class="[HR_CARD, CARD]"
                    aria-label="New private link"
                    data-test="pool-invitation-link"
                >
                    <p class="text-[13.5px]">
                        <strong
                            >The candidate's new private link, shown
                            once.</strong
                        >
                        {{
                            applications.email.enabled
                                ? 'It was also emailed to them.'
                                : 'Hiring email is off, so pass it on yourself, by phone or WhatsApp.'
                        }}
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <Input
                            :model-value="invitationLink"
                            readonly
                            aria-label="New private link"
                            class="min-w-0 flex-1 max-lg:min-h-11"
                        />
                        <Button
                            variant="outline"
                            class="max-lg:min-h-11"
                            @click="copyInvitationLink"
                            >Copy</Button
                        >
                    </div>
                    <p
                        v-if="linkCopied"
                        role="status"
                        class="text-[13px] text-muted-foreground"
                    >
                        {{
                            linkCopied === 'copied'
                                ? 'Copied.'
                                : 'Copy did not work here. The link is selected: copy it by hand.'
                        }}
                    </p>
                </section>
                <section
                    :class="[HR_CARD, CARD]"
                    aria-label="Talent pool"
                    data-test="talent-pool"
                >
                    <EmptyState
                        v-if="applications.pool.days === null"
                        title="No talent pool period set"
                        description="Until a period is set in HR Policies, nobody is kept in the pool beyond the usual retention."
                    />
                    <EmptyState
                        v-else-if="applications.pool.members.length === 0"
                        title="Nobody in the talent pool"
                        description="Candidates who agreed to be kept for future openings appear here once their application closes."
                    />
                    <OperationalTable
                        v-else
                        label="Talent pool"
                        :columns="5"
                        fit
                        min-width="760px"
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Candidate</th>
                                <th scope="col">Result</th>
                                <th scope="col">Kept until</th>
                                <th scope="col">Invited to</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="member in applications.pool.members"
                                :key="member.id"
                                data-test="pool-member"
                            >
                                <td>
                                    <span class="font-semibold break-words">{{
                                        member.name
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ member.position }}</span
                                    >
                                </td>
                                <td>
                                    <span
                                        :class="HR_CHIP[tone(member.result)]"
                                        >{{ member.resultLabel }}</span
                                    >
                                    <span
                                        class="ml-2 text-[12.5px] text-muted-foreground tabular-nums"
                                        >{{ member.closedOn }}</span
                                    >
                                </td>
                                <td class="tabular-nums xl:whitespace-nowrap">
                                    {{ member.until }}
                                </td>
                                <td>
                                    {{ member.invitedTo.join(', ') || '–' }}
                                </td>
                                <td class="text-right">
                                    <Button
                                        v-if="member.positions.length"
                                        variant="outline"
                                        :class="HR_ROW"
                                        :aria-label="`Invite ${member.name}`"
                                        data-test="pool-invite"
                                        @click="askInvite(member)"
                                        >Invite</Button
                                    >
                                    <span
                                        v-else
                                        class="text-[12.5px] text-muted-foreground"
                                        >No open position of this type</span
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </section>
            </template>
        </div>

        <!-- Filters: the finished steps and the position -->
        <HrFormDialog
            v-model:open="filters.open"
            title="Filter applications"
            :hero="{
                label: 'Applications',
                value: statusFilter.find((o) => o.value === filters.status)
                    ?.label,
                detail: positionFilter.find((o) => o.value === filters.position)
                    ?.label,
            }"
            width="sm:max-w-[480px]"
            data-test="applications-filters"
        >
            <div class="flex flex-col gap-1.5">
                <Label id="filter-status-label">Step</Label>
                <OperationalSelect
                    v-model="filters.status"
                    :options="statusFilter"
                    label="Step"
                    labelledby="filter-status-label"
                    trigger-class="max-lg:min-h-11"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label id="filter-position-label">Position</Label>
                <OperationalSelect
                    v-model="filters.position"
                    :options="positionFilter"
                    label="Position"
                    labelledby="filter-position-label"
                    trigger-class="max-lg:min-h-11"
                />
            </div>
            <template #foot>
                <Button
                    variant="outline"
                    @click="filter({ status: 'open', position: 'all' })"
                    >Clear</Button
                >
                <Button
                    data-test="applications-filter-apply"
                    @click="
                        filter({
                            status: filters.status,
                            position: filters.position,
                        })
                    "
                    >Apply</Button
                >
            </template>
        </HrFormDialog>

        <!-- One application: one job at a time (owner pick A, 29 Dec 2026) -->
        <HrFormDialog
            :open="viewing !== null && !offering"
            title="Application details"
            :hero="{
                label: viewing?.position ?? '',
                value: viewing?.purged
                    ? 'Details deleted'
                    : (viewing?.name ?? ''),
                detail: dots(
                    viewing?.statusLabel,
                    viewing?.closedAt
                        ? `closed ${viewing.closedAt}`
                        : `received ${viewing?.submittedAt}`,
                ),
            }"
            width="sm:max-w-[680px]"
            data-test="application-sheet"
            @update:open="(open) => !open && (viewing = null)"
        >
            <template v-if="viewing && !viewing.purged" #hero>
                <div class="mt-2.5 flex flex-wrap items-start gap-2">
                    <MaskedValue
                        v-if="viewing.phoneMask"
                        compact
                        label="Phone"
                        field="phone"
                        :mask="viewing.phoneMask"
                        :last4="
                            viewing.phoneMask.includes(' ')
                                ? viewing.phoneMask.slice(-4)
                                : null
                        "
                        worker-id=""
                        show-field="phone"
                        :url="`/hr/applications/${viewing.id}/show-contact`"
                        :reset-key="viewing.id"
                    />
                    <MaskedValue
                        v-if="viewing.emailMask"
                        compact
                        label="Email"
                        field="email"
                        :mask="viewing.emailMask"
                        worker-id=""
                        show-field="email"
                        :url="`/hr/applications/${viewing.id}/show-contact`"
                        :reset-key="viewing.id"
                    />
                    <a
                        v-if="viewing.hasCv"
                        :href="`/hr/applications/${viewing.id}/cv`"
                        :class="ON_BLUE"
                        :aria-label="`Open CV (PDF, ${viewing.cvKb} KB)`"
                        data-test="application-cv"
                        >Open CV</a
                    >
                </div>
            </template>
            <template v-if="viewing" #top>
                <ErrorState
                    v-if="(errors.to || failure) && !locumConfirm"
                    :message="errors.to ?? failure ?? ''"
                />
                <HiringSteps v-if="!viewing.purged" :application="viewing" />
                <div
                    role="group"
                    aria-label="Application details"
                    class="relative flex w-full gap-0.5 rounded-full bg-muted p-[3px]"
                    data-test="application-parts"
                >
                    <SlidingPill />
                    <Button
                        v-for="t in parts"
                        :key="t.value"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="min-h-11 flex-1 rounded-full sm:min-h-8"
                        :class="appPill(part === t.value)"
                        :aria-pressed="part === t.value"
                        :data-test="`application-part-${t.value}`"
                        @click="part = t.value"
                        >{{ t.label }}</Button
                    >
                </div>
                <!-- HR-17c follow-up (b): HR gives more time; the count restarts from today. -->
                <div
                    v-if="viewing.autoRejectOn"
                    class="flex flex-wrap items-center justify-between gap-x-4 rounded-[12px] px-3.5 py-1 text-[13px]"
                    :class="
                        viewing.autoRejectSoon
                            ? 'bg-warning-wash text-warning'
                            : 'bg-card text-muted-foreground'
                    "
                >
                    <p
                        class="py-1"
                        :role="viewing.autoRejectSoon ? 'status' : undefined"
                        data-test="application-auto-reject"
                    >
                        {{
                            viewing.status === 'scheduling'
                                ? 'If the candidate does not choose times, closes'
                                : 'Closes'
                        }}
                        automatically on {{ viewing.autoRejectOn }} and the
                        candidate is told
                    </p>
                    <button
                        type="button"
                        :class="HR_LINK.blue"
                        class="min-h-11 disabled:opacity-50 sm:min-h-8"
                        :disabled="
                            extending ||
                            viewing.extensionsUsed >= viewing.extensionsMax
                        "
                        aria-describedby="application-extend-help"
                        data-test="application-extend"
                        @click="extendDeadline"
                    >
                        Give {{ viewing.extendDays }} more working days
                    </button>
                    <p
                        id="application-extend-help"
                        :class="
                            viewing.extensionsUsed < viewing.extensionsMax
                                ? 'sr-only'
                                : 'w-full pb-1'
                        "
                        data-test="application-extend-help"
                    >
                        <template
                            v-if="
                                viewing.extensionsUsed >= viewing.extensionsMax
                            "
                            >More time has been given
                            {{ viewing.extensionsMax }} times in this stage. For
                            a real exception, ask the Director.</template
                        >
                        <template v-else
                            >KPJaya closes this application on
                            {{ viewing.autoRejectOn }} and lets the candidate
                            know it was not successful.
                            {{ viewing.extensionsUsed }} of
                            {{ viewing.extensionsMax }} extensions used. The 3
                            working days count again from today. Nothing is sent
                            to the candidate.</template
                        >
                    </p>
                    <InputError :message="extendError" />
                </div>
            </template>

            <template v-if="viewing">
                <!-- Kept in place behind the other tabs, so a half-filled phone call is not lost. -->
                <div
                    v-if="parts[0].value === 'current'"
                    v-show="part === 'current'"
                    class="flex flex-col gap-4"
                >
                    <!-- HR-17c: the candidate's times at Scheduling, the confirmed interview at Interview. -->
                    <section
                        v-if="viewing.interview"
                        class="flex flex-col gap-3"
                        aria-labelledby="interview-title"
                        data-test="application-interview"
                    >
                        <div class="flex items-baseline justify-between gap-3">
                            <h3 id="interview-title" :class="PART_TITLE">
                                {{
                                    viewing.interview.confirmed
                                        ? 'Interview confirmed'
                                        : viewing.interview.picks.length
                                          ? 'Choose the interview time'
                                          : 'Interview time'
                                }}
                            </h3>
                            <span class="text-muted-foreground">{{
                                viewing.interview.branch
                            }}</span>
                        </div>
                        <template v-if="viewing.interview.confirmed">
                            <p class="text-[19px] font-semibold">
                                {{ viewing.interview.confirmed }}
                            </p>
                            <p
                                v-if="viewing.interview.online"
                                class="text-sm break-all"
                                data-test="interview-online"
                            >
                                Online:
                                <a
                                    :href="
                                        viewing.interview.videoLink ?? undefined
                                    "
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="underline underline-offset-2"
                                    >{{ viewing.interview.videoLink }}</a
                                >
                            </p>
                            <div
                                v-if="viewing.interview.documents?.length"
                                class="flex flex-col gap-1"
                                data-test="interview-downloads"
                            >
                                <h4 class="font-semibold">
                                    Interview documents
                                </h4>
                                <ul class="flex flex-col gap-1 text-sm">
                                    <li
                                        v-for="(doc, i) in viewing.interview
                                            .documents"
                                        :key="i"
                                    >
                                        {{ doc.title }} ·
                                        <span
                                            :class="
                                                doc.downloadedAt
                                                    ? ''
                                                    : 'text-muted-foreground'
                                            "
                                            >{{
                                                doc.downloadedAt
                                                    ? `downloaded ${doc.downloadedAt}`
                                                    : 'not downloaded yet'
                                            }}</span
                                        >
                                    </li>
                                </ul>
                            </div>
                            <button
                                type="button"
                                :class="HR_LINK.blue"
                                class="w-fit max-lg:min-h-11"
                                :disabled="interviewAction.processing"
                                data-test="interview-cancel"
                                @click="
                                    Object.assign(interviewAction, {
                                        cancelOpen: true,
                                        reason: '',
                                    })
                                "
                            >
                                Cancel and ask for new times
                            </button>
                        </template>
                        <template v-else-if="viewing.interview.picks.length">
                            <fieldset class="flex flex-col gap-2">
                                <legend class="sr-only">
                                    The candidate's three times
                                </legend>
                                <label
                                    v-for="pick in viewing.interview.picks"
                                    :key="pick.start"
                                    class="flex min-h-12 cursor-pointer items-center gap-3 rounded-[12px] border border-foreground/15 px-3.5 text-sm font-medium has-[:checked]:border-primary has-[:checked]:bg-info-wash has-[:disabled]:cursor-default has-[:disabled]:opacity-60 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                                >
                                    <input
                                        v-model="picked"
                                        type="radio"
                                        name="interview-pick"
                                        class="size-5"
                                        :value="pick.start"
                                        :disabled="pick.taken || pick.past"
                                        data-test="interview-pick"
                                    />
                                    {{ pick.label }}
                                    <span
                                        v-if="pick.taken || pick.past"
                                        class="font-normal text-muted-foreground"
                                        >{{
                                            pick.taken
                                                ? 'Already taken'
                                                : 'Passed'
                                        }}</span
                                    >
                                </label>
                            </fieldset>
                            <button
                                type="button"
                                :class="HR_LINK.blue"
                                class="w-fit max-lg:min-h-11"
                                :disabled="interviewAction.processing"
                                data-test="interview-ask-again"
                                @click="interviewPost('ask-again')"
                            >
                                Request new times
                            </button>
                        </template>
                        <p v-else class="text-sm text-muted-foreground">
                            Waiting for the candidate to choose three times on
                            their private page.
                        </p>
                        <InputError :message="errors.start" />
                    </section>

                    <form
                        v-if="viewing.status === 'phone_screening'"
                        id="screening-form"
                        class="flex flex-col gap-3"
                        aria-labelledby="screening-form-title"
                        data-test="screening-form"
                        @submit.prevent="recordPass"
                    >
                        <h3 id="screening-form-title" :class="PART_TITLE">
                            Phone call result
                        </h3>
                        <fieldset
                            v-if="applications.checklist.items.length"
                            class="flex flex-col gap-1"
                        >
                            <legend class="mb-1 text-sm text-muted-foreground">
                                Tick what the candidate showed on the call
                            </legend>
                            <label
                                v-for="(item, i) in applications.checklist
                                    .items"
                                :key="item"
                                class="flex min-h-11 items-center gap-3 text-sm"
                            >
                                <input
                                    v-model="screening.ticked"
                                    type="checkbox"
                                    :value="i"
                                    class="size-5"
                                />
                                {{ item }}
                            </label>
                            <InputError :message="errors.ticked" />
                        </fieldset>
                        <fieldset
                            class="flex flex-col gap-1.5"
                            :aria-invalid="errors.rating ? 'true' : undefined"
                            aria-describedby="screening-rating-ends screening-rating-error"
                            data-test="screening-rating"
                        >
                            <legend class="mb-1 text-sm font-medium">
                                Overall impression
                            </legend>
                            <div
                                class="grid grid-cols-5 gap-0.5 rounded-full bg-muted p-[3px]"
                            >
                                <label
                                    v-for="n in 5"
                                    :key="n"
                                    class="flex min-h-11 cursor-pointer items-center justify-center rounded-full text-sm font-medium has-[:checked]:bg-primary has-[:checked]:text-primary-foreground has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring has-[:focus-visible]:ring-inset"
                                >
                                    <input
                                        v-model="screening.rating"
                                        type="radio"
                                        name="screening-rating"
                                        :value="String(n)"
                                        class="sr-only"
                                    />
                                    {{ n }}
                                </label>
                            </div>
                            <p
                                id="screening-rating-ends"
                                class="flex justify-between text-xs text-muted-foreground"
                            >
                                <span>1 Weak</span><span>5 Strong</span>
                            </p>
                            <InputError
                                id="screening-rating-error"
                                :message="errors.rating"
                            />
                        </fieldset>
                        <div class="flex flex-col gap-1.5">
                            <Label for="screening-note">Note (optional)</Label>
                            <textarea
                                id="screening-note"
                                v-model="screening.note"
                                rows="3"
                                maxlength="500"
                                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                aria-describedby="screening-note-hint screening-note-error"
                            ></textarea>
                            <p
                                id="screening-note-hint"
                                class="text-xs text-muted-foreground"
                            >
                                Only HR sees it. Do not note health details or
                                anything about pay.
                            </p>
                            <InputError
                                id="screening-note-error"
                                :message="errors.note"
                            />
                        </div>
                        <InputError :message="errors.outcome" />
                    </form>

                    <template v-if="viewing.status === 'passed'">
                        <p
                            class="sr-only"
                            role="status"
                            data-test="application-locum-announce"
                        >
                            {{ locumAnnounce }}
                        </p>
                        <OfferCard
                            :application="viewing"
                            :processing="offerBusy"
                            :error="errors.offer"
                            @issue="offering = true"
                            @clear="recordOffer('')"
                        />
                        <section
                            v-if="viewing.locumHire || viewing.accountRequest"
                            class="flex flex-col gap-2 border-t border-border/60 pt-4"
                            aria-labelledby="after-result-title"
                            data-test="application-after-result"
                        >
                            <h3 id="after-result-title" :class="PART_TITLE">
                                {{
                                    viewing.type === 'locum'
                                        ? 'Locum file'
                                        : 'Staff account'
                                }}
                            </h3>
                            <div
                                v-if="viewing.locumHire"
                                class="flex flex-col gap-2"
                                data-test="application-locum-hire"
                            >
                                <p class="text-sm">
                                    Locum file: {{ viewing.locumHire.name }}
                                </p>
                                <p
                                    class="flex items-center gap-2 text-sm text-muted-foreground"
                                >
                                    <span
                                        class="size-2 shrink-0 rounded-full bg-warning"
                                        :class="{
                                            'bg-success':
                                                viewing.locumHire.signIn ===
                                                'Sign-in made',
                                        }"
                                        aria-hidden="true"
                                    />
                                    {{ viewing.locumHire.signIn }}
                                </p>
                                <Button
                                    as-child
                                    variant="outline"
                                    class="min-h-11 w-full sm:min-h-9 sm:w-auto sm:self-start"
                                >
                                    <Link
                                        :href="`/hr/records/${viewing.locumHire.workerId}`"
                                        data-test="application-locum-open"
                                        >Open the locum file</Link
                                    >
                                </Button>
                            </div>
                            <p
                                v-else-if="viewing.accountRequest"
                                class="text-sm"
                                data-test="application-account-request"
                            >
                                {{
                                    dots(
                                        viewing.accountRequest.statusLabel,
                                        viewing.accountRequest.at,
                                    )
                                }}
                            </p>
                            <button
                                v-if="viewing.accountRequest?.status === 'open'"
                                type="button"
                                :class="HR_LINK.blue"
                                class="w-fit max-lg:min-h-11"
                                :disabled="accountAction.processing"
                                data-test="application-account-cancel"
                                @click="
                                    accountPost(
                                        `/hr/applications/account-requests/${viewing.accountRequest.id}/cancel`,
                                        viewing.accountRequest.lockVersion,
                                    )
                                "
                            >
                                Cancel the request
                            </button>
                        </section>
                    </template>
                </div>

                <section
                    v-if="part === 'application'"
                    aria-labelledby="application-details-title"
                >
                    <h3 id="application-details-title" class="sr-only">
                        Application
                    </h3>
                    <dl
                        v-if="!viewing.purged"
                        class="grid gap-x-6 gap-y-3.5 text-sm sm:grid-cols-2"
                    >
                        <div class="sm:col-span-2">
                            <dt class="text-muted-foreground">Message</dt>
                            <dd class="break-words whitespace-pre-line">
                                {{ viewing.message ?? 'None' }}
                            </dd>
                        </div>
                        <div v-for="d in viewing.details" :key="d.label">
                            <dt class="text-muted-foreground">
                                {{ d.label }}
                            </dt>
                            <dd class="break-words">{{ d.value }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Phone</dt>
                            <dd>{{ viewing.phoneMask || 'Not given' }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Email</dt>
                            <dd class="break-words">
                                {{ viewing.emailMask || 'Not given' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">CV</dt>
                            <dd v-if="viewing.hasCv">
                                PDF, {{ viewing.cvKb }} KB
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Each open of a CV is recorded.</span
                                >
                            </dd>
                            <dd v-else>Not given</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                Privacy notice
                            </dt>
                            <dd>Version {{ viewing.privacyNoticeVersion }}</dd>
                        </div>
                        <div
                            v-if="['passed', 'failed'].includes(viewing.status)"
                        >
                            <dt class="text-muted-foreground">Talent pool</dt>
                            <dd data-test="application-pool-state">
                                {{
                                    viewing.poolUntil
                                        ? `Until ${viewing.poolUntil}`
                                        : viewing.poolConsent
                                          ? 'Agreed, but no pool period is set or it has ended'
                                          : 'No'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p v-else class="text-sm text-muted-foreground">
                        The applicant's details and CV were deleted after the
                        retention period. The step and dates are kept.
                    </p>
                </section>

                <template v-if="part === 'history'">
                    <section
                        v-if="viewing.screening"
                        class="flex flex-col gap-2 border-b border-border/60 pb-4 text-sm"
                        aria-labelledby="screening-record-title"
                        data-test="screening-record"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <h3 id="screening-record-title" :class="PART_TITLE">
                                Phone screening
                            </h3>
                            <span
                                :class="
                                    viewing.screening.outcome === 'pass'
                                        ? HR_CHIP.green
                                        : HR_CHIP.red
                                "
                                >{{
                                    viewing.screening.outcome === 'pass'
                                        ? 'Passed'
                                        : 'Rejected'
                                }}, {{ viewing.screening.rating }} of 5</span
                            >
                        </div>
                        <p v-if="viewing.screening.reason">
                            Reason: {{ viewing.screening.reason }}
                        </p>
                        <ul
                            v-if="viewing.screening.items.length"
                            class="flex flex-col gap-1"
                        >
                            <li
                                v-for="item in viewing.screening.items"
                                :key="item.text"
                            >
                                {{ item.ticked ? 'Yes' : 'No' }} ·
                                {{ item.text }}
                            </li>
                        </ul>
                        <p
                            v-if="viewing.screening.note"
                            class="break-words whitespace-pre-line"
                        >
                            {{ viewing.screening.note }}
                        </p>
                        <p class="text-muted-foreground">
                            By {{ viewing.screening.by }},
                            {{ viewing.screening.at }}
                        </p>
                    </section>
                    <section
                        class="flex flex-col gap-2"
                        aria-labelledby="application-messages-title"
                        data-test="application-messages"
                    >
                        <h3 id="application-messages-title" :class="PART_TITLE">
                            Messages
                        </h3>
                        <p
                            v-if="!viewing.messages.length"
                            class="text-sm text-muted-foreground"
                        >
                            No messages yet.
                        </p>
                        <ul
                            v-else
                            class="flex flex-col divide-y divide-border/60"
                        >
                            <li
                                v-for="(m, i) in viewing.messages"
                                :key="i"
                                class="py-1 text-sm"
                            >
                                <details class="group">
                                    <summary
                                        class="flex min-h-11 cursor-pointer list-none flex-wrap items-center justify-between gap-x-3 gap-y-1 [&::-webkit-details-marker]:hidden"
                                    >
                                        <span
                                            class="flex items-center gap-1 font-medium"
                                        >
                                            <ChevronRight
                                                class="size-4 shrink-0 transition-transform group-open:rotate-90 motion-reduce:transition-none"
                                                aria-hidden="true"
                                            />
                                            {{ m.label }}
                                            <span
                                                class="font-normal text-muted-foreground"
                                                >·
                                                {{
                                                    m.recipient === 'mailbox'
                                                        ? 'to the hiring mailbox'
                                                        : 'to the candidate'
                                                }}</span
                                            >
                                        </span>
                                        <span
                                            :class="
                                                m.status === 'failed'
                                                    ? 'font-medium text-destructive'
                                                    : 'text-muted-foreground'
                                            "
                                            >{{ m.atLabel }} ·
                                            {{ m.statusLabel }}</span
                                        >
                                    </summary>
                                    <p class="mt-2 font-medium break-words">
                                        {{ m.subject }}
                                    </p>
                                    <p
                                        class="mt-1 break-words whitespace-pre-line text-muted-foreground"
                                    >
                                        {{ m.body }}
                                    </p>
                                </details>
                            </li>
                        </ul>
                    </section>
                </template>
            </template>
            <template
                v-if="footSteps.rest.length || (accountStep && !accountMain)"
                #more
            >
                <button
                    v-if="accountStep && !accountMain"
                    type="button"
                    :disabled="accountAction.processing"
                    data-test="application-account-early"
                    @click="askAccount"
                >
                    {{ accountStep }}
                </button>
                <button
                    v-for="step in footSteps.rest"
                    :key="step.value"
                    type="button"
                    :class="
                        closingSteps.includes(step.value) && 'text-destructive'
                    "
                    :disabled="moving.processing"
                    :data-test="`application-move-${step.value}`"
                    @click="askMove(step.value)"
                >
                    {{
                        arrangedOutside(step.value)
                            ? 'Arranged outside KPJaya'
                            : `Mark as ${step.label}`
                    }}
                </button>
            </template>
            <template #foot>
                <template v-if="viewing?.status === 'phone_screening'">
                    <Button
                        type="button"
                        variant="outline"
                        class="!text-destructive"
                        :disabled="screening.processing"
                        data-test="screening-reject"
                        @click="askReject"
                        >Reject</Button
                    >
                    <Button
                        type="submit"
                        form="screening-form"
                        :disabled="screening.processing"
                        data-test="screening-pass"
                        >{{
                            screening.processing && screening.outcome === 'pass'
                                ? 'Saving…'
                                : 'Pass and schedule interview'
                        }}</Button
                    >
                </template>
                <template v-else-if="viewing?.status === 'passed' && offerMain">
                    <Button
                        v-if="offerMain === 'reply'"
                        type="button"
                        variant="outline"
                        class="!text-destructive"
                        :disabled="offerBusy"
                        data-test="offer-declined"
                        @click="recordOffer('declined')"
                        >Offer declined</Button
                    >
                    <Button
                        v-if="offerMain === 'reply'"
                        type="button"
                        :disabled="offerBusy"
                        data-test="offer-accepted"
                        @click="recordOffer('accepted')"
                        >Offer accepted</Button
                    >
                    <template v-else>
                        <Button variant="outline" @click="viewing = null"
                            >Close</Button
                        >
                        <Button
                            v-if="offerMain === 'issue'"
                            type="button"
                            data-test="offer-issue"
                            @click="offering = true"
                            >Issue offer letter</Button
                        >
                        <Button
                            v-else
                            type="button"
                            :disabled="accountAction.processing"
                            data-test="application-account-ask"
                            @click="askAccount"
                            >{{ accountStep }}</Button
                        >
                    </template>
                </template>
                <template v-else-if="footSteps.result.length">
                    <Button
                        v-for="step in footSteps.result"
                        :key="step.value"
                        type="button"
                        :variant="
                            step.value === 'passed' ? 'default' : 'outline'
                        "
                        :class="step.value !== 'passed' && '!text-destructive'"
                        :disabled="moving.processing"
                        :data-test="`application-move-${step.value}`"
                        @click="askMove(step.value)"
                        >{{ step.label }}</Button
                    >
                </template>
                <template v-else>
                    <Button
                        v-if="footSteps.close"
                        type="button"
                        variant="outline"
                        class="!text-destructive"
                        :disabled="moving.processing"
                        data-test="application-move-not_taken_forward"
                        @click="askMove(footSteps.close.value)"
                        >{{ footSteps.close.label }}</Button
                    >
                    <Button
                        v-if="
                            !footSteps.close || (!footSteps.main && !openPicks)
                        "
                        variant="outline"
                        @click="viewing = null"
                        >Close</Button
                    >
                    <Button
                        v-if="openPicks"
                        type="button"
                        :disabled="!chosenPick || interviewAction.processing"
                        data-test="interview-confirm"
                        @click="chosenPick && askConfirm(chosenPick)"
                        >Confirm this time</Button
                    >
                    <Button
                        v-else-if="footSteps.main"
                        type="button"
                        :disabled="moving.processing"
                        :data-test="`application-move-${footSteps.main.value}`"
                        @click="askMove(footSteps.main.value)"
                        >Move to {{ footSteps.main.label }}</Button
                    >
                </template>
            </template>
        </HrFormDialog>

        <OfferForm
            v-if="viewing && offering"
            v-model:open="offering"
            :application="viewing"
            :branches="applications.options.branches"
            :branch-id="
                applications.positions.find(
                    (p) => p.title === viewing?.position,
                )?.branchId ?? ''
            "
            :today="applications.today"
            :filters="list?.filters"
            :errors="errors"
            @saved="
                offering = false;
                refreshViewing();
            "
        />

        <OperationalConfirmDialog
            :open="locumConfirm"
            title="Make the locum file?"
            description="KPJaya makes the locum file from the application's name and phone, and asks the account administrator for a sign-in with the email they applied with."
            :hero="{
                label: 'Applicant',
                value: viewing?.name,
                detail: 'Locum application',
            }"
            confirm-label="Make file and ask"
            :processing="accountAction.processing"
            :error="locumError"
            data-test="application-locum-confirm"
            @update:open="(open) => !open && (locumConfirm = false)"
            @confirm="makeLocumFile"
        />

        <OperationalConfirmDialog
            :open="inviting !== null"
            title="Invite to a position"
            description="A new application starts at phone screening with the same answers and CV, and the candidate gets a new private link. It closes after 3 working days without a decision."
            :hero="{
                label: 'Candidate',
                value: inviting?.name,
                detail: inviting?.position,
            }"
            confirm-label="Invite"
            :confirm-disabled="!invitePick"
            confirm-disabled-reason="Choose a position first."
            :processing="inviteProcessing"
            :error="errors.position ?? errors.application"
            data-test="pool-invite-dialog"
            @update:open="(open) => !open && (inviting = null)"
            @confirm="sendInvite"
        >
            <div class="flex flex-col gap-1.5">
                <Label id="pool-pick-label">Position</Label>
                <OperationalSelect
                    v-model="invitePick"
                    :options="inviting?.positions ?? []"
                    label="Position"
                    labelledby="pool-pick-label"
                    placeholder="Choose a position"
                    trigger-class="max-lg:min-h-11"
                />
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="confirming !== null"
            title="Confirm this interview?"
            :description="
                meeting.mode === 'online'
                    ? 'The candidate is told the date, time and video link.'
                    : 'The candidate is told the date, time and branch.'
            "
            :hero="{
                label: 'Interview',
                value: confirming?.label,
                detail: viewing?.name,
            }"
            confirm-label="Confirm interview"
            :processing="interviewAction.processing"
            :error="errors.start ?? errors.mode"
            data-test="interview-confirm-dialog"
            @update:open="(open) => !open && (confirming = null)"
            @confirm="confirmInterview"
        >
            <fieldset
                class="flex flex-col gap-1"
                data-test="interview-meeting-modes"
            >
                <legend class="mb-1 text-sm font-medium">Interview type</legend>
                <label
                    v-for="m in applications.options.meetingModes"
                    :key="m.value"
                    class="flex min-h-11 items-center gap-3 text-sm"
                >
                    <input
                        v-model="meeting.mode"
                        type="radio"
                        name="interview-meeting-mode"
                        :value="m.value"
                        class="size-5"
                    />
                    {{ m.label }}
                </label>
            </fieldset>
            <div v-if="meeting.mode === 'online'" class="flex flex-col gap-1.5">
                <Label for="interview-video-link">Video link</Label>
                <Input
                    id="interview-video-link"
                    v-model="meeting.videoLink"
                    type="url"
                    inputmode="url"
                    autocomplete="off"
                    maxlength="500"
                    placeholder="https://"
                    :aria-describedby="
                        errors.video_link
                            ? 'interview-video-link-help interview-video-link-error'
                            : 'interview-video-link-help'
                    "
                    :aria-invalid="errors.video_link ? true : undefined"
                    data-test="interview-video-link"
                />
                <p
                    id="interview-video-link-help"
                    class="text-sm text-muted-foreground"
                >
                    The candidate sees it on their private page and in the
                    email. KPJaya does not make the meeting.
                </p>
                <InputError
                    id="interview-video-link-error"
                    :message="errors.video_link"
                />
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="interviewAction.cancelOpen"
            title="Cancel this interview?"
            description="The slot is freed, the application goes back to Scheduling and the candidate is asked for three new times."
            :hero="{
                label: 'Interview',
                value: viewing?.interview?.confirmed,
                detail: viewing?.name,
            }"
            confirm-label="Cancel interview"
            cancel-label="Keep interview"
            destructive
            :processing="interviewAction.processing"
            :error="errors.reason"
            @update:open="(open) => (interviewAction.cancelOpen = open)"
            @confirm="
                interviewPost('cancel', { reason: interviewAction.reason })
            "
        >
            <fieldset
                class="flex flex-col gap-1"
                data-test="interview-cancel-reasons"
            >
                <legend class="mb-1 text-sm font-medium">Reason</legend>
                <label
                    v-for="r in applications.options.cancelReasons"
                    :key="r.value"
                    class="flex min-h-11 items-center gap-3 text-sm"
                >
                    <input
                        v-model="interviewAction.reason"
                        type="radio"
                        name="interview-cancel-reason"
                        :value="r.value"
                        class="size-5"
                    />
                    {{ r.label }}
                </label>
            </fieldset>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="rejecting.open"
            title="Reject after the phone call?"
            description="This closes the application as Not taken forward. A closed application cannot be moved again."
            :hero="{
                label: 'Applicant',
                value: viewing?.name,
                detail: 'Phone screening',
            }"
            confirm-label="Reject"
            destructive
            :processing="screening.processing"
            :error="errors.reject_reason ?? errors.rating ?? errors.outcome"
            @update:open="(open) => (rejecting.open = open)"
            @confirm="confirmReject"
        >
            <fieldset class="flex flex-col gap-1" data-test="reject-reasons">
                <legend class="mb-1 text-sm font-medium">Reason</legend>
                <label
                    v-for="r in applications.options.rejectReasons"
                    :key="r.value"
                    class="flex min-h-11 items-center gap-3 text-sm"
                >
                    <input
                        v-model="rejecting.reason"
                        type="radio"
                        name="reject-reason"
                        :value="r.value"
                        class="size-5"
                    />
                    {{ r.label }}
                </label>
            </fieldset>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="moving.confirm"
            :title="
                moving.to === 'passed'
                    ? 'Pass this application?'
                    : 'Close this application?'
            "
            :description="
                moving.to === 'passed'
                    ? 'This records that the candidate passed the interview and closes the application. The retention period starts from today. Next, issue the offer letter.'
                    : 'This closes the application. A closed application cannot be moved again, and the retention period starts from today.'
            "
            :hero="{
                label: 'Applicant',
                value: viewing?.name,
                detail: `Moves to ${label(moving.to)}`,
            }"
            :confirm-label="`Move to ${label(moving.to)}`"
            :destructive="moving.to !== 'passed'"
            :processing="moving.processing"
            @update:open="(open) => (moving.confirm = open)"
            @confirm="move"
        />
    </div>
    <!-- Add or edit a position -->
    <HrFormDialog
        :open="positionForm.open"
        @update:open="(open) => (positionForm.open = open)"
        :title="positionForm.position ? 'Edit position' : 'Add position'"
        description="Open positions show on the public form. Closing one keeps its applications."
        :hero="{
            label: 'Position',
            value: positionForm.title.trim() || 'New position',
            detail: positionChips.join(' · '),
        }"
        data-test="position-sheet"
    >
        <form
            id="position-form"
            class="flex flex-col gap-3"
            @submit.prevent="savePosition"
        >
            <ErrorState v-if="failure" :message="failure" />
            <section class="flex flex-col gap-3">
                <div class="flex flex-col gap-1.5">
                    <Label for="position-title">Title</Label>
                    <Input
                        id="position-title"
                        v-model="positionForm.title"
                        maxlength="80"
                        class="max-lg:min-h-11"
                        :aria-invalid="errors.title ? 'true' : undefined"
                        aria-describedby="position-title-error"
                    />
                    <InputError
                        id="position-title-error"
                        :message="errors.title"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label id="position-type-label">Kind of position</Label>
                    <div
                        role="group"
                        aria-labelledby="position-type-label"
                        class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                        data-test="position-type"
                    >
                        <SlidingPill />
                        <Button
                            v-for="t in applications.options.types"
                            :key="t.value"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="min-h-11 rounded-full sm:min-h-8"
                            :class="appPill(positionForm.type === t.value)"
                            :aria-pressed="positionForm.type === t.value"
                            @click="positionForm.type = t.value"
                            >{{ t.label }}</Button
                        >
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Decides the extra questions on the form: an intern's
                        dates, a locum's availability, a doctor's MMC number and
                        APC.
                    </p>
                    <p
                        v-if="
                            positionForm.position &&
                            positionForm.position.openApplications > 0 &&
                            positionForm.type !== positionForm.position.type
                        "
                        role="status"
                        class="rounded-[14px] bg-warning/10 p-2 text-xs"
                        data-test="position-type-warning"
                    >
                        {{
                            positionForm.position.openApplications === 1
                                ? '1 open application keeps the answers it was sent with.'
                                : `${positionForm.position.openApplications} open applications keep the answers they were sent with.`
                        }}
                        Only new applications get the new questions.
                    </p>
                    <InputError :message="errors.position_type" />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label id="position-branch-label">Branch</Label>
                    <div
                        v-if="branchOptions.length <= 5"
                        role="group"
                        aria-labelledby="position-branch-label"
                        class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                        data-test="position-branch"
                    >
                        <SlidingPill />
                        <Button
                            v-for="b in branchOptions"
                            :key="b.value"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="min-h-11 rounded-full sm:min-h-8"
                            :class="
                                appPill(
                                    positionForm.branchId === String(b.value),
                                )
                            "
                            :aria-pressed="
                                positionForm.branchId === String(b.value)
                            "
                            @click="positionForm.branchId = String(b.value)"
                            >{{ b.label }}</Button
                        >
                    </div>
                    <OperationalSelect
                        v-else
                        v-model="positionForm.branchId"
                        :options="branchOptions"
                        label="Branch"
                        labelledby="position-branch-label"
                        trigger-class="max-lg:min-h-11"
                        :invalid="Boolean(errors.branch_id)"
                    />
                    <InputError :message="errors.branch_id" />
                </div>
            </section>
            <section
                v-if="positionForm.position"
                class="flex min-h-11 items-center justify-between gap-3 rounded-[18px] bg-muted/50 px-4 py-2"
            >
                <Label for="position-open-switch"
                    >Open (shows on the public form)</Label
                >
                <Switch
                    id="position-open-switch"
                    :model-value="positionForm.isOpen"
                    hide-word
                    data-test="position-open"
                    @update:model-value="(v) => (positionForm.isOpen = v)"
                />
            </section>
        </form>
        <template #foot>
            <Button
                type="button"
                variant="outline"
                @click="positionForm.open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="position-form"
                :disabled="positionForm.processing"
                data-test="position-save"
                >{{ positionForm.processing ? 'Saving…' : 'Save' }}</Button
            >
        </template></HrFormDialog
    >
</template>
