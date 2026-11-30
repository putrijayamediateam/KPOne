<script setup lang="ts">
// HR-4a /hr/records/{worker}: one staff file with Employment, Personal and Bank tabs (Documents and Checklist arrive with
// HR-4b). Sensitive values arrive masked; only Show (audited) releases one. HR-PLAN 11.2, 11.3 and 11.6.
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import WorkPermitWarnings from '@/components/hr/credentials/WorkPermitWarnings.vue';
import ChecklistTab from '@/components/hr/records/ChecklistTab.vue';
import DocumentList from '@/components/hr/records/DocumentList.vue';
import MaskedValue from '@/components/hr/records/MaskedValue.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import { dateLabel, statusTone } from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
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
import { OperationalTabs } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';

import { useStaffFilePage } from '@/composables/hr/useStaffFilePage';
import type { StaffFilePageProps } from '@/composables/hr/useStaffFilePage';

const props = defineProps<StaffFilePageProps>();

// Layout only: the two letters in the avatar circle.
const initials = computed(() =>
    props.file.worker.name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join(''),
);

// Layout only: the list beside the file filters in the browser, over the people the server sent.
const listSearch = ref('');
const listStatus = ref('');
const listStatuses = [
    { value: '', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'probation', label: 'On probation' },
    { value: 'ended', label: 'Left' },
];
const listRows = computed(() => {
    const q = listSearch.value.trim().toLowerCase();

    return props.file.staffList.rows.filter(
        (r) =>
            (listStatus.value === '' || r.status === listStatus.value) &&
            (q === '' ||
                r.name.toLowerCase().includes(q) ||
                r.role.toLowerCase().includes(q)),
    );
});
const initialsOf = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');

const {
    errors,
    w,
    signIn,
    askSignIn,
    cancelSignIn,
    tabs,
    selectTab,
    notGiven,
    timeLabel,
    fieldWords,
    period,
    openPeriod,
    needsEditReason,
    savePeriod,
    position,
    openPosition,
    savePosition,
    personal,
    openPersonal,
    savePersonal,
    personalCorrections,
    bankCorrections,
    correctionDecision,
    startCorrectionDecision,
    sendCorrectionDecision,
    upload,
    openUpload,
    onFile,
    sendUpload,
    removal,
    startRemoval,
    sendRemoval,
    bankForm,
    openBank,
    saveBank,
    bankDecision,
    waitingShown,
    startBankDecision,
    sendBankDecision,
    bankDialog,
} = useStaffFilePage(props);
</script>

<template>
    <Head :title="`${w.name} · Staff file`" />
    <div class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]">
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <div class="text-[13px] text-muted-foreground">Staff files</div>
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <div class="text-[13px] font-semibold">{{ w.name }}</div>
        </header>
        <div
            class="grid w-full items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[330px_minmax(0,1fr)]"
        >
            <!-- The people with a staff file, as in the demo: beside the file from 1280 px, after it below that. Same people as the Staff files tab. -->
            <aside
                class="flex h-fit flex-col gap-2 rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04] max-xl:order-last"
                aria-labelledby="file-list-heading"
                data-test="file-list"
            >
                <div class="flex items-baseline justify-between gap-2 px-1">
                    <h2 id="file-list-heading" class="text-base font-semibold">
                        Staff files
                    </h2>
                    <span class="text-xs text-muted-foreground"
                        >{{ file.staffList.total }} people</span
                    >
                </div>
                <Input
                    v-model="listSearch"
                    type="search"
                    placeholder="Search name or role"
                    aria-label="Search name or role"
                    class="rounded-full"
                />
                <div
                    class="flex flex-wrap gap-1 pb-1"
                    role="group"
                    aria-label="Show"
                >
                    <button
                        v-for="opt in listStatuses"
                        :key="opt.value"
                        type="button"
                        class="min-h-8 rounded-full px-3 text-xs hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11"
                        :class="
                            listStatus === opt.value
                                ? 'bg-primary/10 font-medium text-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="listStatus === opt.value"
                        @click="listStatus = opt.value"
                    >
                        {{ opt.label }}
                    </button>
                </div>
                <ul class="flex max-h-[70vh] flex-col overflow-y-auto">
                    <li v-for="row in listRows" :key="row.id">
                        <Link
                            :href="`/hr/records/${row.id}`"
                            class="flex min-h-12 items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="row.id === w.id ? 'bg-accent' : ''"
                            :aria-current="row.id === w.id ? 'page' : undefined"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold"
                                aria-hidden="true"
                                >{{ initialsOf(row.name) }}</span
                            >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm font-medium"
                                    >{{ row.name }}</span
                                >
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                    >{{ row.role }}</span
                                >
                            </span>
                            <StatusBadge
                                :status="row.status"
                                :label="row.statusLabel"
                                :tone="statusTone(row.status)"
                                class="shrink-0"
                            />
                        </Link>
                    </li>
                    <li
                        v-if="listRows.length === 0"
                        class="px-2 py-3 text-sm text-muted-foreground"
                    >
                        Nobody matches.
                    </li>
                </ul>
                <p
                    v-if="file.staffList.capped"
                    class="px-1 text-xs text-muted-foreground"
                >
                    Showing {{ file.staffList.rows.length }} of
                    {{ file.staffList.total }}. Use the Staff files tab for
                    everyone.
                </p>
            </aside>
            <div class="flex min-w-0 flex-col gap-4">
                <div class="flex flex-col gap-2">
                    <Link
                        href="/hr/records?tab=files"
                        class="min-h-11 content-center self-start text-sm text-muted-foreground underline-offset-4 hover:underline lg:min-h-0"
                        >← Staff files</Link
                    >
                    <section
                        class="rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                        aria-label="Staff file"
                        data-test="file-card"
                    >
                        <div
                            class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 pt-4 md:px-5 md:pt-5"
                        >
                            <span
                                class="flex size-12 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-semibold"
                                aria-hidden="true"
                                >{{ initials }}</span
                            >
                            <div class="min-w-0 flex-1">
                                <h1 class="text-xl font-semibold text-balance">
                                    {{ w.name }}
                                </h1>
                                <span class="text-sm text-muted-foreground">{{
                                    w.role
                                }}</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <StatusBadge
                                    :status="w.status"
                                    :label="w.statusLabel"
                                    :tone="statusTone(w.status)"
                                />
                                <StatusBadge
                                    v-if="w.kind === 'locum'"
                                    status="locum"
                                    :label="
                                        file.signIn?.state === 'linked'
                                            ? file.signIn.role ===
                                              'locum_doctor'
                                                ? 'Locum doctor with a KPOne sign-in'
                                                : 'Locum with a KPOne sign-in'
                                            : 'Locum, no KPOne sign-in'
                                    "
                                    tone="neutral"
                                />
                            </div>
                        </div>
                        <div class="px-4 pt-3 pb-3 md:px-5">
                            <OperationalTabs
                                :model-value="file.tab"
                                :tabs="tabs"
                                label="Staff file sections"
                                class="min-w-0 max-lg:[&>button]:h-11 [&>button[aria-selected=true]]:text-foreground"
                                @update:model-value="selectTab"
                            />
                        </div>
                    </section>
                    <SyntheticNote />
                    <WorkPermitWarnings
                        :items="file.workPermits.map((line) => ({ line }))"
                        heading-id="file-permits-title"
                    />
                    <p
                        v-if="file.manageRefusal"
                        class="text-sm text-muted-foreground"
                        data-test="manage-refusal"
                    >
                        {{ file.manageRefusal }}
                    </p>
                    <p
                        v-if="file.isSelf"
                        class="text-sm text-muted-foreground"
                        data-test="self-note"
                    >
                        This is your own file. Someone else manages it; use My
                        HR details for your contact details and corrections.
                    </p>
                </div>

                <div
                    v-if="file.attention.length"
                    class="rounded-xl border border-warning/30 bg-warning/5 p-3 text-sm"
                    data-test="attention"
                >
                    <p class="font-medium">
                        {{
                            file.attention.length === 1
                                ? 'Needs attention'
                                : `${file.attention.length} things need attention`
                        }}
                    </p>
                    <ul class="mt-1 list-disc pl-5">
                        <li v-for="reason in file.attention" :key="reason">
                            {{ reason }}
                        </li>
                    </ul>
                </div>

                <ErrorState
                    v-if="
                        (errors.records || errors.bank || errors.correction) &&
                        !period.open &&
                        !position.open &&
                        !personal.open &&
                        !bankForm.open &&
                        !bankDecision.open &&
                        !correctionDecision.correction
                    "
                    :message="
                        errors.records ?? errors.bank ?? errors.correction ?? ''
                    "
                />

                <!-- Employment -->
                <section
                    v-if="file.tab === 'employment'"
                    aria-labelledby="employment-title"
                    class="flex flex-col gap-4"
                >
                    <div
                        v-if="file.signIn"
                        class="flex flex-col gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="locum-sign-in"
                    >
                        <h2 class="text-base font-semibold">KPOne sign-in</h2>
                        <template v-if="file.signIn.state === 'none'">
                            <p class="text-sm text-muted-foreground">
                                A locum has no KPOne sign-in unless HR asks for
                                one. A locum sees only their own shifts, open
                                shifts and their own pay statement. A locum
                                doctor also works as a resident doctor in KPOne.
                            </p>
                            <form
                                v-if="file.canManage"
                                class="flex flex-col gap-3"
                                @submit.prevent="askSignIn"
                            >
                                <fieldset
                                    class="flex max-w-2xl flex-col gap-2"
                                    aria-describedby="locum-sign-in-role-error"
                                >
                                    <legend class="mb-1 text-sm font-medium">
                                        Sign-in for
                                    </legend>
                                    <label
                                        class="flex min-h-11 cursor-pointer items-start gap-2 rounded-md border p-3 text-sm has-[:checked]:border-primary has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                                    >
                                        <input
                                            v-model="signIn.role"
                                            type="radio"
                                            name="locum-sign-in-role"
                                            value="locum"
                                            class="mt-0.5 size-4 shrink-0 appearance-none rounded-full border-2 border-muted-foreground bg-background checked:border-primary checked:bg-primary checked:shadow-[inset_0_0_0_3px_var(--background)] focus-visible:outline-none"
                                            data-test="sign-in-role-locum"
                                        />
                                        <span class="flex flex-col">
                                            <span class="font-medium"
                                                >Locum</span
                                            >
                                            <span class="text-muted-foreground"
                                                >Own shifts, open shifts and own
                                                pay statement only. No patient
                                                details.</span
                                            >
                                        </span>
                                    </label>
                                    <label
                                        class="flex min-h-11 cursor-pointer items-start gap-2 rounded-md border p-3 text-sm has-[:checked]:border-primary has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                                    >
                                        <input
                                            v-model="signIn.role"
                                            type="radio"
                                            name="locum-sign-in-role"
                                            value="locum_doctor"
                                            class="mt-0.5 size-4 shrink-0 appearance-none rounded-full border-2 border-muted-foreground bg-background checked:border-primary checked:bg-primary checked:shadow-[inset_0_0_0_3px_var(--background)] focus-visible:outline-none"
                                            data-test="sign-in-role-locum-doctor"
                                        />
                                        <span class="flex flex-col">
                                            <span class="font-medium"
                                                >Locum doctor</span
                                            >
                                            <span class="text-muted-foreground"
                                                >Also works as a resident
                                                doctor: consultations, MC,
                                                referral and attendance letters.
                                                Only the Director gives that
                                                role.</span
                                            >
                                        </span>
                                    </label>
                                    <InputError
                                        id="locum-sign-in-role-error"
                                        :message="errors.role"
                                    />
                                </fieldset>
                                <Label for="locum-sign-in-email"
                                    >Email the locum will sign in with</Label
                                >
                                <div
                                    class="flex max-w-2xl flex-col gap-2 sm:flex-row"
                                >
                                    <Input
                                        id="locum-sign-in-email"
                                        v-model="signIn.email"
                                        type="email"
                                        autocomplete="off"
                                        class="min-w-0 flex-1 max-lg:min-h-11"
                                        :aria-invalid="!!errors.email"
                                        aria-describedby="locum-sign-in-help"
                                    />
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        class="w-full max-lg:min-h-11 sm:w-auto"
                                        :disabled="signIn.processing"
                                        data-test="ask-sign-in"
                                        >{{
                                            signIn.processing
                                                ? 'Asking…'
                                                : 'Ask for a sign-in'
                                        }}</Button
                                    >
                                </div>
                                <p
                                    id="locum-sign-in-help"
                                    class="text-sm text-muted-foreground"
                                >
                                    The account administrator creates the
                                    account on the Staff page and links it here.
                                    HR creates no account.
                                </p>
                                <InputError :message="errors.email" />
                            </form>
                        </template>
                        <template v-else-if="file.signIn.state === 'open'">
                            <p class="text-sm">
                                {{ file.signIn.label }}. Asked on
                                {{ file.signIn.at }} for
                                {{ file.signIn.email }}, as
                                {{ file.signIn.roleLabel ?? 'Locum' }}.
                            </p>
                            <div v-if="file.canManage">
                                <Button
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    data-test="cancel-sign-in"
                                    @click="signIn.cancelOpen = true"
                                    >Cancel request</Button
                                >
                            </div>
                        </template>
                        <p v-else class="text-sm">
                            {{ file.signIn.label }} as
                            {{ file.signIn.accountName }} ({{
                                file.signIn.roleLabel ?? 'Locum'
                            }}), linked on {{ file.signIn.at }}.
                        </p>
                    </div>
                    <OperationalConfirmDialog
                        v-model:open="signIn.cancelOpen"
                        title="Cancel the sign-in request?"
                        description="The account administrator will no longer see it on the Staff page. You can ask again later."
                        confirm-label="Cancel request"
                        cancel-label="Keep it"
                        processing-label="Cancelling…"
                        :processing="signIn.processing"
                        :error="errors.request"
                        @confirm="cancelSignIn"
                    />
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2
                            id="employment-title"
                            class="text-base font-semibold"
                        >
                            Employment periods
                        </h2>
                        <Button
                            v-if="file.canManage"
                            variant="outline"
                            class="max-lg:min-h-11"
                            data-test="add-period"
                            @click="openPeriod(null)"
                            >Add employment period</Button
                        >
                    </div>
                    <EmptyState
                        v-if="!file.periods.length"
                        title="No employment period yet."
                        description="Add the first period with its start date and type."
                    />
                    <ul v-else class="flex flex-col gap-3">
                        <li
                            v-for="p in file.periods"
                            :key="p.id"
                            class="flex flex-wrap items-start justify-between gap-3 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                            data-test="period"
                        >
                            <div class="min-w-0 text-sm">
                                <p class="font-medium">{{ p.typeLabel }}</p>
                                <p>
                                    From {{ dateLabel(p.startsOn) }}
                                    <template v-if="p.endsOn"
                                        >to {{ dateLabel(p.endsOn) }}</template
                                    >
                                </p>
                                <p
                                    v-if="p.probationEndsOn"
                                    class="text-muted-foreground"
                                >
                                    Probation to
                                    {{ dateLabel(p.probationEndsOn) }}
                                    <template v-if="p.confirmedOn">
                                        · confirmed
                                        {{ dateLabel(p.confirmedOn) }}</template
                                    >
                                </p>
                                <p
                                    v-if="p.endReasonLabel"
                                    class="text-muted-foreground"
                                >
                                    Ended: {{ p.endReasonLabel
                                    }}<template v-if="p.hasNote">
                                        (note kept)</template
                                    >
                                </p>
                            </div>
                            <Button
                                v-if="file.canManage"
                                variant="outline"
                                size="sm"
                                class="max-lg:min-h-11"
                                @click="openPeriod(p)"
                                >{{
                                    p.endsOn ? 'Change' : 'Change or end'
                                }}</Button
                            >
                        </li>
                    </ul>
                    <p class="text-xs text-muted-foreground">
                        Ending a period changes nothing on the KPOne account.
                        Ask the account administrator to deactivate it.
                    </p>

                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 class="text-base font-semibold">
                            Position history
                        </h2>
                        <Button
                            v-if="file.canManage"
                            variant="outline"
                            class="max-lg:min-h-11"
                            data-test="add-position"
                            @click="openPosition"
                            >Add position</Button
                        >
                    </div>
                    <EmptyState
                        v-if="!file.positions.length"
                        title="No position recorded."
                        description="Add a title and the date it applies from. The directory job title is not changed."
                    />
                    <ul
                        v-else
                        class="flex flex-col divide-y rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                    >
                        <li
                            v-for="(pos, i) in file.positions"
                            :key="i"
                            class="flex flex-col gap-0.5 p-4 text-sm"
                        >
                            <span class="font-medium">{{ pos.title }}</span>
                            <span class="text-muted-foreground">
                                From {{ dateLabel(pos.fromDate) }}
                                <template v-if="pos.department">
                                    · {{ pos.department }}</template
                                >
                                <template v-if="pos.reportsTo">
                                    · reports to {{ pos.reportsTo }}</template
                                >
                            </span>
                        </li>
                    </ul>

                    <details
                        class="rounded-[26px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                    >
                        <summary
                            class="min-h-11 cursor-pointer content-center font-medium lg:min-h-0"
                        >
                            Recent changes
                        </summary>
                        <p
                            v-if="!file.changes.length"
                            class="mt-2 text-muted-foreground"
                        >
                            No changes yet.
                        </p>
                        <ul v-else class="mt-2 flex flex-col gap-1">
                            <li v-for="(c, i) in file.changes" :key="i">
                                {{ timeLabel(c.at) }} · {{ c.by }} ·
                                {{ c.area }}:
                                {{ fieldWords(c.fields) }}
                            </li>
                        </ul>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Field names only. Values are never kept in the
                            change list.
                        </p>
                    </details>
                </section>

                <!-- Personal -->
                <section
                    v-if="file.tab === 'personal'"
                    aria-labelledby="personal-title"
                    class="flex flex-col gap-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 id="personal-title" class="text-base font-semibold">
                            Personal details
                        </h2>
                        <Button
                            v-if="file.canManage && w.kind === 'staff'"
                            variant="outline"
                            class="max-lg:min-h-11"
                            data-test="edit-personal"
                            @click="openPersonal"
                            >Edit</Button
                        >
                    </div>
                    <dl
                        class="grid gap-4 rounded-[26px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04] sm:grid-cols-2"
                    >
                        <template v-if="w.kind === 'locum'">
                            <div>
                                <dt class="text-muted-foreground">
                                    Contact phone
                                </dt>
                                <dd>
                                    <MaskedValue
                                        v-if="w.hasLocumPhone"
                                        label="Contact phone"
                                        field="contact phone"
                                        mask="Hidden"
                                        :worker-id="w.id"
                                        show-field="locum_phone"
                                        :reset-key="file.tab"
                                    />
                                    <span v-else>{{ notGiven }}</span>
                                </dd>
                            </div>
                        </template>
                        <template v-else>
                            <div>
                                <dt class="text-muted-foreground">
                                    Legal name
                                </dt>
                                <dd>
                                    <MaskedValue
                                        v-if="file.personal.legalName"
                                        label="Legal name"
                                        field="legal name"
                                        mask="Hidden"
                                        :worker-id="w.id"
                                        show-field="legal_name"
                                        :reset-key="file.tab"
                                    />
                                    <span v-else>{{ notGiven }}</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Preferred name
                                </dt>
                                <dd>
                                    {{
                                        file.personal.preferredName ?? notGiven
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Identity number
                                </dt>
                                <dd>
                                    <MaskedValue
                                        v-if="file.personal.identity"
                                        label="Identity number"
                                        field="identity number"
                                        :mask="file.personal.identity.mask"
                                        :last4="file.personal.identity.last4"
                                        :worker-id="w.id"
                                        show-field="identity"
                                        :reset-key="file.tab"
                                    />
                                    <span v-else>{{ notGiven }}</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Date of birth
                                </dt>
                                <dd>
                                    <MaskedValue
                                        v-if="file.personal.dateOfBirth"
                                        label="Date of birth"
                                        field="date of birth"
                                        mask="Hidden"
                                        :worker-id="w.id"
                                        show-field="date_of_birth"
                                        :reset-key="file.tab"
                                    />
                                    <span v-else>{{ notGiven }}</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Nationality
                                </dt>
                                <dd>
                                    {{ file.personal.nationality ?? notGiven }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Address</dt>
                                <dd>
                                    <MaskedValue
                                        v-if="file.personal.address"
                                        label="Address"
                                        field="address"
                                        mask="Hidden"
                                        :worker-id="w.id"
                                        show-field="address"
                                        :reset-key="file.tab"
                                    />
                                    <span v-else>{{ notGiven }}</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Personal phone
                                </dt>
                                <dd>
                                    <MaskedValue
                                        v-if="file.personal.personalPhone"
                                        label="Personal phone"
                                        field="personal phone"
                                        mask="Hidden"
                                        :worker-id="w.id"
                                        show-field="personal_phone"
                                        :reset-key="file.tab"
                                    />
                                    <span v-else>{{ notGiven }}</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Emergency contact
                                </dt>
                                <dd>
                                    <MaskedValue
                                        v-if="file.personal.emergencyContact"
                                        label="Emergency contact"
                                        field="emergency contact"
                                        mask="Hidden"
                                        :worker-id="w.id"
                                        show-field="emergency_contact"
                                        :reset-key="file.tab"
                                    />
                                    <span v-else>{{ notGiven }}</span>
                                </dd>
                            </div>
                        </template>
                    </dl>

                    <section
                        v-if="personalCorrections.length"
                        aria-labelledby="personal-corrections"
                        class="flex flex-col gap-3"
                    >
                        <h3
                            id="personal-corrections"
                            class="text-sm font-semibold"
                        >
                            Corrections waiting
                        </h3>
                        <div
                            v-for="c in personalCorrections"
                            :key="c.id"
                            class="flex flex-col gap-2 rounded-[26px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                            data-test="correction"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium">{{
                                    c.kindLabel
                                }}</span>
                                <StatusBadge
                                    status="pending"
                                    label="Correction waiting"
                                    tone="warning"
                                />
                            </div>
                            <p>Recorded: {{ c.recorded }} · New: {{ c.new }}</p>
                            <MaskedValue
                                v-if="
                                    c.new === 'Hidden' || c.kind === 'identity'
                                "
                                label="Requested value"
                                field="requested value"
                                :mask="c.new"
                                :worker-id="w.id"
                                show-field="correction"
                                :extra="{ correction_id: c.id }"
                                :reset-key="file.tab"
                            />
                            <p class="text-muted-foreground">
                                {{ c.reasonLabel
                                }}<template v-if="c.hasNote">
                                    · note given</template
                                >
                                · asked by {{ c.askedBy }}
                            </p>
                            <div
                                v-if="file.canManage"
                                class="flex flex-wrap gap-2"
                            >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="max-lg:min-h-11"
                                    @click="startCorrectionDecision(c, 'apply')"
                                    >Apply</Button
                                >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="max-lg:min-h-11"
                                    @click="
                                        startCorrectionDecision(c, 'reject')
                                    "
                                    >Reject</Button
                                >
                            </div>
                        </div>
                    </section>
                </section>

                <!-- Bank -->
                <section
                    v-if="file.tab === 'bank'"
                    aria-labelledby="bank-title"
                    class="flex flex-col gap-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 id="bank-title" class="text-base font-semibold">
                            Bank details
                        </h2>
                        <Button
                            v-if="
                                file.canManage &&
                                !file.bank.waiting &&
                                w.kind === 'staff'
                            "
                            variant="outline"
                            class="max-lg:min-h-11"
                            data-test="enter-bank"
                            @click="openBank"
                            >{{
                                file.bank.confirmed
                                    ? 'Change bank details'
                                    : 'Enter bank details'
                            }}</Button
                        >
                    </div>
                    <div
                        v-if="file.bank.confirmed"
                        class="flex flex-col gap-2 rounded-[26px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="bank-confirmed"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{
                                file.bank.confirmed.bankName
                            }}</span>
                            <StatusBadge
                                status="confirmed"
                                label="Confirmed"
                                tone="success"
                            />
                        </div>
                        <MaskedValue
                            label="Account number"
                            field="account number"
                            :mask="file.bank.confirmed.mask"
                            :last4="file.bank.confirmed.mask.slice(-4)"
                            :worker-id="w.id"
                            show-field="bank_account"
                            :extra="{ bank_id: file.bank.confirmed.id }"
                            :reset-key="file.tab"
                        />
                    </div>
                    <EmptyState
                        v-else-if="!file.bank.waiting"
                        title="No bank details yet."
                        description="Enter them here; someone else confirms them before they are used."
                    />
                    <div
                        v-if="file.bank.waiting"
                        class="flex flex-col gap-2 rounded-[26px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="bank-waiting"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">Bank change</span>
                            <StatusBadge
                                status="waiting"
                                label="Waiting for confirmation"
                                tone="warning"
                            />
                        </div>
                        <p data-test="bank-compare">
                            Recorded:
                            {{
                                file.bank.confirmed
                                    ? `${file.bank.confirmed.bankName} ${file.bank.confirmed.mask.replace('Account ', '')}`
                                    : notGiven
                            }}
                            · New: {{ file.bank.waiting.bankName }}
                            {{ file.bank.waiting.mask.replace('Account ', '') }}
                        </p>
                        <MaskedValue
                            v-if="
                                !file.bank.waiting.enteredByMe && file.canManage
                            "
                            label="New account number"
                            field="new account number"
                            :mask="file.bank.waiting.mask"
                            :last4="file.bank.waiting.mask.slice(-4)"
                            :worker-id="w.id"
                            show-field="bank_account"
                            :extra="{ bank_id: file.bank.waiting.id }"
                            :reset-key="file.tab"
                            data-test="bank-waiting-show"
                            @shown="waitingShown = true"
                        />
                        <p class="text-muted-foreground">
                            Entered by {{ file.bank.waiting.enteredBy }},
                            {{ timeLabel(file.bank.waiting.enteredAt) }}
                        </p>
                        <template v-if="file.bank.waiting.enteredByMe">
                            <p
                                class="text-muted-foreground"
                                data-test="someone-else"
                            >
                                Someone else confirms this.
                            </p>
                            <div>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="max-lg:min-h-11"
                                    data-test="bank-withdraw"
                                    @click="startBankDecision('withdraw')"
                                    >Withdraw</Button
                                >
                            </div>
                        </template>
                        <div
                            v-else-if="file.canManage"
                            class="flex flex-wrap gap-2"
                        >
                            <Button
                                variant="outline"
                                size="sm"
                                class="max-lg:min-h-11"
                                data-test="bank-confirm"
                                :disabled="!waitingShown"
                                @click="startBankDecision('confirm')"
                                >Confirm</Button
                            >
                            <p
                                v-if="!waitingShown"
                                class="w-full text-xs text-muted-foreground"
                                data-test="show-before-confirm"
                            >
                                Show the new account number to check it before
                                you confirm.
                            </p>
                            <Button
                                variant="outline"
                                size="sm"
                                class="max-lg:min-h-11"
                                data-test="bank-reject"
                                @click="startBankDecision('reject')"
                                >Reject</Button
                            >
                        </div>
                    </div>
                    <div
                        v-for="c in bankCorrections"
                        :key="c.id"
                        class="flex flex-col gap-2 rounded-[26px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="correction"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium"
                                >Bank correction from staff</span
                            >
                            <StatusBadge
                                status="pending"
                                label="Correction waiting"
                                tone="warning"
                            />
                        </div>
                        <p>Recorded: {{ c.recorded }} · New: {{ c.new }}</p>
                        <MaskedValue
                            v-if="file.canManage"
                            label="Requested account"
                            field="requested account"
                            :mask="c.new"
                            :last4="c.new.slice(-4)"
                            :worker-id="w.id"
                            show-field="correction"
                            :extra="{ correction_id: c.id }"
                            :reset-key="file.tab"
                        />
                        <p class="text-muted-foreground">
                            {{ c.reasonLabel }} · asked by {{ c.askedBy }}.
                            Applying it makes a bank change that a third person
                            confirms.
                        </p>
                        <div v-if="file.canManage" class="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                class="max-lg:min-h-11"
                                @click="startCorrectionDecision(c, 'apply')"
                                >Apply</Button
                            >
                            <Button
                                variant="outline"
                                size="sm"
                                class="max-lg:min-h-11"
                                @click="startCorrectionDecision(c, 'reject')"
                                >Reject</Button
                            >
                        </div>
                    </div>
                </section>

                <!-- Documents (HR-4b) -->
                <section
                    v-if="file.tab === 'documents'"
                    aria-labelledby="documents-title"
                    class="flex flex-col gap-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2
                            id="documents-title"
                            class="text-base font-semibold"
                        >
                            Documents
                        </h2>
                        <Button
                            v-if="file.canManage"
                            variant="outline"
                            class="max-lg:min-h-11"
                            data-test="add-document"
                            @click="openUpload"
                            >Add a document</Button
                        >
                    </div>
                    <ErrorState
                        v-if="errors.document && !removal.document"
                        :message="errors.document"
                    />
                    <DocumentList
                        :documents="file.documents"
                        :worker-id="w.id"
                        :can-open="file.canOpenDocuments"
                        :can-remove="file.canManage"
                        empty-title="No documents yet."
                        empty-description="Add a contract, offer letter, identity copy, certificate or resignation letter. PDF, JPG or PNG, up to 10 MB."
                        @remove="startRemoval"
                    />
                </section>

                <!-- Checklist (HR-4b) -->
                <section
                    v-if="file.tab === 'checklist' && file.checklist"
                    aria-labelledby="checklist-title"
                    class="flex flex-col gap-4"
                >
                    <h2 id="checklist-title" class="text-base font-semibold">
                        Onboarding and offboarding
                    </h2>
                    <ChecklistTab
                        :periods="file.checklist"
                        :worker-id="w.id"
                        :can-manage="file.canManage"
                    />
                </section>

                <!-- Upload sheet -->
                <Sheet v-model:open="upload.open">
                    <SheetContent
                        class="w-full overflow-y-auto sm:max-w-md"
                        data-test="document-sheet"
                    >
                        <SheetHeader>
                            <SheetTitle>Add a document</SheetTitle>
                            <SheetDescription
                                >PDF, JPG or PNG, up to 10 MB. The file is
                                checked and stored encrypted; its name is not
                                kept.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            class="flex flex-col gap-4 px-4 pb-6"
                            @submit.prevent="sendUpload"
                        >
                            <div class="grid gap-1.5">
                                <Label for="document-category"
                                    ><span id="document-category-label"
                                        >Type *</span
                                    ></Label
                                >
                                <OperationalSelect
                                    id="document-category"
                                    labelledby="document-category-label"
                                    v-model="upload.category"
                                    trigger-class="max-lg:h-11"
                                    label="Type"
                                    placeholder="Choose the type"
                                    :options="file.options.documentCategories"
                                    :invalid="!!errors.category"
                                />
                                <InputError :message="errors.category" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="document-issued"
                                    >Issue date (optional)</Label
                                >
                                <DateField
                                    id="document-issued"
                                    v-model="upload.issuedOn"
                                />
                                <InputError :message="errors.issued_on" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="document-expires"
                                    >Expiry date (optional)</Label
                                >
                                <DateField
                                    id="document-expires"
                                    v-model="upload.expiresOn"
                                />
                                <InputError :message="errors.expires_on" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="document-file">File *</Label>
                                <input
                                    id="document-file"
                                    type="file"
                                    accept="application/pdf,image/jpeg,image/png"
                                    class="min-h-11 text-sm file:mr-3 file:rounded-md file:border file:bg-card file:px-3 file:py-2"
                                    :aria-invalid="!!errors.file"
                                    @change="onFile"
                                />
                                <InputError :message="errors.file" />
                            </div>
                            <Button
                                type="submit"
                                class="max-lg:min-h-11"
                                :disabled="upload.processing || !upload.file"
                                data-test="document-save"
                            >
                                {{
                                    upload.processing
                                        ? 'Adding…'
                                        : 'Add document'
                                }}
                            </Button>
                        </form>
                    </SheetContent>
                </Sheet>

                <!-- Remove document dialog -->
                <OperationalConfirmDialog
                    :open="removal.document !== null"
                    title="Remove this document?"
                    :description="
                        removal.document
                            ? `${removal.document.categoryLabel}. The file is deleted; the record that it existed stays.`
                            : ''
                    "
                    confirm-label="Remove"
                    processing-label="Removing…"
                    destructive
                    :processing="removal.processing"
                    :error="errors.reason ?? errors.document ?? errors.records"
                    @update:open="
                        (v: boolean) => !v && (removal.document = null)
                    "
                    @confirm="sendRemoval"
                >
                    <div class="grid gap-1.5">
                        <Label for="document-remove-reason"
                            ><span id="document-remove-reason-label"
                                >Why it is removed *</span
                            ></Label
                        >
                        <OperationalSelect
                            id="document-remove-reason"
                            labelledby="document-remove-reason-label"
                            v-model="removal.reason"
                            trigger-class="max-lg:h-11"
                            label="Why it is removed"
                            placeholder="Choose a reason"
                            :options="file.options.documentRemovalReasons"
                            :invalid="!!errors.reason"
                        />
                    </div>
                </OperationalConfirmDialog>

                <!-- Period sheet -->
                <Sheet v-model:open="period.open">
                    <SheetContent
                        class="w-full overflow-y-auto sm:max-w-md"
                        data-test="period-sheet"
                    >
                        <SheetHeader>
                            <SheetTitle>{{
                                period.editing
                                    ? 'Change employment period'
                                    : 'Add employment period'
                            }}</SheetTitle>
                            <SheetDescription
                                >Ending a period changes nothing on the KPOne
                                account.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            class="flex flex-col gap-4 px-4 pb-6"
                            @submit.prevent="savePeriod"
                        >
                            <ErrorState
                                v-if="errors.records"
                                :message="errors.records"
                            />
                            <div class="grid gap-1.5">
                                <Label for="period-type">Type</Label>
                                <OperationalSelect
                                    trigger-class="max-lg:h-11"
                                    id="period-type"
                                    v-model="period.type"
                                    label="Type"
                                    placeholder="Choose the type"
                                    :options="file.options.types"
                                    :invalid="!!errors.type"
                                />
                                <InputError :message="errors.type" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="period-start">Start date</Label>
                                <DateField
                                    id="period-start"
                                    v-model="period.startsOn"
                                    :aria-invalid="!!errors.starts_on"
                                />
                                <InputError :message="errors.starts_on" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="period-probation"
                                    >Probation ends (optional)</Label
                                >
                                <DateField
                                    id="period-probation"
                                    v-model="period.probationEndsOn"
                                />
                                <InputError
                                    :message="errors.probation_ends_on"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="period-confirmed"
                                    >Confirmed on (optional)</Label
                                >
                                <DateField
                                    id="period-confirmed"
                                    v-model="period.confirmedOn"
                                />
                                <InputError :message="errors.confirmed_on" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="period-end"
                                    >End date (optional)</Label
                                >
                                <DateField
                                    id="period-end"
                                    v-model="period.endsOn"
                                    :aria-invalid="!!errors.ends_on"
                                />
                                <InputError :message="errors.ends_on" />
                            </div>
                            <div v-if="period.endsOn" class="grid gap-1.5">
                                <Label for="period-end-reason"
                                    >Why it ended</Label
                                >
                                <OperationalSelect
                                    trigger-class="max-lg:h-11"
                                    id="period-end-reason"
                                    v-model="period.endReason"
                                    label="Why it ended"
                                    placeholder="Choose a reason"
                                    :options="file.options.endReasons"
                                    :invalid="!!errors.end_reason"
                                />
                                <InputError :message="errors.end_reason" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="period-note">Note (optional)</Label>
                                <Textarea
                                    id="period-note"
                                    v-model="period.note"
                                    maxlength="200"
                                    aria-describedby="period-note-help"
                                />
                                <p
                                    id="period-note-help"
                                    class="text-xs text-muted-foreground"
                                >
                                    Do not write medical details here.
                                    <template v-if="period.editing?.hasNote">
                                        Leave empty to keep the note.</template
                                    >
                                </p>
                                <InputError :message="errors.note" />
                            </div>
                            <div v-if="needsEditReason" class="grid gap-1.5">
                                <Label for="period-edit-reason"
                                    >Why this is being changed</Label
                                >
                                <OperationalSelect
                                    trigger-class="max-lg:h-11"
                                    id="period-edit-reason"
                                    v-model="period.editReason"
                                    label="Why this is being changed"
                                    placeholder="Choose a reason"
                                    :options="file.options.editReasons"
                                    :invalid="!!errors.edit_reason"
                                />
                                <InputError :message="errors.edit_reason" />
                            </div>
                            <Button
                                type="submit"
                                class="max-lg:min-h-11"
                                :disabled="period.processing"
                                data-test="period-save"
                            >
                                {{ period.processing ? 'Saving…' : 'Save' }}
                            </Button>
                        </form>
                    </SheetContent>
                </Sheet>

                <!-- Position sheet -->
                <Sheet v-model:open="position.open">
                    <SheetContent class="w-full overflow-y-auto sm:max-w-md">
                        <SheetHeader>
                            <SheetTitle>Add position</SheetTitle>
                            <SheetDescription
                                >The directory job title in Staff and access is
                                not changed.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            class="flex flex-col gap-4 px-4 pb-6"
                            @submit.prevent="savePosition"
                        >
                            <div class="grid gap-1.5">
                                <Label for="position-title">Title</Label>
                                <Input
                                    id="position-title"
                                    v-model="position.title"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.title"
                                />
                                <InputError :message="errors.title" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="position-department"
                                    >Department (optional)</Label
                                >
                                <OperationalSelect
                                    trigger-class="max-lg:h-11"
                                    id="position-department"
                                    v-model="position.departmentId"
                                    label="Department (optional)"
                                    :options="[
                                        { value: '', label: 'None' },
                                        ...file.options.departments.map(
                                            (d) => ({
                                                value: String(d.id),
                                                label: d.name,
                                            }),
                                        ),
                                    ]"
                                />
                                <InputError :message="errors.department_id" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="position-reports-to"
                                    >Reports to (optional)</Label
                                >
                                <OperationalSelect
                                    trigger-class="max-lg:h-11"
                                    id="position-reports-to"
                                    v-model="position.reportsTo"
                                    label="Reports to (optional)"
                                    :options="[
                                        { value: '', label: 'Nobody' },
                                        ...file.workers.map((x) => ({
                                            value: x.id,
                                            label: x.name,
                                        })),
                                    ]"
                                />
                                <InputError :message="errors.reports_to" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="position-from">Applies from</Label>
                                <DateField
                                    id="position-from"
                                    v-model="position.fromDate"
                                    :aria-invalid="!!errors.from_date"
                                />
                                <InputError :message="errors.from_date" />
                            </div>
                            <Button
                                type="submit"
                                class="max-lg:min-h-11"
                                :disabled="position.processing"
                            >
                                {{
                                    position.processing
                                        ? 'Saving…'
                                        : 'Add position'
                                }}
                            </Button>
                        </form>
                    </SheetContent>
                </Sheet>

                <!-- Personal sheet -->
                <Sheet v-model:open="personal.open">
                    <SheetContent
                        class="w-full overflow-y-auto sm:max-w-md"
                        data-test="personal-sheet"
                    >
                        <SheetHeader>
                            <SheetTitle>Edit personal details</SheetTitle>
                            <SheetDescription
                                >Hidden values are not filled in. Leave a field
                                empty to keep what is
                                recorded.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            class="flex flex-col gap-4 px-4 pb-6"
                            @submit.prevent="savePersonal"
                        >
                            <ErrorState
                                v-if="errors.records"
                                :message="errors.records"
                            />
                            <div class="grid gap-1.5">
                                <Label for="personal-legal">Legal name</Label>
                                <Input
                                    id="personal-legal"
                                    v-model="personal.legalName"
                                    autocomplete="off"
                                    class="max-lg:h-11"
                                />
                                <InputError :message="errors.legal_name" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="personal-preferred"
                                    >Preferred name</Label
                                >
                                <Input
                                    id="personal-preferred"
                                    v-model="personal.preferredName"
                                    class="max-lg:h-11"
                                />
                                <InputError :message="errors.preferred_name" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="personal-identity-kind"
                                    >Identity document</Label
                                >
                                <OperationalSelect
                                    trigger-class="max-lg:h-11"
                                    id="personal-identity-kind"
                                    v-model="personal.identityKind"
                                    label="Identity document"
                                    :options="[
                                        {
                                            value: '',
                                            label: 'Keep what is recorded',
                                        },
                                        { value: 'ic', label: 'IC (MyKad)' },
                                        {
                                            value: 'passport',
                                            label: 'Passport',
                                        },
                                    ]"
                                />
                                <InputError :message="errors.identity_kind" />
                            </div>
                            <template v-if="personal.identityKind">
                                <div class="grid gap-1.5">
                                    <Label for="personal-identity-number">{{
                                        personal.identityKind === 'ic'
                                            ? 'IC number'
                                            : 'Passport number'
                                    }}</Label>
                                    <Input
                                        id="personal-identity-number"
                                        v-model="personal.identityNumber"
                                        autocomplete="off"
                                        class="max-lg:h-11"
                                        :aria-invalid="!!errors.identity_number"
                                    />
                                    <InputError
                                        :message="errors.identity_number"
                                    />
                                </div>
                                <div
                                    v-if="personal.identityKind === 'passport'"
                                    class="grid gap-1.5"
                                >
                                    <Label for="personal-passport-country"
                                        >Issuing country (2-letter code)</Label
                                    >
                                    <Input
                                        id="personal-passport-country"
                                        v-model="personal.passportCountry"
                                        maxlength="2"
                                        class="max-lg:h-11"
                                    />
                                    <InputError
                                        :message="errors.passport_country"
                                    />
                                </div>
                            </template>
                            <div class="grid gap-1.5">
                                <Label for="personal-dob">Date of birth</Label>
                                <DateField
                                    id="personal-dob"
                                    v-model="personal.dateOfBirth"
                                />
                                <InputError :message="errors.date_of_birth" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="personal-nationality"
                                    >Nationality</Label
                                >
                                <Input
                                    id="personal-nationality"
                                    v-model="personal.nationality"
                                    class="max-lg:h-11"
                                />
                                <InputError :message="errors.nationality" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="personal-phone"
                                    >Personal phone</Label
                                >
                                <Input
                                    id="personal-phone"
                                    v-model="personal.personalPhone"
                                    type="tel"
                                    class="max-lg:h-11"
                                />
                                <InputError :message="errors.personal_phone" />
                            </div>
                            <fieldset class="grid gap-3">
                                <legend class="mb-1 text-sm font-semibold">
                                    Address
                                </legend>
                                <div
                                    v-for="part in [
                                        {
                                            key: 'line1',
                                            label: 'Address line 1',
                                        },
                                        {
                                            key: 'line2',
                                            label: 'Address line 2 (optional)',
                                        },
                                        { key: 'city', label: 'City' },
                                        { key: 'state', label: 'State' },
                                        { key: 'postcode', label: 'Postcode' },
                                        { key: 'country', label: 'Country' },
                                    ] as const"
                                    :key="part.key"
                                    class="grid gap-1.5"
                                >
                                    <Label :for="`personal-${part.key}`">{{
                                        part.label
                                    }}</Label>
                                    <Input
                                        :id="`personal-${part.key}`"
                                        v-model="personal[part.key]"
                                        class="max-lg:h-11"
                                    />
                                    <InputError
                                        :message="errors[`address.${part.key}`]"
                                    />
                                </div>
                            </fieldset>
                            <fieldset class="grid gap-3">
                                <legend class="mb-1 text-sm font-semibold">
                                    Emergency contact
                                </legend>
                                <div class="grid gap-1.5">
                                    <Label for="personal-em-name">Name</Label>
                                    <Input
                                        id="personal-em-name"
                                        v-model="personal.emName"
                                        class="max-lg:h-11"
                                    />
                                    <InputError
                                        :message="
                                            errors['emergency_contact.name']
                                        "
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="personal-em-rel"
                                        >Relationship</Label
                                    >
                                    <Input
                                        id="personal-em-rel"
                                        v-model="personal.emRelationship"
                                        class="max-lg:h-11"
                                    />
                                    <InputError
                                        :message="
                                            errors[
                                                'emergency_contact.relationship'
                                            ]
                                        "
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="personal-em-phone">Phone</Label>
                                    <Input
                                        id="personal-em-phone"
                                        v-model="personal.emPhone"
                                        type="tel"
                                        class="max-lg:h-11"
                                    />
                                    <InputError
                                        :message="
                                            errors['emergency_contact.phone']
                                        "
                                    />
                                </div>
                            </fieldset>
                            <Button
                                type="submit"
                                class="max-lg:min-h-11"
                                :disabled="personal.processing"
                                data-test="personal-save"
                            >
                                {{ personal.processing ? 'Saving…' : 'Save' }}
                            </Button>
                        </form>
                    </SheetContent>
                </Sheet>

                <!-- Bank sheet -->
                <Sheet v-model:open="bankForm.open">
                    <SheetContent
                        class="w-full overflow-y-auto sm:max-w-md"
                        data-test="bank-sheet"
                    >
                        <SheetHeader>
                            <SheetTitle>{{
                                file.bank.confirmed
                                    ? 'Change bank details'
                                    : 'Enter bank details'
                            }}</SheetTitle>
                            <SheetDescription
                                >Saved as waiting. Someone other than you and
                                the staff member confirms it.</SheetDescription
                            >
                        </SheetHeader>
                        <form
                            class="flex flex-col gap-4 px-4 pb-6"
                            @submit.prevent="saveBank"
                        >
                            <ErrorState
                                v-if="errors.bank || errors.records"
                                :message="errors.bank ?? errors.records ?? ''"
                            />
                            <div class="grid gap-1.5">
                                <Label for="bank-name">Bank name</Label>
                                <Input
                                    id="bank-name"
                                    v-model="bankForm.bankName"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.bank_name"
                                />
                                <InputError :message="errors.bank_name" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="bank-holder">Account holder</Label>
                                <Input
                                    id="bank-holder"
                                    v-model="bankForm.holder"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.holder"
                                />
                                <InputError :message="errors.holder" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="bank-account">Account number</Label>
                                <Input
                                    id="bank-account"
                                    v-model="bankForm.account"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.account"
                                />
                                <InputError :message="errors.account" />
                            </div>
                            <Button
                                type="submit"
                                class="max-lg:min-h-11"
                                :disabled="bankForm.processing"
                                data-test="bank-save"
                            >
                                {{
                                    bankForm.processing
                                        ? 'Saving…'
                                        : 'Save for confirmation'
                                }}
                            </Button>
                        </form>
                    </SheetContent>
                </Sheet>

                <!-- Bank decision dialog -->
                <OperationalConfirmDialog
                    :open="bankDecision.open"
                    :title="bankDialog.title"
                    :description="bankDialog.description"
                    :confirm-label="bankDialog.label"
                    :processing-label="bankDialog.busy"
                    :processing="bankDecision.processing"
                    :error="errors.reason ?? errors.bank ?? errors.records"
                    @update:open="(v: boolean) => (bankDecision.open = v)"
                    @confirm="sendBankDecision"
                >
                    <div
                        v-if="bankDecision.decision === 'reject'"
                        class="grid gap-1.5"
                    >
                        <Label for="bank-reject-reason"
                            >Why it is rejected</Label
                        >
                        <OperationalSelect
                            trigger-class="max-lg:h-11"
                            id="bank-reject-reason"
                            v-model="bankDecision.reason"
                            label="Why it is rejected"
                            placeholder="Choose a reason"
                            :options="file.options.bankRejectReasons"
                            :invalid="!!errors.reason"
                        />
                    </div>
                </OperationalConfirmDialog>

                <!-- Correction decision dialog -->
                <OperationalConfirmDialog
                    :open="correctionDecision.correction !== null"
                    :title="
                        correctionDecision.decision === 'apply'
                            ? 'Apply this correction?'
                            : 'Reject this correction?'
                    "
                    :description="
                        correctionDecision.correction
                            ? `${correctionDecision.correction.kindLabel}. Recorded: ${correctionDecision.correction.recorded} · New: ${correctionDecision.correction.new}.`
                            : ''
                    "
                    :confirm-label="
                        correctionDecision.decision === 'apply'
                            ? 'Apply'
                            : 'Reject'
                    "
                    :processing-label="
                        correctionDecision.decision === 'apply'
                            ? 'Applying…'
                            : 'Rejecting…'
                    "
                    :processing="correctionDecision.processing"
                    :error="
                        errors.reason ??
                        errors.correction ??
                        errors.identity_number ??
                        errors.bank ??
                        errors.records
                    "
                    @update:open="
                        (v: boolean) =>
                            !v && (correctionDecision.correction = null)
                    "
                    @confirm="sendCorrectionDecision"
                >
                    <div
                        v-if="correctionDecision.decision === 'reject'"
                        class="grid gap-1.5"
                    >
                        <Label for="correction-reject-reason"
                            >Why it is rejected</Label
                        >
                        <OperationalSelect
                            trigger-class="max-lg:h-11"
                            id="correction-reject-reason"
                            v-model="correctionDecision.reason"
                            label="Why it is rejected"
                            placeholder="Choose a reason"
                            :options="file.options.correctionRejectReasons"
                            :invalid="!!errors.reason"
                        />
                    </div>
                </OperationalConfirmDialog>
            </div>
        </div>
    </div>
</template>
