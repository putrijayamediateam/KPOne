<script setup lang="ts">
// HR-13 /hr/applications (Director, HR Manager): applications from the public form, the open positions and the
// retention. HR-PLAN 15.2, with HR-17a's position types, form answers, phone screening and call checklist (HR-PLAN 19). Every CV open is recorded by the server before any byte is sent.
import { Head, Link } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyFacts from '@/components/hr/policies/PolicyFacts.vue';
import PolicyRows from '@/components/hr/policies/PolicyRows.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import MaskedValue from '@/components/hr/records/MaskedValue.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';

import { useApplicationsPage } from '@/composables/hr/useApplicationsPage';
import type { ApplicationsPageProps } from '@/composables/hr/useApplicationsPage';
import { HR_ROW } from '@/lib/hr-ui';

const props = defineProps<ApplicationsPageProps>();

const {
    errors,
    failure,
    tabs,
    selectTab,
    list,
    statusFilter,
    positionFilter,
    filter,
    pages,
    tone,
    needsYouCount,
    interviewAction,
    interviewPost,
    extending,
    extendError,
    extendDeadline,
    focusOn,
    showAll,
    viewing,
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

// Page 101 C (owner, 9 Dec 2026): hero figures and the section counts come from what the page already loads.
const openApplications = computed(() =>
    props.applications.positions.reduce(
        (total, p) => total + p.openApplications,
        0,
    ),
);
const openPositions = computed(
    () => props.applications.positions.filter((p) => p.isOpen).length,
);
const tabCount = (value: string): number | null =>
    value === 'applications'
        ? openApplications.value
        : value === 'pool'
          ? props.applications.pool.members.length
          : value === 'positions'
            ? openPositions.value
            : null;
const heroTiles = computed(() => [
    { label: 'Needs you', value: needsYouCount.value },
    {
        label: 'Interviews today',
        value: props.applications.needsYou.today.count,
    },
    { label: 'New', value: props.applications.needsYou.new.count },
    { label: 'Open positions', value: openPositions.value },
]);
// Side panels, option A (owner, 9 Dec 2026): the Open shifts style, a blue band, soft groups and the step's actions
// fixed at the bottom.
const APP_BAND =
    'rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const APP_CHIP = 'rounded-full bg-white/[0.18] px-2 py-px text-xs';
const APP_GROUP = 'flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3';
const APP_FOOT =
    'sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3';
const appPill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
const closingSteps = ['not_taken_forward', 'withdrawn', 'passed', 'failed'];
// The forward step is the main button; closing steps sit under More. Two or fewer closing steps show as buttons.
const footSteps = computed(() => {
    const steps = moveSteps.value;
    const screeningNow = viewing.value?.status === 'phone_screening';
    const main = screeningNow
        ? undefined
        : steps.find(
              (s) =>
                  !closingSteps.includes(s.value) && !arrangedOutside(s.value),
          );
    const rest = steps.filter((s) => s !== main);
    const direct = !main && !screeningNow && rest.length <= 2;

    return { main, rest: direct ? [] : rest, direct: direct ? rest : [] };
});
const checklistCount = computed(
    () => checklist.text.split('\n').filter((line) => line.trim()).length,
);
// One line under Open applications on HR Policies; the daily page says the same in its blue card.
const formLine = computed(() => {
    const { form, email } = props.applications;

    return [
        form.state === 'on'
            ? `The public form is on at ${form.url}.`
            : form.state === 'needs_retention'
              ? 'The public form is off until you set how long applications are kept, because the privacy notice promises deletion after that period.'
              : 'The public form is off. Nobody can apply until the privacy notice is approved and the form is switched on.',
        `Privacy notice version ${form.privacyNoticeVersion}.`,
        email.enabled
            ? 'Hiring email is on: candidates get each message by email as well as on their private page.'
            : "Hiring email is off: candidates see the clinic's messages on their private page only.",
        ...(email.enabled && !email.mailbox
            ? ['No hiring mailbox is set, so reminders show here only.']
            : []),
    ].join(' ');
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
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_TILE =
    'relative flex min-w-0 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:min-w-32';

// Owner, 9 Dec 2026: a row opens its record from anywhere in the row (as useRowLink does); this one opens the drawer.
const openFromRow = (
    event: MouseEvent,
    row: Parameters<typeof openApplication>[0],
) => {
    if (
        (event.target as HTMLElement | null)?.closest(
            'a, button, input, select, textarea, label, summary, [role="button"]',
        )
    ) {
        return;
    }

    if (window.getSelection?.()?.toString()) {
        return;
    }

    openApplication(row);
};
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
            <PolicyCard
                title="Open applications"
                :sub="formLine"
                data-test="hiring-state"
            >
                <template #actions
                    ><Button class="min-h-11 sm:min-h-9" @click="startAdd"
                        >Add a position</Button
                    ></template
                >
                <p
                    class="rounded-[14px] bg-info-wash px-3.5 py-2 text-[28px] leading-tight font-bold text-info tabular-nums"
                >
                    {{ openApplications }}
                </p>
                <PolicyFacts :facts="heroTiles" />
            </PolicyCard>
            <PolicyCard
                title="How long applications are kept"
                sub="Days before the applicant's details and CV are deleted, counted from when the application closed (Passed, Failed, rejected or Withdrawn), or from when it was sent if nobody closed it. KPJaya ships no number. Leave it empty to keep applications."
                data-test="retention-settings"
            >
                <template #actions
                    ><Button
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                        aria-label="Change: How long applications are kept"
                        @click="editRetention"
                        >Change</Button
                    ></template
                >
                <PolicyFacts
                    :facts="[
                        {
                            label: 'In force',
                            value:
                                applications.settings.retentionDays === null
                                    ? 'Not set (kept)'
                                    : `${applications.settings.retentionDays} days`,
                        },
                    ]"
                    data-test="retention-in-force"
                />
                <p
                    v-if="applications.settings.pending"
                    class="text-[13px]"
                    data-test="retention-pending"
                >
                    From {{ applications.settings.pending.from }}:
                    {{
                        applications.settings.pending.days === null
                            ? 'kept'
                            : `${applications.settings.pending.days} days`
                    }}. A first or shorter period waits
                    {{ applications.options.graceDays }} days, so a mistake can
                    be undone.
                </p>
            </PolicyCard>
            <PolicyCard
                title="How long the talent pool keeps a candidate"
                sub="Days after a Passed or Failed application closes that a candidate who ticked the talent-pool box is kept, and can be invited to a new position. KPJaya ships no number. Leave it empty to keep nobody in the pool beyond the usual retention."
                data-test="pool-settings"
            >
                <template #actions
                    ><Button
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                        aria-label="Change: How long the talent pool keeps a candidate"
                        @click="editPoolDays"
                        >Change</Button
                    ></template
                >
                <PolicyFacts
                    :facts="[
                        {
                            label: 'In force',
                            value:
                                applications.pool.days === null
                                    ? 'Not set (no pool)'
                                    : `${applications.pool.days} days`,
                        },
                    ]"
                    data-test="pool-days-in-force"
                />
                <p
                    v-if="applications.pool.pending"
                    class="text-[13px]"
                    data-test="pool-days-pending"
                >
                    From {{ applications.pool.pending.from }}:
                    {{
                        applications.pool.pending.days === null
                            ? 'no pool'
                            : `${applications.pool.pending.days} days`
                    }}. A first or shorter period waits
                    {{ applications.options.graceDays }} days, so a mistake can
                    be undone.
                </p>
            </PolicyCard>
            <PolicyCard
                title="Phone screening checklist"
                sub="The questions you ask on the call, one per line, up to 15. KPJaya ships none. Each save is a new version; calls already recorded keep the version they used."
                data-test="screening-checklist"
            >
                <template #actions
                    ><Button
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                        aria-label="Change the phone screening checklist"
                        @click="editChecklist"
                        >Change</Button
                    ></template
                >
                <PolicyRows
                    v-if="applications.checklist.items.length"
                    :rows="
                        applications.checklist.items.map((label) => ({
                            label,
                            value: '',
                        }))
                    "
                />
                <p v-else class="text-[13.5px] text-muted-foreground">
                    No questions yet.
                </p>
            </PolicyCard>
            <PolicyCard
                title="Interview documents"
                :sub="`PDFs a candidate can download from their private page once their interview is confirmed, for their position type only. Up to ${DOCS_MAX} per type, 10 MB each. Each download is recorded. Do not upload a document that contains a person's private details.`"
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
                                <button
                                    type="button"
                                    :class="HR_ROW.red"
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
                                </button>
                            </td>
                        </tr>
                    </template>
                </PolicyTable>
            </PolicyCard>
        </div>
        <HrFormDialog
            v-model:open="retention.open"
            title="How long applications are kept"
            description="Leave it empty for no period. A first or shorter period waits a few days, so a mistake can be undone."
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
            description="Leave it empty for no period. A first or shorter period waits a few days, so a mistake can be undone."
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
            description="Candidates can download it once their interview is confirmed."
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
        class="flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-[14px] leading-[1.45] [&>:not(header)]:mx-5"
        data-test="hr-applications"
    >
        <PageHeader
            eyebrow="Human Capital"
            title="Job applications"
            class="mx-5"
        >
            <template #title-extra>
                <HrHubTabs hub="people" current="applications" />
            </template>
            <template v-if="tabs.length > 1" #actions>
                <nav
                    aria-label="Job application sections"
                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                >
                    <SlidingPill remember="hr-applications-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            applications.tab === t.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-current="
                            applications.tab === t.value ? 'page' : undefined
                        "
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
        <div class="-mt-2 flex flex-col gap-1">
            <p class="text-[13px] text-muted-foreground">
                Applications sent from the public form, the positions shown on
                it, and how long applications are kept. Turning an applicant
                into staff stays with the account administrator.
            </p>
            <SyntheticNote />
        </div>

        <section
            :class="HERO"
            aria-label="Hiring at a glance"
            data-test="applications-hero"
        >
            <span
                aria-hidden="true"
                class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
            ></span>
            <div class="relative flex min-w-0 flex-1 flex-col gap-0.5">
                <p class="text-[13px] text-white/85">Open applications</p>
                <p
                    class="text-[34px] leading-tight font-bold tracking-[-0.02em] tabular-nums"
                >
                    {{ openApplications }}
                </p>
                <p
                    class="text-[13px] text-white/90"
                    data-test="applications-form-state"
                >
                    <template v-if="applications.form.state === 'on'">
                        The public form is <strong>on</strong> at
                        <span class="break-all">{{
                            applications.form.url
                        }}</span
                        >.
                    </template>
                    <!-- prettier-ignore -->
                    <template v-else-if="applications.form.state === 'needs_retention'">
                        The public form is <strong>off</strong> until you set how long
                        applications are kept (HR Policies), because the privacy notice
                        promises deletion after that period.
                    </template>
                    <template v-else>
                        The public form is <strong>off</strong>. Nobody can
                        apply until the privacy notice is approved and the form
                        is switched on.
                    </template>
                    <span class="text-white/75">
                        Privacy notice version
                        {{ applications.form.privacyNoticeVersion }}.</span
                    >
                    <span
                        class="mt-1 block text-white/75"
                        data-test="hiring-email-state"
                    >
                        <template v-if="applications.email.enabled">
                            Hiring email is on: candidates get each message by
                            email as well as on their private page.<template
                                v-if="!applications.email.mailbox"
                            >
                                No hiring mailbox is set, so reminders show here
                                only.</template
                            >
                        </template>
                        <template v-else>
                            Hiring email is off: candidates see the clinic's
                            messages on their private page only.
                        </template>
                    </span>
                </p>
            </div>
            <dl class="relative grid grid-cols-2 gap-2.5 sm:flex">
                <div v-for="t in heroTiles" :key="t.label" :class="HERO_TILE">
                    <dt class="text-xs text-white/85">{{ t.label }}</dt>
                    <dd
                        class="text-[17px] font-semibold tabular-nums lg:text-[20px]"
                    >
                        {{ t.value }}
                    </dd>
                </div>
            </dl>
            <Button
                v-if="applications.tabs.includes('positions')"
                class="relative self-start bg-white px-5 font-semibold text-[#0062cc] hover:bg-white/90 max-lg:min-h-11 lg:self-center"
                data-test="hero-position-add"
                @click="startAdd"
                >Add a position</Button
            >
        </section>

        <ErrorState
            v-if="failure && !viewing && !positionForm.open"
            :message="failure"
        />

        <!-- Applications -->
        <section
            v-if="applications.tab === 'applications' && list"
            aria-labelledby="applications-title"
            class="flex flex-col gap-3"
            data-test="applications-list"
        >
            <h2 id="applications-title" class="sr-only">Applications</h2>
            <section
                v-if="needsYouCount > 0 || applications.needsYou.noWorkingDays"
                aria-labelledby="needs-you-title"
                class="flex flex-col gap-3 rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04]"
                data-test="needs-you"
            >
                <h3 id="needs-you-title" class="font-semibold">
                    Needs you
                    <span
                        v-if="needsYouCount"
                        class="font-normal text-muted-foreground"
                        >({{ needsYouCount }})</span
                    >
                </h3>
                <p
                    v-if="applications.needsYou.noWorkingDays"
                    class="rounded-lg border border-warning/40 bg-warning/10 p-2 text-sm"
                    data-test="needs-you-no-working-days"
                >
                    A branch has no working days set in Leave settings, so its
                    applications are never closed automatically. Set the working
                    days to start the 3-day count.
                </p>
                <div
                    v-for="group in [
                        {
                            key: 'today',
                            title: 'Interviews today',
                            data: applications.needsYou.today,
                        },
                        {
                            key: 'picks',
                            title: 'Times to confirm',
                            data: applications.needsYou.picks,
                        },
                    ].filter((g) => g.data.count)"
                    :key="group.key"
                    class="flex flex-col gap-1.5"
                    :data-test="`needs-you-${group.key}`"
                >
                    <h4 class="text-sm font-medium">
                        {{ group.title }} ({{ group.data.count }})
                    </h4>
                    <ul class="flex flex-col gap-1.5">
                        <li
                            v-for="row in group.data.rows"
                            :key="row.id"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-2"
                        >
                            <div class="min-w-0">
                                <p class="text-sm font-medium break-words">
                                    {{ row.name }} · {{ row.position }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ row.why }}
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                :aria-label="`Open the application from ${row.name}`"
                                @click="focusOn(row)"
                                >Open</Button
                            >
                        </li>
                    </ul>
                </div>
                <!-- The urgent ones in full; new applications as one line, since the list below shows them (Daniel, HR-17b). -->
                <div
                    v-if="applications.needsYou.closing.count"
                    class="flex flex-col gap-1.5"
                    data-test="needs-you-closing"
                >
                    <h4 class="text-sm font-medium">
                        Closing at the start of the next working day ({{
                            applications.needsYou.closing.count
                        }})
                    </h4>
                    <ul class="flex flex-col gap-1.5">
                        <li
                            v-for="row in applications.needsYou.closing.rows"
                            :key="row.id"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-2"
                        >
                            <div class="min-w-0">
                                <p class="text-sm font-medium break-words">
                                    {{ row.name }} · {{ row.position }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ row.why }}
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                :aria-label="`Open the application from ${row.name}`"
                                @click="focusOn(row)"
                                >Open</Button
                            >
                        </li>
                    </ul>
                    <p
                        v-if="
                            applications.needsYou.closing.count >
                            applications.needsYou.closing.rows.length
                        "
                        class="text-sm text-muted-foreground"
                    >
                        And
                        {{
                            applications.needsYou.closing.count -
                            applications.needsYou.closing.rows.length
                        }}
                        more in the list below.
                    </p>
                </div>
                <p
                    v-if="applications.needsYou.new.count"
                    class="flex flex-wrap items-center gap-x-2 text-sm"
                    data-test="needs-you-new"
                >
                    {{ applications.needsYou.new.count }} new
                    {{
                        applications.needsYou.new.count === 1
                            ? 'application'
                            : 'applications'
                    }}
                    <span aria-hidden="true">·</span>
                    <Button
                        variant="link"
                        class="h-auto p-0 underline underline-offset-4 max-lg:min-h-11"
                        data-test="needs-you-new-show"
                        @click="filter({ status: 'new' })"
                        >Show</Button
                    >
                </p>
            </section>
            <p
                v-if="list.filters.focus"
                class="flex flex-wrap items-center gap-2 text-sm"
                data-test="applications-focus"
            >
                Showing one application.
                <Button
                    variant="link"
                    class="h-auto p-0 underline underline-offset-4 max-lg:min-h-11"
                    @click="showAll"
                    >Show all open applications</Button
                >
            </p>
            <div class="grid gap-3 sm:grid-cols-2 lg:max-w-3xl">
                <div class="flex flex-col gap-1.5">
                    <Label id="filter-status-label">Step</Label>
                    <OperationalSelect
                        :model-value="list.filters.status"
                        :options="statusFilter"
                        label="Step"
                        labelledby="filter-status-label"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="
                            (v) => filter({ status: String(v) })
                        "
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label id="filter-position-label">Position</Label>
                    <OperationalSelect
                        :model-value="list.filters.position || 'all'"
                        :options="positionFilter"
                        label="Position"
                        labelledby="filter-position-label"
                        trigger-class="max-lg:min-h-11"
                        @update:model-value="
                            (v) => filter({ position: String(v) })
                        "
                    />
                </div>
            </div>

            <EmptyState
                v-if="!list.rows.length"
                title="No applications here."
                :description="
                    applications.form.state === 'on'
                        ? 'Applications sent from the public form appear here.'
                        : 'The public form is off, so no applications arrive yet.'
                "
            />
            <ul
                v-else
                class="divide-y overflow-hidden rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
            >
                <li
                    v-for="row in list.rows"
                    :key="row.id"
                    class="flex cursor-pointer flex-wrap items-center justify-between gap-3 px-4 py-3 hover:bg-muted/40"
                    :class="viewing?.id === row.id ? 'bg-primary/10' : ''"
                    data-test="application-row"
                    @click="openFromRow($event, row)"
                >
                    <div class="min-w-0">
                        <p class="font-medium break-words">
                            {{ row.purged ? 'Details deleted' : row.name }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ row.position }} · sent {{ row.submittedAt }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <StatusBadge
                            :status="row.status"
                            :label="row.statusLabel"
                            :tone="tone(row.status)"
                        />
                        <Button
                            variant="outline"
                            class="max-lg:min-h-11"
                            :aria-label="`Open the application from ${row.purged ? 'a deleted applicant' : row.name}`"
                            data-test="application-open"
                            @click="openApplication(row)"
                            >Open</Button
                        >
                    </div>
                </li>
            </ul>
            <nav
                v-if="pages > 1"
                class="flex items-center justify-between gap-2 text-sm"
                aria-label="Application pages"
            >
                <Button
                    variant="outline"
                    class="max-lg:min-h-11"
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
                    class="max-lg:min-h-11"
                    :disabled="list.page >= pages"
                    @click="filter({ page: list.page + 1 })"
                    >Next</Button
                >
            </nav>
        </section>

        <!-- Positions -->
        <section
            v-if="applications.tab === 'positions'"
            aria-labelledby="positions-title"
            class="flex flex-col gap-3"
            data-test="positions"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="positions-title" class="text-base font-semibold">
                    Positions
                </h2>
                <Button
                    variant="outline"
                    class="max-lg:min-h-11"
                    data-test="position-add"
                    @click="startAdd"
                    >Add a position</Button
                >
            </div>
            <EmptyState
                v-if="!applications.positions.length"
                title="No positions yet."
                description="Add the positions you are hiring for. Only open positions show on the public form."
            />
            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="position in applications.positions"
                    :key="position.id"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04]"
                    data-test="position-row"
                >
                    <div class="min-w-0">
                        <p class="font-medium break-words">
                            {{ position.title }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ position.typeLabel }} ·
                            {{ position.branch ?? 'Any branch' }} ·
                            {{ position.openApplications }} open of
                            {{ position.applications }}
                            {{
                                position.applications === 1
                                    ? 'application'
                                    : 'applications'
                            }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <StatusBadge
                            :status="position.isOpen ? 'open' : 'closed'"
                            :label="position.isOpen ? 'Open' : 'Closed'"
                            :tone="position.isOpen ? 'success' : 'neutral'"
                        />
                        <Button
                            variant="outline"
                            class="max-lg:min-h-11"
                            :aria-label="`Edit ${position.title}`"
                            data-test="position-edit"
                            @click="startEdit(position)"
                            >Edit</Button
                        >
                    </div>
                </li>
            </ul>
        </section>

        <!-- Talent pool (HR-17e) -->
        <section
            v-if="applications.tab === 'pool'"
            aria-labelledby="pool-title"
            class="flex flex-col gap-3"
            data-test="talent-pool"
        >
            <div class="flex flex-col gap-1">
                <h2 id="pool-title" class="text-base font-semibold">
                    Talent pool
                </h2>
                <p class="max-w-3xl text-sm text-muted-foreground">
                    Candidates who ticked the optional talent-pool box and whose
                    application closed as Passed or Failed, kept for the period
                    set in HR Policies. You can invite them to an open position
                    of the same type; that starts a new application at phone
                    screening with the same answers and CV. They can leave the
                    pool on their private page at any time.
                </p>
            </div>
            <div
                v-if="invitationLink"
                class="flex max-w-3xl flex-col gap-2 rounded-[26px] bg-card p-3 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                data-test="pool-invitation-link"
            >
                <p>
                    <strong
                        >The candidate's new private link, shown once. Give it
                        only to the candidate, and do not keep it.</strong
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
                    class="text-muted-foreground"
                >
                    {{
                        linkCopied === 'copied'
                            ? 'Copied.'
                            : 'Copy did not work here. The link is selected: copy it by hand.'
                    }}
                </p>
            </div>
            <ErrorState
                v-if="errors.position || errors.application"
                :message="errors.position ?? errors.application ?? ''"
            />
            <EmptyState
                v-if="applications.pool.days === null"
                title="No talent pool period set"
                description="Until a period is set in HR Policies, nobody is kept in the pool beyond the usual retention."
            />
            <EmptyState
                v-else-if="applications.pool.members.length === 0"
                title="Nobody in the talent pool"
                description="A candidate appears here once their application closes as Passed or Failed, if they ticked the box."
            />
            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="member in applications.pool.members"
                    :key="member.id"
                    class="flex flex-col gap-3 rounded-[26px] bg-card p-3 text-sm shadow-card ring-1 ring-foreground/[0.04] lg:flex-row lg:items-center lg:justify-between"
                    data-test="pool-member"
                >
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <span class="font-medium break-words">{{
                            member.name
                        }}</span>
                        <span class="text-muted-foreground"
                            >{{ member.position }} · {{ member.resultLabel }}
                            {{ member.closedOn }} · in the pool until
                            {{ member.until }}</span
                        >
                        <span
                            v-if="member.invitedTo.length"
                            class="text-muted-foreground"
                            >Invited to {{ member.invitedTo.join(', ') }}</span
                        >
                    </div>
                    <div
                        v-if="member.positions.length"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <span :id="`pool-pick-${member.id}`" class="sr-only"
                            >Position to invite {{ member.name }} to</span
                        >
                        <OperationalSelect
                            :model-value="invitePick[member.id] ?? ''"
                            :options="member.positions"
                            label="Open position"
                            :labelledby="`pool-pick-${member.id}`"
                            placeholder="Choose a position"
                            trigger-class="min-w-48 max-lg:min-h-11"
                            @update:model-value="
                                (v) => (invitePick[member.id] = String(v))
                            "
                        />
                        <Button
                            variant="outline"
                            class="max-lg:min-h-11"
                            :disabled="!invitePick[member.id]"
                            data-test="pool-invite"
                            @click="askInvite(member)"
                            >Invite</Button
                        >
                        <span
                            v-if="!invitePick[member.id]"
                            class="text-sm text-muted-foreground"
                            data-test="pool-invite-why"
                            >Choose a position first.</span
                        >
                    </div>
                    <p v-else class="text-muted-foreground">
                        No open position of this type.
                    </p>
                </li>
            </ul>
        </section>

        <!-- One application -->
        <Sheet
            :open="viewing !== null"
            @update:open="(open) => !open && (viewing = null)"
        >
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-lg"
                data-test="application-sheet"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>{{
                        viewing?.purged
                            ? 'Application (details deleted)'
                            : viewing?.name
                    }}</SheetTitle>
                    <SheetDescription class="sr-only"
                        >{{ viewing?.position }} · sent
                        {{ viewing?.submittedAt }}</SheetDescription
                    >
                </SheetHeader>
                <div
                    v-if="viewing"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                >
                    <ErrorState
                        v-if="(errors.to || failure) && !locumConfirm"
                        :message="errors.to ?? failure ?? ''"
                    />
                    <div :class="APP_BAND" data-test="application-band">
                        <p class="truncate text-[12.5px] text-white/85">
                            {{ viewing.position }} · sent
                            {{ viewing.submittedAt }}
                        </p>
                        <p class="truncate text-xl font-extrabold">
                            {{
                                viewing.purged
                                    ? 'Application (details deleted)'
                                    : viewing.name
                            }}
                        </p>
                        <p class="mt-1.5 flex flex-wrap gap-1.5">
                            <span :class="APP_CHIP">{{
                                viewing.statusLabel
                            }}</span>
                            <span v-if="viewing.closedAt" :class="APP_CHIP"
                                >Closed {{ viewing.closedAt }}</span
                            >
                            <span v-if="viewing.poolUntil" :class="APP_CHIP"
                                >In the talent pool until
                                {{ viewing.poolUntil }}</span
                            >
                        </p>
                    </div>

                    <!-- HR-17c follow-up (b): HR gives more time; the count restarts from today. -->
                    <div
                        v-if="viewing.autoRejectOn"
                        :class="APP_GROUP"
                        class="gap-2"
                    >
                        <p
                            v-if="viewing.autoRejectOn"
                            class="flex items-start gap-2 text-sm"
                            :class="
                                viewing.autoRejectSoon
                                    ? 'rounded-[14px] bg-warning/10 p-2 text-foreground'
                                    : 'text-muted-foreground'
                            "
                            :role="
                                viewing.autoRejectSoon ? 'status' : undefined
                            "
                            data-test="application-auto-reject"
                        >
                            <TriangleAlert
                                v-if="viewing.autoRejectSoon"
                                class="mt-0.5 size-4 shrink-0 text-warning"
                                aria-hidden="true"
                            />
                            <span
                                >{{
                                    viewing.status === 'scheduling'
                                        ? 'If the candidate does not choose times,'
                                        : 'Without a decision,'
                                }}
                                KPJaya closes this application on
                                {{ viewing.autoRejectOn }} and lets the
                                candidate know it was not successful.</span
                            >
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="min-h-11 self-start sm:min-h-9"
                            :disabled="
                                extending ||
                                viewing.extensionsUsed >= viewing.extensionsMax
                            "
                            aria-describedby="application-extend-help"
                            data-test="application-extend"
                            @click="extendDeadline"
                        >
                            Give {{ viewing.extendDays }} more working days
                        </Button>
                        <p
                            id="application-extend-help"
                            class="text-xs text-muted-foreground"
                            data-test="application-extend-help"
                        >
                            <template
                                v-if="
                                    viewing.extensionsUsed >=
                                    viewing.extensionsMax
                                "
                                >More time has been given
                                {{ viewing.extensionsMax }} times in this stage.
                                Close the application or move it on; for a real
                                exception, ask the Director.</template
                            >
                            <template v-else
                                >{{ viewing.extensionsUsed }} of
                                {{ viewing.extensionsMax }} extensions used. The
                                3 working days count again from today. Nothing
                                is sent to the candidate.</template
                            >
                        </p>
                        <InputError :message="extendError" />
                    </div>

                    <!-- HR-17c: the candidate's times at Scheduling, the confirmed interview at Interview. -->
                    <section
                        v-if="viewing.interview"
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                        aria-labelledby="interview-title"
                        data-test="application-interview"
                    >
                        <h3 id="interview-title" class="font-semibold">
                            Interview
                            <span
                                v-if="viewing.interview.branch"
                                class="font-normal text-muted-foreground"
                                >· {{ viewing.interview.branch }}</span
                            >
                        </h3>
                        <template v-if="viewing.interview.confirmed">
                            <p class="text-sm">
                                Confirmed for
                                <strong>{{
                                    viewing.interview.confirmed
                                }}</strong
                                >.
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
                            <Button
                                variant="outline"
                                class="w-fit max-lg:min-h-11"
                                :disabled="interviewAction.processing"
                                data-test="interview-cancel"
                                @click="
                                    Object.assign(interviewAction, {
                                        cancelOpen: true,
                                        reason: '',
                                    })
                                "
                                >Cancel and ask for new times</Button
                            >
                            <div
                                class="flex flex-col gap-1"
                                data-test="interview-downloads"
                            >
                                <h4 class="text-sm font-medium">
                                    Interview documents
                                </h4>
                                <p
                                    v-if="!viewing.interview.documents?.length"
                                    class="text-sm text-muted-foreground"
                                >
                                    None for this position type. Add them in
                                    Settings.
                                </p>
                                <ul v-else class="flex flex-col gap-1 text-sm">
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
                        </template>
                        <template v-else-if="viewing.interview.picks.length">
                            <p class="text-sm text-muted-foreground">
                                The candidate's three times. Confirm one; the
                                candidate is told.
                            </p>
                            <ul class="flex flex-col gap-2">
                                <li
                                    v-for="pick in viewing.interview.picks"
                                    :key="pick.start"
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-[14px] bg-background/60 px-3 py-2 text-sm"
                                >
                                    <span>
                                        {{ pick.label }}
                                        <span
                                            v-if="pick.taken || pick.past"
                                            class="text-muted-foreground"
                                            >·
                                            {{
                                                pick.taken
                                                    ? 'already taken'
                                                    : 'passed'
                                            }}</span
                                        >
                                    </span>
                                    <Button
                                        variant="outline"
                                        class="max-lg:min-h-11"
                                        :disabled="
                                            pick.taken ||
                                            pick.past ||
                                            interviewAction.processing
                                        "
                                        :aria-label="`Confirm ${pick.label}`"
                                        data-test="interview-confirm"
                                        @click="askConfirm(pick)"
                                        >Confirm</Button
                                    >
                                </li>
                            </ul>
                            <Button
                                variant="outline"
                                class="w-fit max-lg:min-h-11"
                                :disabled="interviewAction.processing"
                                data-test="interview-ask-again"
                                @click="interviewPost('ask-again')"
                                >None suit: ask for new times</Button
                            >
                        </template>
                        <p v-else class="text-sm text-muted-foreground">
                            Waiting for the candidate to choose three times on
                            their private page.
                        </p>
                        <InputError :message="errors.start" />
                    </section>

                    <!-- The stage's own action comes first; the application's details follow (Daniel, HR-17a). -->
                    <form
                        v-if="viewing.status === 'phone_screening'"
                        id="screening-form"
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                        aria-labelledby="screening-form-title"
                        data-test="screening-form"
                        @submit.prevent="recordPass"
                    >
                        <h3
                            id="screening-form-title"
                            class="text-sm font-semibold"
                        >
                            Record the phone call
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
                        <p v-else class="text-sm text-muted-foreground">
                            No call checklist yet. Add the questions you ask in
                            Settings.
                        </p>
                        <fieldset
                            class="flex flex-col gap-1.5"
                            :aria-invalid="errors.rating ? 'true' : undefined"
                            aria-describedby="screening-rating-ends screening-rating-error"
                            data-test="screening-rating"
                        >
                            <legend class="mb-1 text-sm font-medium">
                                How did they come across?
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

                    <section
                        v-if="viewing.screening"
                        class="flex flex-col gap-2 rounded-[18px] bg-muted/50 px-4 py-3 text-sm"
                        aria-labelledby="screening-record-title"
                        data-test="screening-record"
                    >
                        <h3 id="screening-record-title" class="font-semibold">
                            Phone screening:
                            {{
                                viewing.screening.outcome === 'pass'
                                    ? 'passed'
                                    : 'rejected'
                            }}, rating {{ viewing.screening.rating }} of 5
                        </h3>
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
                        v-if="['passed', 'failed'].includes(viewing.status)"
                        class="flex flex-col gap-2 rounded-[18px] bg-muted/50 px-4 py-3"
                        aria-labelledby="after-result-title"
                        data-test="application-after-result"
                    >
                        <h3
                            id="after-result-title"
                            class="text-sm font-semibold"
                        >
                            After the result
                        </h3>
                        <p class="text-sm" data-test="application-pool-state">
                            {{
                                viewing.poolUntil
                                    ? `In the talent pool until ${viewing.poolUntil}.`
                                    : viewing.poolConsent
                                      ? 'Ticked the talent pool, but no pool period is set or it has ended.'
                                      : 'Not in the talent pool.'
                            }}
                        </p>
                        <p
                            class="sr-only"
                            role="status"
                            data-test="application-locum-announce"
                        >
                            {{ locumAnnounce }}
                        </p>
                        <template v-if="viewing.status === 'passed'">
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
                                Staff account:
                                {{ viewing.accountRequest.statusLabel }} ·
                                {{ viewing.accountRequest.at }}
                            </p>
                            <p
                                v-else-if="viewing.type === 'locum'"
                                class="text-sm text-muted-foreground"
                            >
                                No offer is made in KPJaya. When they accept,
                                make the locum file. KPJaya then asks the
                                account administrator for their sign-in.
                            </p>
                            <p v-else class="text-sm text-muted-foreground">
                                No offer is made in KPJaya. When they accept,
                                ask the account administrator for a staff
                                account.
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    v-if="
                                        viewing.type === 'locum' &&
                                        !viewing.locumHire &&
                                        viewing.accountRequest?.status !==
                                            'open' &&
                                        viewing.accountRequest?.status !==
                                            'done' &&
                                        !viewing.purged
                                    "
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="accountAction.processing"
                                    data-test="application-locum-make"
                                    @click="askLocumFile"
                                    >Make the locum file and ask for a
                                    sign-in</Button
                                >
                                <Button
                                    v-if="
                                        viewing.type !== 'locum' &&
                                        viewing.accountRequest?.status !==
                                            'open' &&
                                        viewing.accountRequest?.status !==
                                            'done' &&
                                        !viewing.purged
                                    "
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="accountAction.processing"
                                    data-test="application-account-ask"
                                    @click="
                                        accountPost(
                                            `/hr/applications/${viewing.id}/account-request`,
                                            viewing.lockVersion,
                                        )
                                    "
                                    >Ask for a staff account</Button
                                >
                                <Button
                                    v-if="
                                        viewing.accountRequest?.status ===
                                        'open'
                                    "
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="accountAction.processing"
                                    data-test="application-account-cancel"
                                    @click="
                                        accountPost(
                                            `/hr/applications/account-requests/${viewing.accountRequest.id}/cancel`,
                                            viewing.accountRequest.lockVersion,
                                        )
                                    "
                                    >Cancel the request</Button
                                >
                            </div>
                        </template>
                    </section>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                        aria-labelledby="application-details-title"
                    >
                        <h3
                            id="application-details-title"
                            class="text-xs font-normal text-muted-foreground"
                        >
                            Application
                        </h3>
                        <dl
                            v-if="!viewing.purged"
                            class="grid gap-3 text-sm sm:grid-cols-2"
                        >
                            <div>
                                <dt class="text-muted-foreground">Phone</dt>
                                <dd>
                                    <MaskedValue
                                        v-if="viewing.phoneMask"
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
                                    <span v-else class="text-muted-foreground"
                                        >None given</span
                                    >
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Email</dt>
                                <dd>
                                    <MaskedValue
                                        v-if="viewing.emailMask"
                                        label="Email"
                                        field="email"
                                        :mask="viewing.emailMask"
                                        worker-id=""
                                        show-field="email"
                                        :url="`/hr/applications/${viewing.id}/show-contact`"
                                        :reset-key="viewing.id"
                                    />
                                    <span v-else class="text-muted-foreground"
                                        >None given</span
                                    >
                                </dd>
                            </div>
                            <div v-for="d in viewing.details" :key="d.label">
                                <dt class="text-muted-foreground">
                                    {{ d.label }}
                                </dt>
                                <dd class="break-words">{{ d.value }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-muted-foreground">Message</dt>
                                <dd class="break-words whitespace-pre-line">
                                    {{ viewing.message ?? '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Privacy notice
                                </dt>
                                <dd>
                                    Version {{ viewing.privacyNoticeVersion }}
                                </dd>
                            </div>
                        </dl>
                        <p v-else class="text-sm text-muted-foreground">
                            The applicant's details and CV were deleted after
                            the retention period. The step and dates are kept.
                        </p>
                        <Button
                            v-if="viewing.hasCv"
                            as-child
                            variant="outline"
                            class="w-fit max-lg:min-h-11"
                        >
                            <a
                                :href="`/hr/applications/${viewing.id}/cv`"
                                :aria-label="`Open CV (PDF, ${viewing.cvKb} KB)`"
                                data-test="application-cv"
                                >Open CV ({{ viewing.cvKb }} KB)</a
                            >
                        </Button>
                        <p
                            v-if="viewing.hasCv"
                            class="text-xs text-muted-foreground"
                        >
                            Each open of a CV is recorded.
                        </p>
                    </section>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                        aria-labelledby="application-messages-title"
                        data-test="application-messages"
                    >
                        <h3
                            id="application-messages-title"
                            class="text-xs font-normal text-muted-foreground"
                        >
                            Messages
                        </h3>
                        <p
                            v-if="!viewing.messages.length"
                            class="text-sm text-muted-foreground"
                        >
                            No messages yet.
                        </p>
                        <ul v-else class="flex flex-col gap-2">
                            <li
                                v-for="(m, i) in viewing.messages"
                                :key="i"
                                class="rounded-[14px] bg-background/60 px-3 py-1 text-sm"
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
                </div>
                <div
                    v-if="
                        viewing &&
                        (viewing.status === 'phone_screening' ||
                            moveSteps.length)
                    "
                    :class="APP_FOOT"
                    data-test="application-foot"
                >
                    <DropdownMenu v-if="footSteps.rest.length">
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="secondary"
                                class="min-h-11 flex-1"
                                :disabled="moving.processing"
                                aria-label="Move to another step"
                                data-test="application-move-more"
                                >More
                                <ChevronDown class="size-4" aria-hidden="true"
                            /></Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start" side="top">
                            <DropdownMenuItem
                                v-for="step in footSteps.rest"
                                :key="step.value"
                                :data-test="`application-move-${step.value}`"
                                @select="askMove(step.value)"
                                >{{
                                    arrangedOutside(step.value)
                                        ? 'Arranged outside KPJaya'
                                        : step.label
                                }}</DropdownMenuItem
                            >
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <Button
                        v-for="step in footSteps.direct"
                        :key="step.value"
                        type="button"
                        :variant="
                            [
                                'not_taken_forward',
                                'withdrawn',
                                'passed',
                                'failed',
                            ].includes(step.value) ||
                            arrangedOutside(step.value)
                                ? 'outline'
                                : 'default'
                        "
                        class="h-auto min-h-11 flex-1 whitespace-normal"
                        :disabled="moving.processing"
                        :data-test="`application-move-${step.value}`"
                        @click="askMove(step.value)"
                        >{{
                            arrangedOutside(step.value)
                                ? 'Arranged outside KPJaya'
                                : step.label
                        }}</Button
                    >
                    <template v-if="viewing.status === 'phone_screening'">
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 flex-1 border-destructive/50 text-destructive hover:bg-destructive/10"
                            :disabled="screening.processing"
                            data-test="screening-reject"
                            @click="askReject"
                            >Reject…</Button
                        >
                        <Button
                            type="submit"
                            form="screening-form"
                            class="h-auto min-h-11 flex-[2] whitespace-normal"
                            :disabled="screening.processing"
                            data-test="screening-pass"
                            >{{
                                screening.processing &&
                                screening.outcome === 'pass'
                                    ? 'Saving…'
                                    : 'Pass: schedule the interview'
                            }}</Button
                        >
                    </template>
                    <Button
                        v-else-if="footSteps.main"
                        type="button"
                        class="h-auto min-h-11 flex-[2] whitespace-normal"
                        :disabled="moving.processing"
                        :data-test="`application-move-${footSteps.main.value}`"
                        @click="askMove(footSteps.main.value)"
                        >{{ footSteps.main.label }}</Button
                    >
                </div>
            </SheetContent>
        </Sheet>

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
            title="Invite to this position?"
            description="A new application starts at phone screening with the same answers and CV, and the candidate gets a new private link. Call them soon: like any application at phone screening, the daily check closes it as Auto-rejected after 3 working days without a decision."
            :hero="{
                label: 'Applicant',
                value: inviting?.member.name,
                detail: `To ${inviting?.position.label ?? ''}`,
            }"
            confirm-label="Invite"
            :processing="inviteProcessing"
            @update:open="(open) => !open && (inviting = null)"
            @confirm="sendInvite"
        />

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
                <legend class="mb-1 text-sm font-medium">
                    How does it happen?
                </legend>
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
                <legend class="mb-1 text-sm font-medium">Why?</legend>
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
                <legend class="mb-1 text-sm font-medium">Why?</legend>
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
                    ? 'This records that the candidate passed the interview and closes the application. The retention period starts from today. Any offer is made outside KPJaya.'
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
        :title="positionForm.position ? 'Edit position' : 'Add a position'"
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
