<script setup lang="ts">
// HR-4a /hr/records: My HR details (everyone) and Staff files (Director, HR Manager). HR-PLAN 11.2 and 11.6.
import { Head, Link } from '@inertiajs/vue3';
import { computed, defineAsyncComponent } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import CorrectionSheet from '@/components/hr/records/CorrectionSheet.vue';
import DocumentList from '@/components/hr/records/DocumentList.vue';
import OwnValue from '@/components/hr/records/OwnValue.vue';
import StaffFilesFrame from '@/components/hr/records/StaffFilesFrame.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import {
    addressLine,
    dateLabel,
    statusTone,
} from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';

import { useRecordsPage } from '@/composables/hr/useRecordsPage';
import type { RecordsPageProps } from '@/composables/hr/useRecordsPage';
import { openRow } from '@/composables/useRowLink';
import { dots, HR_ROW } from '@/lib/hr-ui';

const props = defineProps<RecordsPageProps>();
const StaffFile = defineAsyncComponent(
    () => import('@/pages/HR/StaffFile.vue'),
);

const {
    errors,
    my,
    notGiven,
    ownIdentity,
    identityMask,
    recordedFor,
    pendingKinds,
    correctionKind,
    correctionOpen,
    askCorrection,
    contactOpen,
    contact,
    editContact,
    saveContact,
    withdrawing,
    withdrawBusy,
    withdrawCorrection,
    correctionTone,
    correctionStatus,
    retentionConfirm,
    retentionLine,
    editRetention,
    retentionEdit,
    reviewRetention,
    dayCount,
    retentionAsked,
    retentionMessage,
    sendRetention,
    retentionDays,
    newItem,
    startItem,
    addItem,
    archiveItem,
} = useRecordsPage(props);

const CHECKLISTS = [
    { value: 'onboarding', label: 'Onboarding' },
    { value: 'offboarding', label: 'Offboarding' },
] as const;
const itemsOf = (list: string) =>
    props.records.settings?.items.filter((i) => i.list === list) ?? [];

// The blue card of the contact pop-up repeats what is typed.
const contactDetail = computed(() => {
    const place = [contact.address.city, contact.address.state]
        .map((v) => v.trim())
        .filter(Boolean)
        .join(', ');

    return dots(
        place,
        contact.emergency.name.trim() &&
            `Emergency: ${contact.emergency.name.trim()}`,
        'HR sees the change',
    );
});
const title = computed(
    () =>
        ({
            my: 'My HR details',
            payslips: 'My payslips',
            files: 'Staff files',
        })[props.records.tab],
);
</script>

<template>
    <Head :title="records.settings ? 'HR Policies' : title" />
    <!-- Documents and checklist items, a page of HR Policies -->
    <template v-if="records.settings">
        <HrPolicies section="records" />
        <div
            class="flex min-w-0 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
            data-test="records-settings"
        >
            <ErrorState
                v-if="errors.records && !retentionConfirm.row"
                :message="errors.records"
            />
            <PolicyCard
                title="How long documents are kept"
                sub="Counted from the day the person's employment ends."
            >
                <PolicyTable
                    caption="How long documents are kept"
                    :heads="['Document', 'Kept for', '']"
                    :widths="['w-[38%]', '', 'w-28']"
                >
                    <tr
                        v-for="r in records.settings.retentions"
                        :key="r.category"
                        data-test="retention-row"
                    >
                        <th scope="row">{{ r.label }}</th>
                        <td>
                            {{
                                r.days === null
                                    ? 'Not set (kept)'
                                    : dayCount(r.days)
                            }}<span
                                v-if="r.pendingDays && r.pendingFrom"
                                class="block text-[12.5px] text-muted-foreground"
                                >Changes to {{ dayCount(r.pendingDays) }} on
                                {{ dateLabel(r.pendingFrom) }}</span
                            >
                        </td>
                        <td>
                            <Button
                                type="button"
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`Change how long ${r.label} is kept`"
                                @click="editRetention(r)"
                            >
                                Change
                            </Button>
                        </td>
                    </tr>
                </PolicyTable>
            </PolicyCard>
            <div class="grid items-start gap-4 lg:grid-cols-2">
                <PolicyCard
                    v-for="list in CHECKLISTS"
                    :key="list.value"
                    :title="list.label"
                    :data-test="`checklist-${list.value}`"
                >
                    <p
                        v-if="!itemsOf(list.value).length"
                        class="text-[13.5px] text-muted-foreground"
                    >
                        No items yet.
                    </p>
                    <PolicyTable
                        v-else
                        :caption="`${list.label} checklist items`"
                        :heads="['Item', '']"
                        :widths="['', 'w-28']"
                    >
                        <tr v-for="item in itemsOf(list.value)" :key="item.id">
                            <th scope="row">
                                {{ item.label
                                }}<span
                                    v-if="item.aboutAccount"
                                    class="block text-[12px] font-normal text-muted-foreground"
                                    >asks the account administrator</span
                                >
                            </th>
                            <td>
                                <Button
                                    type="button"
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`Archive ${item.label}`"
                                    @click="archiveItem(item)"
                                >
                                    Archive
                                </Button>
                            </td>
                        </tr>
                    </PolicyTable>
                    <div>
                        <Button
                            variant="outline"
                            class="min-h-11 sm:min-h-9"
                            :aria-label="`Add item to ${list.label}`"
                            @click="startItem(list.value)"
                            >Add item</Button
                        >
                    </div>
                </PolicyCard>
            </div>
        </div>
        <HrFormDialog
            :open="retentionEdit !== null"
            title="Change how long it is kept"
            :description="`Days after the person's last employment period ends; files of current staff are always kept. Leave it empty to keep these documents. A first or shorter period starts after ${records.settings?.graceDays} days, so a mistake can be undone.`"
            :hero="{
                label: 'Document',
                value: retentionEdit?.label,
                detail: retentionEdit
                    ? retentionLine(retentionEdit)
                    : undefined,
            }"
            width="sm:max-w-[480px]"
            data-test="retention-sheet"
            @update:open="(v: boolean) => !v && (retentionEdit = null)"
        >
            <form
                v-if="retentionEdit"
                id="retention-form"
                class="grid gap-1.5"
                data-test="retention-form"
                @submit.prevent="reviewRetention"
            >
                <Label for="retention-days">Days</Label>
                <Input
                    id="retention-days"
                    v-model="retentionDays[retentionEdit.category]"
                    type="number"
                    min="1"
                    max="36500"
                    inputmode="numeric"
                    class="max-lg:h-11"
                    placeholder="Not set"
                />
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="retentionEdit = null"
                    >Cancel</Button
                >
                <Button type="submit" form="retention-form">Save</Button>
            </template>
        </HrFormDialog>
        <HrFormDialog
            v-model:open="newItem.open"
            title="Add a checklist item"
            :hero="{
                label:
                    CHECKLISTS.find((l) => l.value === newItem.list)?.label ??
                    '',
                value: newItem.label.trim() || 'New item',
                detail: newItem.aboutAccount
                    ? 'Asks the account administrator'
                    : undefined,
            }"
            width="sm:max-w-[480px]"
            data-test="item-sheet"
        >
            <form id="item-form" class="grid gap-4" @submit.prevent="addItem">
                <div class="grid gap-1.5">
                    <Label for="item-label">Item</Label>
                    <Input
                        id="item-label"
                        v-model="newItem.label"
                        maxlength="160"
                        class="max-lg:h-11"
                        :aria-invalid="!!errors.label"
                    />
                    <InputError :message="errors.label" />
                </div>
                <label
                    class="flex min-h-11 items-center gap-2 text-sm lg:min-h-8"
                    ><input
                        v-model="newItem.aboutAccount"
                        type="checkbox"
                        class="size-4"
                    />
                    About the KPJaya account (HR asks the account
                    administrator)</label
                >
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="newItem.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="item-form"
                    :disabled="newItem.processing"
                    >{{ newItem.processing ? 'Saving…' : 'Add item' }}</Button
                >
            </template>
        </HrFormDialog>
        <OperationalConfirmDialog
            :open="retentionConfirm.row !== null"
            title="Save this retention?"
            :description="retentionMessage"
            :hero="{
                label: 'Keep files for',
                value: retentionAsked,
                detail: `${retentionConfirm.row?.label ?? ''}, after the last day`,
            }"
            confirm-label="Save"
            processing-label="Saving…"
            :processing="retentionConfirm.processing"
            :error="errors.retention_days ?? errors.records"
            @update:open="(v: boolean) => !v && (retentionConfirm.row = null)"
            @confirm="sendRetention"
        />
    </template>
    <!-- Staff files: the first person who needs attention is open beside the list. -->
    <StaffFile
        v-else-if="records.files && records.file"
        :file="records.file"
        :files="records.files"
        :can-manage="records.canManage"
        index
    />
    <StaffFilesFrame
        v-else-if="records.files"
        :files="records.files"
        :options="records.options"
        :can-manage="records.canManage"
        :current="null"
        index
    />
    <div v-else class="flex w-full flex-col gap-4 px-4 py-4 md:px-5">
        <div class="flex flex-col gap-1">
            <!-- People hub (owner, 9 Dec 2026): the hub tabs beside the title, this page's sections on the right. -->
            <!-- leading-[1.45] as on Credentials and Job applications, so the hub tabs sit on the same line on all three. -->
            <PageHeader
                eyebrow="Human Capital"
                class="leading-[1.45]"
                :title="title"
            >
                <template #title-extra>
                    <HrHubTabs
                        hub="people"
                        :current="
                            records.tab === 'payslips' ? 'payslips' : 'records'
                        "
                        own
                    />
                </template>
            </PageHeader>
            <SyntheticNote />
        </div>

        <ErrorState
            v-if="errors.records && !correctionOpen && !contactOpen"
            :message="errors.records"
        />

        <!-- My HR details -->
        <section
            v-if="records.tab === 'my' && my"
            aria-labelledby="my-hr-title"
            class="flex flex-col gap-4"
            data-test="my-hr"
        >
            <h2 id="my-hr-title" class="sr-only">My HR details</h2>
            <!-- HR-5c: SOPs to read, linking to /hr/sops; inside KPJaya only. -->
            <div
                v-if="sopsToRead"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-test="sops-to-read"
            >
                <p class="text-sm">
                    <span class="font-semibold">SOPs to read:</span>
                    {{ sopsToRead }}
                </p>
                <Button as-child variant="outline" class="max-lg:min-h-11">
                    <Link href="/hr/sops">Open SOPs</Link>
                </Button>
            </div>
            <!-- HR-8: memos to read, linking to /hr/memos; inside KPJaya only. -->
            <div
                v-if="memosToRead"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-test="memos-to-read"
            >
                <p class="text-sm">
                    <span class="font-semibold">Memos to read:</span>
                    {{ memosToRead }}
                </p>
                <Button as-child variant="outline" class="max-lg:min-h-11">
                    <Link href="/hr/memos">Open memos</Link>
                </Button>
            </div>
            <!-- HR-10a: letters HR issued to you, linking to /hr/letters. -->
            <div
                v-if="lettersMine"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-test="letters-mine"
            >
                <p class="text-sm">
                    <span class="font-semibold">Letters from HR:</span>
                    {{ lettersMine }}
                </p>
                <Button as-child variant="outline" class="max-lg:min-h-11">
                    <Link href="/hr/letters">Open letters</Link>
                </Button>
            </div>
            <EmptyState
                v-if="!my.hasFile"
                title="HR has not opened your staff file yet."
                description="When they do, your employment, personal and bank details appear here. Ask HR if you expected to see them."
            />
            <template v-else-if="my.worker && my.personal">
                <div
                    class="flex flex-wrap items-center gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <p class="text-base font-semibold">{{ my.worker.name }}</p>
                    <span class="text-sm text-muted-foreground">{{
                        my.worker.role
                    }}</span>
                    <StatusBadge
                        :status="my.worker.status"
                        :label="my.worker.statusLabel"
                        :tone="statusTone(my.worker.status)"
                    />
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <section
                        class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        aria-labelledby="my-employment"
                    >
                        <h3
                            id="my-employment"
                            class="mb-3 text-sm font-semibold"
                        >
                            Employment
                        </h3>
                        <dl class="grid gap-3 text-sm">
                            <div>
                                <dt class="text-muted-foreground">Position</dt>
                                <dd>
                                    {{
                                        my.position
                                            ? [
                                                  my.position.title,
                                                  my.position.department,
                                              ]
                                                  .filter((p) => p)
                                                  .join(' · ')
                                            : notGiven
                                    }}
                                </dd>
                            </div>
                            <div v-for="(p, i) in my.periods" :key="i">
                                <dt class="text-muted-foreground">
                                    {{ p.typeLabel }}
                                </dt>
                                <dd>
                                    From {{ dateLabel(p.startsOn) }}
                                    <template v-if="p.endsOn"
                                        >to {{ dateLabel(p.endsOn) }}</template
                                    >
                                    <template
                                        v-if="
                                            p.probationEndsOn && !p.confirmedOn
                                        "
                                    >
                                        · probation to
                                        {{
                                            dateLabel(p.probationEndsOn)
                                        }}</template
                                    >
                                    <template v-if="p.confirmedOn">
                                        · confirmed
                                        {{ dateLabel(p.confirmedOn) }}</template
                                    >
                                </dd>
                            </div>
                            <p
                                v-if="!my.periods?.length"
                                class="text-muted-foreground"
                            >
                                No employment period yet.
                            </p>
                        </dl>
                    </section>

                    <section
                        class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        aria-labelledby="my-bank"
                    >
                        <h3 id="my-bank" class="mb-3 text-sm font-semibold">
                            Bank
                        </h3>
                        <dl class="grid gap-3 text-sm">
                            <div>
                                <dt class="text-muted-foreground">Account</dt>
                                <dd class="flex flex-col gap-1">
                                    <template v-if="my.bank">
                                        <span class="break-words"
                                            >{{ my.bank.bankName }} ·
                                            {{ my.bank.holder }}</span
                                        >
                                        <OwnValue
                                            label="Account number"
                                            field="account number"
                                            :mask="`Account •••• ${my.bank.account.slice(-4)}`"
                                            :value="my.bank.account"
                                            :last4="my.bank.account.slice(-4)"
                                        />
                                    </template>
                                    <span v-else>{{ notGiven }}</span>
                                </dd>
                            </div>
                        </dl>
                        <p v-if="pendingKinds.has('bank')" class="mt-3">
                            <StatusBadge
                                status="pending"
                                label="Correction waiting"
                                tone="neutral"
                            />
                        </p>
                        <Button
                            v-else
                            variant="outline"
                            size="sm"
                            class="mt-3 max-lg:min-h-11"
                            data-test="ask-bank"
                            @click="askCorrection('bank')"
                        >
                            Ask for a correction
                        </Button>
                    </section>
                </div>

                <section
                    class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    aria-labelledby="my-personal"
                >
                    <h3 id="my-personal" class="mb-3 text-sm font-semibold">
                        Personal
                    </h3>
                    <dl class="grid gap-4 text-sm sm:grid-cols-2">
                        <div
                            v-for="item in [
                                {
                                    kind: 'legal_name',
                                    label: 'Legal name',
                                    value: my.personal.legalName,
                                },
                                {
                                    kind: 'identity',
                                    label: 'Identity number',
                                    value: my.personal.identity
                                        ? ownIdentity
                                        : null,
                                },
                                {
                                    kind: 'date_of_birth',
                                    label: 'Date of birth',
                                    value: my.personal.dateOfBirth
                                        ? dateLabel(my.personal.dateOfBirth)
                                        : null,
                                },
                                {
                                    kind: 'nationality',
                                    label: 'Nationality',
                                    value: my.personal.nationality,
                                },
                            ]"
                            :key="item.kind"
                            class="flex flex-col gap-1"
                        >
                            <dt class="text-muted-foreground">
                                {{ item.label }}
                            </dt>
                            <dd
                                v-if="
                                    item.kind === 'identity' &&
                                    my.personal.identity
                                "
                            >
                                <OwnValue
                                    label="Identity number"
                                    field="identity number"
                                    :mask="identityMask"
                                    :value="ownIdentity"
                                    :last4="
                                        my.personal.identity.number.slice(-4)
                                    "
                                />
                            </dd>
                            <dd v-else class="break-words">
                                {{ item.value ?? notGiven }}
                            </dd>
                            <dd>
                                <StatusBadge
                                    v-if="pendingKinds.has(item.kind)"
                                    status="pending"
                                    label="Correction waiting"
                                    tone="neutral"
                                    :data-test="`waiting-${item.kind}`"
                                />
                                <Button
                                    v-else
                                    variant="outline"
                                    size="sm"
                                    class="max-lg:min-h-11"
                                    :data-test="`ask-${item.kind}`"
                                    @click="askCorrection(item.kind)"
                                >
                                    Ask for a correction
                                </Button>
                            </dd>
                        </div>
                        <div class="flex flex-col gap-1">
                            <dt class="text-muted-foreground">
                                Preferred name
                            </dt>
                            <dd>{{ my.personal.preferredName ?? notGiven }}</dd>
                        </div>
                        <div
                            v-for="n in [
                                {
                                    label: 'Income tax number',
                                    value: my.personal.taxNumber,
                                },
                                {
                                    label: 'EPF number',
                                    value: my.personal.epfNumber,
                                },
                                {
                                    label: 'SOCSO number',
                                    value: my.personal.socsoNumber,
                                },
                            ]"
                            :key="n.label"
                            class="flex flex-col gap-1"
                            data-test="my-number"
                        >
                            <dt class="text-muted-foreground">{{ n.label }}</dt>
                            <dd>
                                <OwnValue
                                    v-if="n.value"
                                    :label="n.label"
                                    :field="n.label.toLowerCase()"
                                    :mask="`•••• ${n.value.slice(-4)}`"
                                    :value="n.value"
                                    :last4="n.value.slice(-4)"
                                />
                                <template v-else>{{ notGiven }}</template>
                            </dd>
                        </div>
                    </dl>
                    <div class="mt-4 border-t pt-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <h4 class="text-sm font-semibold">
                                Contact details you can change
                            </h4>
                            <Button
                                variant="outline"
                                size="sm"
                                class="max-lg:min-h-11"
                                data-test="edit-contact"
                                @click="editContact"
                                >Edit</Button
                            >
                        </div>
                        <dl class="mt-3 grid gap-4 text-sm sm:grid-cols-3">
                            <div>
                                <dt class="text-muted-foreground">Address</dt>
                                <dd class="break-words">
                                    {{
                                        addressLine(my.personal.address) ||
                                        notGiven
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Personal phone
                                </dt>
                                <dd>
                                    {{ my.personal.personalPhone ?? notGiven }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Emergency contact
                                </dt>
                                <dd class="break-words">
                                    {{
                                        my.personal.emergencyContact
                                            ? [
                                                  my.personal.emergencyContact
                                                      .name,
                                                  my.personal.emergencyContact
                                                      .relationship,
                                                  my.personal.emergencyContact
                                                      .phone,
                                              ]
                                                  .filter((p) => p)
                                                  .join(' · ')
                                            : notGiven
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>

                <section
                    v-if="my.corrections?.length"
                    class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    aria-labelledby="my-corrections"
                >
                    <h3 id="my-corrections" class="mb-3 text-sm font-semibold">
                        My corrections
                    </h3>
                    <ul class="flex flex-col divide-y">
                        <li
                            v-for="c in my.corrections"
                            :key="c.id"
                            class="flex flex-wrap items-center gap-2 py-2 text-sm"
                            data-test="my-correction"
                        >
                            <span class="font-medium">{{ c.kindLabel }}</span>
                            <span class="text-muted-foreground">{{
                                c.reasonLabel
                            }}</span>
                            <StatusBadge
                                :status="c.status"
                                :label="correctionStatus(c)"
                                :tone="correctionTone(c.status)"
                            />
                            <span
                                v-if="c.decisionLabel"
                                class="text-muted-foreground"
                                >{{ c.decisionLabel }}</span
                            >
                            <Button
                                v-if="c.status === 'pending'"
                                variant="outline"
                                size="sm"
                                class="ml-auto max-lg:min-h-11"
                                @click="withdrawing = c"
                                >Withdraw</Button
                            >
                        </li>
                    </ul>
                </section>

                <section
                    class="flex flex-col gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    aria-labelledby="my-documents"
                    data-test="my-documents"
                >
                    <h3 id="my-documents" class="text-sm font-semibold">
                        My documents
                    </h3>
                    <DocumentList
                        :documents="my.documents ?? []"
                        :worker-id="my.workerId ?? ''"
                        :can-open="true"
                        empty-title="No documents yet."
                        empty-description="HR adds your contract and other documents here. Ask HR if one is missing."
                    />
                </section>
            </template>
        </section>

        <!-- HR-7c: your own payslips, newest first; each opens on its own page, and opening it is recorded. -->
        <section
            v-if="records.tab === 'payslips'"
            class="flex flex-col gap-3 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="my-payslips"
            data-test="my-payslips"
        >
            <h2 id="my-payslips" class="sr-only">My payslips</h2>
            <ul
                v-if="records.eaForms.length"
                class="flex flex-col gap-2"
                aria-label="My EA forms"
            >
                <li
                    v-for="f in records.eaForms"
                    :key="f.id"
                    class="flex cursor-pointer flex-wrap items-center justify-between gap-2 rounded-[14px] bg-info-wash px-4 py-3 text-sm"
                    data-test="my-ea-form"
                    @click="openRow($event, `/hr/ea-forms/${f.id}`)"
                >
                    <span class="min-w-0">
                        <span class="font-semibold">EA form {{ f.year }}</span>
                        <span class="block text-[12.5px] text-muted-foreground"
                            >For your income tax · issued {{ f.issuedOn }}</span
                        >
                    </span>
                    <Link
                        :href="`/hr/ea-forms/${f.id}`"
                        class="inline-flex items-center border border-foreground/40 bg-card hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="HR_ROW"
                        :aria-label="`Open EA form ${f.year}`"
                        >Open</Link
                    >
                </li>
            </ul>
            <ul v-if="records.payslips.length" class="flex flex-col divide-y">
                <li
                    v-for="p in records.payslips"
                    :key="p.id"
                    class="flex cursor-pointer flex-wrap items-center justify-between gap-2 rounded-lg py-2 text-sm hover:bg-muted/50"
                    data-test="my-payslip"
                    @click="openRow($event, `/hr/payslips/${p.id}`)"
                >
                    <span class="min-w-0">
                        <span class="font-medium">{{
                            p.kind === 'adjustment'
                                ? `${p.period} (adjustment)`
                                : p.period
                        }}</span>
                        <span class="text-muted-foreground">
                            · {{ p.group }} · issued {{ p.issuedOn }}</span
                        >
                    </span>
                    <Link
                        :href="`/hr/payslips/${p.id}`"
                        class="inline-flex items-center border border-foreground/40 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="HR_ROW"
                        :aria-label="`Open payslip for ${p.period}`"
                        >Open</Link
                    >
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                No payslips yet. Each one appears here once HR locks that
                month's payroll run.
            </p>
        </section>

        <CorrectionSheet
            v-model:open="correctionOpen"
            :kind="correctionKind"
            :kinds="records.options.correctionKinds"
            :reasons="records.options.correctionReasons"
            :recorded="recordedFor(correctionKind)"
        />

        <HrFormDialog
            v-model:open="contactOpen"
            title="Your contact details"
            :hero="{
                label: 'Your contact details',
                value: contact.phone.trim() || 'No phone yet',
                detail: contactDetail,
            }"
            data-test="contact-sheet"
        >
            <form
                id="contact-form"
                class="grid gap-4"
                @submit.prevent="saveContact"
            >
                <ErrorState v-if="errors.records" :message="errors.records" />
                <fieldset class="grid min-w-0 gap-3">
                    <legend class="sr-only">Address</legend>
                    <p class="text-[15px] font-semibold" aria-hidden="true">
                        Address
                    </p>
                    <div class="grid grid-cols-6 gap-3">
                        <div
                            v-for="part in [
                                {
                                    key: 'line1',
                                    label: 'Address line 1',
                                    span: 'col-span-6',
                                },
                                {
                                    key: 'line2',
                                    label: 'Address line 2 (optional)',
                                    span: 'col-span-6',
                                },
                                {
                                    key: 'postcode',
                                    label: 'Postcode',
                                    span: 'col-span-2',
                                },
                                {
                                    key: 'city',
                                    label: 'City',
                                    span: 'col-span-4',
                                },
                                {
                                    key: 'state',
                                    label: 'State',
                                    span: 'col-span-3',
                                },
                                {
                                    key: 'country',
                                    label: 'Country',
                                    span: 'col-span-3',
                                },
                            ] as const"
                            :key="part.key"
                            class="grid min-w-0 content-start gap-1.5"
                            :class="part.span"
                        >
                            <Label :for="`contact-${part.key}`">{{
                                part.label
                            }}</Label>
                            <Input
                                :id="`contact-${part.key}`"
                                v-model="contact.address[part.key]"
                                class="max-lg:h-11"
                            />
                            <InputError
                                :message="errors[`address.${part.key}`]"
                            />
                        </div>
                    </div>
                </fieldset>
                <section class="grid min-w-0 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="contact-phone">Personal phone</Label>
                        <Input
                            id="contact-phone"
                            v-model="contact.phone"
                            type="tel"
                            class="max-lg:h-11"
                            :aria-invalid="!!errors.personal_phone"
                        />
                        <InputError :message="errors.personal_phone" />
                    </div>
                </section>
                <fieldset class="grid min-w-0 gap-3">
                    <legend class="sr-only">Emergency contact</legend>
                    <p class="text-[15px] font-semibold" aria-hidden="true">
                        Emergency contact
                    </p>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="grid min-w-0 content-start gap-1.5">
                            <Label for="contact-em-name">Name</Label>
                            <Input
                                id="contact-em-name"
                                v-model="contact.emergency.name"
                                class="max-lg:h-11"
                            />
                            <InputError
                                :message="errors['emergency_contact.name']"
                            />
                        </div>
                        <div class="grid min-w-0 content-start gap-1.5">
                            <Label for="contact-em-rel">Relationship</Label>
                            <Input
                                id="contact-em-rel"
                                v-model="contact.emergency.relationship"
                                class="max-lg:h-11"
                            />
                            <InputError
                                :message="
                                    errors['emergency_contact.relationship']
                                "
                            />
                        </div>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="contact-em-phone">Phone</Label>
                        <Input
                            id="contact-em-phone"
                            v-model="contact.emergency.phone"
                            type="tel"
                            class="max-lg:h-11"
                        />
                        <InputError
                            :message="errors['emergency_contact.phone']"
                        />
                    </div>
                </fieldset>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="secondary"
                    @click="contactOpen = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="contact-form"
                    :disabled="contact.processing"
                    data-test="contact-save"
                    >{{ contact.processing ? 'Saving…' : 'Save' }}</Button
                >
            </template>
        </HrFormDialog>

        <OperationalConfirmDialog
            :open="withdrawing !== null"
            title="Withdraw this correction?"
            description="HR will no longer see it."
            :hero="{
                label: 'Correction',
                value: withdrawing?.kindLabel,
                detail: 'Sent to HR',
            }"
            destructive
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
            :processing="withdrawBusy"
            :error="errors.correction"
            @update:open="(v: boolean) => !v && (withdrawing = null)"
            @confirm="withdrawCorrection"
        />
    </div>
</template>
