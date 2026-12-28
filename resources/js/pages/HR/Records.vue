<script setup lang="ts">
// HR-4a /hr/records: My HR details (everyone) and Staff files (Director, HR Manager). HR-PLAN 11.2 and 11.6.
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import CorrectionSheet from '@/components/hr/records/CorrectionSheet.vue';
import DocumentList from '@/components/hr/records/DocumentList.vue';
import OutsideExportCard from '@/components/hr/records/OutsideExportCard.vue';
import OwnValue from '@/components/hr/records/OwnValue.vue';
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

import { useRecordsPage } from '@/composables/hr/useRecordsPage';
import type { RecordsPageProps } from '@/composables/hr/useRecordsPage';
import { openRow } from '@/composables/useRowLink';

const props = defineProps<RecordsPageProps>();

const {
    errors,
    tabs,
    selectTab,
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
    askRetention,
    retentionAsked,
    retentionMessage,
    sendRetention,
    retentionDays,
    newItem,
    addItem,
    archiveItem,
    files,
    filters,
    applyFilters,
    clearFilters,
    filtered,
    branchOptions,
    typeOptions,
    statusOptions,
    attentionLabel,
    openFile,
    startOpenFile,
    sendOpenFile,
    locum,
    startLocum,
    sendLocum,
} = useRecordsPage(props);

// Contact, open-file and locum panels (owner picked A, 9 Dec): the Open shifts panel look; the band repeats what is typed.
const RECORDS_BAND =
    'flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const RECORDS_CHIP = 'rounded-full bg-white/[0.18] px-2 py-px text-xs';
const RECORDS_GROUP =
    'flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3';
const RECORDS_FOOT =
    'sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3';
const contactChips = computed(() => {
    const place = [contact.address.city, contact.address.state]
        .map((v) => v.trim())
        .filter(Boolean)
        .join(', ');

    return [
        ...(place ? [place] : []),
        ...(contact.emergency.name.trim()
            ? [`Emergency: ${contact.emergency.name.trim()}`]
            : []),
        'HR sees the change',
    ];
});
const openFileName = computed(
    () =>
        files.value?.withoutFile.find((u) => String(u.id) === openFile.userId)
            ?.name ?? '',
);

// Layout B (owner, 9 Dec 2026): the staff list on the left, the chosen person beside it from 1024 px. The list pills
// filter the rows already loaded; the search and the Branch, Type and Status filters still ask the server.
type ListFilter = 'all' | 'attention' | 'locums';
const listFilter = ref<ListFilter>('all');
const listPills = computed(() => {
    const rows = files.value?.rows ?? [];

    return [
        { key: 'all' as const, label: 'All', count: rows.length },
        {
            key: 'attention' as const,
            label: 'Needs attention',
            count: rows.filter((row) => row.attention.length).length,
        },
        {
            key: 'locums' as const,
            label: 'Locums',
            count: rows.filter((row) => row.kind === 'locum').length,
        },
    ];
});
const shownRows = computed(() =>
    (files.value?.rows ?? []).filter((row) =>
        listFilter.value === 'attention'
            ? row.attention.length > 0
            : listFilter.value === 'locums'
              ? row.kind === 'locum'
              : true,
    ),
);
const chosenId = ref<string | null>(null);
// The first person who needs attention is shown first; a new list keeps the choice only while it is still there.
watch(
    shownRows,
    (rows) => {
        if (!rows.some((row) => row.id === chosenId.value)) {
            chosenId.value =
                (rows.find((row) => row.attention.length) ?? rows[0])?.id ??
                null;
        }
    },
    { immediate: true },
);
const chosen = computed(
    () => shownRows.value.find((row) => row.id === chosenId.value) ?? null,
);
const filesHelpAbout =
    'Employment, personal and bank details for each person. Sensitive values stay hidden until someone presses Show on the staff file.';
const filesHelpTips = [
    'Files are opened one at a time for someone with a KPJaya account, never in bulk.',
    'A locum has a file but no KPJaya sign-in.',
    'Search, Branch, Type and Status look through every file; All, Needs attention and Locums narrow the list shown.',
];
const pillBadge =
    'rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold tabular-nums text-primary-foreground';
</script>

<template>
    <Head
        :title="
            records.tabs.includes('files') ? 'Staff files' : 'My HR details'
        "
    />
    <div class="flex w-full flex-col gap-4 px-4 py-4 md:px-5">
        <div class="flex flex-col gap-1">
            <!-- People hub (owner, 9 Dec 2026): the hub tabs beside the title, this page's sections on the right. -->
            <!-- leading-[1.45] as on Credentials and Job applications, so the hub tabs sit on the same line on all three. -->
            <PageHeader
                eyebrow="Human Capital"
                class="leading-[1.45]"
                :title="
                    records.tabs.includes('files')
                        ? 'Staff files'
                        : 'My HR details'
                "
            >
                <template #title-extra>
                    <HrHubTabs hub="people" current="records" />
                </template>
                <template v-if="tabs.length > 1" #actions>
                    <nav
                        aria-label="Staff file sections"
                        class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                    >
                        <SlidingPill remember="hr-records-tabs" />
                        <button
                            v-for="t in tabs"
                            :key="t.value"
                            type="button"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                            :class="
                                records.tab === t.value
                                    ? 'font-semibold text-foreground'
                                    : ''
                            "
                            :aria-current="
                                records.tab === t.value ? 'page' : undefined
                            "
                            :data-test="`records-tab-${t.value}`"
                            @click="selectTab(t.value)"
                        >
                            {{ t.label }}
                            <span v-if="t.count !== null" :class="pillBadge">{{
                                t.count
                            }}</span>
                        </button>
                    </nav>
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

                <!-- HR-7c: your own payslips, newest first; each opens on its own page, and opening it is recorded. -->
                <section
                    class="flex flex-col gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    aria-labelledby="my-payslips"
                    data-test="my-payslips"
                >
                    <h3 id="my-payslips" class="text-sm font-semibold">
                        My payslips
                    </h3>
                    <ul
                        v-if="records.payslips.length"
                        class="flex flex-col divide-y"
                    >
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
                                    · {{ p.group }} · issued
                                    {{ p.issuedOn }}</span
                                >
                            </span>
                            <Link
                                :href="`/hr/payslips/${p.id}`"
                                class="inline-flex min-h-11 items-center rounded-md border px-3 text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                :aria-label="`Open payslip for ${p.period}`"
                                >Open</Link
                            >
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        No payslips yet. Each one appears here once HR locks
                        that month's payroll run.
                    </p>
                </section>
            </template>
        </section>

        <!-- Staff files: layout B (owner, 9 Dec 2026) -->
        <section
            v-if="records.tab === 'files' && files"
            aria-labelledby="files-title"
            class="grid gap-4 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:items-start"
            data-test="staff-files"
        >
            <h2 id="files-title" class="sr-only">Staff files</h2>
            <div
                class="flex min-w-0 flex-col gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-test="files-list-pane"
            >
                <form class="grid gap-3" @submit.prevent="applyFilters">
                    <div class="flex items-end gap-2">
                        <div class="grid min-w-0 flex-1 gap-1.5">
                            <Label for="files-search">Search by name</Label>
                            <Input
                                id="files-search"
                                v-model="filters.q"
                                type="search"
                                class="max-lg:h-11"
                                autocomplete="off"
                            />
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button type="submit" class="max-lg:min-h-11"
                                >Search</Button
                            >
                            <Button
                                v-if="filtered"
                                type="button"
                                variant="ghost"
                                class="max-lg:min-h-11"
                                @click="clearFilters"
                                >Clear</Button
                            >
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="files-branch">Branch</Label>
                            <OperationalSelect
                                trigger-class="max-lg:h-11"
                                id="files-branch"
                                v-model="filters.branch"
                                label="Branch"
                                :options="branchOptions"
                            />
                        </div>
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="files-type">Type</Label>
                            <OperationalSelect
                                trigger-class="max-lg:h-11"
                                id="files-type"
                                v-model="filters.type"
                                label="Type"
                                :options="typeOptions"
                            />
                        </div>
                        <div class="grid min-w-0 gap-1.5">
                            <Label for="files-status">Status</Label>
                            <OperationalSelect
                                trigger-class="max-lg:h-11"
                                id="files-status"
                                v-model="filters.status"
                                label="Status"
                                :options="statusOptions"
                            />
                        </div>
                    </div>
                </form>
                <div
                    v-if="files.rows.length"
                    role="group"
                    aria-label="Show staff"
                    class="relative flex w-fit max-w-full [scrollbar-width:none] flex-nowrap items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1"
                    data-test="files-list-pills"
                >
                    <SlidingPill />
                    <button
                        v-for="option in listPills"
                        :key="option.key"
                        type="button"
                        class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            listFilter === option.key
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="listFilter === option.key"
                        @click="listFilter = option.key"
                    >
                        {{ option.label }}
                        <span :class="pillBadge">{{ option.count }}</span>
                    </button>
                </div>
                <EmptyState
                    v-if="files.total === 0"
                    title="No staff files yet."
                    description="Open a staff file for someone with a KPJaya account, or add a locum. Files are made one at a time, never in bulk."
                />
                <EmptyState
                    v-else-if="files.rows.length === 0"
                    title="No staff files match."
                    description="Try another name, or clear the filters."
                />
                <p
                    v-else-if="!shownRows.length"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    No one here.
                </p>
                <template v-else>
                    <div class="hidden lg:block">
                        <ul
                            class="flex flex-col gap-1"
                            aria-label="Staff files"
                        >
                            <li v-for="row in shownRows" :key="row.id">
                                <button
                                    type="button"
                                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="
                                        chosenId === row.id
                                            ? 'row-chosen'
                                            : 'hover:bg-muted/60'
                                    "
                                    :aria-pressed="chosenId === row.id"
                                    data-test="file-row"
                                    @click="chosenId = row.id"
                                >
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate text-sm"
                                            :class="
                                                chosenId === row.id
                                                    ? 'font-semibold'
                                                    : 'font-medium'
                                            "
                                            >{{ row.name }}</span
                                        >
                                        <span
                                            class="block truncate text-xs text-muted-foreground"
                                            >{{
                                                [row.role, row.branch]
                                                    .filter((p) => p)
                                                    .join(' · ')
                                            }}</span
                                        >
                                    </span>
                                    <StatusBadge
                                        v-if="row.attention.length"
                                        status="attention"
                                        :label="attentionLabel(row.attention)"
                                        tone="warning"
                                    />
                                    <StatusBadge
                                        v-else-if="row.status !== 'active'"
                                        :status="row.status"
                                        :label="row.statusLabel"
                                        :tone="statusTone(row.status)"
                                    />
                                </button>
                            </li>
                        </ul>
                    </div>
                    <ul
                        class="flex flex-col gap-3 lg:hidden"
                        aria-label="Staff files"
                    >
                        <li
                            v-for="row in shownRows"
                            :key="row.id"
                            class="cursor-pointer rounded-xl bg-muted/50 p-4 hover:bg-muted"
                            data-test="file-card"
                            @click="openRow($event, `/hr/records/${row.id}`)"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    :href="`/hr/records/${row.id}`"
                                    class="min-h-11 content-center font-medium underline underline-offset-4"
                                    >{{ row.name }}</Link
                                >
                                <StatusBadge
                                    :status="row.status"
                                    :label="row.statusLabel"
                                    :tone="statusTone(row.status)"
                                />
                            </div>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    [
                                        row.role,
                                        row.branch,
                                        row.typeLabel !== row.role
                                            ? row.typeLabel
                                            : null,
                                    ]
                                        .filter((p) => p)
                                        .join(' · ')
                                }}
                            </p>
                            <p v-if="row.kind === 'locum'" class="mt-1">
                                <StatusBadge
                                    status="locum"
                                    label="No KPJaya sign-in"
                                    tone="neutral"
                                />
                            </p>
                            <div v-if="row.attention.length" class="mt-2">
                                <StatusBadge
                                    status="attention"
                                    :label="attentionLabel(row.attention)"
                                    tone="warning"
                                />
                                <ul
                                    v-if="row.attention.length > 1"
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    <li
                                        v-for="reason in row.attention"
                                        :key="reason"
                                    >
                                        {{ reason }}
                                    </li>
                                </ul>
                            </div>
                        </li>
                    </ul>
                </template>
            </div>

            <div class="flex min-w-0 flex-col gap-4">
                <section
                    v-if="chosen"
                    class="hidden rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 lg:block dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    aria-labelledby="chosen-file-title"
                    data-test="chosen-file"
                >
                    <h3
                        id="chosen-file-title"
                        class="text-base font-semibold tracking-[-0.01em]"
                    >
                        {{ chosen.name }}
                    </h3>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        {{
                            [chosen.role, chosen.branch, chosen.typeLabel]
                                .filter((p) => p)
                                .join(' · ')
                        }}
                    </p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <StatusBadge
                            :status="chosen.status"
                            :label="chosen.statusLabel"
                            :tone="statusTone(chosen.status)"
                        />
                        <StatusBadge
                            v-if="chosen.kind === 'locum'"
                            status="locum"
                            label="No KPJaya sign-in"
                            tone="neutral"
                        />
                    </div>
                    <ul
                        v-if="chosen.attention.length"
                        class="mt-3 flex flex-col gap-1.5"
                        aria-label="Needs attention"
                    >
                        <li v-for="reason in chosen.attention" :key="reason">
                            <StatusBadge
                                status="attention"
                                :label="reason"
                                tone="warning"
                            />
                        </li>
                    </ul>
                    <Button as-child class="mt-4">
                        <Link
                            :href="`/hr/records/${chosen.id}`"
                            data-test="chosen-file-open"
                            >Open staff file</Link
                        >
                    </Button>
                </section>
                <div
                    v-if="records.canManage"
                    class="flex flex-wrap gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <Button
                        type="button"
                        variant="outline"
                        class="max-lg:min-h-11"
                        data-test="open-file"
                        @click="startOpenFile"
                        >Open a staff file</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        class="max-lg:min-h-11"
                        data-test="add-locum"
                        @click="startLocum"
                        >Add a locum</Button
                    >
                </div>
                <!-- HR-12: a generic CSV for an outside HR product (managers, under Staff files) -->
                <OutsideExportCard
                    v-if="records.tab === 'files' && records.canManage"
                />

                <!-- HR-4b settings: retention per document type and checklist items (managers, under Staff files) -->
                <details
                    v-if="records.tab === 'files' && records.settings"
                    class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-test="records-settings"
                >
                    <summary
                        class="min-h-11 cursor-pointer content-center text-sm font-semibold lg:min-h-0"
                    >
                        Documents and checklist settings
                    </summary>
                    <div class="mt-4 grid gap-6 lg:grid-cols-2">
                        <section
                            aria-labelledby="retention-title"
                            class="flex flex-col gap-3"
                        >
                            <h3
                                id="retention-title"
                                class="text-sm font-semibold"
                            >
                                How long documents are kept
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                Days after the person's last employment period
                                ends. KPJaya ships no number; until you enter
                                one, documents of that type are kept. The files
                                of anyone with no ended employment period are
                                always kept. A first or shorter retention starts
                                after {{ records.settings.graceDays }}
                                days, so a mistake can be undone.
                            </p>
                            <ErrorState
                                v-if="errors.records && !retentionConfirm.row"
                                :message="errors.records"
                            />
                            <form
                                v-for="r in records.settings.retentions"
                                :key="r.category"
                                class="flex flex-col gap-1"
                                data-test="retention-form"
                                @submit.prevent="askRetention(r)"
                            >
                                <div class="flex flex-wrap items-end gap-2">
                                    <div class="grid min-w-0 gap-1.5">
                                        <Label :for="`retention-${r.category}`"
                                            >{{ r.label }} (days)</Label
                                        >
                                        <Input
                                            :id="`retention-${r.category}`"
                                            v-model="retentionDays[r.category]"
                                            type="number"
                                            min="1"
                                            max="36500"
                                            inputmode="numeric"
                                            class="w-32 max-lg:h-11"
                                            placeholder="Not set"
                                        />
                                    </div>
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        class="max-lg:min-h-11"
                                        >Save</Button
                                    >
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    {{ retentionLine(r) }}
                                </p>
                            </form>
                            <InputError :message="errors.retention_days" />
                        </section>
                        <section
                            aria-labelledby="items-title"
                            class="flex flex-col gap-3"
                        >
                            <h3 id="items-title" class="text-sm font-semibold">
                                Checklist items
                            </h3>
                            <div
                                v-for="list in [
                                    'onboarding',
                                    'offboarding',
                                ] as const"
                                :key="list"
                                class="flex flex-col gap-2"
                            >
                                <p class="text-sm font-medium">
                                    {{
                                        list === 'onboarding'
                                            ? 'Onboarding'
                                            : 'Offboarding'
                                    }}
                                </p>
                                <p
                                    v-if="
                                        !records.settings.items.some(
                                            (i) => i.list === list,
                                        )
                                    "
                                    class="text-sm text-muted-foreground"
                                >
                                    No items yet.
                                </p>
                                <ul class="flex flex-col divide-y">
                                    <li
                                        v-for="item in records.settings.items.filter(
                                            (i) => i.list === list,
                                        )"
                                        :key="item.id"
                                        class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                                    >
                                        <span
                                            >{{ item.label
                                            }}<span
                                                v-if="item.aboutAccount"
                                                class="text-muted-foreground"
                                            >
                                                · asks the account
                                                administrator</span
                                            ></span
                                        >
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            class="max-lg:min-h-11"
                                            @click="archiveItem(item)"
                                            >Archive</Button
                                        >
                                    </li>
                                </ul>
                            </div>
                            <form
                                class="flex flex-col gap-3 border-t pt-3"
                                @submit.prevent="addItem"
                            >
                                <div class="grid gap-1.5">
                                    <Label for="item-list"
                                        ><span id="item-list-label"
                                            >List</span
                                        ></Label
                                    >
                                    <OperationalSelect
                                        id="item-list"
                                        labelledby="item-list-label"
                                        v-model="newItem.list"
                                        trigger-class="max-lg:h-11"
                                        label="List"
                                        :options="[
                                            {
                                                value: 'onboarding',
                                                label: 'Onboarding',
                                            },
                                            {
                                                value: 'offboarding',
                                                label: 'Offboarding',
                                            },
                                        ]"
                                    />
                                </div>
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
                                    class="flex min-h-11 items-center gap-2 text-sm lg:min-h-0"
                                >
                                    <input
                                        v-model="newItem.aboutAccount"
                                        type="checkbox"
                                        class="size-4"
                                    />
                                    About the KPJaya account (HR asks the
                                    account administrator)
                                </label>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    class="self-start max-lg:min-h-11"
                                    :disabled="newItem.processing"
                                    >Add item</Button
                                >
                            </form>
                        </section>
                    </div>
                </details>
                <HelpfulInfo :about="filesHelpAbout" :tips="filesHelpTips" />
            </div>
        </section>

        <CorrectionSheet
            v-model:open="correctionOpen"
            :kind="correctionKind"
            :kinds="records.options.correctionKinds"
            :reasons="records.options.correctionReasons"
            :recorded="recordedFor(correctionKind)"
        />

        <Sheet v-model:open="contactOpen">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-md"
                data-test="contact-sheet"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>Your contact details</SheetTitle>
                    <SheetDescription class="sr-only"
                        >You can change these yourself. HR sees the
                        change.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="contact-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="saveContact"
                >
                    <ErrorState
                        v-if="errors.records"
                        :message="errors.records"
                    />
                    <!-- Owner picked A (9 Dec): the details as typed in the band, compact soft groups. -->
                    <div :class="RECORDS_BAND" data-test="contact-band">
                        <p class="text-[12.5px] text-white/85">
                            Your contact details
                        </p>
                        <p class="truncate text-xl font-extrabold">
                            {{ contact.phone.trim() || 'No phone yet' }}
                        </p>
                        <p class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                v-for="c in contactChips"
                                :key="c"
                                :class="RECORDS_CHIP"
                                >{{ c }}</span
                            >
                        </p>
                    </div>
                    <fieldset :class="RECORDS_GROUP">
                        <legend class="sr-only">Address</legend>
                        <p
                            class="text-xs text-muted-foreground"
                            aria-hidden="true"
                        >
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
                    <section :class="RECORDS_GROUP">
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
                    <fieldset :class="RECORDS_GROUP">
                        <legend class="sr-only">Emergency contact</legend>
                        <p
                            class="text-xs text-muted-foreground"
                            aria-hidden="true"
                        >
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
                <div :class="RECORDS_FOOT" data-test="contact-foot">
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="contactOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="contact-form"
                        class="min-h-11 flex-[2]"
                        :disabled="contact.processing"
                        data-test="contact-save"
                    >
                        {{ contact.processing ? 'Saving…' : 'Save' }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>
        <Sheet v-model:open="openFile.open">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-md"
                data-test="open-file-sheet"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>Open a staff file</SheetTitle>
                    <SheetDescription class="sr-only"
                        >For someone who already has a KPJaya account. HR never
                        changes the account.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="open-file-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="sendOpenFile"
                >
                    <div :class="RECORDS_BAND" data-test="open-file-band">
                        <p class="text-[12.5px] text-white/85">
                            Open a staff file
                        </p>
                        <p class="truncate text-xl font-extrabold">
                            {{ openFileName || 'Choose a staff member' }}
                        </p>
                        <p class="mt-1 flex flex-wrap gap-1.5">
                            <span :class="RECORDS_CHIP"
                                >Has a KPJaya account</span
                            >
                            <span :class="RECORDS_CHIP"
                                >HR never changes the account</span
                            >
                        </p>
                    </div>
                    <p
                        v-if="!files?.withoutFile.length"
                        :class="[
                            RECORDS_GROUP,
                            'text-sm text-muted-foreground',
                        ]"
                    >
                        Everyone with a KPJaya account already has a staff file.
                    </p>
                    <div v-else :class="RECORDS_GROUP">
                        <Label for="open-file-user"
                            ><span id="open-file-user-label"
                                >Staff member</span
                            ></Label
                        >
                        <div
                            v-if="(files?.withoutFile ?? []).length <= 8"
                            id="open-file-user"
                            role="radiogroup"
                            aria-labelledby="open-file-user-label"
                            class="flex flex-col"
                        >
                            <button
                                v-for="u in files?.withoutFile ?? []"
                                :key="u.id"
                                type="button"
                                role="radio"
                                :aria-checked="openFile.userId === String(u.id)"
                                class="flex min-h-11 items-center justify-between gap-3 border-b border-border/60 text-left text-sm last:border-b-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                @click="openFile.userId = String(u.id)"
                            >
                                {{ u.name }}
                                <span
                                    class="size-[18px] shrink-0 rounded-full border-2"
                                    :class="
                                        openFile.userId === String(u.id)
                                            ? 'border-[5px] border-primary'
                                            : 'border-muted-foreground/40'
                                    "
                                    aria-hidden="true"
                                ></span>
                            </button>
                        </div>
                        <OperationalSelect
                            v-else
                            trigger-class="max-lg:h-11"
                            id="open-file-user"
                            v-model="openFile.userId"
                            label="Staff member"
                            placeholder="Choose a staff member"
                            :options="
                                (files?.withoutFile ?? []).map((u) => ({
                                    value: String(u.id),
                                    label: u.name,
                                }))
                            "
                            :invalid="!!errors.user_id"
                        />
                        <InputError :message="errors.user_id" />
                    </div>
                </form>
                <div :class="RECORDS_FOOT" data-test="open-file-foot">
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="openFile.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="open-file-form"
                        class="min-h-11 flex-[2]"
                        :disabled="
                            openFile.processing || !files?.withoutFile.length
                        "
                    >
                        {{
                            openFile.processing ? 'Opening…' : 'Open staff file'
                        }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>
        <Sheet v-model:open="locum.open">
            <SheetContent
                class="w-full gap-0 overflow-y-auto sm:max-w-md"
                data-test="locum-sheet"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                    <SheetTitle>Add a locum</SheetTitle>
                    <SheetDescription class="sr-only"
                        >A locum has a staff file but no KPJaya
                        sign-in.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="locum-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="sendLocum"
                >
                    <div :class="RECORDS_BAND" data-test="locum-band">
                        <p class="text-[12.5px] text-white/85">Add a locum</p>
                        <p class="truncate text-xl font-extrabold">
                            {{ locum.name.trim() || 'New locum' }}
                        </p>
                        <p class="mt-1 flex flex-wrap gap-1.5">
                            <span :class="RECORDS_CHIP">Staff file only</span>
                            <span :class="RECORDS_CHIP">No KPJaya sign-in</span>
                        </p>
                    </div>
                    <section :class="RECORDS_GROUP">
                        <div class="grid gap-1.5">
                            <Label for="locum-name">Name</Label>
                            <Input
                                id="locum-name"
                                v-model="locum.name"
                                class="max-lg:h-11"
                                :aria-invalid="!!errors.display_name"
                            />
                            <InputError :message="errors.display_name" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="locum-phone"
                                >Contact phone (optional)</Label
                            >
                            <Input
                                id="locum-phone"
                                v-model="locum.phone"
                                type="tel"
                                class="max-lg:h-11"
                                :aria-invalid="!!errors.phone"
                            />
                            <InputError :message="errors.phone" />
                        </div>
                    </section>
                </form>
                <div :class="RECORDS_FOOT" data-test="locum-foot">
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="locum.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="locum-form"
                        class="min-h-11 flex-[2]"
                        :disabled="locum.processing"
                        data-test="locum-save"
                    >
                        {{ locum.processing ? 'Adding…' : 'Add locum' }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>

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
